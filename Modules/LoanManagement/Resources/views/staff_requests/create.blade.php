@extends('loanmanagement::layouts.app')
@section('title', isset($staffRequest) ? 'Edit Staff Request: ' . $staffRequest->request_no : 'Staff Purchase & Installment Request Form')
@section('hide_breadcrumb', '1')

@section('loan_css')
<style>
    .spr-form-wrap {
        max-width: 1120px;
        margin: 0 auto 40px auto;
        font-family: 'Kantumruy Pro', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .spr-topbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 14px;
    }
    .spr-doc-paper {
        background: #fff;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
        overflow: hidden;
    }
    .spr-doc-header {
        background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
        color: #fff;
        padding: 20px 26px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }
    .spr-brand-title {
        font-size: 13px;
        font-weight: 800;
        letter-spacing: 0.08em;
        color: #fbbf24;
        margin-bottom: 4px;
    }
    .spr-doc-header h1 {
        margin: 0;
        font-size: 19px;
        font-weight: 800;
        color: #fff;
    }
    .spr-doc-header .spr-km-sub {
        margin: 3px 0 0 0;
        font-size: 13px;
        color: #cbd5e1;
    }
    .spr-meta-bar {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 14px;
        padding: 14px 24px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    .spr-section {
        padding: 20px 24px;
        border-bottom: 1px solid #e2e8f0;
    }
    .spr-section:last-child {
        border-bottom: none;
    }
    .spr-section-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 14px;
        padding-bottom: 8px;
        border-bottom: 2px solid #e2e8f0;
    }
    .spr-section-heading h3 {
        margin: 0;
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: 0.02em;
    }
    .spr-section-num {
        display: inline-block;
        background: #1e3a8a;
        color: #fff;
        font-size: 11px;
        font-weight: 800;
        padding: 2px 8px;
        border-radius: 5px;
        margin-right: 8px;
    }
    .spr-hr-picker-box {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        border-radius: 10px;
        padding: 14px 16px;
        margin-bottom: 16px;
    }
    .spr-hr-picker-box .select2-container--default .select2-selection--single {
        height: 38px;
        border: 1px solid #93c5fd;
        border-radius: 6px;
        padding-top: 4px;
        background: #fff;
    }
    .spr-hr-picker-box .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px;
    }
    .spr-hr-picker-box .select2-container--default .select2-selection--single .select2-selection__clear {
        margin-right: 6px;
        font-size: 16px;
    }
    .spr-kpi-strip {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 10px;
        margin-bottom: 16px;
    }
    @media (max-width: 767px) {
        .spr-kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .spr-kpi-box {
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 10px 12px;
    }
    .spr-kpi-box .lbl {
        font-size: 11px;
        font-weight: 700;
        color: #475569;
        margin-bottom: 4px;
    }
    .spr-kpi-box .val {
        font-size: 17px;
        font-weight: 800;
        color: #0f172a;
    }
    .spr-kpi-box.highlight {
        background: #eff6ff;
        border-color: #93c5fd;
    }
    .spr-kpi-box.highlight .val {
        color: #1d4ed8;
    }
    .spr-radio-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 10px;
    }
    .spr-radio-card {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 14px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        cursor: pointer;
        background: #fff;
        transition: all 0.15s ease;
        margin: 0;
        font-weight: 600;
    }
    .spr-radio-card:hover {
        border-color: #3b82f6;
        background: #f8fafc;
    }
    .spr-radio-card.active {
        border-color: #1d4ed8;
        background: #eff6ff;
        color: #1e3a8a;
    }
    .spr-declaration-box {
        background: #fffbeb;
        border: 1px solid #fde68a;
        border-radius: 8px;
        padding: 14px 16px;
        font-size: 13.5px;
        color: #78350f;
        margin-bottom: 14px;
        line-height: 1.6;
    }
    .spr-approval-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
    }
    @media (max-width: 991px) {
        .spr-approval-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 575px) {
        .spr-approval-grid { grid-template-columns: 1fr; }
    }
    .spr-approval-box {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        padding: 12px;
        background: #f8fafc;
    }
    .spr-approval-box h5 {
        margin: 0 0 8px 0;
        font-size: 12.5px;
        font-weight: 800;
        color: #0f172a;
    }
    .spr-doc-footer {
        background: #f1f5f9;
        padding: 12px 24px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        border-top: 1px solid #cbd5e1;
        font-size: 12px;
        font-weight: 700;
        color: #475569;
    }
