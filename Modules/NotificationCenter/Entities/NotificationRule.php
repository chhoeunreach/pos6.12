<?php

namespace Modules\NotificationCenter\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * Event + conditions + format → many destinations.
 */
class NotificationRule extends Model
{
    protected $table = 'nc_rules';

    protected $guarded = ['id'];

    protected $casts = [
        'conditions' => 'array',
        'send_text' => 'boolean',
        'send_pdf' => 'boolean',
        'is_active' => 'boolean',
        'schedule_weekday' => 'integer',
        'last_sent_on' => 'date',
    ];

    public function destinations()
    {
        return $this->belongsToMany(NotificationDestination::class, 'nc_rule_destinations', 'rule_id', 'destination_id')
            ->withTimestamps();
    }

    /** Exact ownership, like destinations. */
    public function scopeForBusiness($query, int $businessId)
    {
        return $query->where('business_id', $businessId);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForEvent($query, string $eventKey)
    {
        return $query->where('event_key', $eventKey);
    }
}
