<?php

namespace Modules\NotificationCenter\Http\Controllers;

use App\BusinessLocation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\NotificationCenter\Entities\NotificationDestination;
use Modules\NotificationCenter\Entities\NotificationRule;
use Modules\NotificationCenter\Services\NotificationEventRegistry;
use Modules\NotificationCenter\Services\RuleService;

/**
 * Phase 2: rules (event + conditions + format → destinations). JSON for the modal UI.
 * Rules do not send yet: the legacy Groups still send until phase 3–4.
 */
class RuleController extends Controller
{
    public function __construct(
        protected RuleService $rules,
        protected NotificationEventRegistry $events
    ) {
    }

    public function index(Request $request)
    {
        $this->authorizeView();
        $businessId = $this->businessId($request);

        $business_locations = BusinessLocation::forDropdown($businessId, false);
        $events = $this->events->all();
        $conditionTypes = NotificationEventRegistry::CONDITION_TYPES;
        $destinations = NotificationDestination::forBusiness($businessId)->orderBy('name')
            ->get(['id', 'name', 'chat_id', 'message_thread_id', 'is_active'])
            ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'chat_id' => $d->chat_id, 'topic' => $d->threadId(), 'is_active' => $d->is_active])
            ->values();
        $canManage = $this->canManage();
        $templates = \Modules\NotificationCenter\Entities\NotificationTemplate::active()->orderBy('title')
            ->get(['id', 'title', 'module_type'])
            ->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'event_key' => $t->module_type])->values();

        return view('notificationcenter::rules.index', compact('business_locations', 'events', 'conditionTypes', 'destinations', 'canManage', 'templates'));
    }

    public function list(Request $request)
    {
        $this->authorizeView();

        return response()->json(['success' => true, 'rules' => $this->rules->listFor($this->businessId($request))]);
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);
        [$data, $destinationIds] = $this->validated($request, $businessId);

        $rule = DB::transaction(function () use ($data, $destinationIds, $businessId, $request) {
            $rule = NotificationRule::create($data + ['business_id' => $businessId, 'created_by' => optional($request->user())->id]);
            $rule->destinations()->sync($destinationIds);

            return $rule;
        });

        return $this->ok('Rule added', $rule);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);
        $rule = $this->find($id, $businessId);
        [$data, $destinationIds] = $this->validated($request, $businessId);

        DB::transaction(function () use ($rule, $data, $destinationIds) {
            $rule->update($data);
            $rule->destinations()->sync($destinationIds);
        });

        return $this->ok(__('lang_v1.updated_success'), $rule->fresh());
    }

    public function destroy(Request $request, $id)
    {
        $this->authorizeManage();
        $this->find($id, $this->businessId($request))->delete();

        return $this->ok(__('lang_v1.deleted_success'));
    }

    public function toggle(Request $request, $id)
    {
        $this->authorizeManage();
        $rule = $this->find($id, $this->businessId($request));
        $rule->update(['is_active' => ! $rule->is_active]);

        return $this->ok($rule->is_active ? 'Activated' : 'Deactivated', $rule);
    }

    public function duplicate(Request $request, $id)
    {
        $this->authorizeManage();
        $rule = $this->find($id, $this->businessId($request));

        $copy = DB::transaction(function () use ($rule, $request) {
            $copy = $rule->replicate(['legacy_group_id']);
            $copy->name = mb_substr($rule->name, 0, 248).' (copy)';
            $copy->is_active = false;
            $copy->last_sent_on = null;
            $copy->schedule_attempts = null;
            $copy->created_by = optional($request->user())->id;
            $copy->save();
            $copy->destinations()->sync($rule->destinations()->pluck('nc_destinations.id')->all());

            return $copy;
        });

        return $this->ok('Duplicated (inactive)', $copy);
    }

    /**
     * "Who would receive this?" — simulate an event without sending.
     */
    public function preview(Request $request)
    {
        $this->authorizeView();
        $businessId = $this->businessId($request);
        $data = $request->validate([
            'event_key' => ['required', 'string', Rule::in(array_keys($this->events->all()))],
            'location_id' => 'nullable|integer',
            'from_location_id' => 'nullable|integer',
            'to_location_id' => 'nullable|integer',
            'amount' => 'nullable|numeric',
        ]);

        $payload = array_filter($data, fn ($v, $k) => $k !== 'event_key' && $v !== null && $v !== '', ARRAY_FILTER_USE_BOTH);
        $result = $this->rules->match($data['event_key'], $businessId, $payload);

        return response()->json(['success' => true, 'msg' => count($result['destinations']).' destination(s) would receive it'] + $result);
    }

    public function import(Request $request)
    {
        $this->authorizeManage();
        $res = $this->rules->importLegacy($this->businessId($request), optional($request->user())->id);

        return $this->ok("Created {$res['created']} rule(s)".($res['inactive'] ? " ({$res['inactive']} inactive, please review)" : '')
            .", {$res['skipped']} skipped, {$res['destinations_created']} new destination(s)");
    }

    // ------------------------------------------------------------------

    protected function validated(Request $request, int $businessId): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'event_key' => ['required', 'string', Rule::in(array_keys($this->events->all()))],
            'conditions' => 'nullable|array',
            'destination_ids' => 'required|array|min:1',
            'destination_ids.*' => 'integer',
            'send_text' => 'nullable|boolean',
            'send_pdf' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'note' => 'nullable|string|max:1000',
            'schedule_time' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'schedule_weekday' => 'nullable|integer|between:1,7',
            'template_id' => 'nullable|integer',
        ], [
            'schedule_time.regex' => 'Use a time like 07:30.',
            'destination_ids.required' => 'Choose at least one destination.',
            'destination_ids.min' => 'Choose at least one destination.',
        ]);

        $destinationIds = $this->rules->ownedDestinationIds($data['destination_ids'], $businessId);
        if (! $destinationIds) {
            throw \Illuminate\Validation\ValidationException::withMessages(['destination_ids' => 'Choose at least one destination.']);
        }

        $sendText = $request->boolean('send_text', true);
        $sendPdf = $request->boolean('send_pdf', false);
        if (! $sendText && ! $sendPdf) {
            throw \Illuminate\Validation\ValidationException::withMessages(['send_text' => 'Choose text, PDF or both.']);
        }

        return [[
            'name' => $data['name'],
            'event_key' => $data['event_key'],
            'conditions' => $this->rules->normalizeConditions($data['event_key'], (array) ($data['conditions'] ?? []), $businessId),
            'send_text' => $sendText,
            'send_pdf' => $sendPdf,
            'is_active' => $request->boolean('is_active', true),
            'note' => $data['note'] ?? null,
        ] + $this->scheduleFields($data) + ['template_id' => $this->templateId($data)], $destinationIds];
    }

    /** Own message template: must be an active template of the same event (templates are shared). */
    protected function templateId(array $data): ?int
    {
        $id = (int) ($data['template_id'] ?? 0);
        if ($id <= 0 || ! ($this->events->get($data['event_key'])['templates'] ?? false)) {
            return null;
        }
        $ok = \Modules\NotificationCenter\Entities\NotificationTemplate::active()
            ->forModule($data['event_key'])->whereKey($id)->exists();
        if (! $ok) {
            throw \Illuminate\Validation\ValidationException::withMessages(['template_id' => 'Choose an active template of this event.']);
        }

        return $id;
    }

    /** Own send time only for scheduled events (stock reports); weekday only for weekly ones. */
    protected function scheduleFields(array $data): array
    {
        $schedule = $this->events->get($data['event_key'])['schedule'] ?? null;
        $time = $schedule ? ($data['schedule_time'] ?? null) : null;

        return [
            'schedule_time' => $time ?: null,
            'schedule_weekday' => $time && $schedule === 'weekly' && ! empty($data['schedule_weekday']) ? (int) $data['schedule_weekday'] : null,
        ];
    }

    protected function find($id, int $businessId): NotificationRule
    {
        return NotificationRule::forBusiness($businessId)->findOrFail($id);
    }

    protected function businessId(Request $request): int
    {
        $id = (int) $request->session()->get('user.business_id');
        if ($id <= 0) {
            abort(403, 'No business selected.');
        }

        return $id;
    }

    protected function ok(string $msg, ?NotificationRule $rule = null)
    {
        return response()->json([
            'success' => true,
            'msg' => $msg,
            'rule' => $rule ? $this->rules->present($rule->load('destinations')) : null,
        ]);
    }

    protected function canManage(): bool
    {
        $user = auth()->user();

        return $user && ($user->can('notification_center.groups') || $user->can('business_settings.access'));
    }

    protected function authorizeManage(): void
    {
        if (! $this->canManage()) {
            abort(403, 'Unauthorized action.');
        }
    }

    protected function authorizeView(): void
    {
        $user = auth()->user();
        if (! $user || ! ($this->canManage() || $user->can('notification_center.access'))) {
            abort(403, 'Unauthorized action.');
        }
    }
}