</style>
@endsection

@section('content_body')
@php
    $isEditing = isset($staffRequest);
    $sr = $staffRequest ?? null;
    $val = function (string $name, $default = '') use ($sr, $isEditing) {
        $v = $isEditing ? ($sr->$name ?? $default) : $default;
        if ($v instanceof \DateTimeInterface) {
            $v = $v->format('Y-m-d');
        }
        return old($name, $v);
    };
    $defaultDate = now()->toDateString();
    $defaultFirstDue = now()->addMonth()->toDateString();
@endphp

<div class="spr-form-wrap">
    <div class="spr-topbar">
        <div>
            <a href="{{ route('loan-management.staff-requests.index') }}" class="btn btn-default btn-sm">
                <i class="fa fa-arrow-left"></i> Back to Staff Requests
            </a>
        </div>
        @if($isEditing)
            <div style="display:flex;gap:8px;">
                <a href="{{ route('loan-management.staff-requests.show', $sr->id) }}" class="btn btn-info btn-sm">
                    <i class="fa fa-eye"></i> View Detail
                </a>
                <a href="{{ route('loan-management.staff-requests.print', $sr->id) }}" target="_blank" class="btn btn-default btn-sm">
                    <i class="fa fa-print"></i> Print Form
                </a>
            </div>
        @endif
    </div>

    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong>Please check the form fields:</strong>
            <ul style="margin:6px 0 0 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $isEditing ? route('loan-management.staff-requests.update', $sr->id) : route('loan-management.staff-requests.store') }}" id="staffRequestForm">
        @csrf
        @if($isEditing) @method('PUT') @endif

        <div class="spr-doc-paper">
            <!-- HEADER -->
            <div class="spr-doc-header">
                <div>
                    <div class="spr-brand-title">KNEAYERNG  |  គ្នាយើង</div>
                    <h1>STAFF PURCHASE &amp; INSTALLMENT REQUEST FORM</h1>
                    <p class="spr-km-sub">ទម្រង់ស្នើសុំទិញទំនិញ និងបង់រំលស់សម្រាប់បុគ្គលិក</p>
                </div>
                <div style="text-align:right;">
                    <span class="label label-warning" style="font-size:11px;padding:5px 10px;">INTERNAL DOCUMENT</span>
                </div>
            </div>

            <!-- REQUEST NO & DATE -->
            <div class="spr-meta-bar">
                <div class="form-group" style="margin:0;">
                    <label>Request No. / លេខសំណើ</label>
                    <input type="text" name="request_no" class="form-control" value="{{ $val('request_no', $requestNo) }}" readonly style="font-weight:800;background:#fff;">
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Date / កាលបរិច្ឆេទ <span class="text-danger">*</span></label>
                    <input type="date" name="request_date" class="form-control" value="{{ $val('request_date', $defaultDate) }}" required>
                </div>
                <div class="form-group" style="margin:0;">
                    <label>Loan Branch / សាខាគ្រប់គ្រងកម្ចី</label>
                    <select name="business_location_id" class="form-control">
                        <option value="">-- Optional / Auto --</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}" @selected((string) $val('business_location_id') === (string) $loc->id)>{{ $loc->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- 01. EMPLOYEE INFORMATION -->
            <div class="spr-section">
                <div class="spr-section-heading">
                    <h3><span class="spr-section-num">01</span> EMPLOYEE INFORMATION  |  ព័ត៌មានបុគ្គលិក</h3>
                    <span style="font-size:12px;color:#2563eb;font-weight:700;">
                        <i class="fa fa-database"></i> Staff List from HR Database ({{ count($hrStaffList) }} loaded)
                    </span>
                </div>

                <div class="spr-hr-picker-box">
                    <div class="row" style="align-items:flex-end;">
                        <div class="col-md-8">
                            <label style="color:#1e3a8a;font-weight:800;">
                                <i class="fa fa-users"></i> Select Staff from HR Database / ជ្រើសរើសបុគ្គលិកពីប្រព័ន្ធ HR
                            </label>
                            <select name="hr_user_id" id="hr_user_id" class="form-control select2" style="width:100%;">
                                <option value="">-- Choose HR Staff to Auto-Fill (ឬវាយបញ្ចូលព័ត៌មានខាងក្រោម) --</option>
                                @foreach($hrStaffList as $staff)
                                    <option value="{{ $staff['id'] }}"
                                        @selected((string) $val('hr_user_id') === (string) $staff['id'])
                                        data-staff='@json($staff)'>
                                        {{ $staff['label'] }}@if(!$staff['is_active']) [Inactive]@endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4" style="padding-top:8px;">
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                <label style="margin:0;font-weight:600;font-size:12px;cursor:pointer;">
                                    <input type="checkbox" id="toggleInactiveHr" @checked($includeInactive)> Include inactive HR staff
                                </label>
                                <button type="button" id="refreshHrStaffBtn" class="btn btn-xs btn-default">
                                    <i class="fa fa-refresh"></i> Reload HR
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>ឈ្មោះ (Staff Name) <span class="text-danger">*</span></label>
                            <input type="text" name="staff_name" id="staff_name" class="form-control" value="{{ $val('staff_name') }}" required placeholder="ឈ្មោះបុគ្គលិក">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>ID (Employee Code)</label>
                            <input type="text" name="staff_code" id="staff_code" class="form-control" value="{{ $val('staff_code') }}" placeholder="e.g. KY-00010">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>តួនាទី (Position)</label>
                            <input type="text" name="staff_position" id="staff_position" class="form-control" value="{{ $val('staff_position') }}" placeholder="តួនាទី">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>ផ្នែក (Department)</label>
                            <input type="text" name="staff_department" id="staff_department" class="form-control" value="{{ $val('staff_department') }}" placeholder="ផ្នែក">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>សាខា (Branch)</label>
                            <input type="text" name="staff_branch" id="staff_branch" class="form-control" value="{{ $val('staff_branch') }}" placeholder="សាខា">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>ថ្ងៃចូលធ្វើការ (Joining Date)</label>
                            <input type="date" name="joining_date" id="joining_date" class="form-control" value="{{ $val('joining_date') }}">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>ប្រាក់ខែគោល ($) (Basic Salary)</label>
                            <div class="input-group">
                                <span class="input-group-addon">$</span>
                                <input type="number" step="0.01" min="0" name="basic_salary" id="basic_salary" class="form-control" value="{{ $val('basic_salary', '0.00') }}">
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>លេខទូរស័ព្ទ (Phone Number)</label>
                            <input type="text" name="staff_phone" id="staff_phone" class="form-control" value="{{ $val('staff_phone') }}" placeholder="012 345 678">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 02. PRODUCT INFORMATION -->
            <div class="spr-section">
                <div class="spr-section-heading">
                    <h3><span class="spr-section-num">02</span> PRODUCT INFORMATION  |  ព័ត៌មានទំនិញ</h3>
                    <div style="min-width:260px;">
                        <select name="loan_product_id" id="loan_product_id" class="form-control input-sm select2" style="width:100%;">
                            <option value="">-- Optional: Pick Product from Catalog --</option>
                            @foreach($products as $p)
                                @php
                                    $meta = is_array($p->meta_json) ? $p->meta_json : json_decode((string) $p->meta_json, true);
                                    $spec = trim(implode(' · ', array_filter([$meta['brand'] ?? '', $meta['category'] ?? '', $p->sku ?? ''])));
                                @endphp
                                <option value="{{ $p->id }}"
                                    @selected((string) $val('loan_product_id') === (string) $p->id)
                                    data-name="{{ $p->name }}"
                                    data-spec="{{ $spec }}"
                                    data-price="{{ (float) $p->selling_price }}">
                                    {{ $p->name }} (${{ number_format((float) $p->selling_price, 2) }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>ទំនិញ (Product Name) <span class="text-danger">*</span></label>
                            <input type="text" name="product_name" id="product_name" class="form-control" value="{{ $val('product_name') }}" required placeholder="e.g. iPhone 16 Pro Max 256GB">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>ម៉ូដែល / Specification</label>
                            <input type="text" name="product_model_spec" id="product_model_spec" class="form-control" value="{{ $val('product_model_spec') }}" placeholder="Color, Storage, IMEI / Serial...">
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>ចំនួន (Quantity) <span class="text-danger">*</span></label>
                            <input type="number" step="1" min="1" name="quantity" id="quantity" class="form-control calc-trigger" value="{{ $val('quantity', 1) }}" required>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>តម្លៃសរុប ($) (Total Price) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-addon">$</span>
                                <input type="number" step="0.01" min="0" name="total_price" id="total_price" class="form-control calc-trigger" value="{{ $val('total_price', '0.00') }}" required style="font-weight:800;font-size:15px;">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 03. INSTALLMENT DETAILS -->
            <div class="spr-section">
                <div class="spr-section-heading">
                    <h3><span class="spr-section-num">03</span> INSTALLMENT DETAILS  |  ព័ត៌មានបង់រំលស់</h3>
                </div>

                <div class="spr-kpi-strip">
                    <div class="spr-kpi-box">
                        <div class="lbl">Total Price / តម្លៃសរុប</div>
                        <div class="val" id="kpiTotalPrice">$0.00</div>
                    </div>
                    <div class="spr-kpi-box">
                        <div class="lbl">Down Payment / បង់មុន</div>
                        <div class="val" id="kpiDownPayment">$0.00</div>
                    </div>
                    <div class="spr-kpi-box highlight">
                        <div class="lbl">Balance / នៅសល់</div>
                        <div class="val" id="kpiBalance">$0.00</div>
                    </div>
                    <div class="spr-kpi-box">
                        <div class="lbl">Term / រយៈពេល</div>
                        <div class="val" id="kpiTerm">6 Months</div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-3 col-sm-6">
                        <div class="form-group">
                            <label>Down Payment / បង់មុន ($)</label>
                            <div class="input-group">
                                <span class="input-group-addon">$</span>
                                <input type="number" step="0.01" min="0" name="down_payment" id="down_payment" class="form-control calc-trigger" value="{{ $val('down_payment', '0.00') }}">
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="form-group">
                            <label>Term / រយៈពេល (Months) <span class="text-danger">*</span></label>
                            <input type="number" step="1" min="1" max="120" name="term_months" id="term_months" class="form-control calc-trigger" value="{{ $val('term_months', 6) }}" required>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="form-group">
                            <label>ប្រាក់បង់ប្រចាំខែ ($) (Monthly)</label>
                            <div class="input-group">
                                <span class="input-group-addon">$</span>
                                <input type="number" step="0.01" min="0" name="monthly_payment" id="monthly_payment" class="form-control" value="{{ $val('monthly_payment', '0.00') }}" style="font-weight:800;color:#1d4ed8;">
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 col-sm-6">
                        <div class="form-group">
                            <label>ថ្ងៃបង់៖ រៀងរាល់ថ្ងៃទី (Pay Day)</label>
                            <input type="number" min="1" max="31" name="payment_day" id="payment_day" class="form-control" value="{{ $val('payment_day', (int) date('d')) }}" placeholder="1 - 31">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>ថ្ងៃបង់លើកដំបូង (First Due Date)</label>
                            <input type="date" name="first_due_date" id="first_due_date" class="form-control" value="{{ $val('first_due_date', $defaultFirstDue) }}">
                        </div>
                    </div>
                    <div class="col-md-8">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>វិធីបង់ (Payment Method) <span class="text-danger">*</span></label>
                            @php $pm = $val('payment_method', 'payroll_deduction'); @endphp
                            <div style="display:flex;gap:14px;flex-wrap:wrap;padding-top:6px;align-items:center;">
                                <label style="font-weight:600;cursor:pointer;margin:0;">
                                    <input type="radio" name="payment_method" value="cash" @checked($pm === 'cash')> Cash
                                </label>
                                <label style="font-weight:600;cursor:pointer;margin:0;">
                                    <input type="radio" name="payment_method" value="payroll_deduction" @checked($pm === 'payroll_deduction')> Payroll Deduction
                                </label>
                                <label style="font-weight:600;cursor:pointer;margin:0;">
                                    <input type="radio" name="payment_method" value="other" @checked($pm === 'other')> Other
                                </label>
                                <input type="text" name="payment_method_other" id="payment_method_other" class="form-control input-sm" value="{{ $val('payment_method_other') }}" placeholder="Specify other method..." style="width:200px;{{ $pm === 'other' ? '' : 'display:none;' }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 04. SECURITY TERMS -->
            <div class="spr-section">
                <div class="spr-section-heading">
                    <h3><span class="spr-section-num">04</span> SECURITY TERMS  |  លក្ខខណ្ឌធានា <small style="font-weight:500;color:#64748b;">(Optional / អាចជ្រើសរើសពេលក្រោយ)</small></h3>
                    <button type="button" id="clearSecurityTermBtn" class="btn btn-xs btn-default">
                        <i class="fa fa-eraser"></i> Clear / Check Later
                    </button>
                </div>
                @php $secTerm = (string) $val('security_term', ''); @endphp
                <div class="spr-radio-cards">
                    @foreach(\Modules\LoanManagement\Entities\LoanStaffRequest::SECURITY_TERMS as $code => $label)
                        <label class="spr-radio-card {{ $secTerm === $code ? 'active' : '' }}">
                            <input type="radio" name="security_term" value="{{ $code }}" @checked($secTerm === $code) class="security-term-radio">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <!-- 05. DECLARATION -->
            <div class="spr-section">
                <div class="spr-section-heading">
                    <h3><span class="spr-section-num">05</span> DECLARATION  |  ការបញ្ជាក់របស់អ្នកស្នើសុំ</h3>
                </div>
                <div class="spr-declaration-box">
                    ខ្ញុំសូមបញ្ជាក់ថា ព័ត៌មានខាងលើពិតជាត្រឹមត្រូវ និងយល់ព្រមគោរពតាមលក្ខខណ្ឌបង់រំលស់ដែលក្រុមហ៊ុនបានអនុម័ត។
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>អ្នកស្នើសុំ (Applicant Name / Signature)</label>
                            <input type="text" name="applicant_signature_name" id="applicant_signature_name" class="form-control" value="{{ $val('applicant_signature_name') }}" placeholder="Auto-filled from selected staff">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group" style="margin-bottom:0;">
                            <label>ថ្ងៃទី (Declaration Date)</label>
                            <input type="date" name="declaration_date" class="form-control" value="{{ $val('declaration_date', $defaultDate) }}">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 06. REVIEW & APPROVAL -->
            <div class="spr-section">
                <div class="spr-section-heading">
                    <h3><span class="spr-section-num">06</span> REVIEW &amp; APPROVAL  |  ការពិនិត្យ និងអនុម័ត</h3>
                </div>
                <div class="spr-approval-grid" style="margin-bottom:14px;">
                    <div class="spr-approval-box">
                        <h5>Department Manager / ប្រធានផ្នែក</h5>
                        @php $dmSt = $val('dept_manager_status', 'pending'); @endphp
                        <select name="dept_manager_status" class="form-control input-sm" style="margin-bottom:8px;">
                            <option value="pending" @selected($dmSt === 'pending')>Pending</option>
                            <option value="approved" @selected($dmSt === 'approved')>Approve</option>
                            <option value="rejected" @selected($dmSt === 'rejected')>Reject</option>
                        </select>
                        <input type="text" name="dept_manager_name" class="form-control input-sm" value="{{ $val('dept_manager_name') }}" placeholder="ហត្ថលេខា / Name">
                    </div>

                    <div class="spr-approval-box">
                        <h5>HR / រដ្ឋបាល</h5>
                        @php $hrSt = $val('hr_status', 'pending'); @endphp
                        <select name="hr_status" class="form-control input-sm" style="margin-bottom:8px;">
                            <option value="pending" @selected($hrSt === 'pending')>Pending</option>
                            <option value="verified" @selected($hrSt === 'verified')>Verified</option>
                            <option value="rejected" @selected($hrSt === 'rejected')>Reject</option>
                        </select>
                        <input type="text" name="hr_name" class="form-control input-sm" value="{{ $val('hr_name') }}" placeholder="ហត្ថលេខា / Name">
                    </div>

                    <div class="spr-approval-box">
                        <h5>Accounting / គណនេយ្យ</h5>
                        @php $accSt = $val('accounting_status', 'pending'); @endphp
                        <select name="accounting_status" class="form-control input-sm" style="margin-bottom:8px;">
                            <option value="pending" @selected($accSt === 'pending')>Pending</option>
                            <option value="verified" @selected($accSt === 'verified')>Verified</option>
                            <option value="rejected" @selected($accSt === 'rejected')>Reject</option>
                        </select>
                        <input type="text" name="accounting_name" class="form-control input-sm" value="{{ $val('accounting_name') }}" placeholder="ហត្ថលេខា / Name">
                    </div>

                    <div class="spr-approval-box">
                        <h5>General Manager / អគ្គនាយក</h5>
                        @php $gmSt = $val('gm_status', 'pending'); @endphp
                        <select name="gm_status" class="form-control input-sm" style="margin-bottom:8px;">
                            <option value="pending" @selected($gmSt === 'pending')>Pending</option>
                            <option value="approved" @selected($gmSt === 'approved')>Approved</option>
                            <option value="rejected" @selected($gmSt === 'rejected')>Rejected</option>
                        </select>
                        <input type="text" name="gm_name" class="form-control input-sm" value="{{ $val('gm_name') }}" placeholder="ហត្ថលេខា / Name">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label>Remarks / កំណត់សម្គាល់</label>
                    <textarea name="remarks" rows="2" class="form-control" placeholder="Remarks...">{{ $val('remarks') }}</textarea>
                </div>
            </div>

            <div class="spr-doc-footer">
                <span>INTERNAL DOCUMENT  ·  KNEAYERNG</span>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    @if(!$isEditing)
                        <button type="submit" name="save_as" value="draft" class="btn btn-default">
                            <i class="fa fa-save"></i> Save Draft
                        </button>
                    @endif
                    <button type="submit" name="save_as" value="pending" class="btn btn-primary" style="font-weight:700;">
                        <i class="fa fa-check-circle"></i> {{ $isEditing ? 'Update Staff Request' : 'Submit Staff Request' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@section('loan_js')
<script>
(function ($) {
    var manualMonthlyOverride = {{ $isEditing ? 'true' : 'false' }};
    var hrSearchUrl = "{{ route('loan-management.staff-requests.hr-staff-search') }}";

    function fmtMoney(num) {
        var n = parseFloat(num || 0);
        if (!Number.isFinite(n)) n = 0;
        return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function recalculateInstallment(forceMonthly) {
        var total = parseFloat($('#total_price').val() || 0);
        if (!Number.isFinite(total) || total < 0) total = 0;

        var down = parseFloat($('#down_payment').val() || 0);
        if (!Number.isFinite(down) || down < 0) down = 0;
        if (down > total) down = total;

        var balance = Math.max(0, total - down);
        var term = parseInt($('#term_months').val() || 1, 10);
        if (!Number.isFinite(term) || term < 1) term = 1;

        var monthly = balance / term;
        if (forceMonthly || !manualMonthlyOverride) {
            $('#monthly_payment').val(monthly.toFixed(2));
        }

        $('#kpiTotalPrice').text(fmtMoney(total));
        $('#kpiDownPayment').text(fmtMoney(down));
        $('#kpiBalance').text(fmtMoney(balance));
        $('#kpiTerm').text(term + (term === 1 ? ' Month' : ' Months'));
    }

    function applyHrStaffData(staff) {
        if (!staff) return;
        $('#staff_name').val(staff.name || '');
        $('#staff_code').val(staff.staff_code || '');
        $('#staff_position').val(staff.position || '');
        $('#staff_department').val(staff.department || '');
        $('#staff_branch').val(staff.branch || '');
        $('#joining_date').val(staff.joining_date || '');
        $('#basic_salary').val(parseFloat(staff.basic_salary || 0).toFixed(2));
        $('#staff_phone').val(staff.phone || '');
        if (!$('#applicant_signature_name').val() || $('#applicant_signature_name').data('autoFilled') !== false) {
            $('#applicant_signature_name').val(staff.name || '').data('autoFilled', true);
        }
    }

    function initHrStaffSelect2() {
        if (!$.fn.select2) return;
        var $hr = $('#hr_user_id');
        if ($hr.hasClass('select2-hidden-accessible')) {
            $hr.select2('destroy');
        }
        $hr.select2({
            width: '100%',
            allowClear: true,
            minimumResultsForSearch: 0,
            placeholder: '-- Search & Select HR Staff (Name, ID, Dept, Branch) --'
        });

        $('#loan_product_id').select2({
            width: '100%',
            allowClear: true,
            minimumResultsForSearch: 0,
            placeholder: '-- Optional: Pick Product from Catalog --'
        });
    }

    $('#hr_user_id').on('change select2:select', function (e) {
        var opt = $(this).find('option:selected');
        var raw = opt.attr('data-staff');
        if (!raw) return;
        try {
            var staff = typeof raw === 'string' ? JSON.parse(raw) : raw;
            applyHrStaffData(staff);
        } catch (err) {}
    });

    $(document).on('select2:open', function () {
        var searchField = document.querySelector('.select2-container--open .select2-search__field');
        if (searchField) {
            searchField.focus();
        }
    });

    function reloadHrStaffDropdown() {
        var includeInactive = $('#toggleInactiveHr').is(':checked') ? 1 : 0;
        var currentVal = $('#hr_user_id').val();
        var btn = $('#refreshHrStaffBtn');
        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Loading...');

        $.getJSON(hrSearchUrl, { include_inactive: includeInactive }, function (res) {
            if (!res || !res.success) return;
            var select = $('#hr_user_id');
            if ($.fn.select2 && select.hasClass('select2-hidden-accessible')) {
                select.select2('destroy');
            }
            select.empty().append('<option value="">-- Choose HR Staff to Auto-Fill (ឬវាយបញ្ចូលព័ត៌មានខាងក្រោម) --</option>');
            (res.staff || []).forEach(function (st) {
                var text = st.label + (st.is_active ? '' : ' [Inactive]');
                var opt = $('<option>').val(st.id).text(text).attr('data-staff', JSON.stringify(st));
                if (String(currentVal) === String(st.id)) {
                    opt.prop('selected', true);
                }
                select.append(opt);
            });
            initHrStaffSelect2();
        }).always(function () {
            btn.prop('disabled', false).html('<i class="fa fa-refresh"></i> Reload HR');
        });
    }

    $('#toggleInactiveHr').on('change', reloadHrStaffDropdown);
    $('#refreshHrStaffBtn').on('click', reloadHrStaffDropdown);

    $('#loan_product_id').on('change select2:select', function () {
        var opt = $(this).find('option:selected');
        if (!opt.val()) return;
        var name = opt.data('name') || '';
        var spec = opt.data('spec') || '';
        var price = parseFloat(opt.data('price') || 0);
        var qty = Math.max(1, parseFloat($('#quantity').val() || 1));

        $('#product_name').val(name);
        $('#product_model_spec').val(spec);
        if (price > 0) {
            $('#total_price').val((price * qty).toFixed(2));
            manualMonthlyOverride = false;
            recalculateInstallment(true);
        }
    });

    $('#quantity').on('input change', function () {
        var opt = $('#loan_product_id').find('option:selected');
        if (opt.val()) {
            var unitPrice = parseFloat(opt.data('price') || 0);
            var qty = Math.max(1, parseFloat($(this).val() || 1));
            if (unitPrice > 0) {
                $('#total_price').val((unitPrice * qty).toFixed(2));
            }
        }
        manualMonthlyOverride = false;
        recalculateInstallment(true);
    });

    $('#total_price, #down_payment, #term_months').on('input change', function () {
        manualMonthlyOverride = false;
        recalculateInstallment(true);
    });

    $('#monthly_payment').on('input', function () {
        manualMonthlyOverride = true;
    });

    $('#first_due_date').on('change', function () {
        var val = $(this).val();
        if (!val) return;
        var parts = val.split('-');
        if (parts.length === 3) {
            var d = parseInt(parts[2], 10);
            if (d >= 1 && d <= 31) {
                $('#payment_day').val(d);
            }
        }
    });

    $('input[name="payment_method"]').on('change', function () {
        if ($(this).val() === 'other') {
            $('#payment_method_other').show().focus();
        } else {
            $('#payment_method_other').hide();
        }
    });

    $('.security-term-radio').on('change', function () {
        $('.spr-radio-card').removeClass('active');
        $(this).closest('.spr-radio-card').addClass('active');
    });

    $('#clearSecurityTermBtn').on('click', function () {
        $('.security-term-radio').prop('checked', false);
        $('.spr-radio-card').removeClass('active');
    });

    $('#applicant_signature_name').on('input', function () {
        $(this).data('autoFilled', false);
    });

    initHrStaffSelect2();
    recalculateInstallment(false);
})(jQuery);
</script>
@endsection
