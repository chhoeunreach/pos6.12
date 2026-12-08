<?php

namespace Modules\NotificationCenter\Http\Controllers;

use App\BusinessLocation;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\NotificationCenter\Entities\NotificationDestination;
use Modules\NotificationCenter\Services\DestinationService;

/**
 * Phase 1: Telegram destinations (group / supergroup / channel / topic).
 * All write actions answer JSON (used by the modal UI).
 */
class DestinationController extends Controller
{
    public function __construct(protected DestinationService $service)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeView();
        $businessId = $this->businessId($request);

        $business_locations = BusinessLocation::forDropdown($businessId, false);
        $types = NotificationDestination::TYPES;
        $canManage = $this->canManage();
        $bots = \Modules\NotificationCenter\Entities\NotificationBot::forBusiness($businessId)->orderBy('name')
            ->get(['id', 'name', 'username', 'is_active'])
            ->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'username' => $b->username, 'is_active' => $b->is_active])->values();

        return view('notificationcenter::destinations.index', compact('business_locations', 'types', 'canManage', 'bots'));
    }

    public function list(Request $request)
    {
        $this->authorizeView();

        return response()->json([
            'success' => true,
            'destinations' => $this->service->listFor($this->businessId($request)),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);
        $data = $this->validated($request, $businessId);

        $data['business_id'] = $businessId;
        $data['created_by'] = optional($request->user())->id;
        $destination = NotificationDestination::create($data);

        return $this->ok('Destination added', $destination);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);
        $destination = $this->find($id, $businessId);
        $data = $this->validated($request, $businessId, $destination->id);

        $chatChanged = $destination->chat_id !== $data['chat_id'] || (int) $destination->bot_id !== (int) $data['bot_id'];
        $destination->fill($data);
        if ($chatChanged) {
            // Old verification no longer applies.
            $destination->fill(['telegram_title' => null, 'telegram_username' => null, 'is_forum' => false, 'verified_at' => null, 'last_error' => null]);
        }
        $destination->save();

        return $this->ok(__('lang_v1.updated_success'), $destination);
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
        $destination = $this->find($id, $this->businessId($request));
        $destination->update(['is_active' => ! $destination->is_active]);

        return $this->ok($destination->is_active ? 'Activated' : 'Deactivated', $destination);
    }

    public function test(Request $request, $id)
    {
        $this->authorizeManage();
        $destination = $this->find($id, $this->businessId($request));
        $user = $request->user();
        $res = $this->service->test($destination, $user ? trim($user->first_name.' '.$user->last_name) : null);

        return $this->result($res, $destination);
    }

    public function verify(Request $request, $id)
    {
        $this->authorizeManage();
        $destination = $this->find($id, $this->businessId($request));

        return $this->result($this->service->verify($destination), $destination->fresh());
    }

    public function import(Request $request)
    {
        $this->authorizeManage();
        $res = $this->service->importFromLegacyGroups($this->businessId($request), optional($request->user())->id);

        return $this->ok("Imported {$res['created']} new destination(s), {$res['skipped']} already existed"
            .($res['invalid'] ? ", {$res['invalid']} skipped (invalid Chat ID)" : ''));
    }

    // ------------------------------------------------------------------

    protected function validated(Request $request, int $businessId, ?int $ignoreId = null): array
    {
        $request->merge([
            'chat_id' => trim((string) $request->input('chat_id')),
            'message_thread_id' => (int) $request->input('message_thread_id', 0),
        ]);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'chat_id' => ['required', 'string', 'max:100', 'regex:'.DestinationService::CHAT_ID_PATTERN],
            'message_thread_id' => [
                'integer', 'min:0',
                Rule::unique('nc_destinations', 'message_thread_id')
                    ->where(fn ($q) => $q->where('chat_id', $request->input('chat_id'))->where('business_id', $businessId))
                    ->ignore($ignoreId),
            ],
            'type' => ['nullable', Rule::in(NotificationDestination::TYPES)],
            // 6. only a branch of this business
            'location_id' => ['nullable', 'integer', Rule::exists('business_locations', 'id')->where('business_id', $businessId)],
            'note' => 'nullable|string|max:1000',
            'is_active' => 'nullable|boolean',
            // only an active bot of this business; empty = main bot
            'bot_id' => ['nullable', 'integer', Rule::exists('nc_bots', 'id')->where('business_id', $businessId)],
        ], [
            'bot_id.exists' => 'Choose a bot of this business.',
            'chat_id.regex' => 'Chat ID must be a number like -1001234567890, or @channelusername.',
            'message_thread_id.unique' => 'This chat (and topic) is already a destination.',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);
        $data['message_thread_id'] = (int) ($data['message_thread_id'] ?? 0);
        $data['bot_id'] = ! empty($data['bot_id']) ? (int) $data['bot_id'] : null;
        // A newly chosen bot must be active; keeping the bot it already has is allowed (it then fails
        // closed until the bot is switched on again — never silently the main bot).
        $current = $ignoreId ? NotificationDestination::whereKey($ignoreId)->value('bot_id') : null;
        if ($data['bot_id'] && (int) $data['bot_id'] !== (int) $current
            && ! \Modules\NotificationCenter\Entities\NotificationBot::whereKey($data['bot_id'])->active()->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['bot_id' => 'This bot is inactive. Switch it on first or choose another bot.']);
        }

        return $data;
    }

    protected function find($id, int $businessId): NotificationDestination
    {
        return NotificationDestination::forBusiness($businessId)->findOrFail($id);
    }

    /** 4. Fail closed: never run without the signed-in user's business. */
    protected function businessId(Request $request): int
    {
        $id = (int) $request->session()->get('user.business_id');
        if ($id <= 0) {
            abort(403, 'No business selected.');
        }

        return $id;
    }

    protected function ok(string $msg, ?NotificationDestination $d = null)
    {
        return $this->result(['success' => true, 'msg' => $msg], $d);
    }

    protected function result(array $res, ?NotificationDestination $d = null)
    {
        return response()->json([
            'success' => (bool) $res['success'],
            'msg' => $res['msg'],
            'destination' => $d ? $this->service->present($d, null, null, (int) $d->business_id) : null,
        ], $res['success'] ? 200 : 422);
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
