@extends('layouts.app')
@section('title', 'Compare: Groups vs Rules')
@section('content')
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-7xl">
    @include('notificationcenter::partials.nav')

    <div class="nc-page-head">
        <div>
            <h1 class="nc-page-title">
                Compare: Groups vs Rules
                <span id="nc_shadow_status_badge" class="tw-ml-2 tw-inline-flex tw-items-center tw-px-2 tw-py-0.5 tw-rounded tw-text-xs tw-font-medium {{ $enabled ? 'tw-bg-green-100 tw-text-green-700' : 'tw-bg-gray-200 tw-text-gray-600' }}">
                    {{ $enabled ? 'ON' : 'OFF' }}
                </span>
            </h1>
            <p class="nc-page-sub">ប្រៀបធៀបថា Rules ផ្ញើទៅកន្លែងដូចគ្នានឹង Groups ចាស់ឬទេ។</p>
        </div>
        <div class="tw-flex tw-items-center tw-gap-2 tw-flex-wrap">
            @if($canToggle)
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="nc_shadow_toggle_btn">
                <i class="fa fa-power-off"></i> <span id="nc_shadow_toggle_label">{{ $enabled ? 'Turn OFF' : 'Turn ON' }}</span>
            </button>
            @endif
            @if($canManage)
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-error" id="nc_shadow_clear_btn">
                <i class="fa fa-trash"></i> Clear results
            </button>
            @endif
            <a href="{{ route('notificationcenter.rules.index') }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                <i class="fa fa-list"></i> Open Rules
            </a>
        </div>
    </div>

    <div class="tw-bg-amber-50 tw-border tw-border-amber-200 tw-rounded-lg tw-p-3 tw-mb-4 tw-text-sm tw-text-amber-800">
        <strong>How it works.</strong> Each event is sent by the old Groups until you switch it to Rules below. Either way, every send is compared: the side that is not sending only records where it <em>would</em> send.
        <div class="tw-mt-1">ព្រឹត្តិការណ៍នីមួយៗ ផ្ញើតាម Groups ចាស់ រហូតដល់អ្នកប្ដូរទៅ Rules ខាងក្រោម។ ខាងដែលមិនផ្ញើ គ្រាន់តែកត់ត្រាសម្រាប់ប្រៀបធៀបប៉ុណ្ណោះ។</div>
    </div>

    {{-- Who sends --}}
    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-4 tw-mb-4">
        <h2 class="tw-text-sm tw-font-semibold tw-text-gray-700 tw-mb-1">Who sends</h2>
        <p class="tw-text-xs tw-text-gray-500 tw-mb-3">ជ្រើសថាព្រឹត្តិការណ៍នីមួយៗ ផ្ញើតាម Groups ចាស់ ឬតាម Rules ថ្មី។ អាចប្ដូរត្រឡប់មកវិញបានគ្រប់ពេល។</p>
        <div class="table-responsive">
            <table class="tw-w-full tw-text-sm">
                <thead class="tw-bg-gray-50 tw-border-b"><tr>
                    <th class="tw-px-3 tw-py-2 tw-text-left tw-font-medium tw-text-gray-600">Event</th>
                    <th class="tw-px-3 tw-py-2 tw-text-left tw-font-medium tw-text-gray-600">Sending with</th>
                    <th class="tw-px-3 tw-py-2 tw-text-left tw-font-medium tw-text-gray-600">Active rules</th>
                    <th class="tw-px-3 tw-py-2 tw-text-left tw-font-medium tw-text-gray-600">Last 7 days</th>
                    <th class="tw-px-3 tw-py-2 tw-text-left tw-font-medium tw-text-gray-600">Action</th>
                </tr></thead>
                <tbody id="nc_routing_tbody" class="tw-divide-y"><tr><td colspan="5" class="tw-px-3 tw-py-4 tw-text-center tw-text-gray-400">Loading...</td></tr></tbody>
            </table>
        </div>
    </div>

    {{-- Summary --}}
    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-4 tw-mb-4">
        <h2 class="tw-text-sm tw-font-semibold tw-text-gray-700 tw-mb-3">Summary (last 7 days)</h2>
        <div class="row tw-mb-3">
            <div class="col-sm-4 tw-mb-2"><div class="tw-border tw-rounded-lg tw-p-3 tw-bg-gray-50">
                <div class="tw-text-xs tw-text-gray-500 tw-uppercase">Total</div>
                <div class="tw-text-2xl tw-font-semibold tw-text-gray-800" id="nc_shadow_sum_total">0</div>
            </div></div>
            <div class="col-sm-4 tw-mb-2"><div class="tw-border tw-rounded-lg tw-p-3 tw-bg-green-50">
                <div class="tw-text-xs tw-text-green-700 tw-uppercase">Match</div>
                <div class="tw-text-2xl tw-font-semibold tw-text-green-700" id="nc_shadow_sum_matched">0</div>
            </div></div>
            <div class="col-sm-4 tw-mb-2"><div class="tw-border tw-rounded-lg tw-p-3 tw-bg-red-50">
                <div class="tw-text-xs tw-text-red-700 tw-uppercase">Mismatch</div>
                <div class="tw-text-2xl tw-font-semibold tw-text-red-700" id="nc_shadow_sum_mismatched">0</div>
            </div></div>
        </div>
        <div id="nc_shadow_summary_empty" class="tw-text-sm tw-text-gray-500 tw-py-2" style="display:none;">No sends recorded yet. Results appear here after the next real stock transfer or stock report.</div>
        <div class="table-responsive" id="nc_shadow_summary_table_wrap">
            <table class="tw-w-full tw-text-sm">
                <thead class="tw-bg-gray-50 tw-border-b"><tr>
                    <th class="tw-px-3 tw-py-2 tw-text-left tw-font-medium tw-text-gray-600">Event</th>
                    <th class="tw-px-3 tw-py-2 tw-text-right tw-font-medium tw-text-gray-600">Total</th>
                    <th class="tw-px-3 tw-py-2 tw-text-right tw-font-medium tw-text-gray-600">Match</th>
                    <th class="tw-px-3 tw-py-2 tw-text-right tw-font-medium tw-text-gray-600">Mismatch</th>
                    <th class="tw-px-3 tw-py-2 tw-text-left tw-font-medium tw-text-gray-600">Last time</th>
                </tr></thead>
                <tbody id="nc_shadow_summary_tbody" class="tw-divide-y"><tr><td colspan="5" class="tw-px-3 tw-py-4 tw-text-center tw-text-gray-400">Loading...</td></tr></tbody>
            </table>
        </div>
    </div>

    {{-- Filters --}}
    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-4 tw-mb-4">
        <div class="row">
            <div class="col-sm-4"><div class="form-group tw-mb-0">
                <label for="nc_shadow_filter_status" class="tw-text-xs tw-text-gray-600">Status</label>
                <select class="form-control" id="nc_shadow_filter_status">
                    <option value="mismatch" selected>Mismatch only</option>
                    <option value="match">Match only</option>
                    <option value="all">All</option>
                </select>
            </div></div>
            <div class="col-sm-5"><div class="form-group tw-mb-0">
                <label for="nc_shadow_filter_event" class="tw-text-xs tw-text-gray-600">Event</label>
                <select class="form-control" id="nc_shadow_filter_event">
                    <option value="">All events</option>
                    @foreach($events as $key => $ev)
                        <option value="{{ $key }}">{{ $ev['label'] ?? $key }}</option>
                    @endforeach
                </select>
            </div></div>
            <div class="col-sm-3"><div class="form-group tw-mb-0">
                <label class="tw-text-xs tw-text-gray-600">&nbsp;</label>
                <div><button type="button" class="btn btn-default btn-block" id="nc_shadow_refresh_btn"><i class="fa fa-refresh"></i> Refresh</button></div>
            </div></div>
        </div>
    </div>

    {{-- Results --}}
    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border">
        <div class="table-responsive">
            <table class="tw-w-full tw-text-sm">
                <thead class="tw-bg-gray-50 tw-border-b"><tr>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Time</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Event</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Reference / details</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Result</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Old Groups</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Rules</th>
                </tr></thead>
                <tbody id="nc_shadow_tbody" class="tw-divide-y">
                    <tr><td colspan="6" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">Loading...</td></tr>
                </tbody>
            </table>
        </div>
        <div class="tw-flex tw-items-center tw-justify-between tw-p-3 tw-border-t tw-flex-wrap tw-gap-2">
            <div class="tw-text-sm tw-text-gray-500" id="nc_shadow_page_info">Page 1 of 1 (0 results)</div>
            <div class="tw-flex tw-items-center tw-gap-2">
                <button type="button" class="btn btn-default btn-sm" id="nc_shadow_prev_btn">Prev</button>
                <button type="button" class="btn btn-default btn-sm" id="nc_shadow_next_btn">Next</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('javascript')
