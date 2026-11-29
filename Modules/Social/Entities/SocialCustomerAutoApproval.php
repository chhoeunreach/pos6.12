<?php

namespace Modules\Social\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Entities\LoanCustomer;

class SocialCustomerAutoApproval extends Model
{
    protected $connection = 'mysql_feed';
    protected $table = 'social_customer_auto_approvals';
    protected $primaryKey = 'customer_id';
    public $incrementing = false;
    public $timestamps = false;

    public static function available(): bool
    {
        return Schema::connection('mysql_feed')->hasTable('social_customer_auto_approvals');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(LoanCustomer::class, 'customer_id');
    }
}
