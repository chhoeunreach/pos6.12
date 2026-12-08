<?php

namespace Modules\NotificationCenter\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * A business's own Telegram bot. The token is encrypted at rest and never serialized.
 */
class NotificationBot extends Model
{
    protected $table = 'nc_bots';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash'];

    protected $casts = [
        'token' => 'encrypted',
        'is_active' => 'boolean',
    ];

    public function scopeForBusiness($query, int $businessId)
    {
        return $query->where('business_id', $businessId);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', trim($token));
    }
}
