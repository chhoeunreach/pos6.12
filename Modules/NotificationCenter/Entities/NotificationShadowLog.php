<?php

namespace Modules\NotificationCenter\Entities;

use Illuminate\Database\Eloquent\Model;

class NotificationShadowLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'nc_shadow_logs';

    protected $guarded = ['id'];

    protected $casts = [
        'payload' => 'array',
        'legacy_targets' => 'array',
        'rule_targets' => 'array',
        'diff' => 'array',
        'is_match' => 'boolean',
    ];

    public function scopeForBusiness($query, int $businessId)
    {
        return $query->where('business_id', $businessId);
    }
}
