@extends('layouts.app')
@section('title', 'Notification Groups')
@section('content')
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-7xl">
    @include('notificationcenter::partials.nav')
    <div class="nc-page-head">
        <div>
            <h1 class="nc-page-title">Telegram Groups</h1>
            <p class="nc-page-sub">Chats that receive each module's notifications, by Group and location.</p>
        </div>
        <div class="tw-flex tw-items-center tw-gap-2 tw-flex-wrap">
            <a href="{{ route('notificationcenter.groups.download-template') }}"
               class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary">
                <i class="fa fa-download"></i> Template
            </a>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary"
                    data-toggle="modal" data-target="#ng_import_modal">
                <i class="fa fa-upload"></i> Import
            </button>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary"
                    data-toggle="modal" data-target="#ng_export_modal">
                <i class="fa fa-file-excel-o"></i> Export
            </button>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary"
                    data-toggle="modal" data-target="#nc_direction_modal">
                <i class="fa fa-list"></i> Manage Group
            </button>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary" id="ng_new_btn">+ New Group</button>
        </div>
    </div>

    @foreach($sections as $section)
    @continue($section['code'] === null && $section['groups']->isEmpty())
    <div class="tw-mb-6">
        <h2 class="tw-text-base tw-font-semibold tw-text-gray-700 tw-mb-2">
            {{ $section['name'] }}
            <span class="tw-text-xs tw-font-normal tw-text-gray-400">({{ $section['groups']->count() }})</span>
        </h2>
        <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border">
            <table class="tw-w-full tw-text-sm">
                <thead class="tw-bg-gray-50 tw-border-b">
                    <tr>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Location</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Module</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Chat ID</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Text</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">PDF</th>
                        <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Active</th>
                        <th class="tw-px-4 tw-py-3 tw-text-right tw-font-medium tw-text-gray-600">Actions</th>
                    </tr>
                </thead>
                <tbody class="tw-divide-y">
                    @forelse($section['groups'] as $group)
                    <tr class="hover:tw-bg-gray-50">
                        <td class="tw-px-4 tw-py-3">{{ $group->location_name ?: $group->name }}</td>
                        <td class="tw-px-4 tw-py-3 tw-text-xs tw-text-gray-500">{{ $group->module_type }}</td>
                        <td class="tw-px-4 tw-py-3">
                            @if($group->telegram_url)
                                <a href="{{ $group->telegram_url }}" target="_blank" rel="noopener" title="Open in Telegram"
                                   class="tw-inline-flex tw-items-center tw-gap-1 tw-text-blue-600 hover:tw-underline">
                                    <i class="fa fa-paper-plane"></i>
                                    <code class="tw-text-xs tw-bg-blue-50 tw-px-1 tw-py-0.5 tw-rounded">{{ $group->chat_id }}</code>
                                </a>
                            @else
                                <code class="tw-text-xs tw-bg-gray-100 tw-px-1 tw-py-0.5 tw-rounded" title="No Telegram link for this chat type">{{ $group->chat_id }}</code>
                            @endif
                        </td>
                        <td class="tw-px-4 tw-py-3">@if($group->send_text)<span class="tw-text-green-600">Yes</span>@else<span class="tw-text-red-500">No</span>@endif</td>
                        <td class="tw-px-4 tw-py-3">@if($group->send_pdf)<span class="tw-text-green-600">Yes</span>@else<span class="tw-text-red-500">No</span>@endif</td>
                        <td class="tw-px-4 tw-py-3">@if($group->active)<span class="tw-text-green-600">Active</span>@else<span class="tw-text-red-500">Inactive</span>@endif</td>
                        <td class="tw-px-4 tw-py-3 tw-text-right tw-space-x-1">
                            <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info ng-edit-btn"
                                    data-group="{{ json_encode(['id' => $group->id, 'name' => $group->name, 'chat_id' => $group->chat_id, 'module_type' => $group->module_type, 'direction' => (string) $group->direction, 'location_id' => (string) $group->location_id, 'send_text' => (bool) $group->send_text, 'send_pdf' => (bool) $group->send_pdf, 'active' => (bool) $group->active], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}">Edit</button>
                            <form action="{{ route('notificationcenter.groups.test', $group->id) }}" method="POST" class="tw-inline"
                                  data-nc-confirm="Send a real test message to {{ $group->name }} ({{ $group->chat_id }})?"
                                  data-nc-confirm-title="Send test message" data-nc-confirm-text="Send test" data-nc-confirm-type="primary">
                                @csrf
                                <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-success">Test</button>
                            </form>
                            <form action="{{ route('notificationcenter.groups.destroy', $group->id) }}" method="POST" class="tw-inline"
                                  data-nc-confirm="Delete the Telegram group {{ $group->name }}? It will stop receiving notifications."
                                  data-nc-confirm-title="Delete group">
                                @csrf @method('DELETE')
                                <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error">Delete</button>
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">No groups configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endforeach
</div>

