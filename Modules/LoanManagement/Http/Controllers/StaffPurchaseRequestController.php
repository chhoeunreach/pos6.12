<?php

namespace Modules\LoanManagement\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Entities\LoanBusinessLocation;
use Modules\LoanManagement\Entities\LoanProduct;
use Modules\LoanManagement\Entities\LoanStaffRequest;
use Modules\LoanManagement\Helpers\LoanMenuHelper;
use Modules\LoanManagement\Services\StaffPurchaseRequestService;

class StaffPurchaseRequestController extends Controller
{
    public function __construct(protected StaffPurchaseRequestService $service)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeAction('loan_management.loans.view|loan_management.view');

        if (! Schema::connection('mysql_loan')->hasTable('loan_staff_requests')) {
            abort(503, 'Staff purchase request table is not migrated yet. Please run php artisan migrate.');
        }

        $query = LoanStaffRequest::with(['convertedLoan', 'location'])->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('branch')) {
            $query->where('staff_branch', $request->query('branch'));
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->query('search'));
            $query->where(function ($q) use ($s) {
                $q->where('request_no', 'like', "%{$s}%")
                    ->orWhere('staff_name', 'like', "%{$s}%")
                    ->orWhere('staff_code', 'like', "%{$s}%")
                    ->orWhere('staff_phone', 'like', "%{$s}%")
                    ->orWhere('product_name', 'like', "%{$s}%");
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('request_date', '>=', $request->query('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('request_date', '<=', $request->query('date_to'));
        }

        $requests = $query->paginate(20)->appends($request->query());

        $summary = [
            'total' => LoanStaffRequest::count(),
            'pending' => LoanStaffRequest::whereIn('status', ['draft', 'pending'])->count(),
            'approved' => LoanStaffRequest::where('status', 'approved')->count(),
            'converted' => LoanStaffRequest::where('status', 'converted')->count(),
            'total_amount' => LoanStaffRequest::sum('total_price'),
            'total_balance' => LoanStaffRequest::sum('balance_amount'),
        ];

        $branches = LoanStaffRequest::whereNotNull('staff_branch')
            ->where('staff_branch', '!=', '')
            ->distinct()
            ->orderBy('staff_branch')
            ->pluck('staff_branch');

        return view('loanmanagement::staff_requests.index', compact('requests', 'summary', 'branches'));
    }

    public function create(Request $request)
    {
        $this->authorizeAction('loan_management.loans.create|loan_management.create');

        $requestNo = $this->service->generateRequestNumber();
        $includeInactive = $request->boolean('include_inactive', false);
        $hrStaffList = $this->service->getHrStaffList('', ! $includeInactive, 1000);
        $products = LoanProduct::orderBy('name')->get(['id', 'name', 'sku', 'selling_price', 'meta_json']);
        $locations = LoanBusinessLocation::orderBy('name')->get(['id', 'name']);

        return view('loanmanagement::staff_requests.create', compact(
            'requestNo',
            'hrStaffList',
            'products',
            'locations',
            'includeInactive'
        ));
    }

    public function store(Request $request)
    {
        $this->authorizeAction('loan_management.loans.create|loan_management.create');
        $data = $this->validatedData($request);
        $data['save_as'] = $request->input('save_as', 'pending');

        $staffRequest = $this->service->create($data, auth()->id());

        return redirect()->route('loan-management.staff-requests.show', $staffRequest->id)
            ->with('status', [
                'success' => 1,
                'msg' => "Staff Purchase & Installment Request #{$staffRequest->request_no} created successfully.",
            ]);
    }

    public function show(int $id)
    {
        $this->authorizeAction('loan_management.loans.view|loan_management.view');
        $staffRequest = LoanStaffRequest::with(['convertedLoan', 'location', 'product'])->findOrFail($id);

        return view('loanmanagement::staff_requests.show', compact('staffRequest'));
    }

    public function edit(Request $request, int $id)
    {
        $this->authorizeAction('loan_management.loans.edit|loan_management.edit');
        $staffRequest = LoanStaffRequest::findOrFail($id);
        abort_if($staffRequest->status === 'converted' || $staffRequest->converted_loan_id, 409, 'Converted requests cannot be edited.');

        $requestNo = $staffRequest->request_no;
        $includeInactive = $request->boolean('include_inactive', true);
        $hrStaffList = $this->service->getHrStaffList('', ! $includeInactive, 1000);
        $products = LoanProduct::orderBy('name')->get(['id', 'name', 'sku', 'selling_price', 'meta_json']);
        $locations = LoanBusinessLocation::orderBy('name')->get(['id', 'name']);

        return view('loanmanagement::staff_requests.create', compact(
            'staffRequest',
            'requestNo',
            'hrStaffList',
            'products',
            'locations',
            'includeInactive'
        ));
    }

    public function update(Request $request, int $id)
    {
        $this->authorizeAction('loan_management.loans.edit|loan_management.edit');
        $staffRequest = LoanStaffRequest::findOrFail($id);
        abort_if($staffRequest->status === 'converted' || $staffRequest->converted_loan_id, 409, 'Converted requests cannot be edited.');

        $data = $this->validatedData($request, $staffRequest->id);
        $updated = $this->service->update($staffRequest, $data, auth()->id());

        return redirect()->route('loan-management.staff-requests.show', $updated->id)
            ->with('status', [
                'success' => 1,
                'msg' => "Staff Purchase Request #{$updated->request_no} updated.",
            ]);
    }

    public function print(int $id)
    {
        $this->authorizeAction('loan_management.loans.view|loan_management.view');
        $staffRequest = LoanStaffRequest::with(['location', 'product', 'convertedLoan'])->findOrFail($id);

        return view('loanmanagement::staff_requests.print', compact('staffRequest'));
    }

    public function approveStage(Request $request, int $id)
    {
        $this->authorizeAction('loan_management.loans.approve|loan_management.approve|loan_management.loans.edit|loan_management.edit');
        $staffRequest = LoanStaffRequest::findOrFail($id);

        $validated = $request->validate([
            'stage' => 'required|in:dept_manager,hr,accounting,gm',
            'decision' => 'required|in:approved,verified,rejected,pending',
            'signer_name' => 'nullable|string|max:191',
            'remarks' => 'nullable|string|max:2000',
        ]);

        $this->service->updateApprovalStage(
            $staffRequest,
            $validated['stage'],
            $validated['decision'],
            $validated['signer_name'] ?? null,
            $validated['remarks'] ?? null
        );

        return redirect()->route('loan-management.staff-requests.show', $staffRequest->id)
            ->with('status', [
                'success' => 1,
                'msg' => 'Approval status updated.',
            ]);
    }

    public function convertToLoan(int $id)
    {
        $this->authorizeAction('loan_management.loans.create|loan_management.create');
        $staffRequest = LoanStaffRequest::findOrFail($id);

        try {
            $loan = $this->service->convertToLoan($staffRequest, auth()->id());

            return redirect()->route('loan-management.loans.view', $loan->id)
                ->with('status', [
                    'success' => 1,
                    'msg' => "Staff Request #{$staffRequest->request_no} converted to Loan #{$loan->loan_number}!",
                ]);
        } catch (\Throwable $e) {
            return redirect()->back()->with('status', [
                'success' => 0,
                'msg' => 'Failed to convert to loan: ' . $e->getMessage(),
            ]);
        }
    }

    public function destroy(int $id)
    {
        $this->authorizeAction('loan_management.loans.delete|loan_management.delete');
        $staffRequest = LoanStaffRequest::findOrFail($id);
        abort_if($staffRequest->status === 'converted' || $staffRequest->converted_loan_id, 409, 'Converted requests cannot be deleted.');
        $staffRequest->delete();

        return redirect()->route('loan-management.staff-requests.index')
            ->with('status', [
                'success' => 1,
                'msg' => 'Staff purchase request deleted.',
            ]);
    }

    public function hrStaffSearch(Request $request): JsonResponse
    {
        $this->authorizeAction('loan_management.loans.create|loan_management.create|loan_management.loans.edit|loan_management.edit|loan_management.loans.view|loan_management.view');
        $search = (string) $request->query('q', '');
        $onlyActive = ! $request->boolean('include_inactive', false);
        $staff = $this->service->getHrStaffList($search, $onlyActive, 250);

        return response()->json([
            'success' => true,
            'staff' => $staff->values(),
        ]);
    }

    protected function validatedData(Request $request, ?int $ignoreId = null): array
    {
        $uniqueRule = 'nullable|string|max:100|unique:mysql_loan.loan_staff_requests,request_no';
        if ($ignoreId) {
            $uniqueRule .= ',' . $ignoreId;
        }

        return $request->validate([
            'request_no' => $uniqueRule,
            'request_date' => 'required|date',
            'hr_user_id' => 'nullable|integer',
            'staff_name' => 'required|string|max:191',
            'staff_code' => 'nullable|string|max:100',
            'staff_position' => 'nullable|string|max:191',
            'staff_department' => 'nullable|string|max:191',
            'staff_branch' => 'nullable|string|max:191',
            'joining_date' => 'nullable|date',
            'basic_salary' => 'nullable|numeric|min:0',
            'staff_phone' => 'nullable|string|max:50',
            'business_location_id' => 'nullable|integer',
            'loan_product_id' => 'nullable|integer',
            'product_name' => 'required|string|max:255',
            'product_model_spec' => 'nullable|string|max:255',
            'quantity' => 'required|numeric|min:1',
            'total_price' => 'required|numeric|min:0',
            'down_payment' => 'nullable|numeric|min:0',
            'term_months' => 'required|integer|min:1|max:120',
            'monthly_payment' => 'nullable|numeric|min:0',
            'payment_day' => 'nullable|integer|min:1|max:31',
            'first_due_date' => 'nullable|date',
            'payment_method' => 'required|in:cash,payroll_deduction,other',
            'payment_method_other' => 'nullable|string|max:191',
            'security_term' => 'nullable|in:A,B,C',
            'applicant_signature_name' => 'nullable|string|max:191',
            'declaration_date' => 'nullable|date',
            'dept_manager_status' => 'nullable|in:pending,approved,rejected',
            'dept_manager_name' => 'nullable|string|max:191',
            'hr_status' => 'nullable|in:pending,verified,rejected',
            'hr_name' => 'nullable|string|max:191',
            'accounting_status' => 'nullable|in:pending,verified,rejected',
            'accounting_name' => 'nullable|string|max:191',
            'gm_status' => 'nullable|in:pending,approved,rejected',
            'gm_name' => 'nullable|string|max:191',
            'remarks' => 'nullable|string|max:3000',
        ]);
    }

    protected function authorizeAction(string $permissions): void
    {
        abort_unless(LoanMenuHelper::loanUserCan($permissions), 403, 'Unauthorized action.');
    }
}
