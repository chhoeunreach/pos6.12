<?php

namespace Modules\NotificationCenter\Entities;

use Illuminate\Database\Eloquent\Model;

class StockReportSchedule extends Model
{
    protected $table = 'notification_stock_report_schedules';

    protected $fillable = [
        'business_id',
        'name',
        'period',
        'schedule_time',
        'schedule_weekday',
        'location_id',
        'location_ids',
        'chat_id',
        'chat_label',
        'send_text',
        'send_pdf',
        'is_active',
        'last_sent_on',
        'schedule_attempts',
    ];

    protected $casts = [
        'business_id' => 'integer',
        'schedule_weekday' => 'integer',
        'location_id' => 'integer',
        'send_text' => 'boolean',
        'send_pdf' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getLocationIdsArray(): array
    {
        $raw = trim((string) $this->location_ids);
        if ($raw !== '') {
            return array_values(array_filter(array_map('intval', explode(',', $raw))));
        }

        return $this->location_id ? [(int) $this->location_id] : [];
    }

    public function toTargets(): array
    {
        $ids = $this->getLocationIdsArray();
        if (empty($ids)) {
            return [$this->buildTarget(null)];
        }

        return array_map(fn (int $locId) => $this->buildTarget($locId), $ids);
    }

    public function toTarget(): object
    {
        return $this->buildTarget($this->location_id);
    }

    protected function buildTarget(?int $locationId): object
    {
        return (object) [
            'id' => null,
            'name' => $this->name ?: ($this->chat_label ?: $this->chat_id),
            'chat_id' => $this->chat_id,
            'business_id' => $this->business_id,
            'location_id' => $locationId,
            'send_text' => (bool) $this->send_text,
            'send_pdf' => (bool) $this->send_pdf,
        ];
    }
}
