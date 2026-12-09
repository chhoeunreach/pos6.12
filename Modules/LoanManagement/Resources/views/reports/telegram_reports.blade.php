@extends('loanmanagement::layouts.app')
@section('title', $isKhmer ? 'របាយការណ៍ Telegram' : 'Telegram Reports')
@section('hide_breadcrumb', '1')

@php
    $text = fn ($en, $km) => $isKhmer ? $km : $en;
    $typeLabels = [];
    foreach ($types as $type) {
        $typeLabels[$type] = \Modules\LoanManagement\Services\Reports\LoanTelegramReportService::typeLabel($type, $isKhmer);
    }
    $typeHelp = [
        'daily' => $text('New loans, repayments, active, paid off, late and bad customers of the day.', 'ភ្ញៀវថ្មី សងប្រាក់ ដំណើរការ បង់ផ្តាច់ យឺត និងខូច ប្រចាំថ្ងៃ'),
        'weekly' => $text('Last week (Monday – Sunday).', 'សប្តាហ៍មុន (ច័ន្ទ – អាទិត្យ)'),
        'monthly' => $text('Last month.', 'ខែមុន'),
        'yearly' => $text('Last year, sent on 1 January.', 'ឆ្នាំមុន ផ្ញើនៅថ្ងៃទី ១ មករា'),
        'closed_yearly' => $text('Every account closed (fully paid / paid off) last year, with the full list in PDF. Sent on 1 January.', 'គណនីបិទទាំងអស់ (សងគ្រប់ / បង់ផ្តាច់) ក្នុងឆ្នាំមុន មានបញ្ជីពេញក្នុង PDF ផ្ញើនៅថ្ងៃទី ១ មករា'),
    ];
    $weekdays = [1 => $text('Monday', 'ច័ន្ទ'), 2 => $text('Tuesday', 'អង្គារ'), 3 => $text('Wednesday', 'ពុធ'), 4 => $text('Thursday', 'ព្រហស្បតិ៍'), 5 => $text('Friday', 'សុក្រ'), 6 => $text('Saturday', 'សៅរ៍'), 7 => $text('Sunday', 'អាទិត្យ')];
    $canSchedule = $canManage && $allBranches;
    $groupJson = array_map(fn ($g) => [
        'id' => (int) $g->id, 'name' => $g->name, 'chat_id' => $g->chat_id, 'branch_ids' => $g->branch_ids,
        'report_types' => $g->report_types, 'send_pdf' => (bool) $g->send_pdf, 'is_active' => (bool) $g->is_active,
    ], $groups);
@endphp

