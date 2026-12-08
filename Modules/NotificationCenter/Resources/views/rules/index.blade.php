@extends('layouts.app')
@section('title', 'Notification Rules')
@section('content')
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-7xl">
    @include('notificationcenter::partials.nav')

    <div class="nc-page-head">
        <div>
            <h1 class="nc-page-title">Notification Rules</h1>
            <p class="nc-page-sub">ច្បាប់កំណត់ថា ព្រឹត្តិការណ៍ណា ផ្ញើទៅ Telegram Group/Channel ណា តាមលក្ខខណ្ឌអ្វី។</p>
        </div>
        <div class="tw-flex tw-items-center tw-gap-2 tw-flex-wrap">
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="nc_rule_preview_btn">
                <i class="fa fa-search"></i> Preview (who receives?)
            </button>
            @if($canManage)
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary" id="nc_rule_import_btn">
                <i class="fa fa-download"></i> Import from legacy Groups
            </button>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary" id="nc_rule_add_btn">
                + Add Rule
            </button>
            @endif
        </div>
    </div>

    <div class="tw-bg-amber-50 tw-border tw-border-amber-200 tw-rounded-lg tw-p-3 tw-mb-4 tw-text-sm tw-text-amber-800">
        <strong>⚠️ Rules send only for events switched to Rules</strong> on the <a href="{{ route('notificationcenter.shadow.index') }}">Compare</a> tab; other events are still sent by the Groups.
        <div class="tw-mt-1">Rules ផ្ញើសារតែសម្រាប់ព្រឹត្តិការណ៍ដែលបានប្ដូរទៅ Rules នៅ tab Compare ប៉ុណ្ណោះ — ព្រឹត្តិការណ៍ផ្សេងទៀតនៅតែផ្ញើតាម Groups។</div>
    </div>

    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-4 tw-mb-4">
        <div class="row">
            <div class="col-sm-4">
                <div class="form-group tw-mb-0">
                    <label for="nc_rule_filter_event" class="tw-text-xs tw-text-gray-600">Event</label>
                    <select class="form-control" id="nc_rule_filter_event">
                        <option value="">All events</option>
                        @php
                            $eventsByModule = [];
                            foreach ($events as $ev) {
                                $eventsByModule[$ev['module']][] = $ev;
                            }
                        @endphp
                        @foreach($eventsByModule as $module => $moduleEvents)
                            <optgroup label="{{ $module }}">
                                @foreach($moduleEvents as $ev)
                                    <option value="{{ $ev['key'] }}">{{ $ev['label'] }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="col-sm-3">
                <div class="form-group tw-mb-0">
                    <label for="nc_rule_filter_status" class="tw-text-xs tw-text-gray-600">Status</label>
                    <select class="form-control" id="nc_rule_filter_status">
                        <option value="">All</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group tw-mb-0">
                    <label for="nc_rule_filter_search" class="tw-text-xs tw-text-gray-600">Search</label>
                    <input type="text" class="form-control" id="nc_rule_filter_search" placeholder="Rule name or destination name...">
                </div>
            </div>
            <div class="col-sm-1">
                <div class="form-group tw-mb-0">
                    <label class="tw-text-xs tw-text-gray-600">&nbsp;</label>
                    <div>
                        <button type="button" class="btn btn-default btn-block" id="nc_rule_clear_filters">Clear</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border">
        <div class="table-responsive">
            <table class="tw-w-full tw-text-sm" id="nc_rule_table">
                <thead class="tw-bg-gray-50 tw-border-b">
                    <tr>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Name</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Conditions</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Destinations</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Format</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Status</th>
                        @if($canManage)
                        <th class="tw-px-4 tw-py-3 tw-text-right tw-font-medium tw-text-gray-600">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody id="nc_rule_tbody" class="tw-divide-y">
                    <tr id="nc_rule_loading_row">
                        <td colspan="{{ $canManage ? 6 : 5 }}" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">Loading...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($canManage)
{{-- Add/Edit Rule Modal --}}
<div class="modal fade" id="nc_rule_modal" tabindex="-1" role="dialog" aria-labelledby="nc_rule_modal_title">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="nc_rule_modal_title">Add Rule</h4>
            </div>
            <div class="modal-body">
                <input type="hidden" id="nc_rule_id" value="">

                <div class="form-group" id="nc_rule_group_name">
                    <label for="nc_rule_name">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="nc_rule_name" maxlength="255" placeholder="e.g. Sales to Main Branch group">
                    <div class="help-block text-danger nc-rule-error" data-error-for="name" style="display:none;"></div>
                </div>

                <div class="form-group" id="nc_rule_group_event_key">
                    <label for="nc_rule_event_key">Event <span class="text-danger">*</span></label>
                    <select class="form-control" id="nc_rule_event_key">
                        <option value="">— Select event —</option>
                        @foreach($eventsByModule as $module => $moduleEvents)
                            <optgroup label="{{ $module }}">
                                @foreach($moduleEvents as $ev)
                                    <option value="{{ $ev['key'] }}">{{ $ev['label'] }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <p class="help-block" id="nc_rule_event_desc" style="min-height:18px;"></p>
                    <div class="help-block text-danger nc-rule-error" data-error-for="event_key" style="display:none;"></div>
                </div>

                <div class="tw-border tw-rounded-lg tw-p-3 tw-mb-4 tw-bg-gray-50">
                    <div class="tw-flex tw-items-center tw-justify-between tw-mb-2">
                        <label class="tw-text-sm tw-font-medium tw-text-gray-700 tw-mb-0">Conditions</label>
                        <span class="tw-text-xs tw-text-gray-400">All set conditions must match</span>
                    </div>
                    <div id="nc_rule_conditions_container">
                        <p class="tw-text-sm tw-text-gray-400 tw-mb-0">Select an event to see its conditions.</p>
                    </div>
                    <p class="help-block tw-mb-0 tw-mt-2" id="nc_rule_conditions_hint"></p>
                </div>

                <div class="form-group" id="nc_rule_group_destination_ids">
                    <div class="tw-flex tw-items-center tw-justify-between">
                        <label>Destinations <span class="text-danger">*</span></label>
                        <a href="{{ route('notificationcenter.destinations.index') }}" target="_blank" class="tw-text-xs">
                            <i class="fa fa-external-link"></i> Manage destinations
                        </a>
                    </div>
                    <input type="text" class="form-control tw-mb-2" id="nc_rule_dest_search" placeholder="Search destinations...">
                    <div id="nc_rule_destinations_list" class="tw-border tw-rounded tw-p-2 tw-bg-white" style="max-height: 220px; overflow-y: auto;">
                        @if(count($destinations) === 0)
                            <div class="tw-text-sm tw-text-gray-500 tw-p-2" id="nc_rule_dest_empty">
                                No destinations yet. <a href="{{ route('notificationcenter.destinations.index') }}" target="_blank">Create one first</a>.
                            </div>
                        @else
                            @foreach($destinations as $d)
                                <label class="nc-rule-dest-item tw-flex tw-items-start tw-gap-2 tw-py-1 tw-px-1 tw-mb-0 tw-cursor-pointer" data-search="{{ strtolower($d['name'].' '.$d['chat_id']) }}">
                                    <input type="checkbox" class="nc-rule-dest-cb" value="{{ $d['id'] }}" style="margin-top:3px;">
                                    <span class="tw-text-sm">
                                        <span class="tw-font-medium">{{ $d['name'] }}</span>
                                        <span class="tw-text-gray-400 tw-text-xs">{{ $d['chat_id'] }}</span>
                                        @if($d['topic'])
                                            <span class="label label-info tw-ml-1">topic {{ $d['topic'] }}</span>
                                        @endif
                                        @if(!$d['is_active'])
                                            <span class="tw-text-xs tw-text-gray-400">(inactive)</span>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        @endif
                    </div>
                    <div class="help-block text-danger nc-rule-error" data-error-for="destination_ids" style="display:none;"></div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group" id="nc_rule_group_send_text">
                            <label>Format <span class="text-danger">*</span></label>
                            <div class="checkbox" style="margin-top:0;">
                                <label>
                                    <input type="checkbox" id="nc_rule_send_text" value="1" checked> Text message
                                </label>
                            </div>
                            <div class="checkbox">
                                <label id="nc_rule_send_pdf_label">
                                    <input type="checkbox" id="nc_rule_send_pdf" value="1"> PDF
                                </label>
                                <span id="nc_rule_pdf_hint" class="tw-text-xs tw-text-gray-400 tw-ml-2" style="display:none;">(not supported for this event)</span>
                            </div>
                            <div class="help-block text-danger nc-rule-error" data-error-for="send_text" style="display:none;"></div>
                            <div class="help-block text-danger nc-rule-error" data-error-for="send_pdf" style="display:none;"></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label>&nbsp;</label>
                            <div class="checkbox" style="margin-top:0;">
                                <label>
                                    <input type="checkbox" id="nc_rule_is_active" value="1" checked> Active
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group" id="nc_rule_group_template" style="display:none;">
                    <label for="nc_rule_template_id">Message template <span class="tw-text-xs tw-text-gray-400">(optional)</span></label>
                    <select class="form-control" id="nc_rule_template_id"></select>
                    <p class="help-block tw-text-xs">Default = the active template of this event (Templates tab).
                        <br>លំនាំដើម = Template សកម្មរបស់ព្រឹត្តិការណ៍នេះ (tab Templates)។</p>
                    <div class="help-block text-danger nc-rule-error" data-error-for="template_id" style="display:none;"></div>
                </div>

                <div class="form-group" id="nc_rule_group_schedule" style="display:none;">
                    <label>Send time <span class="tw-text-xs tw-text-gray-400">(optional)</span></label>
                    <div class="row">
                        <div class="col-xs-6" id="nc_rule_weekday_wrap" style="display:none;">
                            <select class="form-control" id="nc_rule_schedule_weekday">
                                <option value="">Day from Settings</option>
                                <option value="1">Monday</option>
                                <option value="2">Tuesday</option>
                                <option value="3">Wednesday</option>
                                <option value="4">Thursday</option>
                                <option value="5">Friday</option>
                                <option value="6">Saturday</option>
                                <option value="7">Sunday</option>
                            </select>
                        </div>
                        <div class="col-xs-6">
                            <input type="time" class="form-control" id="nc_rule_schedule_time" placeholder="HH:MM">
                        </div>
                    </div>
                    <p class="help-block tw-text-xs">Empty = the time in Settings. Used only when this report is sent with Rules (Compare › Who sends).
                        <br>ទុកទទេ = ម៉ោងក្នុង Settings។ ប្រើតែពេលរបាយការណ៍នេះផ្ញើតាម Rules ប៉ុណ្ណោះ។</p>
                    <div class="help-block text-danger nc-rule-error" data-error-for="schedule_time" style="display:none;"></div>
                    <div class="help-block text-danger nc-rule-error" data-error-for="schedule_weekday" style="display:none;"></div>
                </div>

                <div class="form-group" id="nc_rule_group_note">
                    <label for="nc_rule_note">Note</label>
                    <textarea class="form-control" id="nc_rule_note" rows="2" maxlength="1000" placeholder="Optional note"></textarea>
                    <div class="help-block text-danger nc-rule-error" data-error-for="note" style="display:none;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="nc_rule_save_btn">
                    <i class="fa fa-save"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- Preview Modal (available to everyone who can view) --}}
