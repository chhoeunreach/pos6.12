@extends('layouts.app')
@section('title', 'Telegram Bots')
@section('content')
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-7xl">
    @include('notificationcenter::partials.nav')

    <div class="nc-page-head">
        <div>
            <h1 class="nc-page-title">Telegram Bots</h1>
            <p class="nc-page-sub">បន្ថែម Bot ផ្ទាល់ខ្លួនរបស់អាជីវកម្ម ហើយជ្រើស Bot សម្រាប់ Destination នីមួយៗ។ ទុកទទេ = Bot មេ ក្នុង Settings។</p>
        </div>
        <div class="tw-flex tw-items-center tw-gap-2 tw-flex-wrap">
            @if($canManage)
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary" id="nc_bot_add_btn">
                <i class="fa fa-plus"></i> Add bot
            </button>
            @endif
            <a href="{{ route('notificationcenter.destinations.index') }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                <i class="fa fa-paper-plane"></i> Destinations
            </a>
        </div>
    </div>

    <div class="tw-bg-blue-50 tw-border tw-border-blue-200 tw-rounded-lg tw-p-3 tw-mb-4 tw-text-sm tw-text-blue-800">
        Open @BotFather in Telegram → /newbot → copy the token. Then add the bot to your group/channel (as admin for channels).
        <div class="tw-mt-1">បើក @BotFather → /newbot → ចម្លង token។ បន្ទាប់មកបញ្ចូល Bot ទៅក្នុង Group/Channel (Channel ត្រូវជា admin)។</div>
    </div>

    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-mb-4">
        <div class="tw-overflow-x-auto">
            <table class="table table-hover tw-mb-0" id="nc_bots_table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Bot</th>
                        <th>Status</th>
                        <th>Used by</th>
                        @if($canManage)
                        <th class="text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody id="nc_bots_tbody">
                    <tr>
                        <td colspan="{{ $canManage ? 5 : 4 }}" class="text-center tw-text-gray-500 tw-py-6">
                            <i class="fa fa-spinner fa-spin"></i> Loading...
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

