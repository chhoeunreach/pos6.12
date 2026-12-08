<?php

namespace Modules\NotificationCenter\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\NotificationCenter\Entities\NotificationDestination;
use Modules\NotificationCenter\Entities\NotificationGroup;

/**
 * Phase 1: Telegram destinations (enter each chat once).
 * Sending still goes through the legacy notification_groups until phase 2–4.
 */
class DestinationService
{
    public function __construct(protected TelegramService $telegram)
    {
    }

    /**
     * Rows for the Destinations page / JSON: destination + how many legacy groups use the same chat.
     */
    public function listFor(int $businessId): array
    {
        $legacy = $this->legacyGroups($businessId)
            ->groupBy('chat_id')
            ->selectRaw('chat_id, COUNT(*) as c')
            ->pluck('c', 'chat_id');

        $locations = $this->locationNames($businessId);
        $ruleCounts = $this->ruleCounts($businessId);

        return NotificationDestination::forBusiness($businessId)
            ->orderBy('name')
            ->get()
            ->map(fn (NotificationDestination $d) => $this->present($d, $legacy, $locations, $businessId) + ['rules' => (int) ($ruleCounts[$d->id] ?? 0)])
            ->all();
    }

    public function present(NotificationDestination $d, $legacy = null, $locations = null, ?int $businessId = null): array
    {
        $businessId = $businessId ?? (int) $d->business_id;
        $legacy = $legacy ?? $this->legacyGroups($businessId)->where('chat_id', $d->chat_id)->selectRaw('chat_id, COUNT(*) as c')->groupBy('chat_id')->pluck('c', 'chat_id');
        $locations = $locations ?? $this->locationNames($businessId);

        return [
            'id' => $d->id,
            'name' => $d->name,
            'chat_id' => $d->chat_id,
            'message_thread_id' => $d->threadId(),
            'type' => $d->type,
            'location_id' => $d->location_id,
            'location_name' => $d->location_id ? ($locations[$d->location_id] ?? null) : null,
            'note' => $d->note,
            'is_active' => $d->is_active,
            'telegram_title' => $d->telegram_title,
            'telegram_username' => $d->telegram_username,
            'is_forum' => $d->is_forum,
            'verified_at' => optional($d->verified_at)->format('Y-m-d H:i'),
            'last_error' => $d->last_error,
            'telegram_url' => $d->telegram_url,
            'bot_id' => $d->bot_id ?: null,
            'legacy_groups' => (int) ($legacy[$d->chat_id] ?? 0),
        ];
    }

    /**
     * Ask Telegram for the chat's title/type and store it.
     */
    public function verify(NotificationDestination $d): array
    {
        $res = $this->telegram->forBot($d->bot_id ?: null, (int) $d->business_id)->getChat($d->chat_id);

        if ($res['success']) {
            $chat = $res['chat'];
            $d->fill([
                'telegram_title' => $chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? '')) ?: null,
                'telegram_username' => $chat['username'] ?? null,
                'type' => in_array($chat['type'] ?? null, NotificationDestination::TYPES, true) ? $chat['type'] : $d->type,
                'is_forum' => (bool) ($chat['is_forum'] ?? false),
                'verified_at' => Carbon::now(),
                'last_error' => null,
            ])->save();

