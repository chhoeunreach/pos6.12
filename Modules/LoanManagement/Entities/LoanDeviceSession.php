<?php

namespace Modules\LoanManagement\Entities;

use Illuminate\Database\Eloquent\Model;

class LoanDeviceSession extends Model
{
    protected $connection = 'mysql_loan';

    protected $table = 'loan_device_sessions';

    protected $fillable = [
        'business_id',
        'user_type',
        'user_id',
        'user_name',
        'user_phone',
        'device_id',
        'device_name',
        'platform',
        'app_version',
        'ip_address',
        'user_agent',
        'token_id',
        'approval_code',
        'approval_status',
        'approved_by',
        'approved_at',
        'terminated_by',
        'terminated_at',
        'termination_reason',
        'last_active_at',
    ];

    protected $casts = [
        'business_id' => 'integer',
        'user_id' => 'integer',
        'approved_by' => 'integer',
        'terminated_by' => 'integer',
        'approved_at' => 'datetime',
        'terminated_at' => 'datetime',
        'last_active_at' => 'datetime',
    ];

    protected $hidden = [
        'approval_code',
    ];
}