{{-- Import Modal --}}
<div class="modal fade" id="ng_import_modal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Import Notification Groups</h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>File (CSV/XLSX):</label>
                    <input type="file" class="form-control" id="ng_import_file" accept=".csv,.xlsx,.xls">
                    <p class="help-block">Download template → fill → upload.</p>
                </div>
                <div class="form-group">
                    <label>Import Mode:</label>
                    <select class="form-control" id="ng_import_mode">
                        <option value="insert">Insert Only</option>
                        <option value="update">Update Existing</option>
                        <option value="upsert" selected>Insert & Update</option>
                    </select>
                </div>
                <hr>
                <div id="ng_preview_summary" class="well well-sm" style="display:none;"></div>
                <div class="table-responsive" style="max-height:320px; overflow:auto; display:none;" id="ng_preview_table_wrap">
                    <table class="table table-bordered table-striped" id="ng_preview_table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Chat ID</th>
                                <th>Module</th>
                                <th>Status</th>
                                <th>Action</th>
                                <th>Errors</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <input type="hidden" id="ng_import_token" value="">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-info" id="ng_preview_btn"><i class="fa fa-eye"></i> Preview</button>
                <button type="button" class="btn btn-primary" id="ng_confirm_import_btn" disabled><i class="fa fa-check"></i> Confirm Import</button>
            </div>
        </div>
    </div>
</div>

{{-- Export Modal --}}
<div class="modal fade" id="ng_export_modal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Export Notification Groups</h4>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label>Format:</label>
                            <select class="form-control" id="ng_export_format">
                                <option value="csv" selected>CSV</option>
                                <option value="xlsx">Excel (XLSX)</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group" style="margin-top:25px;">
                            <label><input type="checkbox" id="ng_export_include_inactive" value="1"> Include inactive</label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="ng_export_btn"><i class="fa fa-download"></i> Export</button>
            </div>
        </div>
    </div>
</div>

{{-- Add / Edit Group Modal --}}
@include('notificationcenter::groups.form_modal')

{{-- Manage Group Modal --}}
@include('notificationcenter::directions.modal')
@endsection