            return ['success' => true, 'msg' => 'Verified: '.($d->telegram_title ?: $d->chat_id)];
        }

        $d->update(['last_error' => $res['error']]);

        return ['success' => false, 'msg' => $this->friendlyError((string) $res['error'])];
    }

    /**
     * Send a test message (to the topic when one is set).
     */
    public function test(NotificationDestination $d, ?string $userName = null): array
    {
        $text = "✅ <b>Notification Center</b>\nTest message → ".e($d->name)
            .($userName ? "\n👤 ".e($userName) : '')
            ."\n🕒 ".Carbon::now()->format('d/m/Y H:i');

        $res = $this->telegram->forBot($d->bot_id ?: null, (int) $d->business_id)->sendText($d->chat_id, $text, $d->threadId());

        $d->update(['last_error' => $res['success'] ? null : $res['error']]);

        return $res['success']
            ? ['success' => true, 'msg' => 'Test message sent']
            : ['success' => false, 'msg' => 'Test failed: '.$this->friendlyError((string) $res['error'])];
    }

    /**
     * Create one destination per distinct chat_id found in the legacy groups.
     * Safe to run many times: existing chats are skipped. Nothing is deleted or changed in legacy groups.
     *
     * @return array{created:int, skipped:int}
     */
    public function importFromLegacyGroups(int $businessId, ?int $userId = null): array
    {
        $groups = $this->legacyGroups($businessId)
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($g) => trim((string) $g->chat_id));

        $validLocations = $this->locationNames($businessId);
        $created = 0;
        $skipped = 0;
        $invalid = 0;

        foreach ($groups as $chatId => $rows) {
            $chatId = (string) $chatId;
            // 8. same rule as the form; never abort the whole import on one bad row
            if (! preg_match(self::CHAT_ID_PATTERN, $chatId)) {
                $invalid++;

                continue;
            }

            $exists = NotificationDestination::forBusiness($businessId)
                ->where('chat_id', $chatId)
                ->where('message_thread_id', 0)
                ->exists();
            if ($exists) {
                $skipped++;

                continue;
            }

            $first = $rows->first();
            $locationIds = $rows->pluck('location_id')->filter()->unique()
                ->filter(fn ($id) => isset($validLocations[$id])); // 6. only this business's branches

            try {
                NotificationDestination::create([
                    'business_id' => $businessId,
                    'name' => $this->uniqueName($businessId, $first->name ?: $chatId),
                    'chat_id' => $chatId,
                    'message_thread_id' => 0,
                    'location_id' => $locationIds->count() === 1 ? $locationIds->first() : null,
                    'note' => 'Imported from '.$rows->count().' legacy group row(s): '.$rows->pluck('module_type')->unique()->implode(', '),
                    'is_active' => (bool) $rows->contains(fn ($g) => $g->active),
                    'created_by' => $userId,
                ]);
                $created++;
            } catch (\Illuminate\Database\QueryException $e) {
                // 7. a concurrent import inserted it first (unique key) → already exists
                if (($e->errorInfo[0] ?? null) === '23000') {
                    $skipped++;

                    continue;
                }
                throw $e;
            }
        }

        return ['created' => $created, 'skipped' => $skipped, 'invalid' => $invalid];
    }

    public const CHAT_ID_PATTERN = '/^(-?\d{5,20}|@[A-Za-z0-9_]{5,32})$/';

    /** Legacy rows owned by this business (rows with no business are not imported or counted). */
    protected function legacyGroups(int $businessId)
    {
        return NotificationGroup::query()->where('business_id', $businessId);
    }

    /** destination_id => number of rules using it (0 when the rules table does not exist yet). */
    protected function ruleCounts(int $businessId)
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('nc_rule_destinations')) {
            return collect();
        }

        return DB::table('nc_rule_destinations as rd')
            ->join('nc_rules as r', 'r.id', '=', 'rd.rule_id')
            ->where('r.business_id', $businessId)
            ->groupBy('rd.destination_id')
            ->selectRaw('rd.destination_id, COUNT(*) as c')
            ->pluck('c', 'rd.destination_id');
    }

    protected function locationNames(int $businessId)
    {
        return DB::table('business_locations')->where('business_id', $businessId)->pluck('name', 'id');
    }

    protected function uniqueName(int $businessId, string $name): string
    {
        $name = trim(preg_replace('/^(From|To)\s*:\s*/i', '', $name)) ?: $name;
        $candidate = $name;
        $i = 2;
        while (NotificationDestination::forBusiness($businessId)->where('name', $candidate)->exists()) {
            $candidate = $name.' ('.$i++.')';
        }

        return $candidate;
    }

    /** Turn common Telegram API errors into something an admin can act on. */
    public function friendlyError(string $error): string
    {
        $map = [
            'chat not found' => 'Chat not found — check the Chat ID and that the bot was added to the group/channel.',
            'bot was kicked' => 'The bot was removed from this chat — add it back.',
            'not enough rights' => 'The bot has no permission to post here — make it admin (channels need admin).',
            'message thread not found' => 'Topic not found — check the Topic ID (thread id).',
            'TOPIC_CLOSED' => 'This topic is closed.',
            'group chat was upgraded to a supergroup' => 'This group was upgraded to a supergroup — its Chat ID changed (now starts with -100). Update the Chat ID.',
            'Too Many Requests' => 'Telegram rate limit — wait a moment and try again.',
            'Unauthorized' => 'Bot token is invalid or revoked (Telegram 401) — set a valid token in Notification Center › Settings or .env TELEGRAM_BOT_TOKEN.',
            'TELEGRAM_BOT_TOKEN is empty' => 'Bot token is not configured (Notification Center › Settings or .env TELEGRAM_BOT_TOKEN).',
        ];
        foreach ($map as $needle => $friendly) {
            if (stripos($error, $needle) !== false) {
                return $friendly;
            }
        }

        return mb_strimwidth($error, 0, 300, '…');
    }
}
