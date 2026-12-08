<?php

namespace Modules\NotificationCenter\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\NotificationCenter\Entities\NotificationBot;
use Modules\NotificationCenter\Entities\NotificationDestination;
use Modules\NotificationCenter\Services\TelegramService;

/**
 * Phase 5c: a business's own Telegram bots. The token is checked with Telegram (getMe) before it
 * is saved, stored encrypted, and never sent back to the browser.
 */
class BotController extends Controller
{
    public function __construct(protected TelegramService $telegram)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeView();
        $this->businessId($request);
        $canManage = $this->canManage();

        return view('notificationcenter::bots.index', compact('canManage'));
    }

    public function list(Request $request)
    {
        $this->authorizeView();
        $businessId = $this->businessId($request);

        $used = NotificationDestination::forBusiness($businessId)->whereNotNull('bot_id')
            ->selectRaw('bot_id, COUNT(*) AS c')->groupBy('bot_id')->pluck('c', 'bot_id');

        $bots = NotificationBot::forBusiness($businessId)->orderBy('name')->get()->map(fn (NotificationBot $b) => [
            'id' => $b->id,
            'name' => $b->name,
            'username' => $b->username,
            'is_active' => $b->is_active,
            'last_error' => $b->last_error,
            'destinations' => (int) ($used[$b->id] ?? 0),
            'created_at' => optional($b->created_at)->format('Y-m-d H:i'),
        ])->values();

        return response()->json(['success' => true, 'bots' => $bots]);
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'token' => 'required|string|max:200',
        ]);
        $token = trim($data['token']);
        $me = $this->checkToken($token);

        if (NotificationBot::forBusiness($businessId)->where('token_hash', NotificationBot::hashToken($token))->exists()) {
            throw ValidationException::withMessages(['token' => 'This bot is already added.']);
        }

        $bot = NotificationBot::create([
            'business_id' => $businessId,
            'name' => $data['name'],
            'token' => $token,
            'token_hash' => NotificationBot::hashToken($token),
            'telegram_bot_id' => $me['id'] ?? null,
            'username' => $me['username'] ?? null,
            'is_active' => true,
            'created_by' => optional($request->user())->id,
        ]);

        return response()->json(['success' => true, 'msg' => 'Bot added: @'.($bot->username ?: $bot->name), 'id' => $bot->id]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);
        $bot = NotificationBot::forBusiness($businessId)->findOrFail((int) $id);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'token' => 'nullable|string|max:200',   // empty = keep the saved token
            'is_active' => 'nullable|boolean',
        ]);

        $fill = ['name' => $data['name'], 'is_active' => $request->boolean('is_active', true)];
        $token = trim((string) ($data['token'] ?? ''));
        if ($token !== '') {
            $me = $this->checkToken($token);
            if ($bot->telegram_bot_id && (int) ($me['id'] ?? 0) !== (int) $bot->telegram_bot_id) {
                throw ValidationException::withMessages(['token' => 'This token belongs to a different bot (@'
                    .($me['username'] ?? '?').'). Add it as a new bot instead.']);
            }
            $hash = NotificationBot::hashToken($token);
            if (NotificationBot::forBusiness($businessId)->where('token_hash', $hash)->whereKeyNot($bot->id)->exists()) {
                throw ValidationException::withMessages(['token' => 'This bot is already added.']);
            }
            $fill += ['token' => $token, 'token_hash' => $hash, 'telegram_bot_id' => $me['id'] ?? null,
                'username' => $me['username'] ?? null, 'last_error' => null];
        }
        $bot->update($fill);

        return response()->json(['success' => true, 'msg' => 'Bot updated']);
    }

    public function destroy(Request $request, $id)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);
        $bot = NotificationBot::forBusiness($businessId)->findOrFail((int) $id);

        $used = NotificationDestination::forBusiness($businessId)->where('bot_id', $bot->id)->count();
        if ($used > 0) {
            return response()->json(['success' => false,
                'msg' => "Used by $used destination(s). Choose another bot for them first."], 422);
        }
        $bot->delete();

        return response()->json(['success' => true, 'msg' => 'Bot deleted']);
    }

    /** Ask Telegram whether the saved token still works. */
    public function check(Request $request, $id)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);
        $bot = NotificationBot::forBusiness($businessId)->findOrFail((int) $id);

        $res = $this->telegram->getMe((string) $bot->token);
        $bot->update($res['success']
            ? ['username' => $res['bot']['username'] ?? $bot->username, 'last_error' => null]
            : ['last_error' => $res['error']]);

        return response()->json([
            'success' => $res['success'],
            'msg' => $res['success'] ? 'Token works: @'.($res['bot']['username'] ?? '') : 'Token failed: '.$res['error'],
        ], $res['success'] ? 200 : 422);
    }

    // ------------------------------------------------------------------

    protected function checkToken(string $token): array
    {
        $res = $this->telegram->getMe($token);
        if (! $res['success']) {
            throw ValidationException::withMessages(['token' => 'Telegram did not accept this token: '.$res['error']]);
        }

        return $res['bot'];
    }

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