<div class="modal fade" id="nc_rule_preview_modal" tabindex="-1" role="dialog" aria-labelledby="nc_rule_preview_modal_title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="nc_rule_preview_modal_title">Preview: who would receive this?</h4>
            </div>
            <div class="modal-body">
                <p class="tw-text-sm tw-text-gray-500">Simulate an event to see which destinations would receive it. Nothing is sent.</p>

                <div class="form-group">
                    <label for="nc_preview_event_key">Event <span class="text-danger">*</span></label>
                    <select class="form-control" id="nc_preview_event_key">
                        <option value="">— Select event —</option>
                        @foreach($eventsByModule as $module => $moduleEvents)
                            <optgroup label="{{ $module }}">
                                @foreach($moduleEvents as $ev)
                                    <option value="{{ $ev['key'] }}">{{ $ev['label'] }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>

                <div id="nc_preview_inputs" class="tw-mb-3"></div>

                <button type="button" class="btn btn-info" id="nc_preview_check_btn">
                    <i class="fa fa-search"></i> Check
                </button>

                <div id="nc_preview_result" class="tw-mt-4" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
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
    var csrfToken = @json(csrf_token());
    var businessLocations = @json($business_locations);
    var eventsMap = @json($events);
    var conditionTypes = @json($conditionTypes);
    var destinationsList = @json($destinations);
    var templatesList = @json($templates);
    var urls = {
        list: @json(route('notificationcenter.rules.list')),
        store: @json(route('notificationcenter.rules.store')),
        import: @json(route('notificationcenter.rules.import')),
        preview: @json(route('notificationcenter.rules.preview')),
        update: @json(route('notificationcenter.rules.update', ['id' => '__ID__'])),
        destroy: @json(route('notificationcenter.rules.destroy', ['id' => '__ID__'])),
        toggle: @json(route('notificationcenter.rules.toggle', ['id' => '__ID__'])),
        duplicate: @json(route('notificationcenter.rules.duplicate', ['id' => '__ID__']))
    };

    var allRules = [];

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    var ncToast = {
        error: function (m) { toastr.error(escapeHtml(String(m))); },
        success: function (m) { toastr.success(escapeHtml(String(m))); },
        warning: function (m) { toastr.warning(escapeHtml(String(m))); },
        info: function (m) { toastr.info(escapeHtml(String(m))); }
    };

    function idUrl(template, id) {
        return template.replace('__ID__', String(id));
    }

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
            if (body.msg) {
                return body.msg;
            }
            if (body.message) {
                return body.message;
            }
        }
        return 'Something went wrong';
    }

    function clearErrors() {
        $('.nc-rule-error').hide().text('');
        $('#nc_rule_modal .form-group').removeClass('has-error');
        $('#nc_rule_modal .nc-cond-group').removeClass('has-error');
    }

    function showFieldErrors(errors) {
        if (!errors) {
            return;
        }
        Object.keys(errors).forEach(function (key) {
            var msg = (errors[key] && errors[key][0]) ? errors[key][0] : '';
            var $err = $('.nc-rule-error[data-error-for="' + key + '"]');
            if ($err.length) {
                $err.text(msg).show();
                var $group = $err.closest('.form-group');
                if ($group.length) {
                    $group.addClass('has-error');
                } else {
                    $err.closest('.nc-cond-group').addClass('has-error');
                }
                return;
            }
            // Fallback: show under destination_ids for unknown condition keys
            if (key.indexOf('conditions.') === 0) {
                var $fallback = $('.nc-rule-error[data-error-for="__conditions__"]');
                if ($fallback.length) {
                    $fallback.text(msg).show();
                }
            }
        });
    }

    function setBusy($btn, busy, label) {
        $btn.prop('disabled', busy);
        if (busy) {
            $btn.data('original-html', $btn.html());
            $btn.html('<i class="fa fa-spinner fa-spin"></i> ' + (label || 'Please wait...'));
        } else {
            $btn.html($btn.data('original-html') || $btn.html());
        }
    }

    function eventDef(key) {
        return eventsMap && eventsMap[key] ? eventsMap[key] : null;
    }

    function eventLabel(key) {
        var ev = eventDef(key);
        return ev ? ev.label : key;
    }

    // ---------------------- Filters / list ----------------------

    function loadRules() {
        $('#nc_rule_tbody').html('<tr><td colspan="' + (canManage ? 6 : 5) + '" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">Loading...</td></tr>');
        $.ajax({
            method: 'GET',
            url: urls.list,
            dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) {
                    $('#nc_rule_tbody').html('<tr><td colspan="' + (canManage ? 6 : 5) + '" class="tw-px-4 tw-py-8 tw-text-center tw-text-red-500">Failed to load rules.</td></tr>');
                    ncToast.error((res && res.msg) ? res.msg : 'Failed to load rules.');
                    return;
                }
                allRules = res.rules || [];
                renderTable();
            },
            error: function (xhr) {
                $('#nc_rule_tbody').html('<tr><td colspan="' + (canManage ? 6 : 5) + '" class="tw-px-4 tw-py-8 tw-text-center tw-text-red-500">Failed to load rules.</td></tr>');
                ncToast.error(errorMessage(xhr));
            }
        });
    }

    function matchesFilters(r) {
        var q = ($('#nc_rule_filter_search').val() || '').toLowerCase().trim();
        var ev = ($('#nc_rule_filter_event').val() || '');
        var status = ($('#nc_rule_filter_status').val() || '').toLowerCase();

        if (ev && String(r.event_key || '') !== ev) {
            return false;
        }
        if (status === 'active' && !r.is_active) {
            return false;
        }
        if (status === 'inactive' && r.is_active) {
            return false;
        }
        if (q) {
            var hay = [r.name || ''];
            (r.destinations || []).forEach(function (d) { hay.push(d.name || ''); });
            if (hay.join(' ').toLowerCase().indexOf(q) === -1) {
                return false;
            }
        }
        return true;
    }

    function renderTable() {
        var rows = allRules.filter(matchesFilters);
        if (!rows.length) {
            var msg = allRules.length === 0 ? 'No rules yet.' : 'No matching rules.';
            $('#nc_rule_tbody').html('<tr><td colspan="' + (canManage ? 6 : 5) + '" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">' + escapeHtml(msg) + '</td></tr>');
            return;
        }

        var groups = [];
        var groupIndex = {};
        rows.forEach(function (r) {
            var k = String(r.event_key || '');
            if (!Object.prototype.hasOwnProperty.call(groupIndex, k)) {
                groupIndex[k] = groups.length;
                groups.push({ key: k, label: r.event_label || eventLabel(k), known: r.event_known !== false, rules: [] });
            }
            groups[groupIndex[k]].rules.push(r);
        });

        var html = '';
        groups.forEach(function (g) {
            var unknownBadge = g.known ? '' : ' <span class="label label-danger tw-ml-2">unknown event</span>';
            html += '<tr class="tw-bg-gray-100">';
            html += '<td colspan="' + (canManage ? 6 : 5) + '" class="tw-px-4 tw-py-2 tw-font-semibold tw-text-gray-700">';
            html += '<i class="fa fa-bolt tw-text-amber-500 tw-mr-1"></i>' + escapeHtml(g.label) + unknownBadge;
            html += ' <span class="tw-text-xs tw-font-normal tw-text-gray-400">(' + g.rules.length + ')</span>';
            html += '</td></tr>';
            g.rules.forEach(function (r) {
                html += renderRuleRow(r);
            });
        });

        $('#nc_rule_tbody').html(html);
    }

    function renderRuleRow(r) {
        var nameHtml = '<div class="tw-font-medium tw-text-gray-800">' + escapeHtml(r.name || '') + '</div>';
        if (r.note) {
            nameHtml += '<div class="tw-text-xs tw-text-gray-400 tw-mt-1">' + escapeHtml(r.note) + '</div>';
        }
        if (r.legacy_group_id) {
            nameHtml += '<div class="tw-mt-1"><span class="label label-default">legacy #' + escapeHtml(String(r.legacy_group_id)) + '</span></div>';
        }
        if (r.event_known === false) {
            nameHtml += '<div class="tw-mt-1"><span class="label label-danger">unknown event</span></div>';
        }

        var condHtml = '<span class="tw-text-sm tw-text-gray-700">' + escapeHtml(r.conditions_summary || 'No conditions') + '</span>';
        if (r.schedule_summary) {
            condHtml += '<div class="tw-mt-1"><span class="label label-default"><i class="fa fa-clock-o"></i> ' + escapeHtml(r.schedule_summary) + '</span></div>';
        }

        var destHtml = '';
        var dests = r.destinations || [];
        if (!dests.length) {
            destHtml = '<span class="tw-text-xs tw-text-gray-400">No destinations</span>';
        } else {
            destHtml = '<div class="tw-flex tw-flex-wrap tw-gap-1">';
            dests.forEach(function (d) {
                var inactive = !d.is_active;
                var cls = inactive
                    ? 'tw-bg-gray-100 tw-text-gray-400 tw-border-gray-200'
                    : 'tw-bg-blue-50 tw-text-blue-700 tw-border-blue-200';
                destHtml += '<span class="tw-inline-flex tw-items-center tw-px-2 tw-py-0.5 tw-rounded tw-border tw-text-xs ' + cls + '">'
                    + escapeHtml(d.name || '')
                    + (inactive ? ' <span class="tw-ml-1">(inactive)</span>' : '')
                    + '</span>';
            });
            destHtml += '</div>';
        }

        var fmtHtml = '';
        if (r.send_text) {
            fmtHtml += '<span class="label label-info tw-mr-1">Text</span>';
        }
        if (r.send_pdf) {
            fmtHtml += '<span class="label label-primary">PDF</span>';
        }
        if (!r.send_text && !r.send_pdf) {
            fmtHtml = '<span class="tw-text-xs tw-text-gray-400">—</span>';
        }

        var statusHtml = '';
        if (r.is_active) {
            statusHtml = '<span class="label label-success">Active</span>';
        } else {
            statusHtml = '<span class="label label-default">Inactive</span>';
        }
        if (canManage) {
            statusHtml = '<button type="button" class="btn btn-xs ' + (r.is_active ? 'btn-success' : 'btn-default') + ' nc-rule-toggle" data-id="' + escapeHtml(String(r.id)) + '" title="Toggle active">'
                + (r.is_active ? 'Active' : 'Inactive') + '</button>';
        }

        var html = '<tr data-id="' + escapeHtml(String(r.id)) + '">';
        html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + nameHtml + '</td>';
        html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + condHtml + '</td>';
        html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + destHtml + '</td>';
        html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + fmtHtml + '</td>';
        html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + statusHtml + '</td>';
        if (canManage) {
            html += '<td class="tw-px-4 tw-py-3 tw-align-top tw-text-right tw-whitespace-nowrap">';
            html += '<button type="button" class="btn btn-xs btn-default nc-rule-edit" data-id="' + escapeHtml(String(r.id)) + '"><i class="fa fa-edit"></i> Edit</button> ';
            html += '<button type="button" class="btn btn-xs btn-default nc-rule-duplicate" data-id="' + escapeHtml(String(r.id)) + '" title="Duplicate"><i class="fa fa-copy"></i></button> ';
            html += '<button type="button" class="btn btn-xs btn-danger nc-rule-delete" data-id="' + escapeHtml(String(r.id)) + '"><i class="fa fa-trash"></i></button>';
            html += '</td>';
        }
        html += '</tr>';
        return html;
    }

    // ---------------------- Conditions (rule modal) ----------------------

    function destroyConditionSelect2() {
        $('#nc_rule_conditions_container').find('select.nc-rule-condition').each(function () {
            var $el = $(this);
            if ($.fn.select2 && $el.data('select2')) {
                $el.select2('destroy');
            }
        });
    }

    function renderConditions(eventKey, existingConditions) {
        destroyConditionSelect2();
        var ev = eventDef(eventKey);
        var $container = $('#nc_rule_conditions_container');
        var $hint = $('#nc_rule_conditions_hint');
        $container.empty();
        $hint.text('');

        if (!ev) {
            $container.html('<p class="tw-text-sm tw-text-gray-400 tw-mb-0">Select an event to see its conditions.</p>');
            return;
        }

        var conds = ev.conditions || [];
        if (!conds.length) {
            $container.html('<p class="tw-text-sm tw-text-gray-400 tw-mb-0">This event has no conditions.</p>');
            $hint.text(ev.empty_conditions_hint || '');
            return;
        }

        conds.forEach(function (name) {
            var def = conditionTypes[name];
            if (!def) {
                return;
            }
            var existing = existingConditions && Object.prototype.hasOwnProperty.call(existingConditions, name)
                ? existingConditions[name] : null;
            var fieldHtml = '';
            var help = '';

            if (def.type === 'locations') {
                fieldHtml += '<select multiple size="6" class="form-control nc-rule-condition" data-cond="' + escapeHtml(name) + '" data-type="locations" id="nc_rule_cond_' + escapeHtml(name) + '">';
                Object.keys(businessLocations || {}).forEach(function (locId) {
                    var selected = Array.isArray(existing) && existing.map(String).indexOf(String(locId)) !== -1;
                    fieldHtml += '<option value="' + escapeHtml(String(locId)) + '"' + (selected ? ' selected' : '') + '>' + escapeHtml(String(businessLocations[locId])) + '</option>';
                });
                if (Array.isArray(existing)) {
                    existing.forEach(function (savedId) {
                        if (!Object.prototype.hasOwnProperty.call(businessLocations || {}, String(savedId))) {
                            fieldHtml += '<option value="' + escapeHtml(String(savedId)) + '" selected>Branch #' + escapeHtml(String(savedId)) + ' (inactive / not available)</option>';
                        }
                    });
                }
                fieldHtml += '</select>';
            } else if (def.type === 'number') {
                var val = (existing !== null && existing !== undefined && existing !== '') ? String(existing) : '';
                fieldHtml += '<input type="number" min="0" step="0.01" class="form-control nc-rule-condition" data-cond="' + escapeHtml(name) + '" data-type="number" id="nc_rule_cond_' + escapeHtml(name) + '" value="' + escapeHtml(val) + '" placeholder="0.00">';
            } else {
                return;
            }

            var block = '<div class="form-group nc-cond-group tw-mb-3" data-cond-group="' + escapeHtml(name) + '">';
            block += '<label class="tw-text-sm tw-text-gray-700" for="nc_rule_cond_' + escapeHtml(name) + '">' + escapeHtml(def.label || name) + '</label>';
            block += fieldHtml;
            block += '<div class="help-block text-danger nc-rule-error" data-error-for="conditions.' + escapeHtml(name) + '" style="display:none;"></div>';
            block += '</div>';
            $container.append(block);
        });

        $container.append('<div class="help-block text-danger nc-rule-error" data-error-for="__conditions__" style="display:none;"></div>');
        $hint.text(ev.empty_conditions_hint || '');

        // init select2 for location multi-selects
        if ($.fn.select2) {
            $container.find('select.nc-rule-condition[data-type="locations"]').each(function () {
                $(this).select2({ width: '100%', dropdownParent: $('#nc_rule_modal') });
            });
        }
    }

    function collectConditions() {
        var conditions = {};
        $('#nc_rule_conditions_container').find('.nc-rule-condition').each(function () {
            var $el = $(this);
            var name = $el.data('cond');
            var type = $el.data('type');
            if (!name) {
                return;
            }
            if (type === 'locations') {
                var vals = $el.val() || [];
                if (!Array.isArray(vals)) {
                    vals = vals ? [vals] : [];
                }
                if (vals.length) {
                    conditions[name] = vals.map(function (v) { return parseInt(v, 10); });
                }
            } else if (type === 'number') {
                var v = $.trim(String($el.val() === undefined || $el.val() === null ? '' : $el.val()));
                if (v !== '') {
                    conditions[name] = v;
                }
            }
        });
        return conditions;
    }

    function syncPdfAvailability() {
        var ev = eventDef($('#nc_rule_event_key').val());
        var supportsPdf = ev ? !!ev.supports_pdf : true;
        var $pdf = $('#nc_rule_send_pdf');
        if (!supportsPdf) {
            $pdf.prop('checked', false).prop('disabled', true);
            $('#nc_rule_pdf_hint').show();
        } else {
            $pdf.prop('disabled', false);
            $('#nc_rule_pdf_hint').hide();
        }
    }

    function syncTemplateOptions(selectedId) {
        var key = $('#nc_rule_event_key').val() || '';
        var ev = eventDef(key);
        var $sel = $('#nc_rule_template_id');
        var list = (templatesList || []).filter(function (t) { return t.event_key === key; });
        if (!ev || !ev.templates) {
            $sel.html('');
            $('#nc_rule_group_template').hide();
            return;
        }
        var html = '<option value="">Default template</option>';
        list.forEach(function (t) {
            html += '<option value="' + escapeHtml(String(t.id)) + '">' + escapeHtml(t.title || ('#' + t.id)) + '</option>';
        });
        $sel.html(html);
        if (selectedId && list.some(function (t) { return String(t.id) === String(selectedId); })) {
            $sel.val(String(selectedId));
        }
        $('#nc_rule_group_template').show();
    }

    function syncScheduleAvailability() {
        var ev = eventDef($('#nc_rule_event_key').val());
        var schedule = ev ? (ev.schedule || null) : null;
        $('#nc_rule_group_schedule').toggle(!!schedule);
        $('#nc_rule_weekday_wrap').toggle(schedule === 'weekly');
    }

    // ---------------------- Modal (add/edit) ----------------------

    function resetRuleModal() {
        clearErrors();
        $('#nc_rule_id').val('');
        $('#nc_rule_name').val('');
        $('#nc_rule_event_key').val('');
        $('#nc_rule_event_desc').text('');
        $('#nc_rule_note').val('');
        $('#nc_rule_send_text').prop('checked', true);
        $('#nc_rule_send_pdf').prop('checked', false).prop('disabled', false);
        $('#nc_rule_is_active').prop('checked', true);
        $('#nc_rule_pdf_hint').hide();
        $('#nc_rule_schedule_time').val('');
        $('#nc_rule_schedule_weekday').val('');
        $('#nc_rule_group_schedule').hide();
        $('#nc_rule_template_id').html('');
        $('#nc_rule_group_template').hide();
        $('#nc_rule_dest_search').val('');
        $('.nc-rule-dest-cb').prop('checked', false);
        $('.nc-rule-dest-item').show();
        renderConditions('', null);
    }

    function openAddModal() {
        resetRuleModal();
        $('#nc_rule_modal_title').text('Add Rule');
        $('#nc_rule_modal').modal('show');
    }

    function openEditModal(rule) {
        resetRuleModal();
        $('#nc_rule_modal_title').text('Edit Rule');
        $('#nc_rule_id').val(rule.id);
        $('#nc_rule_name').val(rule.name || '');
        $('#nc_rule_event_key').val(rule.event_key || '');
        $('#nc_rule_event_desc').text((eventDef(rule.event_key) || {}).description || '');
        $('#nc_rule_note').val(rule.note || '');
        $('#nc_rule_send_text').prop('checked', !!rule.send_text);
        $('#nc_rule_send_pdf').prop('checked', !!rule.send_pdf);
        $('#nc_rule_is_active').prop('checked', !!rule.is_active);

        renderConditions(rule.event_key || '', rule.conditions || {});
        syncPdfAvailability();
        syncScheduleAvailability();
        syncTemplateOptions(rule.template_id || null);
        $('#nc_rule_schedule_time').val(rule.schedule_time || '');
        $('#nc_rule_schedule_weekday').val(rule.schedule_weekday ? String(rule.schedule_weekday) : '');
        // re-apply pdf checked state after sync (sync may uncheck/disable if not supported)
        if (eventDef(rule.event_key) && eventDef(rule.event_key).supports_pdf) {
            $('#nc_rule_send_pdf').prop('checked', !!rule.send_pdf);
        }

        var destIds = (rule.destinations || []).map(function (d) { return String(d.id); });
        $('.nc-rule-dest-cb').each(function () {
            $(this).prop('checked', destIds.indexOf(String($(this).val())) !== -1);
        });

        $('#nc_rule_modal').modal('show');
    }

    function collectDestinationIds() {
        var ids = [];
        $('.nc-rule-dest-cb:checked').each(function () {
            ids.push(parseInt($(this).val(), 10));
        });
        return ids;
    }

    function saveRule() {
        clearErrors();
        var id = $.trim($('#nc_rule_id').val());
        var isEdit = !!id;

        var payload = {
            _token: csrfToken,
            name: $.trim($('#nc_rule_name').val()),
            event_key: $('#nc_rule_event_key').val() || '',
            send_text: $('#nc_rule_send_text').is(':checked') ? 1 : 0,
            send_pdf: $('#nc_rule_send_pdf').is(':checked') ? 1 : 0,
            is_active: $('#nc_rule_is_active').is(':checked') ? 1 : 0,
            note: $.trim($('#nc_rule_note').val()),
            schedule_time: $.trim($('#nc_rule_schedule_time').val() || '').substring(0, 5),
            schedule_weekday: $('#nc_rule_schedule_weekday').val() || '',
            template_id: $('#nc_rule_template_id').val() || '',
            destination_ids: collectDestinationIds(),
            conditions: collectConditions()
        };

        if (isEdit) {
            payload._method = 'PUT';
        }

        var $btn = $('#nc_rule_save_btn');
        setBusy($btn, true, 'Saving...');

        $.ajax({
            method: 'POST',
            url: isEdit ? idUrl(urls.update, id) : urls.store,
            data: payload,
            dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) {
                    ncToast.error((res && res.msg) ? res.msg : 'Save failed.');
                    return;
                }
                ncToast.success(res.msg || 'Saved.');
                $('#nc_rule_modal').modal('hide');
                loadRules();
            },
            error: function (xhr) {
                var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                if (body && body.errors) {
                    showFieldErrors(body.errors);
                }
                ncToast.error(errorMessage(xhr));
            },
            complete: function () {
                setBusy($btn, false);
            }
        });
    }

    // ---------------------- Actions ----------------------

    function toggleRule(id, $btn) {
        setBusy($btn, true, '...');
        $.ajax({
            method: 'POST',
            url: idUrl(urls.toggle, id),
            data: { _token: csrfToken },
            dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) {
                    ncToast.error((res && res.msg) ? res.msg : 'Toggle failed.');
                    return;
                }
                ncToast.success(res.msg || 'Updated.');
                loadRules();
            },
            error: function (xhr) {
                ncToast.error(errorMessage(xhr));
            },
            complete: function () {
                setBusy($btn, false);
            }
        });
    }

    function duplicateRule(id, $btn) {
        setBusy($btn, true, '...');
        $.ajax({
            method: 'POST',
            url: idUrl(urls.duplicate, id),
            data: { _token: csrfToken },
            dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) {
                    ncToast.error((res && res.msg) ? res.msg : 'Duplicate failed.');
                    return;
                }
                ncToast.success(res.msg || 'Duplicated.');
                loadRules();
            },
            error: function (xhr) {
                ncToast.error(errorMessage(xhr));
            },
            complete: function () {
                setBusy($btn, false);
            }
        });
    }

    function deleteRule(id, $btn, confirmed) {
        if (confirmed !== true) {
            ncConfirm({
                title: 'Delete rule',
                message: 'Delete this rule? Its destinations will stop receiving this event from it.'
            }, function () { deleteRule(id, $btn, true); });
            return;
        }
        setBusy($btn, true, '...');
        $.ajax({
            method: 'POST',
            url: idUrl(urls.destroy, id),
            data: { _token: csrfToken, _method: 'DELETE' },
            dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) {
                    ncToast.error((res && res.msg) ? res.msg : 'Delete failed.');
                    return;
                }
                ncToast.success(res.msg || 'Deleted.');
                loadRules();
            },
            error: function (xhr) {
                ncToast.error(errorMessage(xhr));
            },
            complete: function () {
                setBusy($btn, false);
            }
        });
    }

    function importLegacy($btn, confirmed) {
        if (confirmed !== true) {
            ncConfirm({
                title: 'Import from Groups',
                message: 'Import rules from the legacy Telegram Groups? Missing rules and destinations are created; rules imported before are skipped.',
                confirmText: 'Import', type: 'primary'
            }, function () { importLegacy($btn, true); });
            return;
        }
        setBusy($btn, true, 'Importing...');
        $.ajax({
            method: 'POST',
            url: urls.import,
            data: { _token: csrfToken },
            dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) {
                    ncToast.error((res && res.msg) ? res.msg : 'Import failed.');
                    return;
                }
                ncToast.success(res.msg || 'Imported.');
                // import can create new destinations; reload so the destination list is current
                setTimeout(function () { window.location.reload(); }, 800);
            },
            error: function (xhr) {
                ncToast.error(errorMessage(xhr));
            },
            complete: function () {
                setBusy($btn, false);
            }
        });
    }

    // ---------------------- Preview ----------------------

    function renderPreviewInputs(eventKey) {
        var ev = eventDef(eventKey);
        var $wrap = $('#nc_preview_inputs');
        $wrap.empty();
        if (!ev) {
            return;
        }
        var conds = ev.conditions || [];
        if (!conds.length) {
            $wrap.html('<p class="tw-text-sm tw-text-gray-400">This event has no conditions to simulate.</p>');
            return;
        }
        conds.forEach(function (name) {
            var def = conditionTypes[name];
            if (!def) {
                return;
            }
            var html = '<div class="form-group">';
            html += '<label class="tw-text-sm tw-text-gray-700">' + escapeHtml(def.label || name) + '</label>';
            if (def.type === 'locations') {
                // single select for the payload key (location_id / from_location_id / to_location_id)
                var payloadKey = def.payload;
                html += '<select class="form-control nc-preview-input" data-payload="' + escapeHtml(payloadKey) + '">';
                html += '<option value="">— Not set (branch-limited rules will not match) —</option>';
                Object.keys(businessLocations || {}).forEach(function (locId) {
                    html += '<option value="' + escapeHtml(String(locId)) + '">' + escapeHtml(String(businessLocations[locId])) + '</option>';
                });
                html += '</select>';
            } else if (def.type === 'number') {
                html += '<input type="number" min="0" step="0.01" class="form-control nc-preview-input" data-payload="' + escapeHtml(def.payload) + '" placeholder="0.00">';
            }
            html += '</div>';
            $wrap.append(html);
        });
    }

    var previewSeq = 0;

    function runPreview() {
        var eventKey = $('#nc_preview_event_key').val() || '';
        var $result = $('#nc_preview_result');
        if (!eventKey) {
            ncToast.error('Choose an event first.');
            return;
        }
        var payload = { _token: csrfToken, event_key: eventKey };
        $('#nc_preview_inputs').find('.nc-preview-input').each(function () {
            var $el = $(this);
            var key = $el.data('payload');
            var val = $.trim(String($el.val() === undefined || $el.val() === null ? '' : $el.val()));
            if (key && val !== '') {
                payload[key] = val;
            }
        });

        var $btn = $('#nc_preview_check_btn');
        setBusy($btn, true, 'Checking...');
        $result.hide().empty();

        var mySeq = ++previewSeq;
        $.ajax({
            method: 'POST',
            url: urls.preview,
            data: payload,
            dataType: 'json',
            success: function (res) {
                if (mySeq !== previewSeq) {
                    return;
                }
                if (!res || res.success !== true) {
                    ncToast.error((res && res.msg) ? res.msg : 'Preview failed.');
                    return;
                }
                var html = '<div class="tw-border tw-rounded tw-p-3 tw-bg-gray-50">';
                html += '<div class="tw-font-medium tw-text-gray-800 tw-mb-2">' + escapeHtml(res.msg || '') + '</div>';

                var dests = res.destinations || [];
                var rules = res.rules || [];
                if (!dests.length) {
                    html += '<div class="tw-text-sm tw-text-red-600"><i class="fa fa-exclamation-circle"></i> Nobody would receive this.</div>';
                } else {
                    html += '<div class="tw-space-y-2">';
                    dests.forEach(function (d) {
                        var fmt = [];
                        if (d.send_text) { fmt.push('Text'); }
                        if (d.send_pdf) { fmt.push('PDF'); }
                        html += '<div class="tw-flex tw-items-start tw-justify-between tw-gap-2 tw-py-1 tw-border-b tw-border-gray-200">';
                        html += '<div>';
                        html += '<div class="tw-text-sm tw-font-medium tw-text-gray-800">' + escapeHtml(d.name || '') + '</div>';
                        html += '<div class="tw-text-xs tw-text-gray-500">' + escapeHtml(d.chat_id || '');
                        if (d.message_thread_id) {
                            html += ' · topic ' + escapeHtml(String(d.message_thread_id));
                        }
                        html += '</div>';
                        html += '</div>';
                        html += '<div class="tw-text-xs tw-text-gray-600">' + escapeHtml(fmt.join(' + ') || '—') + '</div>';
                        html += '</div>';
                    });
                    html += '</div>';
                }

                if (rules.length) {
                    html += '<div class="tw-mt-3 tw-text-xs tw-text-gray-500">Matched rules: ' + rules.map(function (r) { return escapeHtml(r.name || ('#' + r.id)); }).join(', ') + '</div>';
                }
                html += '</div>';
                $result.html(html).show();
            },
            error: function (xhr) {
                ncToast.error(errorMessage(xhr));
            },
            complete: function () {
                setBusy($btn, false);
            }
        });
    }

    // ---------------------- Bindings ----------------------

    $('#nc_rule_filter_event, #nc_rule_filter_status').on('change', renderTable);
    $('#nc_rule_filter_search').on('input', renderTable);
    $('#nc_rule_clear_filters').on('click', function () {
        $('#nc_rule_filter_event').val('');
        $('#nc_rule_filter_status').val('');
        $('#nc_rule_filter_search').val('');
        renderTable();
    });

    $('#nc_rule_preview_btn').on('click', function () {
        $('#nc_preview_event_key').val('');
        $('#nc_preview_inputs').empty();
        $('#nc_preview_result').hide().empty();
        $('#nc_rule_preview_modal').modal('show');
    });
    $('#nc_rule_preview_modal').on('hidden.bs.modal', function () {
        previewSeq++;
    });
    $('#nc_preview_event_key').on('change', function () {
        previewSeq++;
        renderPreviewInputs($(this).val());
        $('#nc_preview_result').hide().empty();
    });
    $('#nc_preview_check_btn').on('click', runPreview);

    if (canManage) {
        $('#nc_rule_add_btn').on('click', openAddModal);

        $('#nc_rule_event_key').on('change', function () {
            var key = $(this).val();
            var ev = eventDef(key);
            $('#nc_rule_event_desc').text(ev ? (ev.description || '') : '');
            renderConditions(key, null);
            syncPdfAvailability();
            syncScheduleAvailability();
            syncTemplateOptions(null);
        });

        $('#nc_rule_dest_search').on('input', function () {
            var q = ($(this).val() || '').toLowerCase().trim();
            $('.nc-rule-dest-item').each(function () {
                var hay = String($(this).data('search') || '').toLowerCase();
                $(this).toggle(!q || hay.indexOf(q) !== -1);
            });
        });

        $('#nc_rule_save_btn').on('click', saveRule);

        $('#nc_rule_import_btn').on('click', function () {
            importLegacy($(this));
        });

        $('#nc_rule_tbody').on('click', '.nc-rule-edit', function () {
            var id = parseInt($(this).data('id'), 10);
            var rule = allRules.find(function (r) { return parseInt(r.id, 10) === id; });
            if (rule) {
                openEditModal(rule);
            }
        });

        $('#nc_rule_tbody').on('click', '.nc-rule-toggle', function () {
            toggleRule($(this).data('id'), $(this));
        });

        $('#nc_rule_tbody').on('click', '.nc-rule-duplicate', function () {
            duplicateRule($(this).data('id'), $(this));
        });

        $('#nc_rule_tbody').on('click', '.nc-rule-delete', function () {
            deleteRule($(this).data('id'), $(this));
        });
    }

    loadRules();
});
</script>
@endsection
