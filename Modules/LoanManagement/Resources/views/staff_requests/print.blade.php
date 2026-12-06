<!DOCTYPE html>
<html lang="km">
<head>
    <meta charset="utf-8">
    <title>Staff Purchase &amp; Installment Request - {{ $staffRequest->request_no }}</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Kantumruy+Pro:wght@400;600;700;800&display=swap">
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 12mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Kantumruy Pro', Arial, sans-serif;
            color: #0f172a;
            margin: 0;
            padding: 0;
            font-size: 9.5pt;
            line-height: 1.45;
            background: #e2e8f0;
        }
        .no-print-bar {
            max-width: 210mm;
            margin: 10px auto 0 auto;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .btn-print {
            background: #1e3a8a;
            color: #fff;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 700;
            cursor: pointer;
            font-family: inherit;
        }
        .btn-back {
            background: #fff;
            color: #0f172a;
            border: 1px solid #cbd5e1;
            padding: 8px 14px;
            border-radius: 6px;
            font-weight: 600;
            text-decoration: none;
        }
        .sheet {
            width: 100%;
            max-width: 210mm;
            min-height: 280mm;
            margin: 8px auto 16px auto;
            background: #fff;
            padding: 10mm 12mm;
            box-shadow: 0 8px 25px rgba(15, 23, 42, 0.12);
        }
        .doc-header {
            text-align: center;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .doc-brand {
            font-size: 12pt;
            font-weight: 800;
            letter-spacing: 0.06em;
            color: #1e3a8a;
        }
        .doc-title-en {
            font-size: 13pt;
            font-weight: 800;
            margin: 2px 0 0 0;
            color: #0f172a;
        }
        .doc-title-km {
            font-size: 10.5pt;
            font-weight: 700;
            margin: 2px 0 0 0;
            color: #334155;
        }
        table.box-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }
        table.box-table td, table.box-table th {
            border: 1px solid #334155;
            padding: 5px 8px;
            vertical-align: middle;
        }
        .sec-bar {
            background: #0f172a;
            color: #fff;
            font-weight: 700;
            font-size: 9pt;
            padding: 4px 8px;
            margin-top: 8px;
            margin-bottom: 4px;
            letter-spacing: 0.02em;
        }
        .field-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }
        .field-grid td {
            padding: 4px 6px;
            vertical-align: bottom;
            width: 50%;
        }
        .line-val {
            display: inline-block;
            border-bottom: 1px dotted #475569;
            min-width: 55%;
            padding: 0 4px;
            font-weight: 600;
        }
        .kpi-grid td {
            width: 50%;
            background: #f8fafc;
            font-size: 9pt;
        }
        .check-row {
            margin: 3px 0;
            font-size: 9pt;
        }
        .cb {
            display: inline-block;
            width: 13px;
            height: 13px;
            border: 1px solid #0f172a;
            text-align: center;
            line-height: 11px;
            font-size: 9pt;
            margin-right: 4px;
            vertical-align: middle;
            font-weight: 800;
        }
        .approval-table th, .approval-table td {
            width: 50%;
            vertical-align: top;
            padding: 6px 8px;
            font-size: 8.5pt;
        }
        .doc-footer {
            margin-top: 10px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            text-align: center;
            font-size: 8pt;
            font-weight: 700;
            color: #64748b;
            letter-spacing: 0.08em;
        }
        @media print {
            body { background: #fff; }
            .no-print-bar { display: none !important; }
            .sheet { margin: 0; padding: 0; box-shadow: none; min-height: auto; }
            .sec-bar { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .kpi-grid td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
@php
    $cb = fn (bool $checked) => '<span class="cb">' . ($checked ? '✓' : '&nbsp;') . '</span>';
    $qtyFormatted = rtrim(rtrim(number_format((float) $staffRequest->quantity, 2), '0'), '.');
@endphp

<div class="no-print-bar">
    <a href="{{ route('loan-management.staff-requests.show', $staffRequest->id) }}" class="btn-back">Back</a>
    <button type="button" class="btn-print" onclick="window.print()">Print / Save PDF</button>
</div>

<div class="sheet">
    <div class="doc-header">
        <div class="doc-brand">KNEAYERNG  |  គ្នាយើង</div>
        <div class="doc-title-en">STAFF PURCHASE &amp; INSTALLMENT REQUEST FORM</div>
        <div class="doc-title-km">ទម្រង់ស្នើសុំទិញទំនិញ និងបង់រំលស់សម្រាប់បុគ្គលិក</div>
    </div>

    <table class="box-table">
        <tr>
            <td style="width:55%;"><strong>Request No.:</strong> {{ $staffRequest->request_no }}</td>
            <td style="width:45%;"><strong>Date:</strong> {{ $staffRequest->request_date ? $staffRequest->request_date->format('d / m / Y') : '____ / ____ / ______' }}</td>
        </tr>
    </table>

    <div class="sec-bar">01. EMPLOYEE INFORMATION  |  ព័ត៌មានបុគ្គលិក</div>
    <table class="field-grid">
        <tr>
            <td>ឈ្មោះ៖ <span class="line-val">{{ $staffRequest->staff_name }}</span></td>
            <td>ID៖ <span class="line-val">{{ $staffRequest->staff_code ?: '—' }}</span></td>
        </tr>
        <tr>
            <td>តួនាទី៖ <span class="line-val">{{ $staffRequest->staff_position ?: '—' }}</span></td>
            <td>ផ្នែក៖ <span class="line-val">{{ $staffRequest->staff_department ?: '—' }}</span></td>
        </tr>
        <tr>
            <td>សាខា៖ <span class="line-val">{{ $staffRequest->staff_branch ?: '—' }}</span></td>
            <td>ថ្ងៃចូលធ្វើការ៖ <span class="line-val">{{ $staffRequest->joining_date ? $staffRequest->joining_date->format('d/m/Y') : '—' }}</span></td>
        </tr>
        <tr>
            <td>ប្រាក់ខែគោល៖ <span class="line-val">${{ number_format((float) $staffRequest->basic_salary, 2) }}</span></td>
            <td>លេខទូរស័ព្ទ៖ <span class="line-val">{{ $staffRequest->staff_phone ?: '—' }}</span></td>
        </tr>
    </table>

    <div class="sec-bar">02. PRODUCT INFORMATION  |  ព័ត៌មានទំនិញ</div>
    <table class="field-grid">
        <tr>
            <td colspan="2" style="width:100%;">ទំនិញ៖ <span class="line-val" style="min-width:85%;">{{ $staffRequest->product_name }}</span></td>
        </tr>
        <tr>
            <td colspan="2" style="width:100%;">ម៉ូដែល / Specification៖ <span class="line-val" style="min-width:74%;">{{ $staffRequest->product_model_spec ?: '—' }}</span></td>
        </tr>
        <tr>
            <td>ចំនួន៖ <span class="line-val">{{ $qtyFormatted }}</span></td>
            <td>តម្លៃសរុប៖ <span class="line-val">${{ number_format((float) $staffRequest->total_price, 2) }}</span></td>
        </tr>
    </table>

    <div class="sec-bar">03. INSTALLMENT DETAILS  |  ព័ត៌មានបង់រំលស់</div>
    <table class="box-table kpi-grid">
        <tr>
            <td><strong>Total Price / តម្លៃសរុប :</strong> ${{ number_format((float) $staffRequest->total_price, 2) }}</td>
            <td><strong>Down Payment / បង់មុន :</strong> ${{ number_format((float) $staffRequest->down_payment, 2) }}</td>
        </tr>
        <tr>
            <td><strong>Balance / នៅសល់ :</strong> ${{ number_format((float) $staffRequest->balance_amount, 2) }}</td>
            <td><strong>Term / រយៈពេល :</strong> {{ $staffRequest->term_months }} Months</td>
        </tr>
    </table>
    <table class="field-grid">
        <tr>
            <td>ប្រាក់បង់ប្រចាំខែ៖ <span class="line-val">${{ number_format((float) $staffRequest->monthly_payment, 2) }}</span></td>
            <td>ថ្ងៃបង់៖ រៀងរាល់ថ្ងៃទី <span class="line-val" style="min-width:30%;">{{ $staffRequest->payment_day ?: '____' }}</span></td>
        </tr>
        <tr>
            <td>ថ្ងៃបង់លើកដំបូង៖ <span class="line-val">{{ $staffRequest->first_due_date ? $staffRequest->first_due_date->format('d / m / Y') : '____ / ____ / ______' }}</span></td>
            <td>
                វិធីបង់៖
                {!! $cb($staffRequest->payment_method === 'cash') !!} Cash &nbsp;
                {!! $cb($staffRequest->payment_method === 'payroll_deduction') !!} Payroll Deduction &nbsp;
                {!! $cb($staffRequest->payment_method === 'other') !!} Other
                @if($staffRequest->payment_method === 'other' && $staffRequest->payment_method_other)
                    ({{ $staffRequest->payment_method_other }})
                @endif
            </td>
        </tr>
    </table>

    <div class="sec-bar">04. SECURITY TERMS  |  លក្ខខណ្ឌធានា</div>
    <div style="padding:2px 6px 6px 6px;">
        @foreach(\Modules\LoanManagement\Entities\LoanStaffRequest::SECURITY_TERMS as $code => $label)
            <div class="check-row">{!! $cb($staffRequest->security_term === $code) !!} {{ $label }}</div>
        @endforeach
    </div>

    <div class="sec-bar">05. DECLARATION  |  ការបញ្ជាក់របស់អ្នកស្នើសុំ</div>
    <div style="padding:2px 6px 6px 6px;">
        <div style="margin-bottom:8px;">ខ្ញុំសូមបញ្ជាក់ថា ព័ត៌មានខាងលើពិតជាត្រឹមត្រូវ និងយល់ព្រមគោរពតាមលក្ខខណ្ឌបង់រំលស់ដែលក្រុមហ៊ុនបានអនុម័ត។</div>
        <table class="field-grid" style="margin:0;">
            <tr>
                <td>អ្នកស្នើសុំ៖ <span class="line-val">{{ $staffRequest->applicant_signature_name ?: $staffRequest->staff_name }}</span></td>
                <td>ថ្ងៃទី៖ <span class="line-val">{{ $staffRequest->declaration_date ? $staffRequest->declaration_date->format('d / m / Y') : '____ / ____ / ______' }}</span></td>
            </tr>
        </table>
    </div>

    <div class="sec-bar">06. REVIEW &amp; APPROVAL  |  ការពិនិត្យ និងអនុម័ត</div>
    <table class="box-table approval-table">
        <tr>
            <td>
                <strong>Department Manager / ប្រធានផ្នែក</strong><br>
                {!! $cb($staffRequest->dept_manager_status === 'approved') !!} Approve &nbsp;&nbsp;
                {!! $cb($staffRequest->dept_manager_status === 'rejected') !!} Reject<br><br>
                ហត្ថលេខា៖ <span class="line-val">{{ $staffRequest->dept_manager_name ?: '' }}</span>
            </td>
            <td>
                <strong>HR / រដ្ឋបាល</strong><br>
                {!! $cb($staffRequest->hr_status === 'verified') !!} Verified<br><br>
                ហត្ថលេខា៖ <span class="line-val">{{ $staffRequest->hr_name ?: '' }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <strong>Accounting / គណនេយ្យ</strong><br>
                {!! $cb($staffRequest->accounting_status === 'verified') !!} Verified<br><br>
                ហត្ថលេខា៖ <span class="line-val">{{ $staffRequest->accounting_name ?: '' }}</span>
            </td>
            <td>
                <strong>General Manager / អគ្គនាយក</strong><br>
                {!! $cb($staffRequest->gm_status === 'approved') !!} Approved &nbsp;&nbsp;
                {!! $cb($staffRequest->gm_status === 'rejected') !!} Reject<br><br>
                ហត្ថលេខា៖ <span class="line-val">{{ $staffRequest->gm_name ?: '' }}</span>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <strong>Remarks៖</strong> {{ $staffRequest->remarks ?: '' }}
            </td>
        </tr>
    </table>

    <div class="doc-footer">INTERNAL DOCUMENT  ·  KNEAYERNG</div>
</div>
</body>
</html>
