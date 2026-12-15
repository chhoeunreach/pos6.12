@php
    $isKhmer = $isKhmer ?? session('user.language', config('app.locale')) === 'km';
    $text = fn ($en, $km) => $isKhmer ? $km : $en;
    $groupLabels = [
        'all' => $text('All Installments', 'កម្ចីទាំងអស់'),
        'registered' => $text('Registered Installments', 'អតិថិជនចុះឈ្មោះរំលស់'),
        'generalPaid' => $text('General Installments Paid', 'អតិថិជនរំលស់បានបង់ទូរទៅ'),
        'paidOff' => $text('Settled / Fully Paid-Off', 'អតិថិជនរំលស់បានបង់ផ្ដាច់'),
        'active' => $text('Active / Ongoing Installments', 'អតិថិជនរំលស់កំពុងដំណើរការ'),
        'badDebt' => $text('Defaulted / Bad Debt', 'អតិថិជនរំលស់ខូច'),
    ];
    $groupTitle = $groupLabels[$group] ?? $groupLabels['all'];
    $money = fn ($value) => '$'.number_format((float) $value, 2);
    $canEditLoan = auth()->user() && auth()->user()->can('loan_management.edit');
    $canLinkTelegram = $canEditLoan && \Illuminate\Support\Facades\Route::has('loan-management.customers.telegram.link');
    $monthNames = $isKhmer
        ? [1 => 'មករា', 'កុម្ភៈ', 'មីនា', 'មេសា', 'ឧសភា', 'មិថុនា', 'កក្កដា', 'សីហា', 'កញ្ញា', 'តុលា', 'វិច្ឆិកា', 'ធ្នូ']
        : [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    $selectedMonth = (int) ($filters['month'] ?? 0);
    // Rows are sent as data, and DataTables draws only the visible page: a year can hold thousands of loans.
    $rows = $loans->map(fn ($loan) => [
        'id' => (int) $loan->id,
        'number' => (string) ($loan->loan_number ?: 'Installment #'.$loan->id),
        'date' => $loan->loan_date ? substr((string) $loan->loan_date, 0, 10) : '',
        'customer' => (string) $loan->customer_name,
        'phone' => (string) $loan->customer_phone,
        'location' => (string) $loan->location_name,
        'invoice' => (string) ($loan->source_invoice_no ?? ''),
        'principal' => (float) $loan->principal_amount,
        'paid' => (float) $loan->paid_amount,
        'balance' => (float) $loan->balance_amount,
        'status' => strtolower((string) ($loan->status ?: 'pending')),
        'customer_id' => (int) $loan->customer_id,
        'telegram' => ! empty($loan->telegram_chat_id),
    ])->values();
    $pageConfig = [
        'canEdit' => (bool) $canEditLoan,
        'canExport' => (bool) (auth()->user() && auth()->user()->can('view_export_buttons')),
        'isKhmer' => (bool) $isKhmer,
        'title' => $groupTitle.' - '.$year.($selectedMonth ? ' - '.$monthNames[$selectedMonth] : ''),
        'reportSearch' => (string) $filters['search'],
        // 987654321 stands for the loan / customer id, filled in per row.
        'urls' => [
            'view' => route('loan-management.loans.view', 987654321),
            'edit' => $canEditLoan ? route('loan-management.loans.edit', ['loan' => 987654321, '_lm_modal' => 1]) : '',
            'telegram' => $canLinkTelegram ? route('loan-management.customers.telegram.link', 987654321) : '',
        ],
        'words' => [
            'all' => $text('All', 'ទាំងអស់'),
            'edit' => $text('Edit', 'កែ'),
            'view' => $text('View', 'មើល'),
            'connect' => $text('Connect Telegram', 'ភ្ជាប់ Telegram'),
            'connected' => $text('Telegram Connected', 'បានភ្ជាប់ Telegram'),
            'customer' => $text('Customer', 'អតិថិជន'),
            'copy' => $text('Copy', 'ចម្លង'),
            'csv' => $text('Export CSV', 'នាំចេញ CSV'),
            'excel' => $text('Export Excel', 'នាំចេញ Excel'),
            'print' => $text('Print', 'បោះពុម្ព'),
            'columns' => $text('Column visibility', 'បង្ហាញ/លាក់ជួរឈរ'),
            'pdf' => $text('Export PDF', 'នាំចេញ PDF'),
            'portrait' => $text('Portrait', 'បញ្ឈរ'),
            'landscape' => $text('Landscape', 'ផ្ដេក'),
            'total' => $text('Total', 'សរុប'),
            'popup' => $text('Please allow pop-ups to print.', 'សូមអនុញ្ញាត pop-up ដើម្បីបោះពុម្ព។'),
        ],
        'language' => [
            'search' => '',
            'buttons' => [
                'copyTitle' => $text('Copied', 'បានចម្លង'),
                'copySuccess' => ['_' => $text('%d rows', '%d ជួរ'), 1 => $text('1 row', '1 ជួរ')],
            ],
            'searchPlaceholder' => $text('Search ...', 'ស្វែងរក ...'),
            'lengthMenu' => $text('Show _MENU_ entries', 'បង្ហាញ _MENU_ ជួរ'),
            'info' => $text('_START_–_END_ of _TOTAL_ rows', '_START_–_END_ ក្នុងចំណោម _TOTAL_ ជួរ'),
            'infoEmpty' => $text('0 rows', '0 ជួរ'),
            'infoFiltered' => $text('(filtered from _MAX_)', '(ចម្រោះពី _MAX_)'),
            'emptyTable' => $text('No loans found for this selection.', 'រកមិនឃើញកម្ចីសម្រាប់ជម្រើសនេះទេ។'),
            'zeroRecords' => $text('No loans match the filters.', 'រកមិនឃើញកម្ចីដែលត្រូវនឹងការចម្រោះទេ។'),
            'paginate' => ['previous' => '‹', 'next' => '›'],
        ],
    ];
@endphp
<!doctype html>
<html lang="{{ $isKhmer ? 'km' : 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $groupTitle }} - {{ $year }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Kantumruy+Pro:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/font-awesome@4.7.0/css/font-awesome.min.css">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #eef3f8;
            color: #111827;
            font-family: Arial, sans-serif;
        }
        html[lang="km"] body,
        html[lang="km"] button,
        html[lang="km"] input,
        html[lang="km"] select {
            font-family: 'Kantumruy Pro', 'Noto Sans Khmer', 'Khmer OS Battambang', Arial, sans-serif;
        }
        .page {
            width: 100%;
            padding: 14px;
        }
        .header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 16px 16px 8px;
        }
        .title {
            margin: 0;
            font-size: 18px;
            font-weight: 800;
            line-height: 1.25;
            color: #0f172a;
        }
        .meta {
            margin-top: 4px;
            font-size: 12px;
            font-weight: 700;
            color: #64748b;
        }
        .actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 32px;
            padding: 0 12px;
            border-radius: 7px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #334155;
            text-decoration: none;
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
        }
        .btn-primary {
            border-color: #1d4ed8;
            background: #1d4ed8;
            color: #fff;
        }
        .btn-success {
            border-color: #047857;
            background: #047857;
            color: #fff;
        }
        table {
            width: max-content;
            min-width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }
        th {
            position: sticky;
            top: 0;
            z-index: 2;
            padding: 10px 9px;
            background: #172033;
            color: #fff;
            border-right: 1px solid rgba(255, 255, 255, .12);
            font-size: 11px;
            font-weight: 800;
            text-align: left;
            white-space: nowrap;
        }
        td {
            padding: 8px 9px;
            border-right: 1px solid #e5ebf3;
            border-bottom: 1px solid #edf2f7;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            vertical-align: middle;
        }
        tbody tr:nth-child(even) td { background: #fbfdff; }
        tbody tr.loan-row:hover td { background: #edf7ff; }
        tbody tr.loan-row.is-open td {
            background: #eaf4ff;
            border-bottom-color: #c9def5;
        }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .center { text-align: center; }
        .loan-link {
            color: #1d4ed8;
            font-weight: 800;
            text-decoration: none;
        }
        .status {
            display: inline-flex;
            align-items: center;
            min-height: 22px;
            padding: 2px 8px;
            border-radius: 999px;
            background: #e2e8f0;
            color: #334155;
            font-size: 11px;
            font-weight: 800;
            text-transform: capitalize;
        }
        .status.completed,
        .status.closed,
        .status.paid,
        .status.paid_off {
            background: #dcfce7;
            color: #166534;
        }
        .status.active,
        .status.approved {
            background: #dbeafe;
            color: #1e40af;
        }
        .status.defaulted,
        .status.rejected,
        .status.cancelled {
            background: #ffe4e6;
            color: #9f1239;
        }
        .empty {
            padding: 36px;
            text-align: center;
            color: #64748b;
            font-weight: 700;
        }
        .row-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .edit-toggle {
            border: 0;
            background: transparent;
            color: #047857;
            font-size: 12px;
            font-weight: 900;
            cursor: pointer;
            padding: 0;
        }
        .telegram-toggle {
            border: 0;
            background: transparent;
            color: #0f766e;
            font-size: 12px;
            font-weight: 900;
            cursor: pointer;
            padding: 0;
        }
        .telegram-link-modal {
            position: fixed;
            inset: 0;
            z-index: 1001;
            display: none;
            align-items: center;
            justify-content: center;
            background: rgba(15, 23, 42, .62);
            padding: 14px;
        }
        .telegram-link-modal.is-open { display: flex; }
        .telegram-link-dialog {
            width: min(420px, 100%);
            overflow: hidden;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 24px 80px rgba(15, 23, 42, .35);
        }
        .telegram-link-head,
        .telegram-link-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px;
            border-bottom: 1px solid #dbe4ef;
            background: #f8fafc;
        }
        .telegram-link-foot {
            justify-content: flex-end;
            border-top: 1px solid #dbe4ef;
            border-bottom: 0;
        }
        .telegram-link-title {
            color: #0f172a;
            font-size: 14px;
            font-weight: 900;
        }
        .telegram-link-body {
            padding: 16px;
            text-align: center;
        }
        .telegram-link-body p {
            margin: 0 0 12px;
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.5;
        }
        .telegram-link-body img {
            width: 220px;
            height: 220px;
            max-width: 100%;
            margin-bottom: 12px;
            padding: 8px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            background: #fff;
        }
        .telegram-link-body input {
            width: 100%;
            height: 34px;
            padding: 0 8px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            color: #0f172a;
            font-size: 12px;
            font-weight: 700;
            text-align: center;
        }
        .telegram-link-expiry {
            margin-top: 8px;
            color: #64748b;
            font-size: 11px;
            font-weight: 800;
        }
        .full-edit-modal {
            position: fixed;
            inset: 0;
            z-index: 1000;
            display: none;
            background: rgba(15, 23, 42, .62);
            padding: 14px;
        }
        .full-edit-modal.is-open {
            display: flex;
        }
        .full-edit-dialog {
            display: flex;
            flex-direction: column;
            width: 100%;
            height: 100%;
            overflow: hidden;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 24px 80px rgba(15, 23, 42, .35);
        }
        .full-edit-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 12px;
            border-bottom: 1px solid #dbe4ef;
            background: #f8fafc;
        }
        .full-edit-title {
            color: #0f172a;
            font-size: 14px;
            font-weight: 900;
        }
        .full-edit-close {
            height: 30px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: #fff;
            color: #334155;
            padding: 0 12px;
            font-size: 12px;
            font-weight: 900;
            cursor: pointer;
        }
        .full-edit-frame {
            width: 100%;
            height: 100%;
            border: 0;
            background: #f4f7fb;
        }
        .card {
            margin-bottom: 14px;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 2px 6px rgba(15, 23, 42, .07);
        }
        .filter-card summary {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            padding: 14px 16px;
            color: #3c8dbc;
            font-size: 17px;
            font-weight: 600;
            cursor: pointer;
            list-style: none;
        }
        .filter-card summary::-webkit-details-marker { display: none; }
        .filter-active { color: #b45309; font-size: 12px; font-weight: 700; }
        .filters {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 10px;
            padding: 4px 16px 16px;
        }
        .filters label {
            display: block;
            margin-bottom: 4px;
            color: #475569;
            font-size: 11px;
            font-weight: 800;
        }
        .filters select,
        .dataTables_filter input,
        .dataTables_length select {
            height: 34px;
            padding: 0 8px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            background: #fff;
            color: #0f172a;
            font-size: 12px;
            font-weight: 700;
        }
        .filters select { min-width: 130px; max-width: 260px; }
        .filters .btn { height: 34px; }
        .table-scroll { max-height: 72vh; overflow: auto; }
        .table-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 8px 12px;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }
        .dt-buttons { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; }
        .dt-button-wrap { position: relative; }
        .dt-buttons button.dt-button {
            height: 28px;
            padding: 0 11px;
            border: 1px solid #94a3b8;
            border-radius: 9px;
            background: #fff;
            color: #64748b;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
            cursor: pointer;
        }
        .dt-buttons button.dt-button:hover { border-color: #334155; background: #334155; color: #fff; }
        .dt-buttons .dt-button-down-arrow { display: none; }
        .dt-button-collection {
            position: absolute;
            z-index: 20;
            min-width: 170px;
            padding: 6px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            background: #fff;
            box-shadow: 0 12px 28px rgba(15, 23, 42, .18);
        }
        .dt-button-collection button.dt-button { display: block; width: 100%; margin: 2px 0; border-color: transparent; text-align: left; }
        .dt-button-collection button.buttons-columnVisibility::before { content: '\2610'; margin-right: 7px; }
        .dt-button-collection button.buttons-columnVisibility.dt-button-active::before { content: '\2611'; }
        .dt-button-background { position: fixed; inset: 0; z-index: 10; }
        .dt-button-info {
            position: fixed;
            top: 40%;
            left: 50%;
            z-index: 30;
            padding: 14px 24px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 12px 28px rgba(15, 23, 42, .25);
            text-align: center;
            transform: translate(-50%, -50%);
        }
        .dt-button-info h2 { margin: 0 0 4px; font-size: 15px; }
        .paginate_button {
            display: inline-block;
            min-width: 30px;
            margin-left: 4px;
            padding: 5px 9px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #fff;
            color: #334155;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
        }
        .paginate_button.current { border-color: #1d4ed8; background: #1d4ed8; color: #fff; }
        .paginate_button.disabled { opacity: .45; cursor: default; }
        th.sorting, th.sorting_asc, th.sorting_desc { cursor: pointer; }
        th.sorting::after { content: ' \2195'; opacity: .45; }
        th.sorting_asc::after { content: ' \2191'; }
        th.sorting_desc::after { content: ' \2193'; }
        th.num { text-align: right; }
        th.center { text-align: center; }
        td.dataTables_empty { padding: 36px; text-align: center; color: #64748b; }
        @media (max-width: 767px) {
            .page { padding: 8px; }
            .header { align-items: flex-start; flex-direction: column; }
        }
    </style>
</head>
<body>
    <main class="page">
        <details class="card filter-card" id="filterCard">
            <summary>
                <i class="fa fa-filter" aria-hidden="true"></i> {{ $text('Filters', 'តម្រង') }}
                <span class="filter-active" id="filterActive"></span>
            </summary>
            <form class="filters" id="detailFilters" method="GET" action="{{ route('loan-management.admin-loan.details') }}">
                {{-- Kept so a filter change stays inside the report's period and "Back" returns to it. --}}
                @foreach(['start_year', 'end_year', 'date_from', 'date_to', 'search'] as $keep)
                    @if(is_scalar(request($keep)) && (string) request($keep) !== '')
                        <input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">
                    @endif
                @endforeach
                <div>
                    <label for="filterYear">{{ $text('Year', 'ឆ្នាំ') }}</label>
                    <select name="year" id="filterYear" data-reload>
                        @foreach($years as $option)
                            <option value="{{ $option }}" @selected($option === $year)>{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filterMonth">{{ $text('Month', 'ខែ') }}</label>
                    <select name="month" id="filterMonth" data-reload>
                        <option value="">{{ $text('All Months', 'គ្រប់ខែ') }}</option>
                        @foreach($monthNames as $number => $name)
                            <option value="{{ $number }}" @selected($number === $selectedMonth)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filterGroup">{{ $text('Group', 'ក្រុម') }}</label>
                    <select name="group" id="filterGroup" data-reload>
                        @foreach($groupLabels as $key => $label)
                            <option value="{{ $key }}" @selected($key === $group)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filterLocation">{{ $text('Location', 'សាខា') }}</label>
                    <select name="location_id" id="filterLocation" data-reload>
                        <option value="">{{ $text('All Locations', 'សាខាទាំងអស់') }}</option>
                        @foreach($locations as $id => $name)
                            <option value="{{ $id }}" @selected((string) $filters['location_id'] === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filterStatus">{{ $text('Status', 'ស្ថានភាព') }}</label>
                    <select id="filterStatus">
                        <option value="">{{ $text('All Statuses', 'ស្ថានភាពទាំងអស់') }}</option>
                        @foreach($rows->pluck('status')->unique()->sort() as $status)
                            <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                        @endforeach
                    </select>
                </div>
                <a class="btn" href="{{ route('loan-management.admin-loan.details', ['year' => $year, 'group' => 'all', 'date_from' => $year.'-01-01', 'date_to' => $year.'-12-31']) }}">{{ $text('Reset', 'កំណត់ឡើងវិញ') }}</a>
            </form>
        </details>

        <section class="card">
            <div class="header">
                <div>
                    <h1 class="title">{{ $groupTitle }} - {{ $year }}</h1>
                    <div class="meta">
                        {{ $text('Showing full loan data from Admin Installment table', 'បង្ហាញទិន្នន័យកម្ចីពេញពីតារាងរដ្ឋបាលកម្ចីរំលស់') }}
                        · {{ number_format($loans->count()) }} {{ $text('records', 'ជួរ') }}
                        @if(($total ?? 0) > $loans->count())
                            <strong style="color:#b45309">· {{ $text('showing the newest '.number_format($loans->count()).' of '.number_format($total).'. Choose a month to see the rest.', 'បង្ហាញ '.number_format($loans->count()).' ថ្មីបំផុត ក្នុងចំណោម '.number_format($total).'។ សូមជ្រើសខែ ដើម្បីមើលផ្សេងទៀត។') }}</strong>
                        @endif
                    </div>
                </div>
                <div class="actions">
                    @if($group === 'active')
                        <a class="btn btn-success" href="{{ route('loan-management.export.download', ['type' => 'full_loan_update', 'date_from' => $year.'-01-01', 'date_to' => $year.'-12-31', 'status' => 'active']) }}">{{ $text('Export Full Update', 'នាំចេញកែទិន្នន័យពេញ') }}</a>
                        <a class="btn btn-success" href="{{ route('loan-management.export.download', ['type' => 'active_loans', 'date_from' => $year.'-01-01', 'date_to' => $year.'-12-31']) }}">{{ $text('Export Active/Ongoing', 'នាំចេញកំពុងដំណើរការ') }}</a>
                        <a class="btn" href="{{ route('loan-management.export.download', ['type' => 'active_loan_deposit_template', 'date_from' => $year.'-01-01', 'date_to' => $year.'-12-31']) }}">{{ $text('Export Deposit Fill Rows', 'នាំចេញជួរប្រាក់កក់') }}</a>
                        <a class="btn" href="{{ route('loan-management.export.download', ['type' => 'active_loan_schedule_template', 'date_from' => $year.'-01-01', 'date_to' => $year.'-12-31']) }}">{{ $text('Export Schedule Fill Rows', 'នាំចេញជួរកាលវិភាគបង់') }}</a>
                        <a class="btn btn-primary" href="{{ route('loan-management.import.index', ['type' => 'active_loans']) }}" target="_blank">{{ $text('Import Active/Ongoing', 'នាំចូលកំពុងដំណើរការ') }}</a>
                    @endif
                    <a class="btn" href="{{ route('loan-management.admin-loan', request()->only(['start_year', 'end_year', 'location_id', 'search'])) }}">{{ $text('Back to Admin Installment', 'ត្រឡប់ទៅរដ្ឋបាលកម្ចីរំលស់') }}</a>
                    <a class="btn" href="{{ route('loan-management.loans') }}" target="_blank">{{ $text('Open Installment List', 'បើកបញ្ជីកម្ចី') }}</a>
                </div>
            </div>
            <table id="detailTable">
                <thead>
                    <tr>
                        <th class="center">#</th>
                        <th>{{ $text('Installment #', 'លេខកម្ចី') }}</th>
                        <th>{{ $text('Date', 'កាលបរិច្ឆេទ') }}</th>
                        <th>{{ $text('Customer', 'អតិថិជន') }}</th>
                        <th>{{ $text('Phone', 'ទូរស័ព្ទ') }}</th>
                        <th>{{ $text('Location', 'សាខា') }}</th>
                        <th class="num">{{ $text('Principal', 'ប្រាក់ដើម') }}</th>
                        <th class="num">{{ $text('Paid', 'បានបង់') }}</th>
                        <th class="num">{{ $text('Balance', 'សមតុល្យ') }}</th>
                        <th>{{ $text('Status', 'ស្ថានភាព') }}</th>
                        <th>{{ $text('Action', 'សកម្មភាព') }}</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </section>
    </main>

    <div class="full-edit-modal" id="fullEditModal" aria-hidden="true">
        <div class="full-edit-dialog">
            <div class="full-edit-head">
                <div class="full-edit-title" id="fullEditTitle">{{ $text('Edit Installment', 'កែកម្ចី') }}</div>
                <button type="button" class="full-edit-close" id="fullEditClose">{{ $text('Close', 'បិទ') }}</button>
            </div>
            <iframe class="full-edit-frame" id="fullEditFrame" title="{{ $text('Edit Installment', 'កែកម្ចី') }}"></iframe>
        </div>
    </div>

    <div class="telegram-link-modal" id="telegramLinkModal" aria-hidden="true">
        <div class="telegram-link-dialog" role="dialog" aria-modal="true" aria-labelledby="telegramLinkTitle">
            <div class="telegram-link-head">
                <div class="telegram-link-title" id="telegramLinkTitle">{{ $text('Connect Telegram', 'ភ្ជាប់ Telegram') }}</div>
                <button type="button" class="full-edit-close" id="telegramLinkClose">{{ $text('Close', 'បិទ') }}</button>
            </div>
            <div class="telegram-link-body" id="telegramLinkBody"></div>
            <div class="telegram-link-foot">
                <button type="button" class="btn" id="telegramLinkFootClose">{{ $text('Close', 'បិទ') }}</button>
                <a class="btn btn-primary" href="#" target="_blank" rel="noopener" id="telegramLinkOpen">{{ $text('Open Link', 'បើកតំណ') }}</a>
            </div>
        </div>
    </div>

    <script>
        (function () {
            var modal = document.getElementById('fullEditModal');
            var frame = document.getElementById('fullEditFrame');
            var title = document.getElementById('fullEditTitle');

            document.addEventListener('click', function (event) {
                var button = event.target.closest('[data-edit-modal-url]');
                if (!button) return;
                event.preventDefault();
                title.textContent = '{{ $text('Edit Installment', 'កែកម្ចី') }} - ' + (button.getAttribute('data-edit-modal-title') || '');
                frame.src = button.getAttribute('data-edit-modal-url');
                modal.classList.add('is-open');
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            });

            function closeFullEditModal() {
                modal.classList.remove('is-open');
                modal.setAttribute('aria-hidden', 'true');
                frame.src = 'about:blank';
                document.body.style.overflow = '';
                if (window.rememberDetailTable) window.rememberDetailTable();
                window.location.reload();
            }

            document.getElementById('fullEditClose').addEventListener('click', closeFullEditModal);
            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    closeFullEditModal();
                }
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && modal.classList.contains('is-open')) {
                    closeFullEditModal();
                }
            });
        })();
    </script>
    <script>
        (function () {
            var modal = document.getElementById('telegramLinkModal');
            var body = document.getElementById('telegramLinkBody');
            var openLink = document.getElementById('telegramLinkOpen');
            var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            function escapeHtml(value) {
                return String(value || '').replace(/[&<>"']/g, function (char) {
                    return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[char];
                });
            }

            function closeTelegramModal() {
                modal.classList.remove('is-open');
                modal.setAttribute('aria-hidden', 'true');
            }

            document.addEventListener('click', function (event) {
                var button = event.target.closest('[data-telegram-link-url]');
                if (!button) return;
                event.preventDefault();

                button.disabled = true;
                fetch(button.getAttribute('data-telegram-link-url'), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: '{}'
                })
                    .then(function (response) {
                        return response.json().then(function (json) {
                            if (!response.ok) {
                                throw new Error(json.message || 'Unable to create Telegram link.');
                            }
                            return json;
                        });
                    })
                    .then(function (json) {
                        var link = json.link || '';
                        var expires = json.expires_at ? new Date(json.expires_at) : null;
                        var qrUrl = link ? 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' + encodeURIComponent(link) : '';
                        var customer = button.getAttribute('data-telegram-customer') || '{{ $text('customer', 'អតិថិជន') }}';
                        body.innerHTML =
                            '<p>{{ $text('Share this link with', 'ចែករំលែកតំណនេះទៅ') }} ' + escapeHtml(customer) + '. {{ $text('Valid for a limited time and can only be used once.', 'មានសុពលភាពក្នុងរយៈពេលកំណត់ និងប្រើបានតែម្តង។') }}</p>' +
                            (qrUrl ? '<img src="' + qrUrl + '" alt="Telegram QR code">' : '') +
                            '<input readonly value="' + escapeHtml(link) + '">' +
                            (expires ? '<div class="telegram-link-expiry">{{ $text('Expires', 'ផុតកំណត់') }}: ' + escapeHtml(expires.toLocaleString()) + '</div>' : '');
                        openLink.href = link || '#';
                        modal.classList.add('is-open');
                        modal.setAttribute('aria-hidden', 'false');
                    })
                    .catch(function (error) {
                        alert(error.message || 'Unable to create Telegram link.');
                    })
                    .finally(function () {
                        button.disabled = false;
                    });
            });

            document.getElementById('telegramLinkClose').addEventListener('click', closeTelegramModal);
            document.getElementById('telegramLinkFootClose').addEventListener('click', closeTelegramModal);
            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    closeTelegramModal();
                }
            });
        })();
    </script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.colVis.min.js"></script>
    <script>
        (function ($) {
            var rows = @json($rows);
            var page = @json($pageConfig);
            var canEdit = page.canEdit;
            var urls = page.urls;
            var words = page.words;
            var stateKey = 'adminLoanDetail:' + window.location.search;

            function esc(value) {
                return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
                    return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[c];
                });
            }
            function url(name, id) { return esc(urls[name].replace('987654321', id)); }
            // Search values are escaped too: DataTables puts any that contain "&" through innerHTML.
            function textCell(value, type) {
                if (type === 'display') return esc(value) || '-';
                if (type === 'export') return safeExport(value);
                return type === 'filter' ? esc(value) : value;
            }
            // A spreadsheet runs text that starts like a formula; a quote in front keeps it text.
            function safeExport(value) { return /^[=@+\-](?![\d\s]*$)/.test(value) ? "'" + value : value; }
            function money(value, type) {
                return type === 'display'
                    ? '$' + Number(value).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})
                    : value;
            }
            function actions(row) {
                var html = '<div class="row-actions">';
                if (canEdit) {
                    html += '<button type="button" class="edit-toggle" data-edit-modal-url="' + url('edit', row.id) + '" data-edit-modal-title="' + esc(row.number) + '">' + esc(words.edit) + '</button>';
                    @if($canLinkTelegram)
                    if (row.customer_id) {
                        html += row.telegram
                            ? '<button type="button" class="telegram-toggle" disabled style="color:#64748b;cursor:not-allowed;">' + esc(words.connected) + '</button>'
                            : '<button type="button" class="telegram-toggle" data-telegram-link-url="' + url('telegram', row.customer_id) + '" data-telegram-customer="' + esc(row.customer || words.customer) + '">' + esc(words.connect) + '</button>';
                    }
                    @endif
                }
                return html + '<a class="loan-link" href="' + url('view', row.id) + '" target="_blank">' + esc(words.view) + '</a></div>';
            }

            // Filters that change which loans are loaded reload the page.
            var form = document.getElementById('detailFilters');
            $(form).on('submit', function (event) { event.preventDefault(); });
            $(form).on('change', '[data-reload]', function () {
                if (this.name === 'year') {
                    // The report's period may not cover the chosen year: show that whole year.
                    $(form).find('[name=date_from], [name=date_to]').remove();
                    $('<input type="hidden" name="date_from">').val(this.value + '-01-01').appendTo(form);
                    $('<input type="hidden" name="date_to">').val(this.value + '-12-31').appendTo(form);
                }
                form.submit();
            });

            // Put back the search, sorting and page after the edit window reloads this list.
            var saved = null;
            try {
                saved = JSON.parse(sessionStorage.getItem(stateKey) || 'null');
                sessionStorage.removeItem(stateKey);
            } catch (e) { saved = null; }

            var $status = $('#filterStatus');
            if (saved) {
                $status.val(saved.status);
                if ($status.val() === null) { // the edit moved the last loan out of this status
                    $('<option>').val(saved.status).text(saved.status).appendTo($status);
                    $status.val(saved.status);
                }
            }

            // The filter card stays open or closed across reloads, and shows what is filtered when closed.
            var card = document.getElementById('filterCard');
            try { card.open = sessionStorage.getItem('adminLoanDetailFilters') === '1'; } catch (e) { /* stays closed */ }
            card.addEventListener('toggle', function () {
                try { sessionStorage.setItem('adminLoanDetailFilters', card.open ? '1' : '0'); } catch (e) { /* not remembered */ }
            });
            function activeFilters() {
                var parts = $('#filterMonth, #filterLocation, #filterStatus').toArray()
                    .filter(function (select) { return select.value; })
                    .map(function (select) { return select.options[select.selectedIndex].text.trim(); });
                if (page.reportSearch) parts.push('"' + page.reportSearch + '"');
                return parts;
            }
            function showActiveFilters() { document.getElementById('filterActive').textContent = activeFilters().join(' · '); }
            showActiveFilters();

            // Print and PDF use the browser's own printing, which draws Khmer correctly ("Save as PDF").
            function printTable(table, orientation) {
                var win = window.open('', '_blank');
                if (!win) { alert(words.popup); return; }
                var columns = table.columns(':visible:not(.no-export)').indexes().toArray();
                var indexes = table.rows({search: 'applied', order: 'applied'}).indexes().toArray();
                var sums = {};
                var body = indexes.map(function (r, i) {
                    var data = table.row(r).data();
                    return '<tr><td>' + (i + 1) + '</td>' + columns.map(function (c) {
                        var key = table.settings()[0].aoColumns[c].data;
                        var isMoney = ['principal', 'paid', 'balance'].indexOf(key) !== -1;
                        if (isMoney) sums[c] = (sums[c] || 0) + Number(data[key]);
                        return isMoney ? '<td class="num">' + money(data[key], 'display') + '</td>' : '<td>' + esc(data[key]) + '</td>';
                    }).join('') + '</tr>';
                }).join('');
                var head = '<th>#</th>' + columns.map(function (c) { return '<th>' + esc($(table.column(c).header()).text()) + '</th>'; }).join('');
                var foot = '<td>' + esc(words.total) + '</td>' + columns.map(function (c) {
                    return '<td class="num">' + (c in sums ? money(sums[c], 'display') : '') + '</td>';
                }).join('');
                var notes = activeFilters();
                if (table.search()) notes.push('"' + table.search() + '"');
                win.document.write('<!doctype html><html lang="' + (page.isKhmer ? 'km' : 'en') + '"><head><meta charset="utf-8"><title>' + esc(page.title) + '</title>' +
                    '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Kantumruy+Pro:wght@400;700&display=swap">' +
                    '<style>@page{size:A4 ' + orientation + ';margin:10mm}body{font:10px "Kantumruy Pro","Khmer OS Battambang",Arial,sans-serif;color:#111}' +
                    'h1{font-size:15px;margin:0 0 2px}p{margin:0 0 8px;color:#555}table{width:100%;border-collapse:collapse}thead{display:table-header-group}' +
                    'th,td{border:1px solid #bbb;padding:3px 5px;text-align:left}th{background:#eee}tr{break-inside:avoid}.num{text-align:right;white-space:nowrap}.sum td{font-weight:700;background:#f5f5f5}</style></head><body>' +
                    '<h1>' + esc(page.title) + '</h1><p>' + esc(notes.concat(String(indexes.length)).join(' · ')) + '</p>' +
                    '<table><thead><tr>' + head + '</tr></thead><tbody>' + body + '<tr class="sum">' + foot + '</tr></tbody></table></body></html>');
                win.document.close();
                var printed = false;
                function go() {
                    if (printed || win.closed) return;
                    printed = true;
                    win.focus();
                    win.print();
                }
                function whenReady() { win.document.fonts.ready.then(go); }
                if (win.document.readyState === 'complete') whenReady(); else win.addEventListener('load', whenReady);
                setTimeout(go, 5000); // slow or blocked font
            }

            function label(icon, text) { return '<i class="fa ' + icon + '" aria-hidden="true"></i> ' + esc(text); }
            // Every row that matches the filters is exported, not only the page on screen.
            var exportOptions = {
                columns: ':visible:not(.no-export)', orthogonal: 'export', stripHtml: false, decodeEntities: false,
                format: {header: function (html, index, th) { return $(th).text(); }}
            };
            var filename = page.title.replace(/[\\/:*?"<>|]+/g, '-');
            var buttons = !page.canExport ? [] : [
                {extend: 'copyHtml5', text: label('fa-files-o', words.copy), title: null, exportOptions: exportOptions},
                {extend: 'csvHtml5', text: label('fa-file-text-o', words.csv), filename: filename, bom: true, exportOptions: exportOptions},
                {extend: 'excelHtml5', text: label('fa-file-excel-o', words.excel), filename: filename, title: page.title.replace(/[<>&]/g, ' '), exportOptions: exportOptions},
                {text: label('fa-print', words.print), action: function (e, dt) { printTable(dt, 'landscape'); }}
            ];
            buttons.push({extend: 'colvis', text: label('fa-columns', words.columns), columns: ':not(.no-export)'});
            if (page.canExport) {
                buttons.push({
                    extend: 'collection', text: label('fa-file-pdf-o', words.pdf) + ' <i class="fa fa-caret-down" aria-hidden="true"></i>', autoClose: true,
                    buttons: [
                        {text: esc(words.portrait), action: function (e, dt) { printTable(dt, 'portrait'); }},
                        {text: esc(words.landscape), action: function (e, dt) { printTable(dt, 'landscape'); }}
                    ]
                });
            }

            $.fn.dataTable.ext.search.push(function (settings, data, index, row) {
                return !$status.val() || row.status === $status.val();
            });

            var table = $('#detailTable').DataTable({
                data: rows,
                deferRender: true,
                autoWidth: false,
                order: saved ? saved.order : [[2, 'desc']],
                pageLength: saved ? saved.length : 50,
                displayStart: saved ? saved.start : 0,
                lengthMenu: [[25, 50, 100, 500, -1], [25, 50, 100, 500, page.words.all]],
                search: {search: saved ? saved.text : ''},
                buttons: buttons,
                dom: '<"table-bar"lBf><"table-scroll"t><"table-bar"ip>',
                language: page.language,
                columns: [
                    {data: null, orderable: false, searchable: false, className: 'center no-export', defaultContent: ''},
                    {data: 'number', render: function (value, type, row) {
                        if (type === 'display') return '<a class="loan-link" href="' + url('view', row.id) + '" target="_blank">' + esc(value) + '</a>';
                        return type === 'filter' ? esc(value + ' ' + row.invoice) : textCell(value, type);
                    }},
                    {data: 'date', render: textCell},
                    {data: 'customer', render: textCell},
                    {data: 'phone', render: function (value, type) {
                        return type === 'filter' ? esc(value + ' 0' + value.replace(/\D/g, '').replace(/^0+/, '')) : textCell(value, type);
                    }},
                    {data: 'location', render: textCell},
                    {data: 'principal', type: 'num', className: 'num', searchable: false, render: money},
                    {data: 'paid', type: 'num', className: 'num', searchable: false, render: money},
                    {data: 'balance', type: 'num', className: 'num', searchable: false, render: money},
                    {data: 'status', render: function (value, type) {
                        return type === 'display' ? '<span class="status ' + esc(value) + '">' + esc(value) + '</span>' : textCell(value, type);
                    }},
                    {data: null, orderable: false, searchable: false, className: 'no-export', render: function (value, type, row) { return type === 'display' ? actions(row) : ''; }}
                ],
                createdRow: function (tr) { tr.className += ' loan-row'; },
                drawCallback: function () {
                    var api = this.api();
                    var start = api.page.info().start;
                    api.column(0, {page: 'current'}).nodes().each(function (cell, i) { cell.textContent = start + i + 1; });
                }
            });

            if (saved) {
                saved.visible.forEach(function (visible, i) { if (!visible) table.column(i).visible(false); });
            }
            $status.on('change', function () { showActiveFilters(); table.draw(); });

            window.rememberDetailTable = function () {
                var info = table.page.info();
                try {
                    sessionStorage.setItem(stateKey, JSON.stringify({
                        text: table.search(), visible: table.columns().visible().toArray(), status: $status.val(), order: table.order(), start: info.start, length: info.length
                    }));
                } catch (e) { /* private mode: the list just opens unfiltered */ }
            };
        })(jQuery);
    </script>
</body>
</html>
