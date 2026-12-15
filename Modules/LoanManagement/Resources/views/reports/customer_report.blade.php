@extends('loanmanagement::layouts.app')
@section('title', $isKhmer ? 'របាយការណ៍ភ្ញៀវតាមសាខា' : 'Customer Report by Branch')
@section('hide_breadcrumb', '1')

@php
    $text = fn ($en, $km) => $isKhmer ? $km : $en;
    $money = fn ($v) => number_format((float) $v, 2);
    $num = fn ($v) => number_format((int) $v);
    $t = $report['total'];
    $periods = [
        'daily' => $text('Daily', 'ប្រចាំថ្ងៃ'),
        'weekly' => $text('Weekly', 'ប្រចាំសប្តាហ៍'),
        'monthly' => $text('Monthly', 'ប្រចាំខែ'),
        'yearly' => $text('Yearly', 'ប្រចាំឆ្នាំ'),
    ];
    $isRange = $filters['period'] === 'custom';
    $rangeDays = $range['from']->diffInDays($range['to']) + 1;
    // Previous / next period (or a range of the same length) for the arrow buttons.
    $shift = function (int $dir) use ($filters, $range, $rangeDays, $branch) {
        $from = $range['from']->copy();
        $q = ['period' => $filters['period'], 'branch' => $branch];
        switch ($filters['period']) {
            case 'weekly': $q['date'] = $from->addWeeks($dir)->toDateString(); break;
            case 'monthly': $q['date'] = $from->addMonthsNoOverflow($dir)->format('Y-m'); break;
            case 'yearly': $q['date'] = $from->addYears($dir)->format('Y'); break;
            case 'custom':
                $to = $range['to']->copy();
                if ($from->day === 1 && $to->isSameDay($to->copy()->endOfMonth())) {
                    // Whole months (e.g. Nov, or Jan–Mar): move by the same number of months.
                    $months = ($to->year - $from->year) * 12 + $to->month - $from->month + 1;
                    $q['from'] = $from->addMonthsNoOverflow($dir * $months)->toDateString();
                    $q['to'] = $from->copy()->addMonthsNoOverflow($months - 1)->endOfMonth()->toDateString();
                } else {
                    $q['from'] = $from->addDays($dir * $rangeDays)->toDateString();
                    $q['to'] = $to->addDays($dir * $rangeDays)->toDateString();
                }
                break;
            default: $q['date'] = $from->addDays($dir)->toDateString();
        }

        return route('loan-management.reports.customers', array_filter($q, fn ($v) => $v !== null && $v !== ''));
    };
    $prevUrl = $shift(-1);
    $nextUrl = $range['to']->lt(\Carbon\Carbon::today()) ? $shift(1) : null;
    $dateLabels = [
        'date' => $text('Date', 'កាលបរិច្ឆេទ'),
        'weekly' => $text('Any day in the week', 'ថ្ងៃណាមួយក្នុងសប្តាហ៍'),
        'monthly' => $text('Month', 'ខែ'),
        'yearly' => $text('Year', 'ឆ្នាំ'),
    ];
    $prevTitle = $isRange ? $text('Previous '.$rangeDays.' days', $rangeDays.' ថ្ងៃមុន') : $text('Previous period', 'រយៈពេលមុន');
    $nextTitle = $isRange ? $text('Next '.$rangeDays.' days', $rangeDays.' ថ្ងៃបន្ទាប់') : $text('Next period', 'រយៈពេលបន្ទាប់');
    $periodTitle = $isRange ? $text('Date range', 'ចន្លោះកាលបរិច្ឆេទ') : ($periods[$range['period']] ?? '');
    $lists = [
        'new' => $text('New loan customers', 'ភ្ញៀវរំលស់ថ្មី'),
        'repaid' => $text('Repaying customers', 'ភ្ញៀវសងប្រាក់'),
        'active' => $text('Active', 'ភ្ញៀវកំពុងដំណើរការ'),
        'closed' => $text('Fully paid / paid off', 'ភ្ញៀវសងគ្រប់ / បង់ផ្តាច់'),
        'late' => $text('Late', 'ភ្ញៀវយឺតយ៉ាវ'),
        'bad' => $text('Bad / evading', 'ភ្ញៀវគេចវេស / ខូច'),
    ];
    $listCounts = [
        'new' => $t['new_count'], 'repaid' => $t['repay_customers'], 'active' => $t['active_count'],
        'closed' => $t['closed_count'], 'late' => $t['late1_count'] + $t['late_count'], 'bad' => $t['bad_count'],
    ];
    $lateDays = (int) config('loanmanagement.reports.late_days', 30);
    $badDays = (int) config('loanmanagement.reports.bad_days', 90);
    $query = array_filter([
        'period' => $filters['period'],
        'date' => $filters['period'] === 'custom' ? null : $filters['date'],
        'from' => $filters['period'] === 'custom' ? $filters['from'] : null,
        'to' => $filters['period'] === 'custom' ? $filters['to'] : null,
        'branch' => $filters['branch'],
    ], fn ($v) => $v !== null && $v !== '');
    $pct = fn ($v) => $v === null ? '–' : $v.'%';
    // Branches with nothing in the period and no open or closed loans only add empty lines.
    $activity = ['new_count', 'repay_count', 'down_count', 'due_count', 'active_count', 'closed_count', 'bad_count'];
    $branchRows = array_values(array_filter($report['rows'], fn ($r) => $branch !== null || array_sum(array_map(fn ($k) => (float) ($r[$k] ?? 0), $activity)) > 0));
    $hiddenBranches = count($report['rows']) - count($branchRows);
    $dateInput = ['daily' => 'date', 'weekly' => 'date', 'monthly' => 'month', 'yearly' => 'number'][$filters['period']] ?? 'date';
    $dateValue = match ($filters['period']) {
        'monthly' => substr($filters['date'], 0, 7),
        'yearly' => substr($filters['date'], 0, 4),
        default => $filters['date'],
    };
    $gradeLabels = [
        'A' => $text('A · Good', 'A · ល្អ'), 'B' => $text('B · Medium', 'B · មធ្យម'), 'C' => $text('C · Risk', 'C · ហានិភ័យ'),
        'D' => $text('D · Bad', 'D · ខូច'), 'N' => $text('N · New', 'N · ថ្មី'),
    ];
    $gradeHelp = [
        'A' => $text('On time 90%+, never over 7 days late', 'បង់ទាន់ពេល ≥90% មិនដែលយឺតលើស ៧ ថ្ងៃ'),
        'B' => $text('On time 70–90% or late 8–30 days', 'ទាន់ពេល ៧០–៩០% ឬយឺត ៨–៣០ ថ្ងៃ'),
        'C' => $text('Late 31–90 days, on time < 70% or 2+ broken promises', 'យឺត ៣១–៩០ ថ្ងៃ ទាន់ពេល <៧០% ឬខកសន្យា ≥២'),
        'D' => $text('Over 90 days late, written off, legal or blacklisted', 'យឺតលើស ៩០ ថ្ងៃ លុបបំណុល ផ្លូវច្បាប់ ឬបញ្ជីខ្មៅ'),
        'N' => $text('Fewer than 3 installments due yet', 'ទើបមានការបង់ត្រូវដល់កំណត់តិចជាង ៣ ដង'),
    ];
    $gradeRows = array_filter($grades['rows'] ?? [], fn ($r) => array_sum($r) > 0);
    $i18n = [
        'grade' => $gradeLabels,
        'loading' => $text('Loading...', 'កំពុងផ្ទុក...'),
        'empty' => $text('No customers.', 'មិនមានភ្ញៀវ។'),
        'error' => $text('Could not load the list. Please try again.', 'មិនអាចផ្ទុកបញ្ជីបានទេ។ សូមព្យាយាមម្តងទៀត។'),
        'page' => $text('Page', 'ទំព័រ'),
        'of' => $text('of', '/'),
        'customers' => $text('customers', 'នាក់'),
        'payoff' => $text('Paid off', 'បង់ផ្តាច់'),
        'completed' => $text('Fully paid', 'សងគ្រប់'),
        'stage' => ['current' => $text('On time', 'ទាន់ពេល'), 'late1' => $text('1-'.$lateDays.' days', '១-'.$lateDays.' ថ្ងៃ'), 'late' => $text($lateDays + 1 .'-'.$badDays.' days', ($lateDays + 1).'-'.$badDays.' ថ្ងៃ'), 'bad' => $text('Bad', 'ខូច')],
        'flagged' => $text('Flagged', 'បានសម្គាល់'),
        'cols' => [
            'loan' => $text('Loan #', 'លេខកិច្ចសន្យា'), 'customer' => $text('Customer', 'អតិថិជន'), 'phone' => $text('Phone', 'ទូរស័ព្ទ'),
            'branch' => $text('Branch', 'សាខា'), 'date' => $text('Date', 'កាលបរិច្ឆេទ'), 'loan_date' => $text('Loan date', 'ថ្ងៃខ្ចី'),
            'product' => $text('Product', 'ទំនិញ'), 'principal' => $text('Principal', 'ប្រាក់ដើម'), 'down' => $text('Down payment', 'ប្រាក់កក់'),
            'interest' => $text('Interest', 'ការប្រាក់'), 'total' => $text('Total', 'សរុប'), 'terms' => $text('Terms', 'ចំនួនដង'),
            'type' => $text('Type', 'ប្រភេទ'), 'amount' => $text('Amount', 'ចំនួនទឹកប្រាក់'), 'penalty' => $text('Penalty', 'ពិន័យ'),
            'discount' => $text('Discount', 'បញ្ចុះតម្លៃ'), 'method' => $text('Method', 'វិធីបង់'), 'receipt' => $text('Receipt', 'វិក្កយបត្រ'),
            'by' => $text('Received by', 'អ្នកទទួល'), 'closed_on' => $text('Closed on', 'ថ្ងៃបិទ'), 'kind' => $text('Result', 'លទ្ធផល'),
            'outstanding' => $text('Outstanding', 'នៅជំពាក់'), 'arrears' => $text('Overdue amount', 'ប្រាក់ហួសកំណត់'),
            'grade' => $text('Grade', 'ថ្នាក់'), 'reason' => $text('Why', 'មូលហេតុ'), 'on_time' => $text('On time %', 'ទាន់ពេល %'),
            'max_late' => $text('Worst delay (days)', 'យឺតយូរបំផុត (ថ្ងៃ)'), 'open_loans' => $text('Open', 'កំពុងសង'), 'closed_loans' => $text('Closed', 'បិទ'),
            'installments' => $text('Installments judged', 'ចំនួនដងវាយតម្លៃ'), 'code' => $text('Code', 'កូដ'),
            'dpd' => $text('Days late', 'ថ្ងៃយឺត'), 'last_paid' => $text('Last paid', 'បង់ចុងក្រោយ'), 'status' => $text('Status', 'ស្ថានភាព'),
        ],
    ];
