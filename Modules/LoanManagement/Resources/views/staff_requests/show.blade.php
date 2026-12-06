@extends('loanmanagement::layouts.app')
@section('title', 'Staff Request: ' . $staffRequest->request_no)
@section('hide_breadcrumb', '1')

@section('loan_css')
<style>
    .spr-show-wrap {
        max-width: 1120px;
        margin: 0 auto 40px auto;
        font-family: 'Kantumruy Pro', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }
    .spr-actions-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        background: #fff;
        padding: 14px 20px;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
    }
    .spr-card {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        padding: 20px 24px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.02);
    }
    .spr-sec-title {
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
        border-bottom: 2px solid #e2e8f0;
        padding-bottom: 8px;
        margin: 0 0 14px 0;
    }
    .spr-sec-num {
        display: inline-block;
        background: #1e3a8a;
        color: #fff;
        font-size: 11px;
        padding: 2px 7px;
        border-radius: 5px;
        margin-right: 6px;
    }
    .spr-kv-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
        gap: 12px;
    }
    .spr-kv {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 10px 12px;
    }
    .spr-kv .k {
        font-size: 11px;
        color: #64748b;
        font-weight: 700;
    }
    .spr-kv .v {
        font-size: 14px;
        color: #0f172a;
        font-weight: 700;
        margin-top: 2px;
    }
    .spr-stage-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
    }
    @media (max-width: 991px) {
        .spr-stage-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 575px) {
        .spr-stage-grid { grid-template-columns: 1fr; }
    }
    .spr-stage-card {
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        padding: 14px;
        background: #f8fafc;
    }
    .spr-badge {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
    }
    .spr-badge-draft { background: #f1f5f9; color: #475569; }
    .spr-badge-pending { background: #fef3c7; color: #b45309; }
    .spr-badge-approved, .spr-badge-verified { background: #dcfce7; color: #15803d; }
    .spr-badge-rejected { background: #fee2e2; color: #b91c1c; }
    .spr-badge-converted { background: #ede9fe; color: #6d28d9; }
</style>
@endsection

@section('content_body')
<div class="spr-show-wrap">
    <div class="spr-actions-bar">
        <div>
            <a href="{{ route('loan-management.staff-requests.index') }}" class="btn btn-default btn-sm">
                <i class="fa fa-arrow-left"></i> Back
            </a>
            <strong style="font-size:17px;margin-left:10px;color:#0f172a;">{{ $staffRequest->request_no }}</strong>
            <span class="spr-badge spr-badge-{{ $staffRequest->status }}" style="margin-left:8px;">{{ $staffRequest->status }}</span>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <a href="{{ route('loan-management.staff-requests.print', $staffRequest->id) }}" target="_blank" class="btn btn-default btn-sm">
                <i class="fa fa-print"></i> Print Official Form
            </a>

            @if($staffRequest->status !== 'converted' && !$staffRequest->converted_loan_id)
                @if(\Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan('loan_management.loans.edit|loan_management.edit'))
                    <a href="{{ route('loan-management.staff-requests.edit', $staffRequest->id) }}" class="btn btn-primary btn-sm">
                        <i class="fa fa-pencil"></i> Edit
                    </a>
                @endif

                @if(\Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan('loan_management.loans.create|loan_management.create') && $staffRequest->status !== 'rejected')
                    <form method="POST" action="{{ route('loan-management.staff-requests.convert', $staffRequest->id) }}" style="display:inline;" onsubmit="return confirm('Convert this staff request into an active installment loan in LoanManagement?');">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm" style="font-weight:700;">
                            <i class="fa fa-exchange"></i> Convert to Active Loan
                        </button>
                    </form>
                @endif

                @if(\Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan('loan_management.loans.delete|loan_management.delete'))
                    <form method="POST" action="{{ route('loan-management.staff-requests.destroy', $staffRequest->id) }}" style="display:inline;" onsubmit="return confirm('Delete this staff request?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="fa fa-trash"></i>
                        </button>
                    </form>
                @endif
            @elseif($staffRequest->convertedLoan)
                <a href="{{ route('loan-management.loans.view', $staffRequest->convertedLoan->id) }}" class="btn btn-primary btn-sm" style="font-weight:700;">
                    <i class="fa fa-external-link"></i> View Loan #{{ $staffRequest->convertedLoan->loan_number }}
                </a>
            @endif
        </div>
    </div>

    <div class="spr-card">
        <h3 class="spr-sec-title"><span class="spr-sec-num">01</span> EMPLOYEE INFORMATION  |  ព័ត៌មានបុគ្គលិក</h3>
        <div class="spr-kv-grid">
            <div class="spr-kv"><div class="k">ឈ្មោះ (Name)</div><div class="v">{{ $staffRequest->staff_name }}</div></div>
            <div class="spr-kv"><div class="k">ID (Employee Code)</div><div class="v">{{ $staffRequest->staff_code ?: '—' }}</div></div>
            <div class="spr-kv"><div class="k">តួនាទី (Position)</div><div class="v">{{ $staffRequest->staff_position ?: '—' }}</div></div>
            <div class="spr-kv"><div class="k">ផ្នែក (Department)</div><div class="v">{{ $staffRequest->staff_department ?: '—' }}</div></div>
            <div class="spr-kv"><div class="k">សាខា (Branch)</div><div class="v">{{ $staffRequest->staff_branch ?: '—' }}</div></div>
            <div class="spr-kv"><div class="k">ថ្ងៃចូលធ្វើការ (Joining Date)</div><div class="v">{{ $staffRequest->joining_date ? $staffRequest->joining_date->format('d/m/Y') : '—' }}</div></div>
            <div class="spr-kv"><div class="k">ប្រាក់ខែគោល (Basic Salary)</div><div class="v">${{ number_format((float) $staffRequest->basic_salary, 2) }}</div></div>
            <div class="spr-kv"><div class="k">លេខទូរស័ព្ទ (Phone)</div><div class="v">{{ $staffRequest->staff_phone ?: '—' }}</div></div>
        </div>
    </div>

    <div class="spr-card">
        <h3 class="spr-sec-title"><span class="spr-sec-num">02</span> PRODUCT &amp; INSTALLMENT DETAILS  |  ព័ត៌មានទំនិញ និងបង់រំលស់</h3>
        <div class="spr-kv-grid" style="margin-bottom:14px;">
            <div class="spr-kv"><div class="k">ទំនិញ (Product)</div><div class="v">{{ $staffRequest->product_name }}</div></div>
            <div class="spr-kv"><div class="k">ម៉ូដែល / Specification</div><div class="v">{{ $staffRequest->product_model_spec ?: '—' }}</div></div>
            <div class="spr-kv"><div class="k">ចំនួន (Qty)</div><div class="v">{{ rtrim(rtrim(number_format((float) $staffRequest->quantity, 2), '0'), '.') }}</div></div>
            <div class="spr-kv"><div class="k">Request Date</div><div class="v">{{ $staffRequest->request_date ? $staffRequest->request_date->format('d/m/Y') : '—' }}</div></div>
        </div>
        <div class="spr-kv-grid">
            <div class="spr-kv"><div class="k">Total Price / តម្លៃសរុប</div><div class="v">${{ number_format((float) $staffRequest->total_price, 2) }}</div></div>
            <div class="spr-kv"><div class="k">Down Payment / បង់មុន</div><div class="v">${{ number_format((float) $staffRequest->down_payment, 2) }}</div></div>
            <div class="spr-kv" style="background:#eff6ff;border-color:#bfdbfe;"><div class="k">Balance / នៅសល់</div><div class="v" style="color:#1d4ed8;">${{ number_format((float) $staffRequest->balance_amount, 2) }}</div></div>
            <div class="spr-kv"><div class="k">Term / រយៈពេល</div><div class="v">{{ $staffRequest->term_months }} Months</div></div>
            <div class="spr-kv"><div class="k">ប្រាក់បង់ប្រចាំខែ (Monthly)</div><div class="v">${{ number_format((float) $staffRequest->monthly_payment, 2) }}</div></div>
            <div class="spr-kv"><div class="k">ថ្ងៃបង់ (Pay Day)</div><div class="v">{{ $staffRequest->payment_day ? 'រៀងរាល់ថ្ងៃទី ' . $staffRequest->payment_day : '—' }}</div></div>
            <div class="spr-kv"><div class="k">ថ្ងៃបង់លើកដំបូង (First Due)</div><div class="v">{{ $staffRequest->first_due_date ? $staffRequest->first_due_date->format('d/m/Y') : '—' }}</div></div>
            <div class="spr-kv"><div class="k">វិធីបង់ (Payment Method)</div><div class="v">{{ $staffRequest->paymentMethodLabel() }}</div></div>
        </div>
    </div>

    <div class="spr-card">
        <h3 class="spr-sec-title"><span class="spr-sec-num">04 &amp; 05</span> SECURITY TERMS &amp; DECLARATION  |  លក្ខខណ្ឌធានា និងការបញ្ជាក់</h3>
        <div class="spr-kv-grid">
            <div class="spr-kv"><div class="k">Security Terms / លក្ខខណ្ឌធានា</div><div class="v">{{ $staffRequest->securityTermLabel() }}</div></div>
            <div class="spr-kv"><div class="k">អ្នកស្នើសុំ (Applicant)</div><div class="v">{{ $staffRequest->applicant_signature_name ?: $staffRequest->staff_name }}</div></div>
            <div class="spr-kv"><div class="k">ថ្ងៃទី (Declaration Date)</div><div class="v">{{ $staffRequest->declaration_date ? $staffRequest->declaration_date->format('d/m/Y') : '—' }}</div></div>
        </div>
        @if($staffRequest->remarks)
            <div style="margin-top:12px;padding:10px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
                <strong style="font-size:12px;color:#475569;">Remarks:</strong>
                <div style="margin-top:4px;font-size:13px;">{{ $staffRequest->remarks }}</div>
            </div>
        @endif
    </div>

    <div class="spr-card">
        <h3 class="spr-sec-title"><span class="spr-sec-num">06</span> REVIEW &amp; APPROVAL  |  ការពិនិត្យ និងអនុម័ត</h3>
        @php
            $stages = [
                'dept_manager' => ['title' => 'Department Manager / ប្រធានផ្នែក', 'ok' => 'approved', 'ok_label' => 'Approve'],
                'hr' => ['title' => 'HR / រដ្ឋបាល', 'ok' => 'verified', 'ok_label' => 'Verified'],
                'accounting' => ['title' => 'Accounting / គណនេយ្យ', 'ok' => 'verified', 'ok_label' => 'Verified'],
                'gm' => ['title' => 'General Manager / អគ្គនាយក', 'ok' => 'approved', 'ok_label' => 'Approved'],
            ];
            $canApprove = \Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan('loan_management.loans.approve|loan_management.approve|loan_management.loans.edit|loan_management.edit');
        @endphp

        <div class="spr-stage-grid">
            @foreach($stages as $key => $cfg)
                @php
                    $statusVal = $staffRequest->{$key . '_status'} ?? 'pending';
                    $nameVal = $staffRequest->{$key . '_name'};
                    $atVal = $staffRequest->{$key . '_at'};
                @endphp
                <div class="spr-stage-card">
                    <div style="font-size:12.5px;font-weight:800;color:#0f172a;margin-bottom:6px;">{{ $cfg['title'] }}</div>
                    <div style="margin-bottom:8px;">
                        <span class="spr-badge spr-badge-{{ $statusVal }}">{{ $statusVal }}</span>
                    </div>
                    <div style="font-size:12px;color:#475569;">
                        <strong>Signed:</strong> {{ $nameVal ?: '—' }}<br>
                        <strong>At:</strong> {{ $atVal ? $atVal->format('d/m/Y H:i') : '—' }}
                    </div>

                    @if($canApprove && $staffRequest->status !== 'converted')
                        <form method="POST" action="{{ route('loan-management.staff-requests.approve-stage', $staffRequest->id) }}" style="margin-top:10px;border-top:1px solid #e2e8f0;padding-top:8px;">
                            @csrf
                            <input type="hidden" name="stage" value="{{ $key }}">
                            <input type="text" name="signer_name" class="form-control input-sm" value="{{ $nameVal ?: (auth()->user()->name ?? auth()->user()->username) }}" placeholder="Signer name" style="margin-bottom:6px;">
                            <div style="display:flex;gap:4px;">
                                <button type="submit" name="decision" value="{{ $cfg['ok'] }}" class="btn btn-xs btn-success" style="flex:1;">
                                    <i class="fa fa-check"></i> {{ $cfg['ok_label'] }}
                                </button>
                                <button type="submit" name="decision" value="rejected" class="btn btn-xs btn-danger" style="flex:1;">
                                    <i class="fa fa-times"></i> Reject
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