@if($canManage)
<div class="modal fade" id="nc_bot_modal" tabindex="-1" role="dialog" aria-labelledby="nc_bot_modal_title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="nc_bot_form" autocomplete="off">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="nc_bot_modal_title">Add bot</h4>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="nc_bot_id" value="">

                    <div class="form-group" id="nc_bot_group_name">
                        <label for="nc_bot_name">Name</label>
                        <input type="text" class="form-control" id="nc_bot_name" name="name" placeholder="e.g. Sales Alerts Bot">
                        <span class="help-block tw-text-red-600 tw-text-xs tw-mt-1 tw-mb-0" id="nc_bot_error_name" style="display:none;"></span>
                    </div>

                    <div class="form-group" id="nc_bot_group_token">
                        <label for="nc_bot_token">Token</label>
                        <input type="password" class="form-control" id="nc_bot_token" name="token" autocomplete="new-password" placeholder="123456789:ABC...">
                        <p class="help-block tw-text-xs tw-text-gray-500 tw-mt-1 tw-mb-0" id="nc_bot_token_help" style="display:none;">Leave empty to keep the saved token.</p>
                        <span class="help-block tw-text-red-600 tw-text-xs tw-mt-1 tw-mb-0" id="nc_bot_error_token" style="display:none;"></span>
                    </div>

                    <div class="form-group tw-mb-0" id="nc_bot_group_active" style="display:none;">
                        <div class="checkbox tw-my-0">
                            <label>
                                <input type="checkbox" id="nc_bot_is_active" value="1"> Active
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="nc_bot_save_btn">Save</button>
                </div>
            </form>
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
    var urls = {
        list: @json(route('notificationcenter.bots.list')),
        store: @json(route('notificationcenter.bots.store')),
        update: @json(route('notificationcenter.bots.update', '__ID__')),
        destroy: @json(route('notificationcenter.bots.destroy', '__ID__')),
        check: @json(route('notificationcenter.bots.check', '__ID__'))
    };
    var botsById = {};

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
        if (busy) { $btn.data('original-html', $btn.html()); $btn.html('<i class="fa fa-spinner fa-spin"></i> ' + escapeHtml(label || 'Please wait...')); }
        else { $btn.html($btn.data('original-html') || $btn.html()); }
    }
    function routeWithId(template, id) {
        return String(template).replace('__ID__', encodeURIComponent(String(id)));
    }

    function clearFormErrors() {
        $('#nc_bot_group_name, #nc_bot_group_token').removeClass('has-error');
        $('#nc_bot_error_name, #nc_bot_error_token').text('').hide();
    }

    function showFieldErrors(xhr) {
        var errors = xhr && xhr.responseJSON && xhr.responseJSON.errors ? xhr.responseJSON.errors : null;
        if (!errors) { return false; }
        var hasFieldError = false;
        if (errors.name && errors.name.length) {
            $('#nc_bot_group_name').addClass('has-error');
            $('#nc_bot_error_name').text(String(errors.name[0])).show();
            hasFieldError = true;
        }
        if (errors.token && errors.token.length) {
            $('#nc_bot_group_token').addClass('has-error');
            $('#nc_bot_error_token').text(String(errors.token[0])).show();
            hasFieldError = true;
        }
        return hasFieldError;
    }

    function renderBots(bots) {
        var $tbody = $('#nc_bots_tbody');
        var colSpan = canManage ? 5 : 4;
        botsById = {};

        if (!bots || !bots.length) {
            $tbody.html('<tr><td colspan="' + colSpan + '" class="text-center tw-text-gray-500 tw-py-6">No bots yet. The main bot from Settings is used.</td></tr>');
            return;
        }

        var html = '';
        for (var i = 0; i < bots.length; i++) {
            var bot = bots[i];
            var idKey = String(bot.id);
            var idAttr = escapeHtml(idKey);
            botsById[idKey] = bot;

            var usernameRaw = bot.username ? String(bot.username).replace(/^@+/, '') : '';
            var botCell = usernameRaw ? '@' + escapeHtml(usernameRaw) : '&mdash;';

            var statusBadge = bot.is_active
                ? '<span class="tw-inline-flex tw-items-center tw-px-2 tw-py-0.5 tw-rounded tw-text-xs tw-font-medium tw-bg-green-100 tw-text-green-700">Active</span>'
                : '<span class="tw-inline-flex tw-items-center tw-px-2 tw-py-0.5 tw-rounded tw-text-xs tw-font-medium tw-bg-gray-200 tw-text-gray-600">Inactive</span>';
            if (bot.last_error) {
                statusBadge += '<div class="tw-text-xs tw-text-red-600 tw-mt-1">' + escapeHtml(bot.last_error) + '</div>';
            }

            var destCount = parseInt(bot.destinations, 10) || 0;
            var usedByText = escapeHtml(destCount) + ' ' + (destCount === 1 ? 'destination' : 'destinations');

            html += '<tr>';
            html += '<td class="tw-font-medium tw-text-gray-800">' + escapeHtml(bot.name) + '</td>';
            html += '<td class="tw-text-gray-700">' + botCell + '</td>';
            html += '<td>' + statusBadge + '</td>';
            html += '<td class="tw-text-gray-600">' + usedByText + '</td>';
            if (canManage) {
                html += '<td class="text-right tw-whitespace-nowrap">';
                html += '<div class="tw-inline-flex tw-items-center tw-gap-1">';
                html += '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline nc-bot-check" data-id="' + idAttr + '"><i class="fa fa-check-circle"></i> Check</button>';
                html += '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline nc-bot-edit" data-id="' + idAttr + '"><i class="fa fa-edit"></i> Edit</button>';
                html += '<button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error nc-bot-delete" data-id="' + idAttr + '"><i class="fa fa-trash"></i> Delete</button>';
                html += '</div>';
                html += '</td>';
            }
            html += '</tr>';
        }
        $tbody.html(html);
    }

    function loadBots() {
        var colSpan = canManage ? 5 : 4;
        $.ajax({
            url: urls.list,
            method: 'GET',
            dataType: 'json'
        }).done(function (res) {
            if (res && res.success) {
                renderBots(res.bots || []);
            } else {
                ncToast.error((res && res.msg) || 'Failed to load bots');
                $('#nc_bots_tbody').html('<tr><td colspan="' + colSpan + '" class="text-center tw-text-red-600 tw-py-6">Failed to load bots.</td></tr>');
            }
        }).fail(function (xhr) {
            ncToast.error(errorMessage(xhr));
            $('#nc_bots_tbody').html('<tr><td colspan="' + colSpan + '" class="text-center tw-text-red-600 tw-py-6">Failed to load bots.</td></tr>');
        });
    }

    function openAddModal() {
        clearFormErrors();
        $('#nc_bot_id').val('');
        $('#nc_bot_modal_title').text('Add bot');
        $('#nc_bot_name').val('');
        $('#nc_bot_token').val('');
        $('#nc_bot_token_help').hide();
        $('#nc_bot_group_active').hide();
        $('#nc_bot_is_active').prop('checked', true);
        $('#nc_bot_modal').modal('show');
    }

    function openEditModal(bot) {
        clearFormErrors();
        $('#nc_bot_id').val(String(bot.id));
        $('#nc_bot_modal_title').text('Edit bot');
        $('#nc_bot_name').val(bot.name || '');
        $('#nc_bot_token').val('');
        $('#nc_bot_token_help').show();
        $('#nc_bot_group_active').show();
        $('#nc_bot_is_active').prop('checked', Boolean(bot.is_active));
        $('#nc_bot_modal').modal('show');
    }

    if (canManage) {
        $('#nc_bot_add_btn').on('click', function () {
            openAddModal();
        });

        $('#nc_bot_modal').on('shown.bs.modal', function () {
            $('#nc_bot_name').trigger('focus');
        });

        $('#nc_bot_form').on('submit', function (e) {
            e.preventDefault();
            clearFormErrors();

            var id = $.trim($('#nc_bot_id').val());
            var isEdit = id !== '';
            var $btn = $('#nc_bot_save_btn');
            var payload = {
                _token: csrfToken,
                name: $('#nc_bot_name').val(),
                token: $('#nc_bot_token').val()
            };
            if (isEdit) {
                payload._method = 'PUT';
                payload.is_active = $('#nc_bot_is_active').is(':checked') ? 1 : 0;
            }

            setBusy($btn, true, 'Saving...');
            $.ajax({
                url: isEdit ? routeWithId(urls.update, id) : urls.store,
                method: 'POST',
                data: payload,
                dataType: 'json'
            }).done(function (res) {
                if (res && res.success) {
                    $('#nc_bot_modal').modal('hide');
                    ncToast.success(res.msg || (isEdit ? 'Bot updated.' : 'Bot added.'));
                    loadBots();
                } else {
                    ncToast.error((res && res.msg) || 'Something went wrong');
                }
            }).fail(function (xhr) {
                var shown = showFieldErrors(xhr);
                if (!shown || (xhr && xhr.status !== 422)) {
                    ncToast.error(errorMessage(xhr));
                }
            }).always(function () {
                setBusy($btn, false);
            });
        });

        $('#nc_bots_tbody').on('click', '.nc-bot-edit', function () {
            var id = String($(this).attr('data-id') || '');
            if (botsById[id]) {
                openEditModal(botsById[id]);
            }
        });

        $('#nc_bots_tbody').on('click', '.nc-bot-check', function () {
            var $btn = $(this);
            var id = String($btn.attr('data-id') || '');
            if (!id) { return; }

            setBusy($btn, true, 'Checking...');
            $.ajax({
                url: routeWithId(urls.check, id),
                method: 'POST',
                data: { _token: csrfToken },
                dataType: 'json'
            }).done(function (res) {
                if (res && res.success) {
                    ncToast.success(res.msg || 'Bot connection OK.');
                } else {
                    ncToast.error((res && res.msg) || 'Bot check failed.');
                }
                loadBots();
            }).fail(function (xhr) {
                ncToast.error(errorMessage(xhr));
                loadBots();
            }).always(function () {
                setBusy($btn, false);
            });
        });

        $('#nc_bots_tbody').on('click', '.nc-bot-delete', function onBotDelete(e, confirmed) {
            var $btn = $(this);
            var id = String($btn.attr('data-id') || '');
            var bot = botsById[id];
            if (!id) { return; }

            var nameLabel = bot && bot.name ? String(bot.name) : 'this bot';
            if (!confirmed) {
                ncConfirm({
                    title: 'Delete bot',
                    message: 'Delete the bot "' + nameLabel + '"? A bot still used by a destination cannot be deleted.'
                }, function () {
                    // The list may have been redrawn while the dialog was open: use the button that is there now.
                    var $live = $('#nc_bots_tbody .nc-bot-delete').filter(function () { return String($(this).attr('data-id')) === id; });
                    onBotDelete.call(($live.length ? $live : $btn)[0], null, true);
                });
                return;
            }

            setBusy($btn, true, 'Deleting...');
            $.ajax({
                url: routeWithId(urls.destroy, id),
                method: 'POST',
                data: { _token: csrfToken, _method: 'DELETE' },
                dataType: 'json'
            }).done(function (res) {
                if (res && res.success) {
                    ncToast.success(res.msg || 'Bot deleted.');
                    loadBots();
                } else {
                    ncToast.error((res && res.msg) || 'Could not delete bot.');
                }
            }).fail(function (xhr) {
                ncToast.error(errorMessage(xhr));
            }).always(function () {
                setBusy($btn, false);
            });
        });
    }

    loadBots();
});
</script>
@endsection