@endphp

@section('loan_css')
<style>
    .lcr-head { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:12px; }
    .lcr-head h1 { margin:0; font-size:20px; font-weight:700; }
    .lcr-head .lcr-sub { color:#64748b; font-size:13px; margin-top:4px; }
    /* Filter panel: same look as the All Installments filter */
    .lcr-filter { background:#fff; border:1px solid #e2e8f0; border-radius:14px; box-shadow:0 4px 16px -2px rgba(15,23,42,.04); overflow:hidden; margin-bottom:16px; }
    .lcr-filter [hidden] { display:none !important; }
    .lcr-filter__head { display:flex; align-items:center; justify-content:space-between; padding:13px 20px; background:#f8fafc; border-bottom:1px solid #e2e8f0; cursor:pointer; user-select:none; }
    .lcr-filter.collapsed .lcr-filter__head { border-bottom:none; }
    .lcr-filter__title { display:inline-flex; align-items:center; gap:9px; font-size:13px; font-weight:700; color:#334155; }
    .lcr-filter__title::before { content:"\f0b0"; font-family: "Font Awesome 5 Free", FontAwesome; font-weight: 900; color:var(--lm-primary, #2563eb); font-size:14px; }
    .lcr-filter__tools { display:inline-flex; align-items:center; gap:12px; }
    .lcr-filter__reset { font-size:12px; font-weight:600; color:#64748b; text-decoration:none; padding:3px 8px; border-radius:6px; transition:all .15s ease; }
    .lcr-filter__reset:hover, .lcr-filter__reset:focus { color:#ef4444; background:#fef2f2; text-decoration:none; }
    .lcr-filter__toggle { background:transparent; border:none; color:#64748b; font-size:12px; font-weight:600; display:inline-flex; align-items:center; gap:6px; cursor:pointer; padding:0; }
    .lcr-filter__toggle:hover { color:var(--lm-primary, #2563eb); }
    .lcr-filter__body { display:flex; flex-wrap:wrap; align-items:flex-end; gap:14px; padding:18px 20px; }
    .lcr-filter.collapsed .lcr-filter__body { display:none; }
    .lcr-field { display:flex; flex-direction:column; min-width:0; }
    .lcr-field > label, .lcr-field__label { font-size:12px; font-weight:700; color:#475569; margin:0 0 6px; display:block; }
    .lcr-field--branch { flex:1 1 150px; max-width:240px; }
    .lcr-field--actions { flex:0 0 110px; margin-left:auto; }
    .lcr-filter .form-control,
    .lcr-filter .select2-container--default .select2-selection--single {
        height:38px !important; border-radius:10px !important; border:1px solid #cbd5e1 !important; font-size:13px !important;
        padding:6px 12px !important; box-shadow:0 1px 2px rgba(0,0,0,.03) !important; transition:border-color .2s, box-shadow .2s;
    }
    .lcr-filter .select2-container--default .select2-selection--single { padding:0 12px !important; }
    .lcr-filter .select2-container--default .select2-selection--single .select2-selection__rendered { line-height:36px; padding-left:0; }
    .lcr-filter .select2-container--default .select2-selection--single .select2-selection__arrow { height:36px; }
    .lcr-filter .form-control:focus,
    .lcr-filter .select2-container--default.select2-container--focus .select2-selection--single {
        border-color:var(--lm-primary, #2563eb) !important; box-shadow:0 0 0 3px rgba(var(--lm-primary-rgb, 37,99,235), .15) !important; outline:none !important;
    }
    .lcr-apply.btn {
        width:100%; height:38px !important; border-radius:10px !important; font-size:13px !important; font-weight:700 !important;
        background:linear-gradient(135deg, var(--lm-primary, #2563eb), var(--lm-primary-dark, var(--lm-primary, #1d4ed8))) !important;
        border:none !important; color:#fff !important; box-shadow:0 4px 12px rgba(var(--lm-primary-rgb, 37,99,235), .3) !important; transition:all .2s ease !important;
    }
    .lcr-apply.btn:hover { transform:translateY(-1px); box-shadow:0 6px 16px rgba(var(--lm-primary-rgb, 37,99,235), .4) !important; }
    /* Segmented controls (Report by, Period) */
    .lcr-seg { display:inline-flex; height:38px; background:#f1f5f9; border:1px solid #e2e8f0; border-radius:10px; padding:3px; gap:2px; }
    .lcr-seg button { border:0; background:transparent; color:#64748b; font-size:12.5px; font-weight:700; padding:0 9px; border-radius:8px; white-space:nowrap; transition:background .15s, color .15s; }
    .lcr-seg button:hover { color:#0f172a; }
    .lcr-seg button.on { background:#fff; color:var(--lm-primary, #1d4ed8); box-shadow:0 1px 3px rgba(15,23,42,.16); }
    .lcr-seg button:focus-visible { outline:2px solid var(--lm-primary, #2563eb); outline-offset:1px; }
    .lcr-seg .fa { margin-right:5px; }
    /* Date box with ‹ › */
    .lcr-stepper { display:flex; align-items:stretch; }
    .lcr-stepper .form-control { border-radius:0 !important; }
    .lcr-step { display:flex; align-items:center; justify-content:center; width:36px; height:38px; border:1px solid #cbd5e1; background:#f8fafc; color:#475569; font-size:11px; flex:0 0 auto; }
    .lcr-step--prev { border-radius:10px 0 0 10px; border-right:0; } .lcr-step--next { border-radius:0 10px 10px 0; border-left:0; }
    a.lcr-step:hover, a.lcr-step:focus { background:#e2e8f0; color:#0f172a; text-decoration:none; }
    .lcr-step.is-off { color:#cbd5e1; cursor:not-allowed; }
    .lcr-date { width:142px; text-align:center; }
    .lcr-input { position:relative; }
    .lcr-input > .fa { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; pointer-events:none; z-index:2; }
    .lcr-input--range .form-control { width:250px; padding-left:34px !important; padding-right:28px !important; background:#fff; cursor:pointer; }
    .lcr-input--range .fa-angle-down { left:auto; right:12px; }
    .lcr-range-native { display:flex; align-items:stretch; }
    .lcr-range-native .form-control { width:145px; }
    .lcr-range-native > span { display:flex; align-items:center; padding:0 8px; color:#94a3b8; border-top:1px solid #cbd5e1; border-bottom:1px solid #cbd5e1; background:#f8fafc; }
    .lcr-input--range .form-control::selection { background:transparent; }
    /* Date range popup (daterangepicker is placed in <body>, so these rules are scoped by .lcr-drp) */
    .daterangepicker.lcr-drp { border:1px solid #e2e8f0; border-radius:14px; box-shadow:0 24px 48px -12px rgba(15,23,42,.28), 0 0 0 1px rgba(15,23,42,.02); padding:0; margin-top:8px; overflow:hidden; font-family:inherit; }
    .daterangepicker.lcr-drp:before, .daterangepicker.lcr-drp:after { display:none; }
    .lcr-drp .ranges { background:#f8fafc; border-right:1px solid #e2e8f0; margin:0; padding:10px 0; align-self:stretch; }
    .lcr-drp .ranges ul { width:178px; }
    .lcr-drp .ranges li { font-size:12.5px; font-weight:600; color:#334155; padding:7px 12px; margin:1px 10px; border-radius:8px; transition:background .15s, color .15s; }
    .lcr-drp .ranges li:hover { background:#eef2f7; color:#0f172a; }
    .lcr-drp .ranges li.active { background:var(--lm-primary, #2563eb); color:#fff; box-shadow:0 4px 10px rgba(var(--lm-primary-rgb, 37,99,235), .25); }
    .lcr-drp-hint { margin:10px 12px 0; padding:10px 2px 0; border-top:1px dashed #cbd5e1; font-size:11.5px; line-height:1.5; color:#64748b; width:178px; white-space:normal; }
    .lcr-drp .drp-calendar { padding:14px 14px 10px; max-width:none; }
    .lcr-drp .drp-calendar.left { border-left:0; }
    .lcr-drp .drp-calendar.right { border-left:1px solid #f1f5f9; }
    .lcr-drp .calendar-table { border:0; background:transparent; }
    .lcr-drp .calendar-table table { border-collapse:separate; border-spacing:0 3px; }
    .lcr-drp .calendar-table th, .lcr-drp .calendar-table td { min-width:34px; width:34px; height:32px; line-height:30px; font-size:12.5px; border:0; }
    .lcr-drp .calendar-table thead tr:nth-child(2) th { font-size:11px; font-weight:700; color:#94a3b8; text-transform:uppercase; }
    .lcr-drp .calendar-table td { color:#0f172a; font-weight:500; border-radius:8px; }
    .lcr-drp td.available:hover, .lcr-drp th.available:hover { background:#f1f5f9; color:#0f172a; }
    .lcr-drp td.off, .lcr-drp td.off.in-range, .lcr-drp td.off.start-date, .lcr-drp td.off.end-date { background:transparent; color:#cbd5e1; }
    .lcr-drp td.in-range { background:rgba(var(--lm-primary-rgb, 37,99,235), .10); color:#0f172a; border-radius:0; }
    .lcr-drp td.active, .lcr-drp td.active:hover { background:var(--lm-primary, #2563eb); color:#fff; font-weight:700; }
    .lcr-drp td.start-date { border-radius:8px 0 0 8px; } .lcr-drp td.end-date { border-radius:0 8px 8px 0; } .lcr-drp td.start-date.end-date { border-radius:8px; }
    .lcr-drp td.today:not(.active) { box-shadow:inset 0 0 0 1px var(--lm-primary, #2563eb); }
    .lcr-drp th.prev, .lcr-drp th.next { border-radius:8px; color:#475569; }
    .lcr-drp th.prev span, .lcr-drp th.next span { border-color:#475569; }
    .lcr-drp th.month { padding:0 0 6px; }
    .lcr-drp select.monthselect, .lcr-drp select.yearselect {
        height:30px; padding:0 6px; font-size:12.5px; font-weight:700; color:#0f172a !important; background:#fff !important;
        border:1px solid #cbd5e1; border-radius:8px; cursor:pointer; box-shadow:none;
    }
    .lcr-drp select.monthselect { width:58%; margin-right:2%; } .lcr-drp select.yearselect { width:38%; }
    .lcr-drp select.monthselect:focus, .lcr-drp select.yearselect:focus { outline:none; border-color:var(--lm-primary, #2563eb); }
    .lcr-drp .drp-buttons { background:#f8fafc; border-top:1px solid #e2e8f0; padding:10px 14px; display:flex !important; align-items:center; justify-content:flex-end; gap:8px; }
    .lcr-drp .drp-selected { font-size:12.5px; font-weight:700; color:#334155; padding-right:6px; margin-right:auto; }
    .lcr-drp .drp-buttons .btn { height:34px; border-radius:8px; font-size:12.5px; font-weight:700; padding:0 16px; margin-left:0; }
    .lcr-drp .drp-buttons .cancelBtn { background:#fff; border:1px solid #cbd5e1; color:#475569; }
    .lcr-drp .drp-buttons .cancelBtn:hover { background:#f1f5f9; color:#0f172a; }
    .lcr-drp .drp-buttons .applyBtn { border:none; color:#fff; background:linear-gradient(135deg, var(--lm-primary, #2563eb), var(--lm-primary-dark, var(--lm-primary, #1d4ed8))); box-shadow:0 4px 12px rgba(var(--lm-primary-rgb, 37,99,235), .3); }
    .lcr-drp .drp-buttons .applyBtn:hover { filter:brightness(1.05); }
    @media (max-width:767px) { .lcr-drp .ranges { border-right:0; border-bottom:1px solid #e2e8f0; } .lcr-drp .ranges ul { width:100%; } }
    /* "Showing" summary: stays visible when the panel is collapsed */
    .lcr-filter__foot { display:flex; flex-wrap:wrap; align-items:center; gap:6px 8px; padding:10px 20px; border-top:1px solid #f1f5f9; font-size:12.5px; color:#64748b; }
    .lcr-filter.collapsed .lcr-filter__foot { border-top:1px solid #e2e8f0; }
    .lcr-chip { display:inline-flex; align-items:center; gap:6px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:999px; padding:3px 10px; color:#0f172a; font-weight:600; }
    .lcr-chip .fa { color:var(--lm-primary, #64748b); }
    .lcr-chip--muted { font-weight:500; color:#475569; }
    .lcr-filter__asof { margin-left:auto; }
    @media (max-width:1200px) { .lcr-field--actions { margin-left:0; } .lcr-filter__asof { margin-left:0; } }
    @media (max-width:767px) {
        .lcr-filter__body { flex-direction:column; align-items:stretch; }
        .lcr-field, .lcr-field--branch, .lcr-field--actions { flex:1 1 auto; max-width:none; }
        .lcr-seg { width:100%; } .lcr-seg button { flex:1 1 0; padding:0 6px; }
        .lcr-stepper > .form-control, .lcr-stepper > .lcr-input, .lcr-stepper > .lcr-range-native { flex:1 1 auto; width:auto; }
        .lcr-input--range .form-control, .lcr-date { width:100%; }
        .lcr-range-native .form-control { width:auto; flex:1 1 0; min-width:0; }
    }
    .lcr-cards { display:grid; grid-template-columns:repeat(6, minmax(0, 1fr)); gap:10px; margin-bottom:14px; }
    .lcr-card { background:#fff; border:1px solid #e2e8f0; border-left:4px solid #94a3b8; border-radius:8px; padding:12px; min-width:0; cursor:pointer; text-align:left; width:100%; }
    .lcr-card:hover, .lcr-card:focus { box-shadow:0 2px 8px rgba(15,23,42,.08); outline:none; }
    .lcr-card span { display:block; font-size:12px; color:#64748b; }
    .lcr-card strong { display:block; font-size:20px; font-variant-numeric:tabular-nums; }
    .lcr-card small { display:block; color:#475569; font-variant-numeric:tabular-nums; overflow-wrap:anywhere; }
    .lcr-card.c-new { border-left-color:#2563eb; } .lcr-card.c-repaid { border-left-color:#16a34a; }
    .lcr-card.c-active { border-left-color:#0891b2; } .lcr-card.c-closed { border-left-color:#7c3aed; }
    .lcr-card.c-late { border-left-color:#d97706; } .lcr-card.c-bad { border-left-color:#dc2626; }
    .lcr-box { background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:12px 14px; margin-bottom:14px; }
    .lcr-box h2 { font-size:16px; font-weight:700; margin:0 0 10px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; }
    .lcr-table { margin-bottom:0; }
    .lcr-table th { white-space:nowrap; font-size:12px; background:#f8fafc; text-align:center; vertical-align:middle !important; }
    .lcr-table td { font-size:13px; white-space:nowrap; vertical-align:middle !important; }
    .lcr-table td.n, .lcr-table th.n { text-align:right; font-variant-numeric:tabular-nums; }
    .lcr-table tr.lcr-total td { font-weight:700; background:#f1f5f9; }
    .lcr-table .g-new { background:#eff6ff; } .lcr-table .g-repaid { background:#f0fdf4; }
    .lcr-table .g-active { background:#ecfeff; } .lcr-table .g-late { background:#fffbeb; }
    .lcr-table .g-bad { background:#fef2f2; } .lcr-table .g-closed { background:#f5f3ff; }
    .lcr-tabs { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:10px; }
    .lcr-tabs .btn .badge { margin-left:4px; }
    .lcr-list-tools { display:flex; flex-wrap:wrap; gap:8px; justify-content:space-between; align-items:center; margin-bottom:8px; }
    .lcr-list-tools input { max-width:280px; }
    .lcr-pager { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; margin-top:8px; }
    .lcr-stage { display:inline-block; padding:1px 8px; border-radius:10px; font-size:12px; }
    .lcr-stage.s-current { background:#dcfce7; color:#166534; } .lcr-stage.s-late1 { background:#fef9c3; color:#854d0e; }
    .lcr-stage.s-late { background:#ffedd5; color:#9a3412; } .lcr-stage.s-bad { background:#fee2e2; color:#991b1b; }
    .lcr-note { color:#64748b; font-size:12px; margin:8px 0 0; }
    .lcr-grades { display:grid; grid-template-columns:repeat(5, minmax(0, 1fr)); gap:10px; margin-bottom:10px; }
    .lcr-card.g-A { border-left-color:#16a34a; } .lcr-card.g-B { border-left-color:#ca8a04; } .lcr-card.g-C { border-left-color:#ea580c; }
    .lcr-card.g-D { border-left-color:#dc2626; } .lcr-card.g-N { border-left-color:#64748b; }
    .lcr-grade { display:inline-block; min-width:22px; text-align:center; padding:1px 6px; border-radius:10px; font-size:12px; font-weight:700; }
    .lcr-grade.g-A { background:#dcfce7; color:#166534; } .lcr-grade.g-B { background:#fef9c3; color:#854d0e; } .lcr-grade.g-C { background:#ffedd5; color:#9a3412; }
    .lcr-grade.g-D { background:#fee2e2; color:#991b1b; } .lcr-grade.g-N { background:#f1f5f9; color:#475569; }
    @media (max-width:991px) { .lcr-grades { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
    @media (max-width:1199px) { .lcr-cards { grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:767px) { .lcr-cards { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
</style>
@endsection

@section('content_body')
<div class="lcr-head">
    <div>
        <h1><i class="fa fa-users" aria-hidden="true"></i> {{ $text('Customer Report by Branch', 'របាយការណ៍ភ្ញៀវតាមសាខា') }}</h1>
        <div class="lcr-sub">{{ $text('New loans, repayments, portfolio and customer quality per branch', 'កម្ចីថ្មី ការសងប្រាក់ ផលប័ត្រ និងគុណភាពភ្ញៀវ តាមសាខា') }}</div>
    </div>
    <div>
        <a href="{{ route('loan-management.reports.customers.export', $query) }}" class="btn btn-success"><i class="fa fa-download" aria-hidden="true"></i> {{ $text('Branch summary CSV', 'ទាញយកសង្ខេបសាខា CSV') }}</a>
    </div>
</div>

<form method="GET" action="{{ route('loan-management.reports.customers') }}" class="lcr-filter" id="lcrFilters">
    <input type="hidden" name="period" id="lcrPeriod" value="{{ $filters['period'] }}">
    <div class="lcr-filter__head" id="lcrFilterHead">
        <span class="lcr-filter__title">{{ $text('Filters', 'តម្រង') }}</span>
        <span class="lcr-filter__tools">
            <a href="{{ route('loan-management.reports.customers') }}" class="lcr-filter__reset">{{ $text('Reset', 'កំណត់ឡើងវិញ') }}</a>
            <button type="button" class="lcr-filter__toggle" id="lcrFilterToggle" aria-expanded="true" aria-controls="lcrFilterBody">
                <span id="lcrFilterToggleText">{{ $text('Collapse', 'បង្រួម') }}</span>
                <i class="fa fa-chevron-up" id="lcrFilterToggleIcon" aria-hidden="true"></i>
            </button>
        </span>
    </div>

    <div class="lcr-filter__body" id="lcrFilterBody">
        <div class="lcr-field">
            <span class="lcr-field__label" id="lcrModeLabel">{{ $text('Report by', 'បង្ហាញតាម') }}</span>
            <div class="lcr-seg" role="tablist" aria-labelledby="lcrModeLabel">
                <button type="button" role="tab" data-lcr-mode="period" aria-selected="{{ $isRange ? 'false' : 'true' }}" class="{{ $isRange ? '' : 'on' }}"><i class="fa fa-calendar-o" aria-hidden="true"></i>{{ $text('Period', 'រយៈពេល') }}</button>
                <button type="button" role="tab" data-lcr-mode="range" aria-selected="{{ $isRange ? 'true' : 'false' }}" class="{{ $isRange ? 'on' : '' }}"><i class="fa fa-calendar" aria-hidden="true"></i>{{ $text('Date range', 'ចន្លោះកាលបរិច្ឆេទ') }}</button>
            </div>
        </div>

        {{-- Period mode: a day, week, month or year --}}
        <div class="lcr-field lcr-when-period" @if($isRange) hidden @endif>
            <span class="lcr-field__label" id="lcrPeriodLabel">{{ $text('Period', 'រយៈពេល') }}</span>
            <div class="lcr-seg" role="group" aria-labelledby="lcrPeriodLabel">
                @foreach($periods as $key => $label)
                    <button type="button" class="{{ $filters['period'] === $key ? 'on' : '' }}" data-lcr-period="{{ $key }}" aria-pressed="{{ $filters['period'] === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <div class="lcr-field lcr-when-period" @if($isRange) hidden @endif>
            <label for="lcrDate" id="lcrDateLabel">{{ $dateLabels[$filters['period']] ?? $dateLabels['date'] }}</label>
            <div class="lcr-stepper">
                <a href="{{ $prevUrl }}" class="lcr-step lcr-step--prev" title="{{ $prevTitle }}" aria-label="{{ $prevTitle }}"><i class="fa fa-chevron-left" aria-hidden="true"></i></a>
                <input id="lcrDate" name="date" class="form-control lcr-date" type="{{ $dateInput }}" value="{{ $dateValue }}"
                       @if($dateInput === 'number') min="2000" max="2100" step="1" @endif @if($isRange) disabled @endif>
                @if($nextUrl)<a href="{{ $nextUrl }}" class="lcr-step lcr-step--next" title="{{ $nextTitle }}" aria-label="{{ $nextTitle }}"><i class="fa fa-chevron-right" aria-hidden="true"></i></a>@else<span class="lcr-step lcr-step--next is-off" aria-hidden="true"><i class="fa fa-chevron-right"></i></span>@endif
            </div>
        </div>

        {{-- Date range mode: from - to --}}
        <div class="lcr-field lcr-when-range" @if(! $isRange) hidden @endif>
            <label for="lcrRangePicker">{{ $text('Date range', 'ចន្លោះកាលបរិច្ឆេទ') }}</label>
            <div class="lcr-stepper">
                <a href="{{ $prevUrl }}" class="lcr-step lcr-step--prev" title="{{ $prevTitle }}" aria-label="{{ $prevTitle }}"><i class="fa fa-chevron-left" aria-hidden="true"></i></a>
                <div class="lcr-input lcr-input--range lcr-range-picker" hidden>
                    <i class="fa fa-calendar" aria-hidden="true"></i>
                    <input id="lcrRangePicker" type="text" class="form-control" readonly autocomplete="off" placeholder="{{ $text('Choose dates', 'ជ្រើសរើសកាលបរិច្ឆេទ') }}">
                    <i class="fa fa-angle-down" aria-hidden="true"></i>
                </div>
                <div class="lcr-range-native">
                    <input id="lcrFrom" name="from" type="date" class="form-control" value="{{ $filters['from'] }}" aria-label="{{ $text('From', 'ពី') }}" @if(! $isRange) disabled @endif>
                    <span aria-hidden="true">→</span>
                    <input id="lcrTo" name="to" type="date" class="form-control" value="{{ $filters['to'] }}" aria-label="{{ $text('To', 'ដល់') }}" @if(! $isRange) disabled @endif>
                </div>
                @if($nextUrl)<a href="{{ $nextUrl }}" class="lcr-step lcr-step--next" title="{{ $nextTitle }}" aria-label="{{ $nextTitle }}"><i class="fa fa-chevron-right" aria-hidden="true"></i></a>@else<span class="lcr-step lcr-step--next is-off" aria-hidden="true"><i class="fa fa-chevron-right"></i></span>@endif
            </div>
        </div>

        <div class="lcr-field lcr-field--branch">
            <label for="lcrBranch">{{ $text('Branch', 'សាខា') }}</label>
            <div>
                <select id="lcrBranch" name="branch" class="form-control select2" style="width:100%">
                    @if(count($branches) > 1)
                        <option value="">{{ $text('All branches', 'គ្រប់សាខា') }}</option>
                    @endif
                    @foreach($branches as $id => $name)
                        <option value="{{ $id }}" @selected((int) $branch === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="lcr-field lcr-field--actions">
            <button type="submit" class="btn btn-primary lcr-apply"><i class="fa fa-filter" aria-hidden="true"></i> {{ $text('Apply', 'អនុវត្ត') }}</button>
        </div>
    </div>

    <div class="lcr-filter__foot">
        <span>{{ $text('Showing', 'កំពុងបង្ហាញ') }}:</span>
        <span class="lcr-chip"><i class="fa {{ $isRange ? 'fa-calendar' : 'fa-calendar-o' }}" aria-hidden="true"></i>{{ $periodTitle }} · {{ $range['label'] }}</span>
        @if($rangeDays > 1)<span class="lcr-chip lcr-chip--muted">{{ $num($rangeDays) }} {{ $text('days', 'ថ្ងៃ') }}</span>@endif
        <span class="lcr-chip"><i class="fa fa-building-o" aria-hidden="true"></i>{{ $branch !== null ? ($branches[$branch] ?? '#'.$branch) : $text('All branches', 'គ្រប់សាខា') }}</span>
        <span class="lcr-filter__asof">{{ $text('Balances as of', 'សមតុល្យគិតត្រឹម') }} <strong>{{ $range['as_of']->format('d/m/Y') }}</strong></span>
    </div>
</form>

<div class="lcr-cards">
    <button type="button" class="lcr-card c-new" data-lcr-open="new">
        <span>{{ $lists['new'] }}</span><strong>{{ $num($t['new_count']) }}</strong>
        <small>{{ $text('Principal', 'ប្រាក់ដើម') }} ${{ $money($t['new_principal']) }}</small>
    </button>
    <button type="button" class="lcr-card c-repaid" data-lcr-open="repaid">
        <span>{{ $lists['repaid'] }}</span><strong>{{ $num($t['repay_customers']) }}</strong>
        <small>{{ $text('Collected', 'ប្រមូលបាន') }} ${{ $money($t['repay_amount']) }} · {{ $pct($t['collection_rate']) }}</small>
    </button>
    <button type="button" class="lcr-card c-active" data-lcr-open="active">
        <span>{{ $lists['active'] }}</span><strong>{{ $num($t['active_count']) }}</strong>
        <small>{{ $text('Outstanding', 'នៅជំពាក់') }} ${{ $money($t['outstanding']) }}</small>
    </button>
    <button type="button" class="lcr-card c-closed" data-lcr-open="closed">
        <span>{{ $lists['closed'] }}</span><strong>{{ $num($t['closed_count']) }}</strong>
        <small>{{ $text('Paid off', 'បង់ផ្តាច់') }} {{ $num($t['payoff_count']) }} · ${{ $money($t['payoff_amount']) }}</small>
    </button>
    <button type="button" class="lcr-card c-late" data-lcr-open="late">
        <span>{{ $lists['late'] }} (1-{{ $badDays }} {{ $text('days', 'ថ្ងៃ') }})</span><strong>{{ $num($t['late1_count'] + $t['late_count']) }}</strong>
        <small>{{ $text('Overdue', 'ហួសកំណត់') }} ${{ $money($t['late1_arrears'] + $t['late_arrears']) }}</small>
    </button>
    <button type="button" class="lcr-card c-bad" data-lcr-open="bad">
        <span>{{ $lists['bad'] }} (&gt;{{ $badDays }} {{ $text('days', 'ថ្ងៃ') }})</span><strong>{{ $num($t['bad_count']) }}</strong>
        <small>{{ $text('Outstanding', 'នៅជំពាក់') }} ${{ $money($t['bad_outstanding']) }} · PAR {{ $pct($t['par_rate']) }}</small>
    </button>
</div>

@if(! empty($grades['computed_at']))
<div class="lcr-box">
    <h2>
        <span>{{ $text('Customer grades', 'ចំណាត់ថ្នាក់ភ្ញៀវ') }}</span>
        <small class="text-muted" style="font-weight:normal;font-size:12px">{{ $text('From payment history, updated every night', 'គណនាពីប្រវត្តិបង់ប្រាក់ ធ្វើបច្ចុប្បន្នភាពរៀងរាល់យប់') }} · {{ substr((string) $grades['computed_at'], 0, 16) }}</small>
    </h2>
    <div class="lcr-grades">
        @foreach($gradeLabels as $g => $label)
            <button type="button" class="lcr-card g-{{ $g }}" data-lcr-open="grade_{{ $g }}">
                <span>{{ $label }}</span><strong>{{ $num($grades['total'][$g] ?? 0) }}</strong>
                <small>{{ $gradeHelp[$g] }}</small>
            </button>
        @endforeach
    </div>
    @if(count($gradeRows) > 1)
        <div class="table-responsive">
            <table class="table table-bordered table-condensed lcr-table">
                <thead><tr><th>{{ $text('Branch', 'សាខា') }}</th>@foreach($gradeLabels as $g => $label)<th class="n"><span class="lcr-grade g-{{ $g }}">{{ $g }}</span> {{ \Illuminate\Support\Str::after($label, '· ') }}</th>@endforeach<th class="n">{{ $text('Customers', 'ភ្ញៀវ') }}</th></tr></thead>
                <tbody>
                    @foreach($gradeRows as $bid => $counts)
                        <tr><td>{{ $branches[$bid] ?? '#'.$bid }}</td>@foreach($gradeLabels as $g => $label)<td class="n">{{ $num($counts[$g] ?? 0) }}</td>@endforeach<td class="n">{{ $num(array_sum($counts)) }}</td></tr>
                    @endforeach
                    <tr class="lcr-total"><td>{{ $text('Total', 'សរុប') }}</td>@foreach($gradeLabels as $g => $label)<td class="n">{{ $num($grades['total'][$g] ?? 0) }}</td>@endforeach<td class="n">{{ $num(array_sum($grades['total'])) }}</td></tr>
                </tbody>
            </table>
        </div>
    @endif
    <p class="lcr-note">{{ $text('Each customer counts once, in the branch of their latest loan. Grades do not depend on the period chosen above.', 'ភ្ញៀវម្នាក់រាប់តែម្តង នៅសាខានៃកម្ចីចុងក្រោយ។ ចំណាត់ថ្នាក់មិនអាស្រ័យលើរយៈពេលដែលបានជ្រើសខាងលើទេ។') }}</p>
</div>
@endif

<div class="lcr-box">
    <h2>{{ $text('By branch', 'តាមសាខា') }}</h2>
    <div class="table-responsive">
        <table class="table table-bordered table-condensed lcr-table">
            <thead>
                <tr>
                    <th rowspan="2">{{ $text('Branch', 'សាខា') }}</th>
                    <th colspan="3" class="g-new">{{ $lists['new'] }}</th>
                    <th colspan="5" class="g-repaid">{{ $lists['repaid'] }}</th>
                    <th colspan="2" class="g-active">{{ $lists['active'] }}</th>
                    <th colspan="2" class="g-late">1-{{ $lateDays }} {{ $text('days', 'ថ្ងៃ') }}</th>
                    <th colspan="2" class="g-late">{{ $lateDays + 1 }}-{{ $badDays }} {{ $text('days', 'ថ្ងៃ') }}</th>
                    <th colspan="2" class="g-bad">{{ $lists['bad'] }}</th>
                    <th colspan="3" class="g-closed">{{ $lists['closed'] }}</th>
                    <th rowspan="2">PAR {{ $lateDays }}+</th>
                </tr>
                <tr>
                    <th class="n g-new">{{ $text('Loans', 'កិច្ចសន្យា') }}</th>
                    <th class="n g-new">{{ $text('Principal', 'ប្រាក់ដើម') }}</th>
                    <th class="n g-new">{{ $text('Down', 'ប្រាក់កក់') }}</th>
                    <th class="n g-repaid">{{ $text('Customers', 'ភ្ញៀវ') }}</th>
                    <th class="n g-repaid">{{ $text('Collected', 'ប្រមូលបាន') }}</th>
                    <th class="n g-repaid">{{ $text('Penalty', 'ពិន័យ') }}</th>
                    <th class="n g-repaid">{{ $text('Due', 'ត្រូវបង់') }}</th>
                    <th class="n g-repaid">{{ $text('Rate', 'អត្រា') }}</th>
                    <th class="n g-active">{{ $text('Loans', 'កិច្ចសន្យា') }}</th>
                    <th class="n g-active">{{ $text('Outstanding', 'នៅជំពាក់') }}</th>
                    <th class="n g-late">{{ $text('Loans', 'កិច្ចសន្យា') }}</th>
                    <th class="n g-late">{{ $text('Overdue', 'ហួសកំណត់') }}</th>
                    <th class="n g-late">{{ $text('Loans', 'កិច្ចសន្យា') }}</th>
                    <th class="n g-late">{{ $text('Overdue', 'ហួសកំណត់') }}</th>
                    <th class="n g-bad">{{ $text('Loans', 'កិច្ចសន្យា') }}</th>
                    <th class="n g-bad">{{ $text('Outstanding', 'នៅជំពាក់') }}</th>
                    <th class="n g-closed">{{ $text('Loans', 'កិច្ចសន្យា') }}</th>
                    <th class="n g-closed">{{ $text('Paid off', 'បង់ផ្តាច់') }}</th>
                    <th class="n g-closed">{{ $text('Payoff amount', 'ប្រាក់បង់ផ្តាច់') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse(array_merge($branchRows, [array_merge($t, ['branch' => $text('Total', 'សរុប'), '_total' => true])]) as $row)
                    <tr class="{{ ! empty($row['_total']) ? 'lcr-total' : '' }}">
                        <td>{{ $row['branch'] }}</td>
                        <td class="n">{{ $num($row['new_count']) }}</td>
                        <td class="n">{{ $money($row['new_principal']) }}</td>
                        <td class="n">{{ $money($row['new_down']) }}</td>
                        <td class="n">{{ $num($row['repay_customers']) }}</td>
                        <td class="n">{{ $money($row['repay_amount']) }}</td>
                        <td class="n">{{ $money($row['repay_penalty']) }}</td>
                        <td class="n">{{ $money($row['due_amount']) }}</td>
                        <td class="n">{{ $pct($row['collection_rate']) }}</td>
                        <td class="n">{{ $num($row['active_count']) }}</td>
                        <td class="n">{{ $money($row['outstanding']) }}</td>
                        <td class="n">{{ $num($row['late1_count']) }}</td>
                        <td class="n">{{ $money($row['late1_arrears']) }}</td>
                        <td class="n">{{ $num($row['late_count']) }}</td>
                        <td class="n">{{ $money($row['late_arrears']) }}</td>
                        <td class="n">{{ $num($row['bad_count']) }}</td>
                        <td class="n">{{ $money($row['bad_outstanding']) }}</td>
                        <td class="n">{{ $num($row['closed_count']) }}</td>
                        <td class="n">{{ $num($row['payoff_count']) }}</td>
                        <td class="n">{{ $money($row['payoff_amount']) }}</td>
                        <td class="n">{{ $pct($row['par_rate']) }}</td>
                    </tr>
                @empty
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="lcr-note">
        @if($hiddenBranches > 0)
            {{ $text($hiddenBranches.' branches without loans are not shown.', 'សាខា '.$hiddenBranches.' ដែលគ្មានកិច្ចសន្យា មិនបង្ហាញ។') }}
        @endif
        {{ $text('Collected = instalment repayments in the period (down payments not included: ', 'ប្រមូលបាន = ការសងរំលស់ក្នុងរយៈពេល (មិនរាប់ប្រាក់កក់៖ ') }}${{ $money($t['down_amount']) }}).
        {{ $text('Rate = collected ÷ instalments due in the period.', 'អត្រា = ប្រមូលបាន ÷ ប្រាក់ត្រូវបង់ក្នុងរយៈពេល។') }}
        {{ $text('Late and bad are counted from the oldest unpaid instalment; bad = more than '.$badDays.' days late or marked legal / written off / blacklisted.', 'យឺត និងខូច រាប់ពីរំលស់ចាស់ជាងគេដែលមិនទាន់បង់។ ខូច = យឺតលើស '.$badDays.' ថ្ងៃ ឬបានសម្គាល់ជាផ្លូវច្បាប់ / លុបចោល / បញ្ជីខ្មៅ។') }}
    </p>
</div>

@if(! empty($report['methods']))
<div class="lcr-box">
    <h2>{{ $text('Money received by payment method', 'ប្រាក់ទទួលបានតាមវិធីបង់') }}</h2>
    <div class="table-responsive">
        <table class="table table-bordered table-condensed lcr-table">
            <thead>
                <tr>
                    <th>{{ $text('Branch', 'សាខា') }}</th>
                    @foreach(array_keys($report['method_totals']) as $method)
                        <th class="n">{{ $method }}</th>
                    @endforeach
                    <th class="n">{{ $text('Total', 'សរុប') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report['methods'] as $branchId => $methods)
                    <tr>
                        <td>{{ $branches[$branchId] ?? '#'.$branchId }}</td>
                        @foreach(array_keys($report['method_totals']) as $method)
                            <td class="n">{{ $money($methods[$method] ?? 0) }}</td>
                        @endforeach
                        <td class="n">{{ $money(array_sum($methods)) }}</td>
                    </tr>
                @endforeach
                <tr class="lcr-total">
                    <td>{{ $text('Total', 'សរុប') }}</td>
                    @foreach($report['method_totals'] as $amount)
                        <td class="n">{{ $money($amount) }}</td>
                    @endforeach
                    <td class="n">{{ $money(array_sum($report['method_totals'])) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="lcr-note">{{ $text('Includes down payments and repayments.', 'រួមទាំងប្រាក់កក់ និងការសងរំលស់។') }}</p>
</div>
@endif

<div class="lcr-box" id="lcrLists">
    <h2>
        <span>{{ $text('Customer lists', 'បញ្ជីភ្ញៀវ') }}</span>
        <a href="#" class="btn btn-default btn-sm" id="lcrListExport"><i class="fa fa-download" aria-hidden="true"></i> {{ $text('This list as CSV', 'ទាញយកបញ្ជីនេះ CSV') }}</a>
    </h2>
    <div class="lcr-tabs" role="tablist">
        @foreach($lists as $key => $label)
            <button type="button" class="btn btn-sm btn-default" role="tab" aria-selected="false" data-lcr-list="{{ $key }}">
                {{ $label }} <span class="badge">{{ $num($listCounts[$key]) }}</span>
            </button>
        @endforeach
        @if(! empty($grades['computed_at']))
            @foreach($gradeLabels as $g => $label)
                <button type="button" class="btn btn-sm btn-default" role="tab" aria-selected="false" data-lcr-list="grade_{{ $g }}">
                    {{ $label }} <span class="badge">{{ $num($grades['total'][$g] ?? 0) }}</span>
                </button>
            @endforeach
        @endif
    </div>
    <div class="lcr-list-tools">
        <input type="search" class="form-control input-sm" id="lcrSearch" maxlength="100" placeholder="{{ $text('Search name, phone or loan #', 'ស្វែងរកឈ្មោះ ទូរស័ព្ទ ឬលេខកិច្ចសន្យា') }}" aria-label="{{ $text('Search', 'ស្វែងរក') }}">
        <span class="text-muted" id="lcrListInfo" aria-live="polite"></span>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-condensed table-hover lcr-table" id="lcrListTable">
            <thead></thead>
            <tbody></tbody>
        </table>
    </div>
    <div class="lcr-pager">
        <span id="lcrPageInfo" class="text-muted"></span>
        <div class="btn-group">
            <button type="button" class="btn btn-default btn-sm" id="lcrPrev" disabled>&laquo;</button>
            <button type="button" class="btn btn-default btn-sm" id="lcrNext" disabled>&raquo;</button>
        </div>
    </div>
</div>
@endsection

@section('loan_js')
<script>
(function () {
    var cfg = {
        listUrl: @json(route('loan-management.reports.customers.list', '__LIST__'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        exportUrl: @json(route('loan-management.reports.customers.export'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        loanUrl: @json(route('loan-management.loans.view', '__ID__'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        customerUrl: @json(route('loan-management.customers.show', '__ID__'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        query: @json((object) $query, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        t: @json($i18n, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
    };
    var C = cfg.t.cols;
    var columns = {
        'new': [['loan_number', C.loan], ['customer', C.customer], ['phone', C.phone], ['branch', C.branch], ['date', C.date], ['product', C.product], ['principal', C.principal, 'money'], ['down', C.down, 'money'], ['interest', C.interest, 'money'], ['total', C.total, 'money'], ['terms', C.terms, 'int']],
        repaid: [['date', C.date], ['loan_number', C.loan], ['customer', C.customer], ['phone', C.phone], ['branch', C.branch], ['type', C.type], ['amount', C.amount, 'money'], ['penalty', C.penalty, 'money'], ['discount', C.discount, 'money'], ['method', C.method], ['receipt', C.receipt], ['by', C.by]],
        closed: [['date', C.closed_on], ['loan_number', C.loan], ['customer', C.customer], ['phone', C.phone], ['branch', C.branch], ['loan_date', C.loan_date], ['total', C.total, 'money'], ['terms', C.terms, 'int'], ['kind', C.kind, 'kind']],
        active: [['loan_number', C.loan], ['customer', C.customer], ['phone', C.phone], ['branch', C.branch], ['loan_date', C.loan_date], ['outstanding', C.outstanding, 'money'], ['arrears', C.arrears, 'money'], ['dpd', C.dpd, 'int'], ['last_paid', C.last_paid], ['stage', C.status, 'stage']]
    };
    columns.active.splice(columns.active.length - 1, 0, ['grade', C.grade, 'grade']);
    columns.late = columns.active;
    columns.bad = columns.active;
    ['A', 'B', 'C', 'D', 'N'].forEach(function (g) {
        columns['grade_' + g] = [['customer', C.customer], ['code', C.code], ['phone', C.phone], ['branch', C.branch], ['grade', C.grade, 'grade'], ['reason', C.reason],
            ['on_time_rate', C.on_time, 'pct'], ['installments', C.installments, 'int'], ['max_late_days', C.max_late, 'int'], ['dpd', C.dpd, 'int'],
            ['open_loans', C.open_loans, 'int'], ['closed_loans', C.closed_loans, 'int'], ['outstanding', C.outstanding, 'money']];
    });

    var state = { list: null, page: 1, q: '', req: 0 };
    var tabs = document.querySelectorAll('[data-lcr-list]');
    var table = document.getElementById('lcrListTable');
    var info = document.getElementById('lcrListInfo');
    var pageInfo = document.getElementById('lcrPageInfo');
    var prev = document.getElementById('lcrPrev');
    var next = document.getElementById('lcrNext');
    var search = document.getElementById('lcrSearch');
    var exportLink = document.getElementById('lcrListExport');

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(v) {
        return Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function qs(extra) {
        var p = new URLSearchParams();
        Object.keys(cfg.query).forEach(function (k) { p.set(k, cfg.query[k]); });
        Object.keys(extra || {}).forEach(function (k) { if (extra[k] !== '' && extra[k] != null) { p.set(k, extra[k]); } });
        return p.toString();
    }
    function cell(row, col) {
        var v = row[col[0]];
        if (col[2] === 'money') { return '<td class="n">' + money(v) + '</td>'; }
        if (col[2] === 'int') { return '<td class="n">' + esc(Number(v || 0)) + '</td>'; }
        if (col[2] === 'pct') { return '<td class="n">' + (v == null ? '–' : esc(v) + '%') + '</td>'; }
        if (col[2] === 'grade') {
            if (!v) { return '<td></td>'; }
            return '<td><span class="lcr-grade g-' + esc(v) + '" title="' + esc(cfg.t.grade[v] || v) + '">' + esc(v) + '</span></td>';
        }
        if (col[0] === 'customer' && row.customer_id && !row.loan_id) {
            return '<td><a href="' + esc(cfg.customerUrl.replace('__ID__', encodeURIComponent(row.customer_id))) + '" target="_blank" rel="noopener">' + esc(v) + '</a></td>';
        }
        if (col[2] === 'kind') { return '<td>' + esc(v === 'payoff' ? cfg.t.payoff : cfg.t.completed) + '</td>'; }
        if (col[2] === 'stage') {
            var s = String(v || 'current');
            return '<td><span class="lcr-stage s-' + esc(s) + '">' + esc(cfg.t.stage[s] || s) + '</span>' + (row.flagged ? ' <i class="fa fa-flag text-danger" title="' + esc(cfg.t.flagged) + '"></i>' : '') + '</td>';
        }
        if (col[0] === 'loan_number' && row.loan_id) {
            return '<td><a href="' + esc(cfg.loanUrl.replace('__ID__', encodeURIComponent(row.loan_id))) + '" target="_blank" rel="noopener">' + esc(v) + '</a></td>';
        }
        return '<td>' + esc(v) + '</td>';
    }
    function setPager(page, pages, total) {
        state.page = page;
        prev.disabled = page <= 1;
        next.disabled = page >= pages;
        pageInfo.textContent = total ? (cfg.t.page + ' ' + page + ' ' + cfg.t.of + ' ' + pages) : '';
        info.textContent = total + ' ' + cfg.t.customers;
    }
    function load(page) {
        if (!state.list) { return; }
        var cols = columns[state.list];
        var id = ++state.req;
        table.tHead.innerHTML = '<tr>' + cols.map(function (c) { return '<th' + (c[2] && c[2] !== 'kind' && c[2] !== 'stage' && c[2] !== 'grade' ? ' class="n"' : '') + '>' + esc(c[1]) + '</th>'; }).join('') + '</tr>';
        table.tBodies[0].innerHTML = '<tr><td colspan="' + cols.length + '" class="text-center text-muted"><i class="fa fa-spinner fa-spin"></i> ' + esc(cfg.t.loading) + '</td></tr>';
        prev.disabled = true;
        next.disabled = true;
        exportLink.href = cfg.exportUrl + '?' + qs({ list: state.list });

        fetch(cfg.listUrl.replace('__LIST__', state.list) + '?' + qs({ page: page, q: state.q }), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (r) {
            if (!r.ok) { throw new Error('HTTP ' + r.status); }
            return r.json();
        }).then(function (data) {
            if (id !== state.req) { return; }
            var rows = data.rows || [];
            table.tBodies[0].innerHTML = rows.length
                ? rows.map(function (row) { return '<tr>' + cols.map(function (c) { return cell(row, c); }).join('') + '</tr>'; }).join('')
                : '<tr><td colspan="' + cols.length + '" class="text-center text-muted">' + esc(cfg.t.empty) + '</td></tr>';
            setPager(data.page || 1, data.pages || 1, data.total || 0);
        }).catch(function () {
            if (id !== state.req) { return; }
            table.tBodies[0].innerHTML = '<tr><td colspan="' + cols.length + '" class="text-center text-danger">' + esc(cfg.t.error) + '</td></tr>';
            info.textContent = '';
            pageInfo.textContent = '';
        });
    }
    function open(list) {
        if (!columns[list]) { return; }
        state.list = list;
        Array.prototype.forEach.call(tabs, function (b) {
            var on = b.getAttribute('data-lcr-list') === list;
            b.className = 'btn btn-sm ' + (on ? 'btn-primary' : 'btn-default');
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        load(1);
    }

    Array.prototype.forEach.call(tabs, function (b) {
        b.addEventListener('click', function () { search.value = ''; state.q = ''; open(b.getAttribute('data-lcr-list')); });
    });
    Array.prototype.forEach.call(document.querySelectorAll('[data-lcr-open]'), function (b) {
        b.addEventListener('click', function () {
            search.value = '';
            state.q = '';
            open(b.getAttribute('data-lcr-open'));
            document.getElementById('lcrLists').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
    prev.addEventListener('click', function () { if (state.page > 1) { load(state.page - 1); } });
    next.addEventListener('click', function () { load(state.page + 1); });
    var timer = null;
    search.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () { state.q = search.value.trim(); load(1); }, 350);
    });

    // Filters: "Period" (a day, week, month or year) or "Date range" (from - to).
    var form = document.getElementById('lcrFilters');
    var periodInput = document.getElementById('lcrPeriod');
    var dateInput = document.getElementById('lcrDate');
    var dateLabel = document.getElementById('lcrDateLabel');
    var fromInput = document.getElementById('lcrFrom');
    var toInput = document.getElementById('lcrTo');
    var filterText = @json($dateLabels);
    var filterHead = document.getElementById('lcrFilterHead');
    var filterToggle = document.getElementById('lcrFilterToggle');
    var filterStateKey = 'lm_customer_report_filter_collapsed_v1';
    function setFilterCollapsed(collapsed) {
        form.classList.toggle('collapsed', collapsed);
        filterToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        document.getElementById('lcrFilterToggleText').textContent = collapsed ? @json($text('Expand', 'ពង្រីក')) : @json($text('Collapse', 'បង្រួម'));
        var icon = document.getElementById('lcrFilterToggleIcon');
        icon.classList.toggle('fa-chevron-down', collapsed);
        icon.classList.toggle('fa-chevron-up', !collapsed);
        try { window.localStorage.setItem(filterStateKey, collapsed ? '1' : '0'); } catch (err) {}
    }
    try { setFilterCollapsed(window.localStorage.getItem(filterStateKey) === '1'); } catch (err) {}
    filterHead.addEventListener('click', function (e) {
        if (e.target.closest('.lcr-filter__reset')) { return; }
        setFilterCollapsed(!form.classList.contains('collapsed'));
    });
    if (window.jQuery && jQuery.fn.select2) {
        try { jQuery('#lcrBranch').select2({ width: '100%', minimumResultsForSearch: 8 }); } catch (err) {}
    }

    var lastPeriod = periodInput.value === 'custom' ? 'monthly' : periodInput.value;
    var today = new Date();
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function each(selector, fn) { Array.prototype.forEach.call(form.querySelectorAll(selector), fn); }

    function setMode(mode) {
        var range = mode === 'range';
        periodInput.value = range ? 'custom' : lastPeriod;
        each('[data-lcr-mode]', function (b) {
            var on = b.getAttribute('data-lcr-mode') === mode;
            b.classList.toggle('on', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        each('.lcr-when-period', function (el) { el.hidden = range; });
        each('.lcr-when-range', function (el) { el.hidden = !range; });
        dateInput.disabled = range;
        fromInput.disabled = !range;
        toInput.disabled = !range;
        if (range && rangePicker) {
            rangePicker.focus();
        }
    }
    each('[data-lcr-mode]', function (b) {
        b.addEventListener('click', function () { setMode(b.getAttribute('data-lcr-mode')); });
    });

    function setPeriod(p) {
        var current = dateInput.value || '';
        var y = current.slice(0, 4) || String(today.getFullYear());
        lastPeriod = p;
        periodInput.value = p;
        each('[data-lcr-period]', function (o) {
            var on = o.getAttribute('data-lcr-period') === p;
            o.classList.toggle('on', on);
            o.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        dateLabel.textContent = filterText[p] || filterText.date;
        var full = /^\d{4}-\d{2}-\d{2}$/.test(current) ? current
            : /^\d{4}-\d{2}$/.test(current) ? current + '-01'
            : /^\d{4}$/.test(current) ? current + '-' + pad(today.getMonth() + 1) + '-01'
            : y + '-' + pad(today.getMonth() + 1) + '-' + pad(today.getDate());
        dateInput.removeAttribute('min'); dateInput.removeAttribute('max'); dateInput.removeAttribute('step');
        if (p === 'monthly') { dateInput.type = 'month'; dateInput.value = full.slice(0, 7); }
        else if (p === 'yearly') { dateInput.type = 'number'; dateInput.min = '2000'; dateInput.max = '2100'; dateInput.step = '1'; dateInput.value = full.slice(0, 4); }
        else { dateInput.type = 'date'; dateInput.value = full; }
    }
    each('[data-lcr-period]', function (b) {
        b.addEventListener('click', function () { setPeriod(b.getAttribute('data-lcr-period')); });
    });

    // Date range: one box with ready-made ranges (Today, This month, ...) when the picker is loaded,
    // otherwise the two plain date boxes stay.
    var rangePicker = null;
    try {
        if (window.jQuery && jQuery.fn.daterangepicker && typeof moment !== 'undefined') {
            var fmt = typeof moment_date_format !== 'undefined' ? moment_date_format : 'DD/MM/YYYY';
            var $picker = jQuery('#lcrRangePicker');
            var start = moment(fromInput.value, 'YYYY-MM-DD');
            var end = moment(toInput.value, 'YYYY-MM-DD');
            if (!start.isValid()) { start = moment().startOf('month'); }
            if (!end.isValid()) { end = moment(); }
            var ranges = {};
            ranges[@json($text('Today', 'ថ្ងៃនេះ'))] = [moment(), moment()];
            ranges[@json($text('Yesterday', 'ម្សិលមិញ'))] = [moment().subtract(1, 'days'), moment().subtract(1, 'days')];
            ranges[@json($text('Last 7 days', '៧ ថ្ងៃចុងក្រោយ'))] = [moment().subtract(6, 'days'), moment()];
            ranges[@json($text('Last 30 days', '៣០ ថ្ងៃចុងក្រោយ'))] = [moment().subtract(29, 'days'), moment()];
            ranges[@json($text('This month', 'ខែនេះ'))] = [moment().startOf('month'), moment().endOf('month')];
            ranges[@json($text('Last month', 'ខែមុន'))] = [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')];
            ranges[@json($text('Last 3 months', '៣ ខែចុងក្រោយ'))] = [moment().subtract(2, 'month').startOf('month'), moment().endOf('month')];
            ranges[@json($text('This year', 'ឆ្នាំនេះ'))] = [moment().startOf('year'), moment().endOf('year')];
            ranges[@json($text('Last year', 'ឆ្នាំមុន'))] = [moment().subtract(1, 'year').startOf('year'), moment().subtract(1, 'year').endOf('year')];

            var show = function (s, e) {
                fromInput.value = s.format('YYYY-MM-DD');
                toInput.value = e.format('YYYY-MM-DD');
                $picker.val(s.format(fmt) + '  →  ' + e.format(fmt));
            };
            $picker.daterangepicker({
                startDate: start,
                endDate: end,
                ranges: ranges,
                showDropdowns: true,
                linkedCalendars: false,
                alwaysShowCalendars: true,
                // Both calendars are always open, so a "Custom range" item would do nothing:
                // staff pick a ready-made range on the left or click a start and an end day.
                showCustomRangeLabel: false,
                autoUpdateInput: false,
                opens: 'right',
                buttonClasses: 'btn',
                applyButtonClasses: 'applyBtn',
                cancelClass: 'cancelBtn',
                locale: {
                    format: fmt,
                    separator: ' → ',
                    applyLabel: @json($text('Apply', 'អនុវត្ត')),
                    cancelLabel: @json($text('Cancel', 'បោះបង់')),
                    customRangeLabel: @json($text('Choose dates', 'ជ្រើសរើសផ្ទាល់')),
                    firstDay: 1
                }
            });
            var drp = $picker.data('daterangepicker');
            if (drp && drp.container) {
                drp.container.addClass('lcr-drp');
                // The library never clears the old highlight, so "Last month" stayed lit after picking 10-20.
                var chooseLabel = drp.calculateChosenLabel;
                drp.calculateChosenLabel = function () {
                    this.container.find('.ranges li').removeClass('active');
                    return chooseLabel.apply(this, arguments);
                };
                drp.container.find('.ranges').append(
                    jQuery('<p class="lcr-drp-hint"></p>').text(@json($text('Or click a start day, then an end day on the calendar.', 'ឬចុចថ្ងៃចាប់ផ្តើម រួចចុចថ្ងៃបញ្ចប់ នៅលើប្រតិទិន។')))
                );
            }
            $picker.on('apply.daterangepicker', function (event, picker) {
                show(picker.startDate, picker.endDate);
                periodInput.value = 'custom';
                form.submit();
            });
            show(start, end);
            form.querySelector('.lcr-range-picker').hidden = false;
            form.querySelector('.lcr-range-native').hidden = true;
            rangePicker = $picker[0];
        }
    } catch (e) {
        rangePicker = null; // keep the plain date boxes
    }

    open('bad');
})();
</script>
@endsection
