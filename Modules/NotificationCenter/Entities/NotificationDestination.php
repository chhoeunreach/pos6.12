<?php

namespace Modules\NotificationCenter\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * A Telegram chat (group / supergroup / channel), optionally a forum topic in it.
 * Entered once; rules (phase 2) link events to destinations.
 */
class NotificationDestination extends Model
{
    protected $table = 'nc_destinations';

    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_forum' => 'boolean',
        'message_thread_id' => 'integer',
        'location_id' => 'integer',
        'verified_at' => 'datetime',
    ];

    protected $appends = ['telegram_url'];

    public const TYPES = ['group', 'supergroup', 'channel', 'private'];

    /** Exact ownership: a business only ever sees its own destinations. */
    public function scopeForBusiness($query, int $businessId)
    {
        return $query->where('business_id', $businessId);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Topic id to send to, or null for the whole chat. */
    public function threadId(): ?int
    {
        return $this->message_thread_id > 0 ? (int) $this->message_thread_id : null;
    }

    /**
     * Link that opens the chat (or topic) in Telegram, for people who are members.
     */
    public function getTelegramUrlAttribute(): ?string
    {
        $chatId = trim((string) $this->chat_id);
        $thread = $this->threadId();

        if ($this->telegram_username) {
            return 'https://t.me/'.$this->telegram_username.($thread ? '/'.$thread : '');
        }
        if (preg_match('/^-100(\d+)$/', $chatId, $m)) {
            return 'https://t.me/c/'.$m[1].'/'.($thread ?: '999999999');
        }
        if (preg_match('/^@([A-Za-z0-9_]{5,32})$/', $chatId, $m)) {
            return 'https://t.me/'.$m[1];
        }

        return null;
    }
}