<script>
$(document).ready(function () {
    'use strict';

    var canManage = @json((bool) $canManage);
    var canToggle = @json((bool) $canToggle);
    var csrfToken = @json(csrf_token());
    var enabled = @json((bool) $enabled);
    var urls = {
        list: @json(route('notificationcenter.shadow.list')),
        toggle: @json(route('notificationcenter.shadow.toggle')),
        clear: @json(route('notificationcenter.shadow.clear')),
        routing: @json(route('notificationcenter.routing.index')),
        routingUpdate: @json(route('notificationcenter.routing.update'))
    };
    var currentPage = 1, lastPage = 1, totalRows = 0, listSeq = 0;

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }
    var ncToast = {
        error: function (m) { toastr.error(escapeHtml(String(m))); },
        success: function (m) { toastr.success(escapeHtml(String(m))); },
        warning: function (m) { toastr.warning(escapeHtml(String(m))); },
        info: function (m) { toastr.info(escapeHtml(String(m))); }
    };
    function errorMessage(xhr) {
        var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
        if (body) {
            if (body.errors) {
                for (var key in body.errors) {
                    if (Object.prototype.hasOwnProperty.call(body.errors, key) && body.errors[key] && body.errors[key].length) {
                        return body.errors[key][0];
                    }
                }
            }
            if (body.msg) { return body.msg; }
            if (body.message) { return body.message; }
        }
        return 'Something went wrong';
    }
    function setBusy($btn, busy, label) {
        $btn.prop('disabled', busy);
        if (busy) { $btn.data('original-html', $btn.html()); $btn.html('<i class="fa fa-spinner fa-spin"></i> ' + (label || 'Please wait...')); }
        else { $btn.html($btn.data('original-html') || $btn.html()); }
    }

    function updateEnabledUi() {
        var $badge = $('#nc_shadow_status_badge');
        if (enabled) {
            $badge.removeClass('tw-bg-gray-200 tw-text-gray-600').addClass('tw-bg-green-100 tw-text-green-700').text('ON');
            $('#nc_shadow_toggle_label').text('Turn OFF');
        } else {
            $badge.removeClass('tw-bg-green-100 tw-text-green-700').addClass('tw-bg-gray-200 tw-text-gray-600').text('OFF');
            $('#nc_shadow_toggle_label').text('Turn ON');
        }
    }

    function renderRoutingRows(events) {
        events = events || [];
        if (!events.length) {
            $('#nc_routing_tbody').html('<tr><td colspan="5" class="tw-px-3 tw-py-4 tw-text-center tw-text-gray-400">No events.</td></tr>');
            return;
        }
        var html = '';
        events.forEach(function (ev) {
            var mode = String(ev.mode || 'legacy');
            var isRules = mode === 'rules';
            var eventKey = escapeHtml(ev.event_key || '');
            var label = escapeHtml(ev.event_label || ev.event_key || '');
            var sendingRules = parseInt(ev.sending_rules || 0, 10);
            var compared = parseInt(ev.compared_7d || 0, 10);
            var mismatched = parseInt(ev.mismatched_7d || 0, 10);
            var switchedAt = escapeHtml(ev.switched_at || '');
            var switchedBy = escapeHtml(ev.switched_by || '');

            var modeBadge = isRules
                ? '<span class="tw-inline-flex tw-items-center tw-px-2 tw-py-0.5 tw-rounded tw-text-xs tw-font-medium tw-bg-green-100 tw-text-green-700">Rules</span>'
                : '<span class="tw-inline-flex tw-items-center tw-px-2 tw-py-0.5 tw-rounded tw-text-xs tw-font-medium tw-bg-gray-200 tw-text-gray-700">Groups</span>';
            var since = '';
            if (switchedAt) {
                since = '<div class="tw-text-xs tw-text-gray-400 tw-mt-1">since ' + switchedAt + (switchedBy ? ' by ' + switchedBy : '') + '</div>';
            }

            var activeRules = '<span class="tw-text-gray-800">' + escapeHtml(String(sendingRules)) + '</span>';
            if (sendingRules === 0) {
                activeRules = '<span class="tw-text-red-600 tw-font-medium">' + escapeHtml(String(sendingRules)) + '</span>'
                    + '<div class="tw-text-xs tw-text-red-500">no rule can send</div>';
            }

            var last7 = '<span class="tw-text-gray-400">not compared yet</span>';
            if (compared > 0) {
                var mismatchPart = mismatched > 0
                    ? '<span class="tw-text-red-600">' + escapeHtml(String(mismatched)) + ' mismatch</span>'
                    : '<span class="tw-text-green-600">all match</span>';
                last7 = '<span class="tw-text-gray-700">' + escapeHtml(String(compared)) + ' compared</span> · ' + mismatchPart;
            }

            var action = '';
            if (canManage) {
                if (isRules) {
                    action = '<button type="button" class="btn btn-warning btn-xs nc-routing-action" data-event-key="' + eventKey + '" data-mode="rules">Back to Groups</button>';
                } else {
                    var disabledAttr = sendingRules === 0 ? ' disabled="disabled"' : '';
                    action = '<button type="button" class="btn btn-primary btn-xs nc-routing-action" data-event-key="' + eventKey + '" data-mode="legacy"' + disabledAttr + '>Switch to Rules</button>';
                }
            } else {
                action = '<span class="tw-text-xs tw-text-gray-400">—</span>';
            }

            html += '<tr>'
                + '<td class="tw-px-3 tw-py-2 tw-text-gray-800">' + label + '</td>'
                + '<td class="tw-px-3 tw-py-2">' + modeBadge + since + '</td>'
                + '<td class="tw-px-3 tw-py-2">' + activeRules + '</td>'
                + '<td class="tw-px-3 tw-py-2 tw-text-sm">' + last7 + '</td>'
                + '<td class="tw-px-3 tw-py-2">' + action + '</td>'
                + '</tr>';
        });
        $('#nc_routing_tbody').html(html);
    }

    function loadRouting() {
        $('#nc_routing_tbody').html('<tr><td colspan="5" class="tw-px-3 tw-py-4 tw-text-center tw-text-gray-400">Loading...</td></tr>');
        $.ajax({
            method: 'GET', url: urls.routing, dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) {
                    $('#nc_routing_tbody').html('<tr><td colspan="5" class="tw-px-3 tw-py-4 tw-text-center tw-text-red-500">Failed to load.</td></tr>');
                    ncToast.error((res && res.msg) ? res.msg : 'Failed to load routing.');
                    return;
                }
                renderRoutingRows(res.events || []);
            },
            error: function (xhr) {
                $('#nc_routing_tbody').html('<tr><td colspan="5" class="tw-px-3 tw-py-4 tw-text-center tw-text-red-500">Failed to load.</td></tr>');
                ncToast.error(errorMessage(xhr));
            }
        });
    }

    function postRoutingUpdate(eventKey, mode, force, $btn) {
        var pending = parseInt($btn.data('nc-pending') || 0, 10) + 1;
        $btn.data('nc-pending', pending);
        if (pending === 1) { setBusy($btn, true, 'Saving...'); }
        function done() {
            var left = parseInt($btn.data('nc-pending') || 0, 10) - 1;
            $btn.data('nc-pending', left);
            if (left > 0) { return; }
            $btn.removeData('nc-pending');
            setBusy($btn, false);
        }
        function ask(msg) {
            ncConfirm({ title: 'Please confirm', message: String(msg || 'Continue?'), confirmText: 'Continue', type: 'warning' },
                function () { postRoutingUpdate(eventKey, mode, true, $btn); });
        }
        $.ajax({
            method: 'POST', url: urls.routingUpdate, dataType: 'json',
            data: { _token: csrfToken, event_key: eventKey, mode: mode, force: force ? 1 : 0 },
            success: function (res) {
                if (res && res.needs_confirm === true) { ask(res.msg); return; }
                if (!res || res.success !== true) {
                    ncToast.error((res && res.msg) ? res.msg : 'Update failed.');
                    return;
                }
                ncToast.success(res.msg || 'Updated.');
                renderRoutingRows(res.events || []);
            },
            error: function (xhr) {
                var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                if (xhr && xhr.status === 409 && body && body.needs_confirm === true) { ask(body.msg); return; }
                ncToast.error(errorMessage(xhr));
            },
            complete: done
        });
    }

    function renderSummary(summary) {
        summary = summary || {};
        var total = parseInt(summary.total || 0, 10);
        $('#nc_shadow_sum_total').text(String(total));
        $('#nc_shadow_sum_matched').text(String(parseInt(summary.matched || 0, 10)));
        $('#nc_shadow_sum_mismatched').text(String(parseInt(summary.mismatched || 0, 10)));
        var events = summary.events || [];
        if (total === 0) {
            $('#nc_shadow_summary_empty').show();
            $('#nc_shadow_summary_table_wrap').hide();
            return;
        }
        $('#nc_shadow_summary_empty').hide();
        $('#nc_shadow_summary_table_wrap').show();
        if (!events.length) {
            $('#nc_shadow_summary_tbody').html('<tr><td colspan="5" class="tw-px-3 tw-py-4 tw-text-center tw-text-gray-400">No data yet.</td></tr>');
            return;
        }
        var html = '';
        events.forEach(function (ev) {
            var mm = parseInt(ev.mismatched || 0, 10);
            html += '<tr>'
                + '<td class="tw-px-3 tw-py-2 tw-text-gray-800">' + escapeHtml(ev.event_label || ev.event_key || '') + '</td>'
                + '<td class="tw-px-3 tw-py-2 tw-text-right tw-text-gray-700">' + escapeHtml(String(ev.total || 0)) + '</td>'
                + '<td class="tw-px-3 tw-py-2 tw-text-right tw-text-green-700">' + escapeHtml(String(ev.matched || 0)) + '</td>'
                + '<td class="tw-px-3 tw-py-2 tw-text-right ' + (mm > 0 ? 'tw-text-red-700 tw-font-medium' : 'tw-text-gray-500') + '">' + escapeHtml(String(mm)) + '</td>'
                + '<td class="tw-px-3 tw-py-2 tw-text-gray-500">' + escapeHtml(ev.last_at || '—') + '</td>'
                + '</tr>';
        });
        $('#nc_shadow_summary_tbody').html(html);
    }

    function renderTarget(t, side) {
        var state = String(t.state || 'same');
        var cls = 'tw-rounded tw-border tw-p-2 tw-mb-1 tw-bg-white tw-border-gray-200';
        var note = '';
        if (state === 'missing') {
            cls = 'tw-rounded tw-border tw-p-2 tw-mb-1 tw-bg-red-50 tw-border-red-200';
            note = '<div class="tw-text-xs tw-text-red-600 tw-mt-1">' + (side === 'legacy' ? 'not in Rules' : 'not in Groups') + '</div>';
        } else if (state === 'format') {
            cls = 'tw-rounded tw-border tw-p-2 tw-mb-1 tw-bg-amber-50 tw-border-amber-200';
            note = '<div class="tw-text-xs tw-text-amber-700 tw-mt-1">format differs</div>';
        }
        var line = escapeHtml(t.chat_id || '');
        if (parseInt(t.thread || 0, 10) > 0) { line += ' <span class="tw-text-gray-400">· topic ' + escapeHtml(String(t.thread)) + '</span>'; }
        if (t.scope) { line += ' <span class="tw-text-gray-400">· ' + escapeHtml(String(t.scope)) + '</span>'; }
        var times = parseInt(t.deliveries || 1, 10);
        if (side === 'legacy' && times > 1) { line += ' <span class="label label-warning" title="Old Groups send this chat several messages; Rules send once">sent ' + escapeHtml(String(times)) + '×</span>'; }
        var fmt = '';
        if (t.send_text) { fmt += '<span class="label label-info tw-mr-1">Text</span>'; }
        if (t.send_pdf) { fmt += '<span class="label label-primary tw-mr-1">PDF</span>'; }
        if (!fmt) { fmt = '<span class="tw-text-xs tw-text-gray-400">—</span>'; }
        var names = [];
        (t.sources || []).forEach(function (s) { names.push(escapeHtml(s.name || ('#' + String(s.id || '')))); });
        var srcHtml = names.length ? '<div class="tw-text-xs tw-text-gray-400 tw-mt-1">' + names.join(', ') + '</div>' : '';
        return '<div class="' + cls + '"><div class="tw-text-xs tw-text-gray-800">' + line + '</div><div class="tw-mt-1">' + fmt + '</div>' + srcHtml + note + '</div>';
    }
    function renderTargets(list, side) {
        list = list || [];
        if (!list.length) { return '<span class="tw-text-xs tw-text-gray-400">— nobody —</span>'; }
        var html = '';
        list.forEach(function (t) { html += renderTarget(t, side); });
        return html;
    }

    function renderResult(r) {
        if (r.is_match) { return '<span class="label label-success">Match</span>'; }
        var parts = [];
        var onlyLegacy = parseInt(r.only_legacy || 0, 10);
        var onlyRules = parseInt(r.only_rules || 0, 10);
        var fmt = parseInt(r.format || 0, 10);
        if (onlyLegacy > 0) { parts.push(String(onlyLegacy) + ' only in Groups'); }
        if (onlyRules > 0) { parts.push(String(onlyRules) + ' only in Rules'); }
        if (fmt > 0) { parts.push(String(fmt) + ' format'); }
        var detail = parts.length ? '<div class="tw-text-xs tw-text-red-600 tw-mt-1">' + escapeHtml(parts.join(' · ')) + '</div>' : '';
        return '<span class="label label-danger">Mismatch</span>' + detail;
    }
    function renderRows(rows) {
        rows = rows || [];
        if (!rows.length) {
            $('#nc_shadow_tbody').html('<tr><td colspan="6" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">No results.</td></tr>');
            return;
        }
        var html = '';
        rows.forEach(function (r) {
            var ref = '';
            if (r.reference_no) { ref += '<div class="tw-font-medium tw-text-gray-800">' + escapeHtml(r.reference_no) + '</div>'; }
            if (r.payload_text) { ref += '<div class="tw-text-xs tw-text-gray-500 tw-mt-1" style="white-space:pre-wrap;">' + escapeHtml(r.payload_text) + '</div>'; }
            if (!ref) { ref = '<span class="tw-text-xs tw-text-gray-400">—</span>'; }
            html += '<tr>'
                + '<td class="tw-px-4 tw-py-3 tw-align-top tw-text-xs tw-text-gray-600 tw-whitespace-nowrap">' + escapeHtml(r.created_at || '') + '</td>'
                + '<td class="tw-px-4 tw-py-3 tw-align-top tw-text-sm tw-text-gray-800">' + escapeHtml(r.event_label || r.event_key || '') + '</td>'
                + '<td class="tw-px-4 tw-py-3 tw-align-top">' + ref + '</td>'
                + '<td class="tw-px-4 tw-py-3 tw-align-top">' + renderResult(r) + '</td>'
                + '<td class="tw-px-4 tw-py-3 tw-align-top">' + renderTargets(r.legacy || [], 'legacy') + '</td>'
                + '<td class="tw-px-4 tw-py-3 tw-align-top">' + renderTargets(r.rules || [], 'rules') + '</td>'
                + '</tr>';
        });
        $('#nc_shadow_tbody').html(html);
    }
    function updatePagination() {
        $('#nc_shadow_page_info').text('Page ' + String(currentPage) + ' of ' + String(lastPage) + ' (' + String(totalRows) + ' results)');
        $('#nc_shadow_prev_btn').prop('disabled', currentPage <= 1);
        $('#nc_shadow_next_btn').prop('disabled', currentPage >= lastPage);
    }

    function loadList() {
        var mySeq = ++listSeq;
        $('#nc_shadow_tbody').html('<tr><td colspan="6" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">Loading...</td></tr>');
        $.ajax({
            method: 'GET', url: urls.list, dataType: 'json',
            data: { status: $('#nc_shadow_filter_status').val() || 'mismatch', event_key: $('#nc_shadow_filter_event').val() || '', page: currentPage },
            success: function (res) {
                if (mySeq !== listSeq) { return; }
                if (!res || res.success !== true) {
                    $('#nc_shadow_tbody').html('<tr><td colspan="6" class="tw-px-4 tw-py-8 tw-text-center tw-text-red-500">Failed to load results.</td></tr>');
                    ncToast.error((res && res.msg) ? res.msg : 'Failed to load results.');
                    return;
                }
                currentPage = Math.max(1, parseInt(res.page || 1, 10));
                lastPage = Math.max(1, parseInt(res.last_page || 1, 10));
                totalRows = parseInt(res.total || 0, 10);
                renderSummary(res.summary || {});
                renderRows(res.rows || []);
                updatePagination();
            },
            error: function (xhr) {
                if (mySeq !== listSeq) { return; }
                $('#nc_shadow_tbody').html('<tr><td colspan="6" class="tw-px-4 tw-py-8 tw-text-center tw-text-red-500">Failed to load results.</td></tr>');
                ncToast.error(errorMessage(xhr));
            }
        });
    }
    function doToggle() {
        var $btn = $('#nc_shadow_toggle_btn');
        setBusy($btn, true, 'Saving...');
        $.ajax({
            method: 'POST', url: urls.toggle, data: { _token: csrfToken }, dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) { ncToast.error((res && res.msg) ? res.msg : 'Toggle failed.'); return; }
                enabled = (typeof res.enabled !== 'undefined') ? !!res.enabled : !enabled;
                ncToast.success(res.msg || (enabled ? 'Shadow compare turned ON.' : 'Shadow compare turned OFF.'));
            },
            error: function (xhr) { ncToast.error(errorMessage(xhr)); },
            complete: function () { setBusy($btn, false); updateEnabledUi(); }
        });
    }
    function doClear(confirmed) {
        if (confirmed !== true) {
            ncConfirm({ title: 'Clear results', message: 'Clear all shadow compare results? This cannot be undone.', confirmText: 'Clear' },
                function () { doClear(true); });
            return;
        }
        var $btn = $('#nc_shadow_clear_btn');
        setBusy($btn, true, 'Clearing...');
        $.ajax({
            method: 'POST', url: urls.clear, data: { _token: csrfToken }, dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) { ncToast.error((res && res.msg) ? res.msg : 'Clear failed.'); return; }
                ncToast.success(res.msg || 'Results cleared.');
                currentPage = 1;
                loadList();
            },
            error: function (xhr) { ncToast.error(errorMessage(xhr)); },
            complete: function () { setBusy($btn, false); }
        });
    }

    $('#nc_routing_tbody').on('click', '.nc-routing-action', function () {
        var $btn = $(this);
        var eventKey = $btn.attr('data-event-key');
        var currentMode = $btn.attr('data-mode');
        var targetMode = (currentMode === 'rules') ? 'legacy' : 'rules';
        ncConfirm(targetMode === 'rules'
            ? { title: 'Switch to Rules', message: 'From now on this event is sent by the Rules, not by the Groups. Continue?', confirmText: 'Switch to Rules', type: 'warning' }
            : { title: 'Back to Groups', message: 'Send this event with the old Groups again?', confirmText: 'Back to Groups', type: 'warning' },
            function () { postRoutingUpdate(eventKey, targetMode, 0, $btn); });
    });

    $('#nc_shadow_filter_status, #nc_shadow_filter_event').on('change', function () { currentPage = 1; loadList(); });
    $('#nc_shadow_refresh_btn').on('click', function () { loadList(); });
    $('#nc_shadow_prev_btn').on('click', function () { if (currentPage > 1) { currentPage -= 1; loadList(); } });
    $('#nc_shadow_next_btn').on('click', function () { if (currentPage < lastPage) { currentPage += 1; loadList(); } });
    if (canToggle) { $('#nc_shadow_toggle_btn').on('click', doToggle); }
    if (canManage) { $('#nc_shadow_clear_btn').on('click', function () { doClear(); }); }

    updateEnabledUi();
    loadRouting();
    loadList();
});
</script>
@endsection
