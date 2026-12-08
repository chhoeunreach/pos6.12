@extends('layouts.app')
@section('title', 'Telegram Destinations')
@section('content')
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-7xl">
    @include('notificationcenter::partials.nav')

    <div class="nc-page-head">
        <div>
            <h1 class="nc-page-title">Telegram Destinations</h1>
            <p class="nc-page-sub">បញ្ចូល Telegram Group / Channel ម្ដងគត់ ហើយប្រើវាឡើងវិញក្នុងច្បាប់ (Rules)។</p>
        </div>
        @if($canManage)
        <div class="tw-flex tw-items-center tw-gap-2">
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary" id="nc_dest_import_btn">
                <i class="fa fa-download"></i> Import from Groups
            </button>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary" id="nc_dest_add_btn">
                + Add Destination
            </button>
        </div>
        @endif
    </div>

    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-4 tw-mb-4">
        <div class="row">
            <div class="col-sm-5">
                <div class="form-group tw-mb-0">
                    <label for="nc_dest_filter_search" class="tw-text-xs tw-text-gray-600">Search</label>
                    <input type="text" class="form-control" id="nc_dest_filter_search" placeholder="Name, chat ID, or Telegram title...">
                </div>
            </div>
            <div class="col-sm-3">
                <div class="form-group tw-mb-0">
                    <label for="nc_dest_filter_type" class="tw-text-xs tw-text-gray-600">Type</label>
                    <select class="form-control" id="nc_dest_filter_type">
                        <option value="">All types</option>
                        @foreach($types as $type)
                            <option value="{{ $type }}">{{ ucfirst($type) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="col-sm-2">
                <div class="form-group tw-mb-0">
                    <label for="nc_dest_filter_status" class="tw-text-xs tw-text-gray-600">Status</label>
                    <select class="form-control" id="nc_dest_filter_status">
                        <option value="">All</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="col-sm-2">
                <div class="form-group tw-mb-0">
                    <label class="tw-text-xs tw-text-gray-600">&nbsp;</label>
                    <div>
                        <button type="button" class="btn btn-default btn-block" id="nc_dest_clear_filters">Clear</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border">
        <div class="table-responsive">
            <table class="tw-w-full tw-text-sm" id="nc_dest_table">
                <thead class="tw-bg-gray-50 tw-border-b">
                    <tr>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Name</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Chat</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Telegram</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Branch</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Used by</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Status</th>
                        @if($canManage)
                        <th class="tw-px-4 tw-py-3 tw-text-right tw-font-medium tw-text-gray-600">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody id="nc_dest_tbody" class="tw-divide-y">
                    <tr id="nc_dest_loading_row">
                        <td colspan="{{ $canManage ? 7 : 6 }}" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">Loading...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($canManage)
{{-- Add/Edit Destination Modal --}}
<div class="modal fade" id="nc_destination_modal" tabindex="-1" role="dialog" aria-labelledby="nc_destination_modal_title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="nc_destination_modal_title">Add Destination</h4>
            </div>
            <div class="modal-body">
                <input type="hidden" id="nc_dest_id" value="">

                <div class="form-group" id="nc_dest_group_name">
                    <label for="nc_dest_name">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="nc_dest_name" maxlength="255" placeholder="e.g. Sales Group - Main Branch">
                    <div class="help-block text-danger nc-dest-error" data-error-for="name" style="display:none;"></div>
                </div>

                <div class="form-group" id="nc_dest_group_chat_id">
                    <label for="nc_dest_chat_id">Chat ID <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="nc_dest_chat_id" maxlength="100" placeholder="-1001234567890 or @channel">
                    <p class="help-block">Add the bot to the group/channel first; channels need the bot as admin.</p>
                    <div class="help-block text-danger nc-dest-error" data-error-for="chat_id" style="display:none;"></div>
                </div>

                <div class="form-group" id="nc_dest_group_bot_id">
                    <label for="nc_dest_bot_id">Bot</label>
                    <select class="form-control" id="nc_dest_bot_id">
                        <option value="">Main bot (Settings)</option>
                        @foreach($bots as $bot)
                            <option value="{{ $bot['id'] }}">{{ $bot['name'] }}{{ $bot['username'] ? ' (@'.$bot['username'].')' : '' }}{{ $bot['is_active'] ? '' : ' — inactive' }}</option>
                        @endforeach
                    </select>
                    <p class="help-block">The bot must be a member of this chat. <a href="{{ route('notificationcenter.bots.index') }}" target="_blank">Manage bots</a></p>
                    <div class="help-block text-danger nc-dest-error" data-error-for="bot_id" style="display:none;"></div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group" id="nc_dest_group_message_thread_id">
                            <label for="nc_dest_message_thread_id">Topic ID (optional)</label>
                            <input type="number" class="form-control" id="nc_dest_message_thread_id" min="0" step="1" placeholder="e.g. 123">
                            <p class="help-block">Only for forum topics; empty = whole chat.</p>
                            <div class="help-block text-danger nc-dest-error" data-error-for="message_thread_id" style="display:none;"></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group" id="nc_dest_group_type">
                            <label for="nc_dest_type">Type</label>
                            <select class="form-control" id="nc_dest_type">
                                <option value="">Auto (Verify)</option>
                                @foreach($types as $type)
                                    <option value="{{ $type }}">{{ ucfirst($type) }}</option>
                                @endforeach
                            </select>
                            <div class="help-block text-danger nc-dest-error" data-error-for="type" style="display:none;"></div>
                        </div>
                    </div>
                </div>

                <div class="form-group" id="nc_dest_group_location_id">
                    <label for="nc_dest_location_id">Branch</label>
                    <select class="form-control" id="nc_dest_location_id">
                        <option value="">— none —</option>
                        @foreach($business_locations as $locId => $locName)
                            <option value="{{ $locId }}">{{ $locName }}</option>
                        @endforeach
                    </select>
                    <div class="help-block text-danger nc-dest-error" data-error-for="location_id" style="display:none;"></div>
                </div>

                <div class="form-group" id="nc_dest_group_note">
                    <label for="nc_dest_note">Note</label>
                    <textarea class="form-control" id="nc_dest_note" rows="2" maxlength="1000" placeholder="Optional note"></textarea>
                    <div class="help-block text-danger nc-dest-error" data-error-for="note" style="display:none;"></div>
                </div>

                <div class="checkbox">
                    <label>
                        <input type="checkbox" id="nc_dest_is_active" value="1" checked> Active
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="nc_dest_save_btn">
                    <i class="fa fa-save"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@section('javascript')
<script>
$(document).ready(function () {
    'use strict';

    var canManage = @json((bool) $canManage);
    var csrfToken = @json(csrf_token());
    var businessLocations = @json($business_locations);
    var destinationTypes = @json($types);
    var urls = {
        list: @json(route('notificationcenter.destinations.list')),
        store: @json(route('notificationcenter.destinations.store')),
        import: @json(route('notificationcenter.destinations.import')),
        update: @json(route('notificationcenter.destinations.update', ['id' => '__ID__'])),
        destroy: @json(route('notificationcenter.destinations.destroy', ['id' => '__ID__'])),
        toggle: @json(route('notificationcenter.destinations.toggle', ['id' => '__ID__'])),
        test: @json(route('notificationcenter.destinations.test', ['id' => '__ID__'])),
        verify: @json(route('notificationcenter.destinations.verify', ['id' => '__ID__']))
    };

    var allDestinations = [];

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function idUrl(template, id) {
        return template.replace('__ID__', String(id));
    }

    function safeTelegramUrl(url) {
        if (typeof url !== 'string') {
            return null;
        }
        if (url.indexOf('https://t.me/') === 0) {
            return url;
        }
        return null;
    }

    function truncate(str, len) {
        var s = String(str || '');
        if (s.length <= len) {
            return s;
        }
        return s.substring(0, len) + '…';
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
        $('.nc-dest-error').hide().text('');
        $('#nc_destination_modal .form-group').removeClass('has-error');
    }

    function showFieldErrors(errors) {
        if (!errors) {
            return;
        }
        Object.keys(errors).forEach(function (key) {
            var msg = (errors[key] && errors[key][0]) ? errors[key][0] : '';
            var $err = $('.nc-dest-error[data-error-for="' + key + '"]');
            if ($err.length) {
                $err.text(msg).show();
                $err.closest('.form-group').addClass('has-error');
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

    function loadDestinations() {
        $('#nc_dest_tbody').html('<tr><td colspan="' + (canManage ? 7 : 6) + '" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">Loading...</td></tr>');
        $.ajax({
            method: 'GET',
            url: urls.list,
            dataType: 'json',
            success: function (res) {
                if (!res || res.success !== true) {
                    $('#nc_dest_tbody').html('<tr><td colspan="' + (canManage ? 7 : 6) + '" class="tw-px-4 tw-py-8 tw-text-center tw-text-red-500">Failed to load destinations.</td></tr>');
                    toastr.error((res && res.msg) ? res.msg : 'Failed to load destinations.');
                    return;
                }
                allDestinations = res.destinations || [];
                renderTable();
            },
            error: function (xhr) {
                $('#nc_dest_tbody').html('<tr><td colspan="' + (canManage ? 7 : 6) + '" class="tw-px-4 tw-py-8 tw-text-center tw-text-red-500">Failed to load destinations.</td></tr>');
                toastr.error(errorMessage(xhr));
            }
        });
    }

    function matchesFilters(d) {
        var q = ($('#nc_dest_filter_search').val() || '').toLowerCase().trim();
        var type = ($('#nc_dest_filter_type').val() || '').toLowerCase();
        var status = ($('#nc_dest_filter_status').val() || '').toLowerCase();

        if (q) {
            var hay = [
                d.name || '',
                d.chat_id || '',
                d.telegram_title || '',
                d.telegram_username || '',
                d.note || ''
            ].join(' ').toLowerCase();
            if (hay.indexOf(q) === -1) {
                return false;
            }
        }

        if (type) {
            if (String(d.type || '').toLowerCase() !== type) {
                return false;
            }
        }

        if (status === 'active' && !d.is_active) {
            return false;
        }
        if (status === 'inactive' && d.is_active) {
            return false;
        }

        return true;
    }

    function renderTable() {
        var rows = allDestinations.filter(matchesFilters);
        if (!rows.length) {
            var msg = allDestinations.length === 0 ? 'No destinations yet.' : 'No matching destinations.';
            $('#nc_dest_tbody').html('<tr><td colspan="' + (canManage ? 7 : 6) + '" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">' + escapeHtml(msg) + '</td></tr>');
            return;
        }

        var html = '';
        rows.forEach(function (d) {
            var nameHtml = '<div class="tw-font-medium tw-text-gray-800">' + escapeHtml(d.name || '') + '</div>';
            if (d.note) {
                nameHtml += '<div class="tw-text-xs tw-text-gray-400 tw-mt-1">' + escapeHtml(d.note) + '</div>';
            }

            var chatHtml = '';
            var chatId = escapeHtml(d.chat_id || '');
            var tUrl = safeTelegramUrl(d.telegram_url);
            if (tUrl) {
                chatHtml += '<a href="' + escapeHtml(tUrl) + '" target="_blank" rel="noopener" class="tw-inline-flex tw-items-center tw-gap-1 tw-text-blue-600 hover:tw-underline" title="Open in Telegram">'
                    + '<i class="fa fa-paper-plane"></i>'
                    + '<code class="tw-text-xs tw-bg-blue-50 tw-px-1 tw-py-0.5 tw-rounded">' + chatId + '</code>'
                    + '</a>';
            } else {
                chatHtml += '<code class="tw-text-xs tw-bg-gray-100 tw-px-1 tw-py-0.5 tw-rounded">' + chatId + '</code>';
            }
            if (d.message_thread_id && parseInt(d.message_thread_id, 10) > 0) {
                chatHtml += ' <span class="label label-info tw-ml-1">Topic #' + escapeHtml(String(d.message_thread_id)) + '</span>';
            }

            var telegramHtml = '';
            var titleText = d.telegram_title || '';
            var usernameText = d.telegram_username ? ('@' + d.telegram_username) : '';
            if (titleText || usernameText) {
                telegramHtml += '<div class="tw-text-gray-800">' + escapeHtml(titleText);
                if (usernameText) {
                    telegramHtml += ' <span class="tw-text-xs tw-text-gray-500">' + escapeHtml(usernameText) + '</span>';
                }
                telegramHtml += '</div>';
            } else {
                telegramHtml += '<div class="tw-text-gray-400">—</div>';
            }
            if (d.type) {
                telegramHtml += '<span class="label label-default tw-mt-1 tw-inline-block">' + escapeHtml(d.type) + '</span> ';
            }
            if (d.verified_at) {
                telegramHtml += '<div class="tw-text-xs tw-text-green-600 tw-mt-1">✔ verified ' + escapeHtml(d.verified_at) + '</div>';
            }
            if (d.last_error) {
                var fullErr = String(d.last_error);
                telegramHtml += '<div class="tw-text-xs tw-text-red-600 tw-mt-1" title="' + escapeHtml(fullErr) + '">' + escapeHtml(truncate(fullErr, 80)) + '</div>';
            }

            var branchHtml = d.location_name ? escapeHtml(d.location_name) : '<span class="tw-text-gray-400">—</span>';
            var usedCount = parseInt(d.legacy_groups, 10) || 0;
            var usedHtml = '<span class="tw-text-gray-700">' + usedCount + '</span> <span class="tw-text-xs tw-text-gray-500">legacy group(s)</span>';

            var statusHtml = '';
            if (d.is_active) {
                statusHtml = '<span class="label label-success nc-dest-status-toggle" data-id="' + escapeHtml(String(d.id)) + '"'
                    + (canManage ? ' style="cursor:pointer;" title="Click to deactivate"' : '')
                    + '>Active</span>';
            } else {
                statusHtml = '<span class="label label-default nc-dest-status-toggle" data-id="' + escapeHtml(String(d.id)) + '"'
                    + (canManage ? ' style="cursor:pointer;" title="Click to activate"' : '')
                    + '>Inactive</span>';
            }

            html += '<tr class="hover:tw-bg-gray-50">';
            html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + nameHtml + '</td>';
            html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + chatHtml + '</td>';
            html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + telegramHtml + '</td>';
            html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + branchHtml + '</td>';
            html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + usedHtml + '</td>';
            html += '<td class="tw-px-4 tw-py-3 tw-align-top">' + statusHtml + '</td>';
            if (canManage) {
                html += '<td class="tw-px-4 tw-py-3 tw-align-top tw-text-right">'
                    + '<div class="tw-flex tw-gap-1 tw-justify-end tw-flex-wrap">'
                    + '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info nc-dest-edit" data-id="' + escapeHtml(String(d.id)) + '">Edit</button>'
                    + '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-success nc-dest-test" data-id="' + escapeHtml(String(d.id)) + '">Test</button>'
                    + '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-warning nc-dest-verify" data-id="' + escapeHtml(String(d.id)) + '">Verify</button>'
                    + '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error nc-dest-delete" data-id="' + escapeHtml(String(d.id)) + '">Delete</button>'
                    + '</div>'
                    + '</td>';
            }
            html += '</tr>';
        });

        $('#nc_dest_tbody').html(html);
    }

    function findDestination(id) {
        id = parseInt(id, 10);
        for (var i = 0; i < allDestinations.length; i++) {
            if (parseInt(allDestinations[i].id, 10) === id) {
                return allDestinations[i];
            }
        }
        return null;
    }

    function resetModal() {
        clearErrors();
        $('#nc_dest_id').val('');
        $('#nc_dest_name').val('');
        $('#nc_dest_chat_id').val('');
        $('#nc_dest_message_thread_id').val('');
        $('#nc_dest_bot_id').val('');
        $('#nc_dest_type').val('');
        $('#nc_dest_location_id').val('');
        $('#nc_dest_note').val('');
        $('#nc_dest_is_active').prop('checked', true);
        $('#nc_destination_modal_title').text('Add Destination');
    }

    function openAddModal() {
        resetModal();
        $('#nc_destination_modal').modal('show');
    }

    function openEditModal(id) {
        var d = findDestination(id);
        if (!d) {
            toastr.error('Destination not found. Please reload the list.');
            return;
        }
        resetModal();
        $('#nc_destination_modal_title').text('Edit Destination');
        $('#nc_dest_id').val(d.id);
        $('#nc_dest_name').val(d.name || '');
        $('#nc_dest_chat_id').val(d.chat_id || '');
        $('#nc_dest_message_thread_id').val(d.message_thread_id && parseInt(d.message_thread_id, 10) > 0 ? d.message_thread_id : '');
        $('#nc_dest_bot_id').val(d.bot_id ? String(d.bot_id) : '');
        $('#nc_dest_type').val(d.type || '');
        $('#nc_dest_location_id').val(d.location_id ? String(d.location_id) : '');
        $('#nc_dest_note').val(d.note || '');
        $('#nc_dest_is_active').prop('checked', !!d.is_active);
        $('#nc_destination_modal').modal('show');
    }

    function ajaxJson(options) {
        var base = {
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest' }
        };
        return $.ajax($.extend(base, options));
    }

    function saveDestination() {
        var id = $('#nc_dest_id').val();
        var isEdit = !!id;
        var payload = {
            _token: csrfToken,
            name: $('#nc_dest_name').val(),
            chat_id: $('#nc_dest_chat_id').val(),
            message_thread_id: $('#nc_dest_message_thread_id').val() === '' ? 0 : $('#nc_dest_message_thread_id').val(),
            bot_id: $('#nc_dest_bot_id').val() || '',
            type: $('#nc_dest_type').val(),
            location_id: $('#nc_dest_location_id').val(),
            note: $('#nc_dest_note').val(),
            is_active: $('#nc_dest_is_active').is(':checked') ? 1 : 0
        };

        var url = isEdit ? idUrl(urls.update, id) : urls.store;
        if (isEdit) {
            payload._method = 'PUT';
        }

        clearErrors();
        var $btn = $('#nc_dest_save_btn');
        setBusy($btn, true, 'Saving...');

        ajaxJson({
            method: 'POST',
            url: url,
            data: payload
        }).done(function (res) {
            if (res && res.success) {
                toastr.success(res.msg || (isEdit ? 'Updated' : 'Saved'));
                $('#nc_destination_modal').modal('hide');
                loadDestinations();
            } else {
                toastr.error((res && res.msg) ? res.msg : 'Something went wrong');
            }
        }).fail(function (xhr) {
            var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
            if (body && body.errors) {
                showFieldErrors(body.errors);
            }
            toastr.error(errorMessage(xhr));
        }).always(function () {
            setBusy($btn, false);
        });
    }

    function doImport(confirmed) {
        if (confirmed !== true) {
            ncConfirm({
                title: 'Import from Groups',
                message: 'Import destinations from the existing Telegram Groups? Destinations that already exist are skipped.',
                confirmText: 'Import', type: 'primary'
            }, function () { doImport(true); });
            return;
        }
        var $btn = $('#nc_dest_import_btn');
        setBusy($btn, true, 'Importing...');
        ajaxJson({
            method: 'POST',
            url: urls.import,
            data: { _token: csrfToken }
        }).done(function (res) {
            if (res && res.success) {
                toastr.success(res.msg || 'Imported');
                loadDestinations();
            } else {
                toastr.error((res && res.msg) ? res.msg : 'Import failed');
            }
        }).fail(function (xhr) {
            toastr.error(errorMessage(xhr));
        }).always(function () {
            setBusy($btn, false);
        });
    }

    function doToggle(id) {
        ajaxJson({
            method: 'POST',
            url: idUrl(urls.toggle, id),
            data: { _token: csrfToken }
        }).done(function (res) {
            if (res && res.success) {
                toastr.success(res.msg || 'Updated');
                loadDestinations();
            } else {
                toastr.error((res && res.msg) ? res.msg : 'Failed to update status');
            }
        }).fail(function (xhr) {
            toastr.error(errorMessage(xhr));
        });
    }

    function doTest(id, confirmed) {
        var d = findDestination(id);
        var name = d ? d.name : ('#' + id);
        if (confirmed !== true) {
            ncConfirm({
                title: 'Send test message',
                message: 'Send a real test message to "' + name + '"?',
                confirmText: 'Send test', type: 'primary'
            }, function () { doTest(id, true); });
            return;
        }
        var $btn = $('.nc-dest-test[data-id="' + id + '"]');
        setBusy($btn, true, 'Testing...');
        ajaxJson({
            method: 'POST',
            url: idUrl(urls.test, id),
            data: { _token: csrfToken }
        }).done(function (res) {
            if (res && res.success) {
                toastr.success(res.msg || 'Test message sent');
            } else {
                toastr.error((res && res.msg) ? res.msg : 'Test failed');
            }
            loadDestinations();
        }).fail(function (xhr) {
            toastr.error(errorMessage(xhr));
            loadDestinations();
        }).always(function () {
            setBusy($btn, false);
        });
    }

    function doVerify(id) {
        var $btn = $('.nc-dest-verify[data-id="' + id + '"]');
        setBusy($btn, true, 'Verifying...');
        ajaxJson({
            method: 'POST',
            url: idUrl(urls.verify, id),
            data: { _token: csrfToken }
        }).done(function (res) {
            if (res && res.success) {
                toastr.success(res.msg || 'Verified');
            } else {
                toastr.error((res && res.msg) ? res.msg : 'Verification failed');
            }
            loadDestinations();
        }).fail(function (xhr) {
            toastr.error(errorMessage(xhr));
            loadDestinations();
        }).always(function () {
            setBusy($btn, false);
        });
    }

    function doDelete(id, confirmed) {
        var d = findDestination(id);
        var name = d ? d.name : ('#' + id);
        if (confirmed !== true) {
            ncConfirm({
                title: 'Delete destination',
                message: 'Delete the destination "' + name + '"?\n\nThis only removes the destination. Legacy Telegram Groups are not affected.'
            }, function () { doDelete(id, true); });
            return;
        }
        var $btn = $('.nc-dest-delete[data-id="' + id + '"]');
        setBusy($btn, true, 'Deleting...');
        ajaxJson({
            method: 'POST',
            url: idUrl(urls.destroy, id),
            data: { _token: csrfToken, _method: 'DELETE' }
        }).done(function (res) {
            if (res && res.success) {
                toastr.success(res.msg || 'Deleted');
                loadDestinations();
            } else {
                toastr.error((res && res.msg) ? res.msg : 'Delete failed');
            }
        }).fail(function (xhr) {
            toastr.error(errorMessage(xhr));
        }).always(function () {
            setBusy($btn, false);
        });
    }

    // Events
    $('#nc_dest_add_btn').on('click', openAddModal);
    $('#nc_dest_import_btn').on('click', function () { doImport(); });
    $('#nc_dest_save_btn').on('click', saveDestination);

    $('#nc_dest_filter_search').on('input', renderTable);
    $('#nc_dest_filter_type, #nc_dest_filter_status').on('change', renderTable);
    $('#nc_dest_clear_filters').on('click', function () {
        $('#nc_dest_filter_search').val('');
        $('#nc_dest_filter_type').val('');
        $('#nc_dest_filter_status').val('');
        renderTable();
    });

    $('#nc_destination_modal').on('hidden.bs.modal', function () {
        clearErrors();
    });

    $('#nc_dest_tbody').on('click', '.nc-dest-edit', function () {
        openEditModal($(this).data('id'));
    });
    $('#nc_dest_tbody').on('click', '.nc-dest-test', function () {
        doTest($(this).data('id'));
    });
    $('#nc_dest_tbody').on('click', '.nc-dest-verify', function () {
        doVerify($(this).data('id'));
    });
    $('#nc_dest_tbody').on('click', '.nc-dest-delete', function () {
        doDelete($(this).data('id'));
    });
    $('#nc_dest_tbody').on('click', '.nc-dest-status-toggle', function () {
        if (!canManage) {
            return;
        }
        doToggle($(this).data('id'));
    });

    loadDestinations();
});
</script>
@endsection
