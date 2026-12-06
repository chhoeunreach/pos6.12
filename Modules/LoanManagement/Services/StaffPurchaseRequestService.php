<?php

namespace Modules\LoanManagement\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Entities\Loan;
use Modules\LoanManagement\Entities\LoanBusinessLocation;
use Modules\LoanManagement\Entities\LoanCustomer;
use Modules\LoanManagement\Entities\LoanItem;
use Modules\LoanManagement\Entities\LoanPaymentSchedule;
use Modules\LoanManagement\Entities\LoanStaffRequest;

class StaffPurchaseRequestService
{
    protected string $conn = 'mysql_loan';

    public function generateRequestNumber(): string
    {
        $prefix = 'SPR-' . date('Ym') . '-';
        $last = DB::connection($this->conn)->table('loan_staff_requests')
            ->where('request_no', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('request_no');

        if ($last) {
            $num = (int) substr($last, strlen($prefix));
            $next = str_pad((string) ($num + 1), 4, '0', STR_PAD_LEFT);
        } else {
            $next = '0001';
        }

        return $prefix . $next;
    }

    /**
     * Fetch staff list from the HR database connection (`hr`).
     */
    public function getHrStaffList(string $search = '', bool $onlyActive = true, int $limit = 1000): Collection
    {
        try {
            $latestSalary = DB::connection('hr')
                ->table('employee_salaries as es1')
                ->select(
                    'es1.employee_id',
                    'es1.monthly_basic_salary',
                    'es1.basic_salary_value',
                    'es1.monthly_fixed_allowance'
                )
                ->whereRaw('es1.id = (SELECT MAX(es2.id) FROM employee_salaries as es2 WHERE es2.employee_id = es1.employee_id)');

            $query = DB::connection('hr')
                ->table('users as u')
                ->leftJoin('posts as p', 'p.id', '=', 'u.post_id')
                ->leftJoin('departments as d', 'd.id', '=', 'u.department_id')
                ->leftJoin('branches as b', 'b.id', '=', 'u.branch_id')
                ->leftJoinSub($latestSalary, 'sal', function ($join) {
                    $join->on('sal.employee_id', '=', 'u.id');
                })
                ->whereNull('u.deleted_at');

            if ($onlyActive) {
                $query->where('u.is_active', 1);
            }

            $search = trim($search);
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('u.name', 'like', "%{$search}%")
                        ->orWhere('u.english_name', 'like', "%{$search}%")
                        ->orWhere('u.username', 'like', "%{$search}%")
                        ->orWhere('u.employee_code', 'like', "%{$search}%")
                        ->orWhere('u.phone', 'like', "%{$search}%")
                        ->orWhere('d.dept_name', 'like', "%{$search}%")
                        ->orWhere('b.name', 'like', "%{$search}%")
                        ->orWhere('p.post_name', 'like', "%{$search}%");
                });
            }

            $rows = $query->select([
                'u.id',
                'u.name',
                'u.english_name',
                'u.username',
                'u.employee_code',
                'u.phone',
                'u.joining_date',
                'u.is_active',
                'u.status as hr_status',
                'p.post_name as position_name',
                'd.dept_name as department_name',
                'b.name as branch_name',
                'sal.monthly_basic_salary',
                'sal.basic_salary_value',
                'sal.monthly_fixed_allowance',
            ])
                ->orderByDesc('u.is_active')
                ->orderBy('u.name')
                ->limit($limit)
                ->get();

