@extends('loanmanagement::layouts.app')
@section('title', 'Staff Purchase & Installment Requests')
@section('hide_breadcrumb', '1')

@section('loan_css')
<style>
    .spr-shell {
        display: flex;
        flex-direction: column;
        gap: 18px;
        font-family: 'Kantumruy Pro', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .spr-hero {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        background: #fff;
        padding: 20px 24px;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        border-left: 4px solid #1e3a8a;
        box-shadow: 0 4px 15px rgba(0,0,0,0.03);
    }
    .spr-hero h1 {
        margin: 0;
        font-size: 20px;
        font-weight: 800;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .spr-hero p {
        margin: 4px 0 0 0;
        color: #64748b;
        font-size: 13px;
    }
    .spr-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        gap: 12px;
    }
    .spr-stat-card {
        background: #fff;
        padding: 16px 18px;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 8px rgba(0,0,0,0.02);
    }
    .spr-stat-card span {
        font-size: 11px;
        color: #64748b;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .spr-stat-card h3 {
        margin: 6px 0 0 0;
        font-size: 22px;
        font-weight: 800;
        color: #0f172a;
    }
    .spr-card {
        background: #fff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 10px rgba(0,0,0,0.02);
        overflow: hidden;
    }
    .spr-filters {
        padding: 14px 18px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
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
    .spr-badge-approved { background: #dcfce7; color: #15803d; }
    .spr-badge-rejected { background: #fee2e2; color: #b91c1c; }
    .spr-badge-converted { background: #ede9fe; color: #6d28d9; }
    .spr-badge-cancelled { background: #f3f4f6; color: #6b7280; }
    .spr-table th {
        background: #f8fafc;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        padding: 12px 14px;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .spr-table td {
        padding: 12px 14px;
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
        font-size: 13px;
    }
    .spr-approval-dots {
        display: flex;
        gap: 4px;
        align-items: center;
    }
    .spr-dot {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 22px;
        border-radius: 6px;
        font-size: 10px;
        font-weight: 800;
    }
    .spr-dot-ok { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
    .spr-dot-no { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
    .spr-dot-wait { background: #f1f5f9; color: #64748b; border: 1px solid #cbd5e1; }
</style>
@endsection

@section('content_body')
<div class="spr-shell">
    <div class="spr-hero">
        <div>
            <h1>
                <i class="fa fa-id-badge text-primary"></i>
                Staff Purchase & Installment Requests / ទម្រង់ស្នើសុំទិញទំនិញ និងបង់រំលស់សម្រាប់បុគ្គលិក
            </h1>
            <p>Apply for staff purchase & installment using live employee records from HR database (`hr`).</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            @if(\Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan('loan_management.loans.create|loan_management.create'))
                <a href="{{ route('loan-management.staff-requests.create') }}" class="btn btn-primary" style="font-weight:700;">
                    <i class="fa fa-plus-circle"></i> New Staff Request / ស្នើសុំថ្មី
                </a>
            @endif
        </div>
    </div>

    <div class="spr-stats">
        <div class="spr-stat-card">
            <span>Total Requests</span>
            <h3>{{ number_format((int) ($summary['total'] ?? 0)) }}</h3>
        </div>
        <div class="spr-stat-card">
            <span>Pending Review</span>
            <h3 style="color:#d97706;">{{ number_format((int) ($summary['pending'] ?? 0)) }}</h3>
        </div>
        <div class="spr-stat-card">
            <span>Approved</span>
            <h3 style="color:#16a34a;">{{ number_format((int) ($summary['approved'] ?? 0)) }}</h3>
        </div>
        <div class="spr-stat-card">
            <span>Converted to Loan</span>
            <h3 style="color:#7c3aed;">{{ number_format((int) ($summary['converted'] ?? 0)) }}</h3>
        </div>
        <div class="spr-stat-card">
            <span>Total Financed Balance</span>
            <h3 style="color:#1e3a8a;">${{ number_format((float) ($summary['total_balance'] ?? 0), 2) }}</h3>
        </div>
    </div>

    <div class="spr-card">
        <form method="GET" action="{{ route('loan-management.staff-requests.index') }}" class="spr-filters">
            <input type="text" name="search" value="{{ request('search') }}" class="form-control input-sm" style="width:230px;" placeholder="Request No, Staff Name, ID, Product...">
            <select name="status" class="form-control input-sm" style="width:150px;">
                <option value="">All Statuses</option>
                @foreach(['draft' => 'Draft', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'converted' => 'Converted'] as $k => $lbl)
                    <option value="{{ $k }}" @selected(request('status') === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            <select name="branch" class="form-control input-sm" style="width:160px;">
                <option value="">All Branches</option>
                @foreach($branches as $b)
                    <option value="{{ $b }}" @selected(request('branch') === $b)>{{ $b }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control input-sm" title="From Date">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control input-sm" title="To Date">
            <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-filter"></i> Filter</button>
            @if(request()->hasAny(['search', 'status', 'branch', 'date_from', 'date_to']))
                <a href="{{ route('loan-management.staff-requests.index') }}" class="btn btn-sm btn-default">Reset</a>
            @endif
        </form>

        <div class="table-responsive">
            <table class="table table-hover spr-table" style="margin:0;">
                <thead>
                    <tr>
                        <th>Request No.</th>
                        <th>Date</th>
                        <th>Employee (HR)</th>
                        <th>Product</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Down</th>
                        <th class="text-right">Balance</th>
                        <th>Term / Monthly</th>
                        <th>Approvals (DM/HR/ACC/GM)</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $req)
                        @php
                            $dot = function($st) {
                                if (in_array($st, ['approved', 'verified'], true)) return 'spr-dot-ok';
                                if ($st === 'rejected') return 'spr-dot-no';
                                return 'spr-dot-wait';
                            };
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('loan-management.staff-requests.show', $req->id) }}" style="font-weight:800;color:#1e3a8a;">
                                    {{ $req->request_no }}
                                </a>
                            </td>
                            <td>{{ $req->request_date ? $req->request_date->format('d/m/Y') : '—' }}</td>
                            <td>
                                <div style="font-weight:700;color:#0f172a;">{{ $req->staff_name }}</div>
                                <div style="font-size:11px;color:#64748b;">
                                    {{ $req->staff_code ?: 'No ID' }}
                                    @if($req->staff_department) · {{ $req->staff_department }} @endif
                                    @if($req->staff_branch) · {{ $req->staff_branch }} @endif
                                </div>
                            </td>
                            <td>
                                <div style="font-weight:600;">{{ $req->product_name }}</div>
                                @if($req->product_model_spec)
                                    <div style="font-size:11px;color:#64748b;">{{ $req->product_model_spec }} (x{{ rtrim(rtrim(number_format((float)$req->quantity, 2), '0'), '.') }})</div>
                                @endif
                            </td>
                            <td class="text-right">${{ number_format((float) $req->total_price, 2) }}</td>
                            <td class="text-right">${{ number_format((float) $req->down_payment, 2) }}</td>
                            <td class="text-right" style="font-weight:700;color:#1e3a8a;">${{ number_format((float) $req->balance_amount, 2) }}</td>
                            <td>
                                <div>{{ $req->term_months }} mos</div>
                                <div style="font-size:11px;color:#64748b;">${{ number_format((float) $req->monthly_payment, 2) }}/mo · {{ $req->paymentMethodLabel() }}</div>
                            </td>
                            <td>
                                <div class="spr-approval-dots" title="Dept Manager / HR / Accounting / General Manager">
                                    <span class="spr-dot {{ $dot($req->dept_manager_status) }}" title="Department Manager: {{ $req->dept_manager_status }}">DM</span>
                                    <span class="spr-dot {{ $dot($req->hr_status) }}" title="HR: {{ $req->hr_status }}">HR</span>
                                    <span class="spr-dot {{ $dot($req->accounting_status) }}" title="Accounting: {{ $req->accounting_status }}">AC</span>
                                    <span class="spr-dot {{ $dot($req->gm_status) }}" title="General Manager: {{ $req->gm_status }}">GM</span>
                                </div>
                            </td>
                            <td>
                                <span class="spr-badge spr-badge-{{ $req->status }}">{{ $req->status }}</span>
                                @if($req->convertedLoan)
                                    <div style="margin-top:4px;">
                                        <a href="{{ route('loan-management.loans.view', $req->convertedLoan->id) }}" style="font-size:11px;font-weight:700;color:#6d28d9;">
                                            <i class="fa fa-link"></i> {{ $req->convertedLoan->loan_number }}
                                        </a>
                                    </div>
                                @endif
                            </td>
                            <td class="text-right" style="white-space:nowrap;">
                                <a href="{{ route('loan-management.staff-requests.show', $req->id) }}" class="btn btn-xs btn-info" title="View">
                                    <i class="fa fa-eye"></i>
                                </a>
                                <a href="{{ route('loan-management.staff-requests.print', $req->id) }}" target="_blank" class="btn btn-xs btn-default" title="Print Form">
                                    <i class="fa fa-print"></i>
                                </a>
                                @if($req->status !== 'converted' && !$req->converted_loan_id && \Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan('loan_management.loans.edit|loan_management.edit'))
                                    <a href="{{ route('loan-management.staff-requests.edit', $req->id) }}" class="btn btn-xs btn-primary" title="Edit">
                                        <i class="fa fa-pencil"></i>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center" style="padding:36px;color:#64748b;">
                                <i class="fa fa-folder-open-o fa-2x" style="margin-bottom:8px;display:block;"></i>
                                No staff purchase & installment requests found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($requests->hasPages())
            <div style="padding:12px 18px;border-top:1px solid #e2e8f0;">
                {{ $requests->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
