<?php

namespace Modules\NotificationCenter\Entities;

use Illuminate\Database\Eloquent\Model;

class NotificationGroup extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'send_text' => 'boolean',
        'send_pdf' => 'boolean',
        'active' => 'boolean',
    ];

    /**
     * Link that opens this chat in Telegram (app or web), or null when Telegram has none.
     * - Supergroup / channel id "-100XXXXXXXXXX" → https://t.me/c/XXXXXXXXXX/999999999
     *   (jumps to the latest message; works for people who are already members)
     * - Public "@username" → https://t.me/username
     * - Basic groups (other negative ids) and private users have no public link.
     */
    public function getTelegramUrlAttribute(): ?string
    {
        $chatId = trim((string) $this->chat_id);

        if (preg_match('/^-100(\d+)$/', $chatId, $m)) {
            return 'https://t.me/c/'.$m[1].'/999999999';
        }

        if (preg_match('/^@([A-Za-z0-9_]{5,32})$/', $chatId, $m)) {
            return 'https://t.me/'.$m[1];
        }

        return null;
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeForModule($query, $moduleType)
    {
        return $query->where('module_type', $moduleType);
    }

    public function scopeForLocation($query, $locationId)
    {
        return $query->where('location_id', $locationId);
    }

    public function scopeForBusiness($query, $businessId)
    {
        return $query->where('business_id', $businessId);
    }

    public function scopeForDirection($query, string $direction)
    {
        return $query->where('direction', $direction);
    }

    public function scopeForLocationName($query, string $locationName)
    {
        return $query->where(function ($q) use ($locationName) {
            $q->where('location_name', $locationName)
              ->orWhere('location_name', 'like', '%'.$locationName.'%')
              ->orWhereRaw('? LIKE CONCAT(\'%\', location_name, \'%\')', [$locationName]);
        });
    }
}