@section('loan_css')
<style>
    .ltr-head { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:12px; }
    .ltr-head h1 { margin:0; font-size:20px; font-weight:700; }
    .ltr-head .ltr-sub { color:#64748b; font-size:13px; margin-top:4px; }
    .ltr-box { background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:12px 14px; margin-bottom:14px; }
    .ltr-box h2 { font-size:16px; font-weight:700; margin:0 0 10px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; }
    .ltr-table { margin-bottom:0; }
    .ltr-table th { font-size:12px; background:#f8fafc; white-space:nowrap; vertical-align:middle !important; }
    .ltr-table td { font-size:13px; vertical-align:middle !important; }
    .ltr-table .form-control { height:30px; padding:3px 6px; }
    .ltr-help { color:#64748b; font-size:12px; }
    .ltr-tag { display:inline-block; padding:1px 8px; border-radius:10px; font-size:12px; background:#e0f2fe; color:#075985; margin:1px 2px 1px 0; }
    .ltr-status { display:inline-block; padding:1px 8px; border-radius:10px; font-size:12px; }
    .ltr-status.s-sent { background:#dcfce7; color:#166534; } .ltr-status.s-failed { background:#fee2e2; color:#991b1b; }
    .ltr-status.s-off { background:#f1f5f9; color:#475569; }
    .ltr-actions { white-space:nowrap; }
    .ltr-actions .btn { margin:1px; }
    .ltr-branches { max-height:220px; overflow:auto; border:1px solid #e2e8f0; border-radius:6px; padding:6px 10px; }
    .ltr-branches label, .ltr-types label { font-weight:normal; display:block; margin:3px 0; }
    .ltr-preview { white-space:pre-wrap; background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:10px; max-height:380px; overflow:auto; font-size:13px; }
    .ltr-err { color:#991b1b; font-size:12px; max-width:360px; overflow-wrap:anywhere; }
</style>
@endsection

@section('content_body')
<div class="ltr-head">
    <div>
        <h1><i class="fa fa-paper-plane" aria-hidden="true"></i> {{ $text('Telegram Reports', 'របាយការណ៍ Telegram') }}</h1>
        <div class="ltr-sub">{{ $text('Reports go out automatically through the loan bot', 'របាយការណ៍ផ្ញើដោយស្វ័យប្រវត្តិតាម bot កម្ចី') }}@if($botUsername) <strong>{{ '@'.$botUsername }}</strong>@endif</div>
    </div>
    <div>
        @if($canSend)
            <button type="button" class="btn btn-primary" data-ltr-send><i class="fa fa-send" aria-hidden="true"></i> {{ $text('Send / preview a report', 'ផ្ញើ / មើលរបាយការណ៍') }}</button>
        @endif
        @if($canManage)
            <button type="button" class="btn btn-success" data-ltr-add><i class="fa fa-plus" aria-hidden="true"></i> {{ $text('Add group', 'បន្ថែមក្រុម') }}</button>
        @endif
    </div>
</div>

@unless($botReady)
    <div class="alert alert-warning">{{ $text('The loan Telegram bot token is not set. Set it in Settings → Business → Telegram before reports can be sent.', 'មិនទាន់កំណត់ token របស់ bot Telegram កម្ចីទេ។ សូមកំណត់ក្នុង ការកំណត់ → អាជីវកម្ម → Telegram ជាមុនសិន។') }}</div>
@endunless

{{-- Schedule --}}
<div class="ltr-box">
    <h2>
        <span><i class="fa fa-clock-o" aria-hidden="true"></i> {{ $text('Schedule', 'កាលវិភាគផ្ញើ') }}</span>
        @if($canSchedule)
            <button type="button" class="btn btn-sm btn-primary" id="ltrSaveSchedule"><i class="fa fa-save" aria-hidden="true"></i> {{ $text('Save schedule', 'រក្សាទុកកាលវិភាគ') }}</button>
        @endif
    </h2>
    <form id="ltrScheduleForm" onsubmit="return false">
        <div class="table-responsive">
            <table class="table table-bordered ltr-table">
                <thead>
                    <tr>
                        <th style="width:60px">{{ $text('On', 'បើក') }}</th>
                        <th>{{ $text('Report', 'របាយការណ៍') }}</th>
                        <th style="width:110px">{{ $text('Time', 'ម៉ោង') }}</th>
                        <th style="width:220px">{{ $text('When', 'ពេល') }}</th>
                        <th>{{ $text('Last sent period', 'រយៈពេលផ្ញើចុងក្រោយ') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($schedules as $type => $s)
                        <tr>
                            <td class="text-center"><input type="checkbox" name="schedules[{{ $type }}][is_enabled]" value="1" @checked((int) $s->is_enabled) @disabled(! $canSchedule) aria-label="{{ $typeLabels[$type] }}"></td>
                            <td><strong>{{ $typeLabels[$type] }}</strong><div class="ltr-help">{{ $typeHelp[$type] }}</div></td>
                            <td><input type="time" class="form-control" name="schedules[{{ $type }}][send_time]" value="{{ $s->send_time }}" required @disabled(! $canSchedule)></td>
                            <td>
                                @if($type === 'daily')
                                    <select class="form-control" name="schedules[daily][covers]" @disabled(! $canSchedule)>
                                        <option value="today" @selected(($s->covers ?? 'today') === 'today')>{{ $text('Every day, report of that day', 'រៀងរាល់ថ្ងៃ របាយការណ៍ថ្ងៃនោះ') }}</option>
                                        <option value="yesterday" @selected(($s->covers ?? '') === 'yesterday')>{{ $text('Every day, report of yesterday', 'រៀងរាល់ថ្ងៃ របាយការណ៍ម្សិលមិញ') }}</option>
                                    </select>
                                @elseif($type === 'weekly')
                                    <select class="form-control" name="schedules[weekly][weekday]" @disabled(! $canSchedule)>
                                        @foreach($weekdays as $n => $day)
                                            <option value="{{ $n }}" @selected((int) ($s->weekday ?: 1) === $n)>{{ $text('Every', 'រៀងរាល់ថ្ងៃ') }} {{ $day }}</option>
                                        @endforeach
                                    </select>
                                @elseif($type === 'monthly')
                                    <select class="form-control" name="schedules[monthly][day_of_month]" @disabled(! $canSchedule)>
                                        @for($d = 1; $d <= 28; $d++)
                                            <option value="{{ $d }}" @selected((int) ($s->day_of_month ?: 1) === $d)>{{ $text('Day', 'ថ្ងៃទី') }} {{ $d }} {{ $text('of each month', 'នៃខែនីមួយៗ') }}</option>
                                        @endfor
                                    </select>
                                @else
                                    <span class="ltr-help">{{ $text('1 January', 'ថ្ងៃទី ១ ខែមករា') }}</span>
                                @endif
                            </td>
                            <td class="ltr-help">{{ $s->last_period_key ?: '–' }}@if($s->last_run_at) · {{ \Carbon\Carbon::parse($s->last_run_at)->format('d/m/Y H:i') }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </form>
    <p class="ltr-help" style="margin:8px 0 0">
        {{ $text('The server must run the Laravel scheduler (php artisan schedule:run every minute). A report missed while the server was off is still sent a little later; it is never sent twice.', 'Server ត្រូវរត់ Laravel scheduler (php artisan schedule:run រៀងរាល់នាទី)។ បើ server បិទពេលដល់ម៉ោង ប្រព័ន្ធនឹងផ្ញើតាមក្រោយបន្តិច ហើយមិនផ្ញើស្ទួនទេ។') }}
        @unless($allBranches) {{ $text('Only head office can change the schedule.', 'មានតែការិយាល័យកណ្តាលទេដែលអាចកែកាលវិភាគបាន។') }} @endunless
    </p>
</div>

{{-- Groups --}}
<div class="ltr-box">
    <h2><span><i class="fa fa-users" aria-hidden="true"></i> {{ $text('Telegram groups', 'ក្រុម Telegram') }} ({{ count($groups) }})</span></h2>
    <div class="table-responsive">
        <table class="table table-bordered table-hover ltr-table" id="ltrGroups">
            <thead>
                <tr>
                    <th>{{ $text('Group', 'ក្រុម') }}</th>
                    <th>{{ $text('Branches', 'សាខា') }}</th>
                    <th>{{ $text('Receives', 'ទទួលរបាយការណ៍') }}</th>
                    <th>PDF</th>
                    <th>{{ $text('Status', 'ស្ថានភាព') }}</th>
                    <th>{{ $text('Last send', 'ផ្ញើចុងក្រោយ') }}</th>
                    <th>{{ $text('Actions', 'សកម្មភាព') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($groups as $g)
                    <tr data-group-row="{{ $g->id }}">
                        <td><strong>{{ $g->name }}</strong><div class="ltr-help">{{ $g->chat_id }}</div></td>
                        <td>
                            @if($g->branch_ids === null)
                                <span class="ltr-tag">{{ $text('All branches', 'គ្រប់សាខា') }}</span>
                            @else
                                @foreach($g->branch_ids as $bid)<span class="ltr-tag">{{ $branches[$bid] ?? '#'.$bid }}</span>@endforeach
                            @endif
                        </td>
                        <td>
                            @forelse($g->report_types as $type)<span class="ltr-tag">{{ $typeLabels[$type] ?? $type }}</span>@empty<span class="ltr-help">–</span>@endforelse
                        </td>
                        <td class="text-center">{!! (int) $g->send_pdf ? '<i class="fa fa-check text-success" aria-label="yes"></i>' : '–' !!}</td>
                        <td>
                            @if((int) $g->is_active)
                                <span class="ltr-status s-sent">{{ $text('Active', 'សកម្ម') }}</span>
                            @else
                                <span class="ltr-status s-off">{{ $text('Paused', 'ផ្អាក') }}</span>
                            @endif
                        </td>
                        <td>
                            @if($g->last_sent_at)
                                <span class="ltr-status s-{{ $g->last_status === 'sent' ? 'sent' : 'failed' }}">{{ $g->last_status === 'sent' ? $text('Sent', 'បានផ្ញើ') : $text('Failed', 'បរាជ័យ') }}</span>
                                <div class="ltr-help">{{ \Carbon\Carbon::parse($g->last_sent_at)->format('d/m/Y H:i') }}</div>
                                @if($g->last_error)<div class="ltr-err">{{ $g->last_error }}</div>@endif
                            @else
                                <span class="ltr-help">–</span>
                            @endif
                        </td>
                        <td class="ltr-actions">
                            @if($canManage)
                                <button type="button" class="btn btn-xs btn-default" data-ltr-edit="{{ $g->id }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $text('Edit', 'កែ') }}</button>
                            @endif
                            @if($canSend)
                                <button type="button" class="btn btn-xs btn-info" data-ltr-test="{{ $g->id }}"><i class="fa fa-plug" aria-hidden="true"></i> {{ $text('Test', 'តេស្ត') }}</button>
                                <button type="button" class="btn btn-xs btn-primary" data-ltr-send="{{ $g->id }}"><i class="fa fa-send" aria-hidden="true"></i> {{ $text('Send now', 'ផ្ញើឥឡូវ') }}</button>
                            @endif
                            @if($canManage)
                                <button type="button" class="btn btn-xs btn-warning" data-ltr-toggle="{{ $g->id }}">{{ (int) $g->is_active ? $text('Pause', 'ផ្អាក') : $text('Resume', 'បើកវិញ') }}</button>
                                <button type="button" class="btn btn-xs btn-danger" data-ltr-delete="{{ $g->id }}" data-name="{{ $g->name }}"><i class="fa fa-trash" aria-hidden="true"></i></button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center ltr-help">{{ $text('No group yet. Add the bot to a Telegram group, then add the group here.', 'មិនទាន់មានក្រុមទេ។ សូមបញ្ចូល bot ទៅក្នុងក្រុម Telegram រួចបន្ថែមក្រុមនៅទីនេះ។') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Log --}}
<div class="ltr-box">
    <h2>
        <span><i class="fa fa-history" aria-hidden="true"></i> {{ $text('Send log', 'កំណត់ត្រាការផ្ញើ') }}</span>
        <button type="button" class="btn btn-sm btn-default" id="ltrRefreshLog"><i class="fa fa-refresh" aria-hidden="true"></i> {{ $text('Refresh', 'ផ្ទុកឡើងវិញ') }}</button>
    </h2>
    <div class="table-responsive">
        <table class="table table-condensed ltr-table">
            <thead>
                <tr>
                    <th>{{ $text('Time', 'ពេល') }}</th><th>{{ $text('Group', 'ក្រុម') }}</th><th>{{ $text('Report', 'របាយការណ៍') }}</th>
                    <th>{{ $text('Period', 'រយៈពេល') }}</th><th>{{ $text('By', 'ដោយ') }}</th><th>{{ $text('Result', 'លទ្ធផល') }}</th>
                </tr>
            </thead>
            <tbody id="ltrLogBody"></tbody>
        </table>
    </div>
</div>

{{-- Group modal --}}
<div class="modal fade" id="ltrGroupModal" tabindex="-1" role="dialog" aria-labelledby="ltrGroupTitle">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="ltrGroupForm">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ $text('Close', 'បិទ') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="ltrGroupTitle"></h4>
            </div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <div class="form-group">
                    <label for="ltrName">{{ $text('Name', 'ឈ្មោះ') }} *</label>
                    <input type="text" class="form-control" id="ltrName" name="name" maxlength="150" required placeholder="{{ $text('e.g. Head office managers', 'ឧ. ក្រុមប្រធានការិយាល័យកណ្តាល') }}">
                </div>
                <div class="form-group">
                    <label for="ltrChat">Chat ID *</label>
                    <input type="text" class="form-control" id="ltrChat" name="chat_id" maxlength="64" required placeholder="-1001234567890">
                    <div class="ltr-help">{{ $text('Add the bot to the group first. Group IDs start with -100…; a channel can be @channelname.', 'បញ្ចូល bot ទៅក្នុងក្រុមជាមុនសិន។ ID ក្រុមចាប់ផ្តើមដោយ -100… ឬ channel អាចប្រើ @channelname') }}</div>
                </div>
                <div class="form-group">
                    <label>{{ $text('Branches', 'សាខា') }}</label>
                    @if($allBranches)
                        <label style="font-weight:normal;display:block"><input type="checkbox" id="ltrAllBranches"> <strong>{{ $text('All branches (head office)', 'គ្រប់សាខា (ការិយាល័យកណ្តាល)') }}</strong></label>
                    @endif
                    <div class="ltr-branches" id="ltrBranchList">
                        @foreach($branches as $id => $name)
                            <label><input type="checkbox" name="branch_ids[]" value="{{ $id }}"> {{ $name }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="form-group ltr-types">
                    <label>{{ $text('Reports this group receives', 'របាយការណ៍ដែលក្រុមនេះទទួល') }}</label>
                    @foreach($typeLabels as $type => $label)
                        <label><input type="checkbox" name="report_types[]" value="{{ $type }}"> {{ $label }}</label>
                    @endforeach
                </div>
                <div class="form-group">
                    <label style="font-weight:normal"><input type="checkbox" name="send_pdf" value="1" checked> {{ $text('Attach the PDF report', 'ភ្ជាប់របាយការណ៍ PDF') }}</label><br>
                    <label style="font-weight:normal"><input type="checkbox" name="is_active" value="1" checked> {{ $text('Active', 'សកម្ម') }}</label>
                </div>
                <div class="alert alert-danger hide" id="ltrGroupError" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">{{ $text('Cancel', 'បោះបង់') }}</button>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save" aria-hidden="true"></i> {{ $text('Save', 'រក្សាទុក') }}</button>
            </div>
        </form>
    </div>
</div>

{{-- Send / preview modal --}}
<div class="modal fade" id="ltrSendModal" tabindex="-1" role="dialog" aria-labelledby="ltrSendTitle">
    <div class="modal-dialog modal-lg" role="document">
        <form class="modal-content" id="ltrSendForm">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ $text('Close', 'បិទ') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="ltrSendTitle">{{ $text('Send / preview a report', 'ផ្ញើ / មើលរបាយការណ៍') }}</h4>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-sm-4 form-group">
                        <label for="ltrSendType">{{ $text('Report', 'របាយការណ៍') }}</label>
                        <select class="form-control" id="ltrSendType" name="type">
                            @foreach($typeLabels as $type => $label)<option value="{{ $type }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-4 form-group">
                        <label for="ltrSendDate" id="ltrSendDateLabel">{{ $text('Date', 'កាលបរិច្ឆេទ') }}</label>
                        <input type="date" class="form-control" id="ltrSendDate" name="date">
                    </div>
                    <div class="col-sm-4 form-group">
                        <label for="ltrSendGroup">{{ $text('To', 'ផ្ញើទៅ') }}</label>
                        <select class="form-control" id="ltrSendGroup" name="group_id">
                            <option value="">{{ $text('Every active group that receives it', 'គ្រប់ក្រុមសកម្មដែលទទួលរបាយការណ៍នេះ') }}</option>
                            @foreach($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="ltr-preview hide" id="ltrPreview" aria-live="polite"></div>
                <div class="alert hide" id="ltrSendResult" role="alert" style="margin-top:10px"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" id="ltrPreviewBtn"><i class="fa fa-eye" aria-hidden="true"></i> {{ $text('Preview message', 'មើលសារ') }}</button>
                <button type="button" class="btn btn-default" id="ltrPdfBtn"><i class="fa fa-file-pdf-o" aria-hidden="true"></i> {{ $text('Download PDF', 'ទាញយក PDF') }}</button>
                @if($canSend)
                    <button type="submit" class="btn btn-primary" id="ltrSendBtn"><i class="fa fa-send" aria-hidden="true"></i> {{ $text('Send to Telegram', 'ផ្ញើទៅ Telegram') }}</button>
                @endif
            </div>
        </form>
    </div>
</div>
@endsection

@section('loan_js')
<script>
(function () {
    var groups = @json($groupJson);
    var initialLogs = @json($logs);
    var typeLabels = @json($typeLabels);
    var km = @json($isKhmer);
    var urls = {
        store: @json(route('loan-management.reports.telegram.groups.store')),
        group: @json(url('/loan-management/reports/telegram/groups')),
        schedules: @json(route('loan-management.reports.telegram.schedules')),
        send: @json(route('loan-management.reports.telegram.send')),
        preview: @json(route('loan-management.reports.telegram.preview')),
        logs: @json(route('loan-management.reports.telegram.logs'))
    };
    var T = function (en, kh) { return km ? kh : en; };
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function esc(v) {
        return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function notify(ok, msg) {
        if (window.toastr) { ok ? toastr.success(msg) : toastr.error(msg); } else { alert(msg); }
    }
    function request(method, url, body) {
        var opts = { method: method, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
        if (body !== undefined) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok || j.success === false) {
                    var msg = j.msg || j.message || (T('Request failed', 'សំណើបរាជ័យ') + ' (' + r.status + ')');
                    if (j.errors) { msg = Object.keys(j.errors).map(function (k) { return j.errors[k].join(' '); }).join(' '); }
                    var err = new Error(msg); err.data = j; throw err;
                }
                return j;
            });
        });
    }
    function busy(btn, on) {
        if (!btn) return;
        btn.disabled = on;
        if (on) { btn.dataset.html = btn.innerHTML; btn.innerHTML = '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i> ' + T('Working…', 'កំពុងដំណើរការ…'); }
        else if (btn.dataset.html) { btn.innerHTML = btn.dataset.html; }
    }
    function reloadSoon() { setTimeout(function () { window.location.reload(); }, 700); }
    function groupById(id) { return groups.filter(function (g) { return g.id === Number(id); })[0]; }

    // ---- Log ----
    function renderLogs(logs) {
        var body = document.getElementById('ltrLogBody');
        if (!logs.length) {
            body.innerHTML = '<tr><td colspan="6" class="text-center ltr-help">' + esc(T('Nothing sent yet.', 'មិនទាន់មានការផ្ញើ')) + '</td></tr>';
            return;
        }
        body.innerHTML = logs.map(function (l) {
            var by = l.trigger === 'schedule' ? T('Schedule', 'ស្វ័យប្រវត្តិ') : (l.trigger === 'test' ? T('Test', 'តេស្ត') : T('Manual', 'ផ្ញើដោយដៃ'));
            var period = l.period_from === l.period_to ? l.period_from : (l.period_from + ' → ' + l.period_to);
            var result = l.status === 'sent'
                ? '<span class="ltr-status s-sent">' + esc(T('Sent', 'បានផ្ញើ')) + (Number(l.with_pdf) ? ' + PDF' : '') + '</span>'
                : '<span class="ltr-status s-failed">' + esc(l.status === 'partial' ? T('Text sent, PDF failed', 'ផ្ញើសាររួច PDF បរាជ័យ') : T('Failed', 'បរាជ័យ')) + '</span><div class="ltr-err">' + esc(l.error) + '</div>';
            return '<tr><td>' + esc(String(l.created_at || '').slice(0, 16)) + '</td><td>' + esc(l.group_name) + '</td><td>'
                + esc(typeLabels[l.report_type] || (l.report_type === 'test' ? T('Connection test', 'តេស្តការភ្ជាប់') : l.report_type))
                + '</td><td>' + esc(l.report_type === 'test' ? '' : period) + '</td><td>' + esc(by) + '</td><td>' + result + '</td></tr>';
        }).join('');
    }
    renderLogs(initialLogs);
    document.getElementById('ltrRefreshLog').addEventListener('click', function () {
        var btn = this; busy(btn, true);
        request('GET', urls.logs).then(function (j) { renderLogs(j.logs || []); }).catch(function (e) { notify(false, e.message); }).finally(function () { busy(btn, false); });
    });

    // ---- Schedule ----
    var saveSchedule = document.getElementById('ltrSaveSchedule');
    if (saveSchedule) {
        saveSchedule.addEventListener('click', function () {
            var form = document.getElementById('ltrScheduleForm');
            if (!form.reportValidity()) return;
            var out = {};
            [].forEach.call(form.elements, function (el) {
                var m = el.name.match(/^schedules\[(\w+)\]\[(\w+)\]$/);
                if (!m) return;
                out[m[1]] = out[m[1]] || { is_enabled: 0 };
                out[m[1]][m[2]] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : el.value;
            });
            busy(saveSchedule, true);
            request('POST', urls.schedules, { schedules: out })
                .then(function (j) { notify(true, j.msg || T('Saved', 'បានរក្សាទុក')); })
                .catch(function (e) { notify(false, e.message); })
                .finally(function () { busy(saveSchedule, false); });
        });
    }

    // ---- Group modal ----
    var gModal = $('#ltrGroupModal');
    var gForm = document.getElementById('ltrGroupForm');
    var allBox = document.getElementById('ltrAllBranches');
    var branchList = document.getElementById('ltrBranchList');
    function syncAll() {
        if (!allBox) return;
        branchList.querySelectorAll('input').forEach(function (i) { i.disabled = allBox.checked; if (allBox.checked) i.checked = false; });
    }
    if (allBox) allBox.addEventListener('change', syncAll);

    function openGroup(g) {
        gForm.reset();
        document.getElementById('ltrGroupError').classList.add('hide');
        document.getElementById('ltrGroupTitle').textContent = g ? T('Edit group', 'កែក្រុម') : T('Add group', 'បន្ថែមក្រុម');
        gForm.elements.id.value = g ? g.id : '';
        gForm.elements.name.value = g ? g.name : '';
        gForm.elements.chat_id.value = g ? g.chat_id : '';
        gForm.querySelectorAll('[name="branch_ids[]"]').forEach(function (i) { i.checked = !!(g && g.branch_ids && g.branch_ids.indexOf(Number(i.value)) !== -1); });
        gForm.querySelectorAll('[name="report_types[]"]').forEach(function (i) { i.checked = g ? g.report_types.indexOf(i.value) !== -1 : ['daily', 'monthly', 'yearly', 'closed_yearly'].indexOf(i.value) !== -1; });
        gForm.elements.send_pdf.checked = g ? g.send_pdf : true;
        gForm.elements.is_active.checked = g ? g.is_active : true;
        if (allBox) { allBox.checked = g ? g.branch_ids === null : false; syncAll(); }
        gModal.modal('show');
    }
    document.querySelectorAll('[data-ltr-add]').forEach(function (b) { b.addEventListener('click', function () { openGroup(null); }); });
    document.querySelectorAll('[data-ltr-edit]').forEach(function (b) { b.addEventListener('click', function () { openGroup(groupById(b.dataset.ltrEdit)); }); });

    gForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var errBox = document.getElementById('ltrGroupError');
        var branches = [].map.call(gForm.querySelectorAll('[name="branch_ids[]"]:checked'), function (i) { return Number(i.value); });
        if (!(allBox && allBox.checked) && !branches.length) {
            errBox.textContent = T('Choose the branches, or All branches.', 'សូមជ្រើសសាខា ឬ គ្រប់សាខា');
            errBox.classList.remove('hide');
            return;
        }
        var body = {
            name: gForm.elements.name.value,
            chat_id: gForm.elements.chat_id.value.trim(),
            branch_ids: allBox && allBox.checked ? [] : branches,
            report_types: [].map.call(gForm.querySelectorAll('[name="report_types[]"]:checked'), function (i) { return i.value; }),
            send_pdf: gForm.elements.send_pdf.checked ? 1 : 0,
            is_active: gForm.elements.is_active.checked ? 1 : 0
        };
        var id = gForm.elements.id.value;
        var btn = gForm.querySelector('[type=submit]');
        busy(btn, true);
        request(id ? 'PUT' : 'POST', id ? urls.group + '/' + id : urls.store, body)
            .then(function () { gModal.modal('hide'); notify(true, T('Saved', 'បានរក្សាទុក')); reloadSoon(); })
            .catch(function (e) { errBox.textContent = e.message; errBox.classList.remove('hide'); })
            .finally(function () { busy(btn, false); });
    });

    // ---- Row actions ----
    document.querySelectorAll('[data-ltr-test]').forEach(function (b) {
        b.addEventListener('click', function () {
            busy(b, true);
            request('POST', urls.group + '/' + b.dataset.ltrTest + '/test', {})
                .then(function (j) { notify(true, j.msg); reloadSoon(); })
                .catch(function (e) { notify(false, e.message); busy(b, false); });
        });
    });
    document.querySelectorAll('[data-ltr-toggle]').forEach(function (b) {
        b.addEventListener('click', function () {
            busy(b, true);
            request('POST', urls.group + '/' + b.dataset.ltrToggle + '/toggle', {})
                .then(function () { reloadSoon(); })
                .catch(function (e) { notify(false, e.message); busy(b, false); });
        });
    });
    document.querySelectorAll('[data-ltr-delete]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!confirm(T('Delete group "', 'លុបក្រុម "') + b.dataset.name + '"?')) return;
            busy(b, true);
            request('DELETE', urls.group + '/' + b.dataset.ltrDelete)
                .then(function () { reloadSoon(); })
                .catch(function (e) { notify(false, e.message); busy(b, false); });
        });
    });

    // ---- Send / preview modal ----
    var sModal = $('#ltrSendModal');
    var sForm = document.getElementById('ltrSendForm');
    var typeSel = document.getElementById('ltrSendType');
    var dateIn = document.getElementById('ltrSendDate');
    var dateLabel = document.getElementById('ltrSendDateLabel');
    var preview = document.getElementById('ltrPreview');
    var result = document.getElementById('ltrSendResult');
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function syncDate() {
        // Default to the period the schedule would send: today, last week, last month, last year.
        var d = new Date(), t = typeSel.value;
        preview.classList.add('hide'); result.classList.add('hide');
        if (t === 'monthly') {
            d = new Date(d.getFullYear(), d.getMonth() - 1, 1);
            dateIn.type = 'month'; dateIn.value = d.getFullYear() + '-' + pad(d.getMonth() + 1);
            dateLabel.textContent = T('Month', 'ខែ');
        } else if (t === 'yearly' || t === 'closed_yearly') {
            dateIn.type = 'number'; dateIn.min = 2000; dateIn.max = 2100; dateIn.value = d.getFullYear() - 1;
            dateLabel.textContent = T('Year', 'ឆ្នាំ');
        } else {
            if (t === 'weekly') { d.setDate(d.getDate() - 7); }
            dateIn.type = 'date'; dateIn.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
            dateLabel.textContent = t === 'weekly' ? T('A day in the week', 'ថ្ងៃណាមួយក្នុងសប្តាហ៍') : T('Date', 'កាលបរិច្ឆេទ');
        }
    }
    typeSel.addEventListener('change', syncDate);
    function params() {
        var p = new URLSearchParams();
        p.set('type', typeSel.value);
        if (dateIn.value) p.set('date', String(dateIn.value));
        var g = document.getElementById('ltrSendGroup').value;
        if (g) p.set('group_id', g);
        return p;
    }
    document.querySelectorAll('[data-ltr-send]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.getElementById('ltrSendGroup').value = b.dataset.ltrSend || '';
            var g = groupById(b.dataset.ltrSend);
            if (g && g.report_types.length) typeSel.value = g.report_types[0];
            syncDate();
            sModal.modal('show');
        });
    });
    document.getElementById('ltrPreviewBtn').addEventListener('click', function () {
        var btn = this; busy(btn, true);
        result.classList.add('hide');
        request('GET', urls.preview + '?' + params().toString())
            .then(function (j) { preview.innerHTML = j.message; preview.classList.remove('hide'); })
            .catch(function (e) { notify(false, e.message); })
            .finally(function () { busy(btn, false); });
    });
    document.getElementById('ltrPdfBtn').addEventListener('click', function () {
        var p = params(); p.set('pdf', '1');
        window.open(urls.preview + '?' + p.toString(), '_blank', 'noopener');
    });
    sForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var btn = document.getElementById('ltrSendBtn');
        if (!btn) return;
        var p = params(), body = {};
        p.forEach(function (v, k) { body[k] = v; });
        busy(btn, true);
        result.className = 'alert alert-info'; result.textContent = T('Sending… large reports can take a minute.', 'កំពុងផ្ញើ… របាយការណ៍ធំអាចចំណាយពេលមួយនាទី');
        request('POST', urls.send, body)
            .then(function (j) { result.className = 'alert alert-success'; result.textContent = j.msg; })
            .catch(function (e) { result.className = 'alert alert-danger'; result.textContent = e.message; })
            .finally(function () {
                busy(btn, false);
                request('GET', urls.logs).then(function (j) { renderLogs(j.logs || []); }).catch(function () {});
            });
    });
})();
</script>
@endsection
