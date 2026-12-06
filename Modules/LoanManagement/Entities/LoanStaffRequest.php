<?php

namespace Modules\LoanManagement\Entities;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LoanStaffRequest extends BaseLoanModel
{
    use SoftDeletes;

    protected $table = 'loan_staff_requests';

    protected $fillable = [
        'request_no',
        'request_date',
        'hr_user_id',
        'staff_name',
        'staff_code',
        'staff_position',
        'staff_department',
        'staff_branch',
        'joining_date',
        'basic_salary',
        'staff_phone',
        'business_location_id',
        'location_name_snapshot',
        'loan_product_id',
        'product_name',
        'product_model_spec',
        'quantity',
        'total_price',
        'down_payment',
        'balance_amount',
        'term_months',
        'monthly_payment',
        'payment_day',
        'first_due_date',
        'payment_method',
        'payment_method_other',
        'security_term',
        'applicant_signature_name',
        'declaration_date',
        'dept_manager_status',
        'dept_manager_name',
        'dept_manager_at',
        'hr_status',
        'hr_name',
        'hr_at',
        'accounting_status',
        'accounting_name',
        'accounting_at',
        'gm_status',
        'gm_name',
        'gm_at',
        'remarks',
        'status',
        'converted_loan_id',
        'converted_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'request_date' => 'date',
        'joining_date' => 'date',
        'first_due_date' => 'date',
        'declaration_date' => 'date',
        'basic_salary' => 'decimal:2',
        'quantity' => 'decimal:2',
        'total_price' => 'decimal:2',
        'down_payment' => 'decimal:2',
        'balance_amount' => 'decimal:2',
        'monthly_payment' => 'decimal:2',
        'term_months' => 'integer',
        'payment_day' => 'integer',
        'dept_manager_at' => 'datetime',
        'hr_at' => 'datetime',
        'accounting_at' => 'datetime',
        'gm_at' => 'datetime',
        'converted_at' => 'datetime',
    ];

    public const SECURITY_TERMS = [
        'A' => 'A. មានឯកសារតម្កល់ និង iCloud Lock',
        'B' => 'B. គ្មានឯកសារតម្កល់ ប៉ុន្តែមាន iCloud Lock',
        'C' => 'C. គ្មានឯកសារតម្កល់ និងគ្មាន iCloud Lock',
    ];

    public const PAYMENT_METHODS = [
        'cash' => 'Cash',
        'payroll_deduction' => 'Payroll Deduction',
        'other' => 'Other',
    ];

    public function convertedLoan(): BelongsTo
    {
        return $this->belongsTo(Loan::class, 'converted_loan_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(LoanBusinessLocation::class, 'business_location_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(LoanProduct::class, 'loan_product_id');
    }

    public function securityTermLabel(): string
    {
        if (empty($this->security_term)) {
            return 'Not selected yet / មិនទាន់ជ្រើសរើស';
        }

        return self::SECURITY_TERMS[$this->security_term] ?? (string) $this->security_term;
    }

    public function paymentMethodLabel(): string
    {
        if ($this->payment_method === 'other' && ! empty($this->payment_method_other)) {
            return 'Other: ' . $this->payment_method_other;
        }

        return self::PAYMENT_METHODS[$this->payment_method] ?? (string) $this->payment_method;
    }
}