            return $rows->map(fn ($row) => $this->formatHrStaffRow($row));
        } catch (\Throwable $e) {
            Log::warning('Unable to fetch staff list from HR database: ' . $e->getMessage());

            return collect();
        }
    }

    public function findHrStaffById(int $hrUserId): ?array
    {
        if ($hrUserId <= 0) {
            return null;
        }

        try {
            $salary = DB::connection('hr')
                ->table('employee_salaries')
                ->where('employee_id', $hrUserId)
                ->orderByDesc('id')
                ->first();

            $row = DB::connection('hr')
                ->table('users as u')
                ->leftJoin('posts as p', 'p.id', '=', 'u.post_id')
                ->leftJoin('departments as d', 'd.id', '=', 'u.department_id')
                ->leftJoin('branches as b', 'b.id', '=', 'u.branch_id')
                ->where('u.id', $hrUserId)
                ->select([
                    'u.id',
                    'u.name',
                    'u.english_name',
                    'u.username',
                    'u.employee_code',
                    'u.phone',
                    'u.joining_date',
                    'u.is_active',
                    'u.status as hr_status',
                    'p.post_name as position_name',
                    'd.dept_name as department_name',
                    'b.name as branch_name',
                ])
                ->first();

            if (! $row) {
                return null;
            }

            $row->monthly_basic_salary = $salary->monthly_basic_salary ?? 0;
            $row->basic_salary_value = $salary->basic_salary_value ?? 0;
            $row->monthly_fixed_allowance = $salary->monthly_fixed_allowance ?? 0;

            return $this->formatHrStaffRow($row);
        } catch (\Throwable $e) {
            Log::warning('Unable to fetch HR staff profile #' . $hrUserId . ': ' . $e->getMessage());

            return null;
        }
    }

    protected function formatHrStaffRow(object $row): array
    {
        $code = trim((string) ($row->employee_code ?? ''));
        if ($code === '') {
            $code = trim((string) ($row->username ?? ''));
        }

        $displayName = trim((string) ($row->name ?? ''));
        $englishName = trim((string) ($row->english_name ?? ''));
        if ($englishName !== '' && strcasecmp($displayName, $englishName) !== 0) {
            $labelName = $displayName !== '' ? "{$displayName} ({$englishName})" : $englishName;
        } else {
            $labelName = $displayName !== '' ? $displayName : $code;
        }

        $salary = (float) ($row->monthly_basic_salary ?? 0);
        if ($salary <= 0) {
            $salary = (float) ($row->basic_salary_value ?? 0);
        }
        if ($salary <= 0) {
            $salary = (float) ($row->monthly_fixed_allowance ?? 0);
        }

        return [
            'id' => (int) $row->id,
            'name' => $displayName !== '' ? $displayName : $englishName,
            'english_name' => $englishName,
            'label' => ($code !== '' ? "[{$code}] " : '') . $labelName . (! empty($row->branch_name) ? ' — ' . $row->branch_name : ''),
            'staff_code' => $code,
            'position' => trim((string) ($row->position_name ?? '')),
            'department' => trim((string) ($row->department_name ?? '')),
            'branch' => trim((string) ($row->branch_name ?? '')),
            'joining_date' => ! empty($row->joining_date) ? Carbon::parse($row->joining_date)->toDateString() : '',
            'basic_salary' => round($salary, 2),
            'phone' => $this->formatPhone($row->phone ?? null),
            'is_active' => (bool) ($row->is_active ?? false),
        ];
    }

    protected function formatPhone($rawPhone): string
    {
        if ($rawPhone === null || $rawPhone === '') {
            return '';
        }

        $phone = is_numeric($rawPhone)
            ? number_format((float) $rawPhone, 0, '', '')
            : trim((string) $rawPhone);

        if ($phone === '' || $phone === '0') {
            return '';
        }

        if (ctype_digit($phone) && strlen($phone) >= 8 && strlen($phone) <= 9 && ! str_starts_with($phone, '0')) {
            return '0' . $phone;
        }

        return $phone;
    }

    public function create(array $data, ?int $userId = null): LoanStaffRequest
    {
        $payload = $this->preparePayload($data, true);
        $payload['created_by'] = $userId ?: auth()->id();
        $payload['updated_by'] = $userId ?: auth()->id();

        return LoanStaffRequest::create($payload);
    }

    public function update(LoanStaffRequest $staffRequest, array $data, ?int $userId = null): LoanStaffRequest
    {
        $payload = $this->preparePayload($data, false, $staffRequest);
        $payload['updated_by'] = $userId ?: auth()->id();

        $staffRequest->update($payload);

        return $staffRequest->fresh();
    }

    protected function preparePayload(array $data, bool $isCreate, ?LoanStaffRequest $existing = null): array
    {
        $quantity = max(1, (float) ($data['quantity'] ?? 1));
        $totalPrice = max(0, round((float) ($data['total_price'] ?? 0), 2));
        $downPayment = max(0, min($totalPrice, round((float) ($data['down_payment'] ?? 0), 2)));
        $balanceAmount = max(0, round($totalPrice - $downPayment, 2));
        $termMonths = max(1, (int) ($data['term_months'] ?? 6));

        $monthlyPayment = isset($data['monthly_payment']) && $data['monthly_payment'] !== '' && (float) $data['monthly_payment'] > 0
            ? round((float) $data['monthly_payment'], 2)
            : round($balanceAmount / $termMonths, 2);

        $locationId = ! empty($data['business_location_id']) ? (int) $data['business_location_id'] : null;
        $locationName = null;
        if ($locationId) {
            $locationName = LoanBusinessLocation::where('id', $locationId)->value('name');
        }

        $firstDueDate = ! empty($data['first_due_date']) ? Carbon::parse($data['first_due_date'])->toDateString() : null;
        $paymentDay = ! empty($data['payment_day'])
            ? min(31, max(1, (int) $data['payment_day']))
            : ($firstDueDate ? (int) Carbon::parse($firstDueDate)->day : null);

        $requestNo = trim((string) ($data['request_no'] ?? ''));
        if ($requestNo === '') {
            $requestNo = $existing ? $existing->request_no : $this->generateRequestNumber();
        }

        $payload = [
            'request_no' => $requestNo,
            'request_date' => ! empty($data['request_date']) ? Carbon::parse($data['request_date'])->toDateString() : now()->toDateString(),
            'hr_user_id' => ! empty($data['hr_user_id']) ? (int) $data['hr_user_id'] : null,
            'staff_name' => trim((string) ($data['staff_name'] ?? '')),
            'staff_code' => trim((string) ($data['staff_code'] ?? '')) ?: null,
            'staff_position' => trim((string) ($data['staff_position'] ?? '')) ?: null,
            'staff_department' => trim((string) ($data['staff_department'] ?? '')) ?: null,
            'staff_branch' => trim((string) ($data['staff_branch'] ?? '')) ?: null,
            'joining_date' => ! empty($data['joining_date']) ? Carbon::parse($data['joining_date'])->toDateString() : null,
            'basic_salary' => max(0, round((float) ($data['basic_salary'] ?? 0), 2)),
            'staff_phone' => trim((string) ($data['staff_phone'] ?? '')) ?: null,
            'business_location_id' => $locationId,
            'location_name_snapshot' => $locationName,
            'loan_product_id' => ! empty($data['loan_product_id']) ? (int) $data['loan_product_id'] : null,
            'product_name' => trim((string) ($data['product_name'] ?? '')),
            'product_model_spec' => trim((string) ($data['product_model_spec'] ?? '')) ?: null,
            'quantity' => $quantity,
            'total_price' => $totalPrice,
            'down_payment' => $downPayment,
            'balance_amount' => $balanceAmount,
            'term_months' => $termMonths,
            'monthly_payment' => $monthlyPayment,
            'payment_day' => $paymentDay,
            'first_due_date' => $firstDueDate,
            'payment_method' => $data['payment_method'] ?? 'payroll_deduction',
            'payment_method_other' => ($data['payment_method'] ?? '') === 'other'
                ? (trim((string) ($data['payment_method_other'] ?? '')) ?: null)
                : null,
            'security_term' => in_array(($data['security_term'] ?? null), ['A', 'B', 'C'], true) ? $data['security_term'] : null,
            'applicant_signature_name' => trim((string) ($data['applicant_signature_name'] ?? '')) ?: trim((string) ($data['staff_name'] ?? '')),
            'declaration_date' => ! empty($data['declaration_date']) ? Carbon::parse($data['declaration_date'])->toDateString() : now()->toDateString(),
            'remarks' => trim((string) ($data['remarks'] ?? '')) ?: null,
        ];

        $stageDefaults = [
            'dept_manager_status' => $data['dept_manager_status'] ?? ($existing->dept_manager_status ?? 'pending'),
            'dept_manager_name' => trim((string) ($data['dept_manager_name'] ?? ($existing->dept_manager_name ?? ''))) ?: null,
            'hr_status' => $data['hr_status'] ?? ($existing->hr_status ?? 'pending'),
            'hr_name' => trim((string) ($data['hr_name'] ?? ($existing->hr_name ?? ''))) ?: null,
            'accounting_status' => $data['accounting_status'] ?? ($existing->accounting_status ?? 'pending'),
            'accounting_name' => trim((string) ($data['accounting_name'] ?? ($existing->accounting_name ?? ''))) ?: null,
            'gm_status' => $data['gm_status'] ?? ($existing->gm_status ?? 'pending'),
            'gm_name' => trim((string) ($data['gm_name'] ?? ($existing->gm_name ?? ''))) ?: null,
        ];

        $payload = array_merge($payload, $stageDefaults);

        if ($isCreate && ! empty($data['save_as']) && $data['save_as'] === 'draft') {
            $payload['status'] = 'draft';
        } elseif (! ($existing && $existing->status === 'converted')) {
            $payload['status'] = $this->deriveOverallStatus($payload, $data['status'] ?? null);
        }

        return $payload;
    }

    public function updateApprovalStage(LoanStaffRequest $staffRequest, string $stage, string $decision, ?string $signerName = null, ?string $remarks = null): LoanStaffRequest
    {
        $allowed = [
            'dept_manager' => ['approved', 'rejected', 'pending'],
            'hr' => ['verified', 'rejected', 'pending'],
            'accounting' => ['verified', 'rejected', 'pending'],
            'gm' => ['approved', 'rejected', 'pending'],
        ];

        if (! isset($allowed[$stage]) || ! in_array($decision, $allowed[$stage], true)) {
            throw new \InvalidArgumentException('Invalid approval stage or decision.');
        }

        $staffRequest->{$stage . '_status'} = $decision;
        $staffRequest->{$stage . '_name'} = trim((string) ($signerName ?: (auth()->user()->name ?? auth()->user()->username ?? ''))) ?: null;
        $staffRequest->{$stage . '_at'} = $decision === 'pending' ? null : now();

        if ($remarks !== null && trim($remarks) !== '') {
            $staffRequest->remarks = trim($remarks);
        }

        if ($staffRequest->status !== 'converted') {
            $staffRequest->status = $this->deriveOverallStatus($staffRequest->toArray());
        }
        $staffRequest->updated_by = auth()->id();
        $staffRequest->save();

        return $staffRequest->fresh();
    }

    protected function deriveOverallStatus(array $data, ?string $requestedStatus = null): string
    {
        if (in_array('rejected', [
            $data['dept_manager_status'] ?? 'pending',
            $data['hr_status'] ?? 'pending',
            $data['accounting_status'] ?? 'pending',
            $data['gm_status'] ?? 'pending',
        ], true)) {
            return 'rejected';
        }

        if (($data['gm_status'] ?? 'pending') === 'approved') {
            return 'approved';
        }

        if ($requestedStatus === 'draft') {
            return 'draft';
        }

        return 'pending';
    }

    public function convertToLoan(LoanStaffRequest $staffRequest, ?int $userId = null): Loan
    {
        if ($staffRequest->status === 'converted' && $staffRequest->converted_loan_id) {
            $existing = Loan::find($staffRequest->converted_loan_id);
            if ($existing) {
                return $existing;
            }
        }

        return DB::connection($this->conn)->transaction(function () use ($staffRequest, $userId) {
            $staffRequest = LoanStaffRequest::lockForUpdate()->findOrFail($staffRequest->id);
            if ($staffRequest->converted_loan_id) {
                $existing = Loan::find($staffRequest->converted_loan_id);
                if ($existing) {
                    return $existing;
                }
            }

            $customer = $this->resolveOrCreateStaffCustomer($staffRequest, $userId);
            $locationId = $staffRequest->business_location_id
                ?: LoanBusinessLocation::orderBy('id')->value('id')
                ?: 1;
            $locationName = $staffRequest->location_name_snapshot
                ?: LoanBusinessLocation::where('id', $locationId)->value('name')
                ?: $staffRequest->staff_branch;

            $principal = round((float) $staffRequest->balance_amount, 2);
            $term = max(1, (int) $staffRequest->term_months);
            $monthlyPayment = (float) $staffRequest->monthly_payment > 0
                ? round((float) $staffRequest->monthly_payment, 2)
                : round($principal / $term, 2);

            $totalPayable = round($monthlyPayment * $term, 2);
            if ($totalPayable < $principal) {
                $totalPayable = $principal;
            }
            $totalInterest = max(0, round($totalPayable - $principal, 2));

            $firstDueDate = $staffRequest->first_due_date
                ? Carbon::parse($staffRequest->first_due_date)
                : now()->addMonth();
            $maturityDate = (clone $firstDueDate)->addMonthsNoOverflow(max(0, $term - 1));

            $loanNumber = $this->generateUniqueLoanNumber();
            $authName = auth()->user()->name ?? auth()->user()->username ?? 'System';

            $loan = Loan::create([
                'loan_number' => $loanNumber,
                'customer_id' => $customer->id,
                'business_location_id' => $locationId,
                'business_location_name_snapshot' => $locationName,
                'staff_id' => $staffRequest->hr_user_id ?: ($userId ?: auth()->id()),
                'staff_name_snapshot' => $staffRequest->staff_name,
                'source_type' => 'staff_request',
                'source_invoice_no' => $staffRequest->request_no,
                'customer_name_snapshot' => $staffRequest->staff_name,
                'customer_phone_snapshot' => $staffRequest->staff_phone ?: '-',
                'product_name_snapshot' => $staffRequest->product_name,
                'principal_amount' => $principal,
                'interest_amount' => $totalInterest,
                'total_amount' => $totalPayable,
                'paid_amount' => 0,
                'balance_amount' => $totalPayable,
                'down_payment' => (float) $staffRequest->down_payment,
                'financed_amount' => $principal,
                'installment_count' => $term,
                'duration_months' => $term,
                'payment_frequency' => 'monthly',
                'loan_date' => $staffRequest->request_date ? $staffRequest->request_date->toDateString() : now()->toDateString(),
                'first_due_date' => $firstDueDate->toDateString(),
                'maturity_date' => $maturityDate->toDateString(),
                'next_due_date' => $firstDueDate->toDateString(),
                'next_due_amount' => $monthlyPayment,
                'outstanding_principal' => $principal,
                'outstanding_interest' => $totalInterest,
                'status' => 'active',
                'approved_at' => now(),
                'approved_by' => $userId ?: auth()->id(),
                'approved_by_name_snapshot' => $authName,
                'note' => trim("Staff Request {$staffRequest->request_no} ({$staffRequest->staff_code} | {$staffRequest->staff_department} | {$staffRequest->paymentMethodLabel()}" . ($staffRequest->security_term ? " | Security: {$staffRequest->securityTermLabel()}" : '') . "). " . ($staffRequest->remarks ?? '')),
                'meta_json' => [
                    'staff_request_id' => $staffRequest->id,
                    'staff_request_no' => $staffRequest->request_no,
                    'hr_user_id' => $staffRequest->hr_user_id,
                    'staff_code' => $staffRequest->staff_code,
                    'staff_position' => $staffRequest->staff_position,
                    'staff_department' => $staffRequest->staff_department,
                    'staff_branch' => $staffRequest->staff_branch,
                    'payment_method' => $staffRequest->payment_method,
                    'payment_day' => $staffRequest->payment_day,
                    'security_term' => $staffRequest->security_term,
                ],
            ]);

            if (Schema::connection($this->conn)->hasTable('loan_items')) {
                $qty = max(1, (int) round((float) $staffRequest->quantity));
                $unitPrice = $qty > 0 ? round((float) $staffRequest->total_price / $qty, 2) : (float) $staffRequest->total_price;
                LoanItem::create([
                    'loan_id' => $loan->id,
                    'loan_product_id' => $staffRequest->loan_product_id,
                    'product_name' => $staffRequest->product_name,
                    'product_name_snapshot' => $staffRequest->product_name,
                    'storage' => $staffRequest->product_model_spec,
                    'storage_snapshot' => $staffRequest->product_model_spec,
                    'qty' => $qty,
                    'unit_price' => $unitPrice,
                    'line_total' => (float) $staffRequest->total_price,
                ]);
            }

            if (Schema::connection($this->conn)->hasTable('loan_payment_schedules')) {
                $remainingPrincipal = $principal;
                $remainingInterest = $totalInterest;
                $basePrincipal = round($principal / $term, 2);
                $baseInterest = round($totalInterest / $term, 2);

                for ($i = 1; $i <= $term; $i++) {
                    $dueDate = (clone $firstDueDate)->addMonthsNoOverflow($i - 1);
                    if ($staffRequest->payment_day) {
                        $day = min((int) $staffRequest->payment_day, $dueDate->daysInMonth);
                        $dueDate->day($day);
                    }

                    $pDue = $i === $term ? round($remainingPrincipal, 2) : $basePrincipal;
                    $iDue = $i === $term ? round($remainingInterest, 2) : $baseInterest;
                    $remainingPrincipal = max(0, round($remainingPrincipal - $pDue, 2));
                    $remainingInterest = max(0, round($remainingInterest - $iDue, 2));
                    $amountDue = round($pDue + $iDue, 2);

                    LoanPaymentSchedule::create([
                        'loan_id' => $loan->id,
                        'installment_no' => $i,
                        'due_date' => $dueDate->toDateString(),
                        'principal_due' => $pDue,
                        'principal' => $pDue,
                        'interest_due' => $iDue,
                        'interest' => $iDue,
                        'penalty_due' => 0,
                        'amount_due' => $amountDue,
                        'total' => $amountDue,
                        'schedule_amount' => $amountDue,
                        'amount_paid' => 0,
                        'paid_amount' => 0,
                        'discount_amount' => 0,
                        'amount_balance' => $amountDue,
                        'balance_amount' => $amountDue,
                        'status' => 'pending',
                    ]);
                }
            }

            $staffRequest->update([
                'status' => 'converted',
                'converted_loan_id' => $loan->id,
                'converted_at' => now(),
                'updated_by' => $userId ?: auth()->id(),
            ]);

            return $loan;
        });
    }

    protected function resolveOrCreateStaffCustomer(LoanStaffRequest $staffRequest, ?int $userId = null): LoanCustomer
    {
        $customerCode = $staffRequest->staff_code
            ? 'STAFF-' . preg_replace('/[^A-Za-z0-9_-]/', '', $staffRequest->staff_code)
            : ('STAFF-HR-' . ($staffRequest->hr_user_id ?: $staffRequest->id));

        $existing = LoanCustomer::where('customer_code', $customerCode)->first();
        if (! $existing && ! empty($staffRequest->staff_phone)) {
            $existing = LoanCustomer::where('phone', $staffRequest->staff_phone)
                ->where('customer_type', 'staff')
                ->first();
        }

        if ($existing) {
            return $existing;
        }

        return LoanCustomer::create([
            'customer_code' => $customerCode,
            'customer_group' => 'Staff',
            'customer_type' => 'staff',
            'business_location_id' => $staffRequest->business_location_id,
            'business_location_name_snapshot' => $staffRequest->location_name_snapshot ?: $staffRequest->staff_branch,
            'name' => $staffRequest->staff_name,
            'khmer_name' => $staffRequest->staff_name,
            'phone' => $staffRequest->staff_phone ?: '-',
            'workplace' => 'KNEAYERNG (' . ($staffRequest->staff_branch ?: 'HQ') . ')',
            'occupation' => trim(($staffRequest->staff_position ?: 'Staff') . ($staffRequest->staff_department ? ' - ' . $staffRequest->staff_department : '')),
            'monthly_income' => (float) $staffRequest->basic_salary,
            'employer_name' => 'KNEAYERNG',
            'status' => 'active',
            'created_by' => $userId ?: auth()->id(),
        ]);
    }

    protected function generateUniqueLoanNumber(): string
    {
        $prefix = 'LN-' . date('Ym') . '-';
        $count = Loan::where('loan_number', 'like', $prefix . '%')->count();
        do {
            $count++;
            $candidate = $prefix . str_pad((string) $count, 4, '0', STR_PAD_LEFT);
        } while (Loan::where('loan_number', $candidate)->exists());

        return $candidate;
    }
}
