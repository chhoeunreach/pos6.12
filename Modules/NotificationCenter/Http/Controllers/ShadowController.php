<?php

namespace Modules\NotificationCenter\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\NotificationCenter\Entities\NotificationGroup;
use Modules\NotificationCenter\Entities\NotificationRule;
use Modules\NotificationCenter\Entities\NotificationSetting;
use Modules\NotificationCenter\Entities\NotificationShadowLog;
use Modules\NotificationCenter\Services\NotificationEventRegistry;
use Modules\NotificationCenter\Services\ShadowCompareService;

/**
 * Phase 3: shows legacy Groups vs Rules for every real send (shadow compare). Read-only
 * except for switching the recorder on/off and clearing old results.
 */
class ShadowController extends Controller
{
    public function __construct(
        protected ShadowCompareService $shadow,
        protected NotificationEventRegistry $events
    ) {
    }

    public function index(Request $request)
    {
        $this->authorizeView();
        $this->businessId($request);

        $events = $this->events->all();
        $enabled = ShadowCompareService::enabled();
        $canManage = $this->canManage();
        $canToggle = $this->canToggle();

        return view('notificationcenter::shadow.index', compact('events', 'enabled', 'canManage', 'canToggle'));
    }

    public function list(Request $request)
    {
        $this->authorizeView();
        $businessId = $this->businessId($request);

        $request->validate([
            'status' => ['nullable', Rule::in(['all', 'match', 'mismatch'])],
            'event_key' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = NotificationShadowLog::forBusiness($businessId)->orderByDesc('id');
        $status = $request->input('status', 'mismatch');
        if ($status === 'match') {
            $query->where('is_match', true);
        } elseif ($status === 'mismatch') {
            $query->where('is_match', false);
        }
        if ($request->filled('event_key')) {
            $query->where('event_key', $request->input('event_key'));
        }

        $page = $query->paginate(25);
        $rows = collect($page->items());

        // Names for display (all lookups limited to this business).
        $ruleIds = $rows->flatMap(fn ($r) => collect($r->rule_targets ?? [])->pluck('rule_ids')->flatten())->unique()->filter()->values();
        $groupIds = $rows->flatMap(fn ($r) => collect($r->legacy_targets ?? [])->pluck('group_ids')->flatten())->unique()->filter()->values();
        $ruleNames = NotificationRule::forBusiness($businessId)->whereIn('id', $ruleIds)->pluck('name', 'id');
        $groupNames = NotificationGroup::where('business_id', $businessId)->whereIn('id', $groupIds)->pluck('name', 'id');
        $locations = DB::table('business_locations')->where('business_id', $businessId)->pluck('name', 'id');

        $present = function (array $targets, array $diffKeys, string $idField, $names) use ($locations) {
            return collect($targets)->map(function ($t) use ($diffKeys, $idField, $names, $locations) {
                $loc = $t['location_id'] ?? null;

                return [
                    'key' => $t['key'],
                    'chat_id' => $t['chat_id'],
                    'thread' => (int) ($t['thread'] ?? 0),
                    'scope' => array_key_exists('location_id', $t) && str_contains((string) $t['key'], '@')
                        ? ($loc ? ($locations[$loc] ?? ('#'.$loc)) : 'All branches')
                        : null,
                    'send_text' => (bool) ($t['send_text'] ?? false),
                    'send_pdf' => (bool) ($t['send_pdf'] ?? false),
                    'deliveries' => (int) ($t['deliveries'] ?? 1),
                    'sources' => collect($t[$idField] ?? [])->map(fn ($id) => ['id' => $id, 'name' => $names[$id] ?? ('#'.$id.' (deleted)')])->values(),
                    'state' => in_array($t['key'], $diffKeys['missing'], true) ? 'missing'
                        : (in_array($t['key'], $diffKeys['format'], true) ? 'format' : 'same'),
                ];
            })->values();
        };

        $data = $rows->map(function (NotificationShadowLog $r) use ($present, $ruleNames, $groupNames, $locations) {
            $diff = $r->diff ?? [];
            $event = $this->events->get($r->event_key);
            $payload = (array) ($r->payload ?? []);
            $payloadText = [];
            foreach (['location_id' => 'Branch', 'from_location_id' => 'From', 'to_location_id' => 'To'] as $k => $label) {
                if (! empty($payload[$k])) {
                    $payloadText[] = $label.': '.($locations[$payload[$k]] ?? ('#'.$payload[$k]));
                }
            }
            if (isset($payload['amount'])) {
                $payloadText[] = 'Amount: '.number_format((float) $payload['amount'], 2);
            }

            return [
                'id' => $r->id,
                'created_at' => optional($r->created_at)->format('Y-m-d H:i:s'),
                'event_key' => $r->event_key,
                'event_label' => $event['label'] ?? $r->event_key,
                'reference_no' => $r->reference_no,
                'payload_text' => implode(' · ', $payloadText),
                'is_match' => $r->is_match,
                'legacy' => $present($r->legacy_targets ?? [], ['missing' => $diff['only_legacy'] ?? [], 'format' => $diff['format'] ?? []], 'group_ids', $groupNames),
                'rules' => $present($r->rule_targets ?? [], ['missing' => $diff['only_rules'] ?? [], 'format' => $diff['format'] ?? []], 'rule_ids', $ruleNames),
                'only_legacy' => count($diff['only_legacy'] ?? []),
                'only_rules' => count($diff['only_rules'] ?? []),
                'format' => count($diff['format'] ?? []),
            ];
        });

        return response()->json([
            'success' => true,
            'summary' => $this->shadow->summary($businessId, 7),
            'rows' => $data,
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    public function toggle(Request $request)
    {
        // Global switch (the senders run for every business): platform superadmin only.
        if (! $this->canToggle()) {
            abort(403, 'Unauthorized action.');
        }

        $on = ! ShadowCompareService::enabled();
        NotificationSetting::setValue(ShadowCompareService::SETTING_ENABLED, $on ? '1' : '0');

        return response()->json(['success' => true, 'enabled' => $on, 'msg' => $on ? 'Shadow compare is ON' : 'Shadow compare is OFF']);
    }

    public function clear(Request $request)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);

        $deleted = NotificationShadowLog::forBusiness($businessId)->delete();

        return response()->json(['success' => true, 'msg' => $deleted.' result(s) cleared']);
    }

    // ------------------------------------------------------------------

    protected function businessId(Request $request): int
    {
        $id = (int) $request->session()->get('user.business_id');
        if ($id <= 0) {
            abort(403, 'No business selected.');
        }

        return $id;
    }

    protected function canManage(): bool
    {
        $user = auth()->user();

        return $user && ($user->can('notification_center.groups') || $user->can('business_settings.access'));
    }

    protected function canToggle(): bool
    {
        return \Modules\NotificationCenter\Services\PlatformAdmin::check();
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