@section('javascript')
<script>
    $(document).ready(function() {
        // ---- Add / Edit Group modal ----
        var $ngForm = $('#ng_form');
        function openGroupForm(group) {
            var editing = !!(group && group.id);
            $ngForm.attr('action', editing
                ? String($ngForm.data('update-url')).replace('__ID__', encodeURIComponent(group.id))
                : $ngForm.data('store-url'));
            $('#ng_form_method').val(editing ? 'PUT' : 'POST');
            $('#ng_form_id').val(editing ? group.id : '');
            $('#ng_form_title').text(editing ? 'Edit Telegram Group' : 'Add Telegram Group');
            $('#ng_form_submit').html('<i class="fa fa-save"></i> ' + (editing ? 'Update' : 'Save'));
            $ngForm.find('.alert-danger').remove();
            $('#ng_f_name').val(editing ? group.name : '');
            $('#ng_f_chat').val(editing ? group.chat_id : '');
            $('#ng_f_module').val(editing ? group.module_type : 'stock_transfer');
            if ($('#ng_f_module').val() === null) { $('#ng_f_module').prop('selectedIndex', 0); }
            $('#ng_f_direction').val(editing ? group.direction : '');
            if ($('#ng_f_direction').val() === null) { $('#ng_f_direction').val(''); }
            $('#ng_f_location').val(editing ? group.location_id : '');
            if ($('#ng_f_location').val() === null) { $('#ng_f_location').prop('selectedIndex', 0); }
            $('#ng_f_text').prop('checked', editing ? !!group.send_text : true);
            $('#ng_f_pdf').prop('checked', editing ? !!group.send_pdf : true);
            $('#ng_f_active').prop('checked', editing ? !!group.active : true);
            $('#ng_form_modal').modal('show');
        }
        $('#ng_new_btn').on('click', function() { openGroupForm(null); });
        $(document).on('click', '.ng-edit-btn', function() { openGroupForm($(this).data('group')); });
        $ngForm.on('submit', function() { $('#ng_form_submit').prop('disabled', true); });
        $('#ng_form_modal').on('shown.bs.modal', function() { $('#ng_f_name').trigger('focus'); });

        // Reopen with the old input after a validation error; ?new=1 / ?edit=ID open it from a link.
        var ngOldId = @json(old('_nc_form') === 'group' ? (is_string(old('_nc_group_id')) && ctype_digit(old('_nc_group_id')) ? old('_nc_group_id') : '') : null);
        var ngOpen = @json($open_form ?? null);
        if (ngOldId !== null) {
            $ngForm.attr('action', ngOldId
                ? String($ngForm.data('update-url')).replace('__ID__', encodeURIComponent(ngOldId))
                : $ngForm.data('store-url'));
            $('#ng_form_method').val(ngOldId ? 'PUT' : 'POST');
            $('#ng_form_title').text(ngOldId ? 'Edit Telegram Group' : 'Add Telegram Group');
            $('#ng_form_submit').html('<i class="fa fa-save"></i> ' + (ngOldId ? 'Update' : 'Save'));
            $('#ng_form_modal').modal('show');
        } else if (ngOpen === 'new') {
            openGroupForm(null);
        } else if (ngOpen === 'manage') {
            $('#nc_direction_modal').modal('show');
        }
        // Drop ?new / ?edit / ?manage from the address, so a reload does not open the form again.
        if (ngOpen && window.history && window.history.replaceState) {
            window.history.replaceState(null, '', window.location.pathname);
        } else if (ngOpen) {
            var $btn = $('.ng-edit-btn').filter(function() { return String($(this).data('group').id) === String(ngOpen); });
            if ($btn.length) { openGroupForm($btn.first().data('group')); }
        }

        function resetImportPreview() {
            $('#ng_preview_summary').hide().html('');
            $('#ng_preview_table_wrap').hide();
            $('#ng_preview_table tbody').empty();
            $('#ng_import_token').val('');
            $('#ng_import_token').data('mode', '');
            $('#ng_confirm_import_btn').prop('disabled', true);
        }

        $('#ng_import_modal').on('shown.bs.modal', function() { resetImportPreview(); });
        $('#ng_import_modal').on('hidden.bs.modal', function() { $('#ng_import_file').val(''); resetImportPreview(); });
        $('#ng_import_file, #ng_import_mode').on('change', function() { resetImportPreview(); });

        $('#ng_preview_btn').click(function() {
            resetImportPreview();
            var fileInput = $('#ng_import_file')[0];
            if (!fileInput.files || !fileInput.files.length) {
                toastr.warning('Please choose a file first.');
                return;
            }
            var formData = new FormData();
            formData.append('_token', '{{ csrf_token() }}');
            formData.append('file', fileInput.files[0]);
            var previewMode = $('#ng_import_mode').val();
            formData.append('mode', previewMode);

            $.ajax({
                method: 'POST',
                url: '{{ route("notificationcenter.groups.import-preview") }}',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                beforeSend: function() { $('#ng_preview_btn').prop('disabled', true); $('#ng_confirm_import_btn').prop('disabled', true); },
                success: function(result) {
                    $('#ng_preview_btn').prop('disabled', false);
                    if (!result || result.success !== true) {
                        toastr.error((result && result.msg) ? result.msg : 'Something went wrong');
                        return;
                    }
                    $('#ng_import_token').val(result.token || '').data('mode', previewMode);
                    var s = result.summary || {};
                    var summaryHtml = '<b>Total:</b> ' + (s.total_rows || 0)
                        + ' | <b>Mode:</b> ' + $('#ng_import_mode option:selected').text()
                        + ' | <b>New:</b> ' + (s.new_rows || 0)
                        + ' | <b>Existing:</b> ' + (s.existing_rows || 0)
                        + ' | <b>Skipped:</b> ' + (s.skipped_rows || 0)
                        + ' | <b>Errors:</b> ' + (s.error_rows || 0);
                    $('#ng_preview_summary').html(summaryHtml).show();

                    (result.rows || []).forEach(function(r) {
                        var errors = (r.errors || []).join(', ');
                        var tr = '<tr>'
                            + '<td>' + (r.row_number || '') + '</td>'
                            + '<td>' + (r.name || '') + '</td>'
                            + '<td>' + (r.chat_id || '') + '</td>'
                            + '<td>' + (r.module_type || '') + '</td>'
                            + '<td>' + (r.status || '') + '</td>'
                            + '<td>' + (r.action || '') + '</td>'
                            + '<td>' + errors + '</td></tr>';
                        $('#ng_preview_table tbody').append(tr);
                    });
                    $('#ng_preview_table_wrap').show();

                    if ((s.error_rows || 0) > 0) {
                        toastr.warning('Fix errors first, then preview again.');
                        $('#ng_confirm_import_btn').prop('disabled', true);
                    } else {
                        $('#ng_confirm_import_btn').prop('disabled', false);
                    }
                },
                error: function() { $('#ng_preview_btn').prop('disabled', false); toastr.error('Something went wrong'); }
            });
        });

        $('#ng_confirm_import_btn').click(function() {
            var token = $('#ng_import_token').val();
            if (!token) { toastr.warning('Please preview first.'); return; }
            $.ajax({
                method: 'POST',
                url: '{{ route("notificationcenter.groups.import-confirm") }}',
                dataType: 'json',
                data: {
                    _token: '{{ csrf_token() }}',
                    token: token,
                    mode: $('#ng_import_token').data('mode') || $('#ng_import_mode').val()
                },
                beforeSend: function() { $('#ng_confirm_import_btn').prop('disabled', true); },
                success: function(result) {
                    if (result && result.success) {
                        toastr.success(result.msg);
                        $('#ng_import_modal').modal('hide');
                        location.reload();
                    } else {
                        toastr.error((result && result.msg) ? result.msg : 'Something went wrong');
                        $('#ng_confirm_import_btn').prop('disabled', false);
                    }
                },
                error: function() { toastr.error('Something went wrong'); $('#ng_confirm_import_btn').prop('disabled', false); }
            });
        });

        $('#ng_export_btn').click(function() {
            var format = $('#ng_export_format').val();
            var include_inactive = $('#ng_export_include_inactive').is(':checked') ? 1 : 0;
            var url = '{{ route("notificationcenter.groups.export") }}'
                + '?format=' + encodeURIComponent(format)
                + '&include_inactive=' + encodeURIComponent(include_inactive);
            window.location = url;
            $('#ng_export_modal').modal('hide');
        });

        // Groups/sections on this page depend on the Group options: reload once a change was made.
        $('#nc_direction_modal').on('hidden.bs.modal', function() {
            if (window.nc_direction_changed) {
                window.nc_direction_changed = false;
                window.location.reload();
            }
        });
    });
</script>
@endsection
