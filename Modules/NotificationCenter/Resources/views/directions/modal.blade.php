{{-- "Manage Group" modal (Bootstrap 3). Include once per page. --}}
<div class="modal fade" id="nc_direction_modal" tabindex="-1" role="dialog" aria-labelledby="nc_direction_modal_title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="nc_direction_modal_title">Manage Group</h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="nc_direction_new_name">New group name</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="nc_direction_new_name" maxlength="100" placeholder="e.g. Boss">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-primary" id="nc_direction_add_btn">+ Add</button>
                        </span>
                    </div>
                </div>

                <div class="table-responsive" style="max-height:360px; overflow:auto;">
                    <table class="table table-bordered table-striped" id="nc_direction_table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th style="width:140px;">Code</th>
                                <th style="width:80px;">Used by</th>
                                <th style="width:150px;" class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="nc_direction_tbody">
                            <tr><td colspan="4" class="text-center text-muted">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>

                <p class="help-block tw-mb-0">
                    From Channel / To Channel are used by Stock Transfer routing: they can be renamed but not deleted.
                    Deleted groups move their Telegram groups to "Both / All".
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    var storeUrl = '{{ route('notificationcenter.directions.store') }}';
    var listUrl = '{{ route('notificationcenter.directions.list') }}';
    var updateUrl = '{{ route('notificationcenter.directions.update', '__CODE__') }}';
    var destroyUrl = '{{ route('notificationcenter.directions.destroy', '__CODE__') }}';
    var csrfToken = '{{ csrf_token() }}';

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function codeUrl(template, code) {
        return template.replace('__CODE__', encodeURIComponent(code));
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

    function init() {
        if (window.ncDirectionModalInit) {
            return;
        }
        if (!window.jQuery) {
            return;
        }

        window.ncDirectionModalInit = true;

        var $ = window.jQuery;
        var $modal = $('#nc_direction_modal');
        var $tbody = $('#nc_direction_tbody');
        var $newName = $('#nc_direction_new_name');

        var csrf = $('meta[name="csrf-token"]').attr('content') || csrfToken;

        function renderTable(directions) {
            if (!directions || !directions.length) {
                $tbody.html('<tr><td colspan="4" class="text-center text-muted">No groups.</td></tr>');
                return;
            }

            var html = '';
            directions.forEach(function (direction) {
                var code = escapeHtml(direction.code);
                var name = escapeHtml(direction.name);
                var used = parseInt(direction.used, 10) || 0;

                html += '<tr data-code="' + code + '" data-used="' + used + '">'
                    + '<td><input type="text" class="form-control input-sm nc-direction-name" maxlength="100" value="' + name + '"></td>'
                    + '<td><code>' + code + '</code>'
                    + (direction.system ? ' <span class="label label-default">built-in</span>' : '')
                    + '</td>'
                    + '<td>' + used + '</td>'
                    + '<td class="text-right tw-whitespace-nowrap">'
                    + '<button type="button" class="btn btn-xs btn-info nc-direction-update">Update</button>'
                    + (direction.system ? '' : ' <button type="button" class="btn btn-xs btn-danger nc-direction-delete">Delete</button>')
                    + '</td>'
                    + '</tr>';
            });

            $tbody.html(html);
        }

        function refreshSelects(directions) {
            $('select[name="direction"]').each(function () {
                var $select = $(this);
                var current = $select.val();
                current = current === null || current === undefined ? '' : String(current);
                var found = current === '';

                var html = '<option value="">Both / All</option>';
                (directions || []).forEach(function (direction) {
                    var code = escapeHtml(direction.code);
                    var name = escapeHtml(direction.name);
                    var isSelected = String(direction.code) === current;
                    if (isSelected) {
                        found = true;
                    }
                    html += '<option value="' + code + '"' + (isSelected ? ' selected' : '') + '>' + name + '</option>';
                });

                $select.html(html);
                if (!found) {
                    $select.val('');
                }
                if ($select.hasClass('select2-hidden-accessible')) {
                    $select.trigger('change.select2');
                }
            });
        }

        function handleResult(result, onSuccess) {
            if (result && result.success) {
                toastr.success(result.msg || 'Success');
                if (result.directions) {
                    renderTable(result.directions);
                    refreshSelects(result.directions);
                }
                window.nc_direction_changed = true;
                if (onSuccess) {
                    onSuccess(result);
                }
            } else {
                toastr.error(result && result.msg ? result.msg : 'Something went wrong');
            }
        }

        function post(url, data, onSuccess) {
            data._token = csrf;
            $.ajax({
                method: 'POST',
                url: url,
                data: data,
                dataType: 'json'
            }).done(function (result) {
                handleResult(result, onSuccess);
            }).fail(function (xhr) {
                toastr.error(errorMessage(xhr));
            });
        }

        function loadList() {
            $tbody.html('<tr><td colspan="4" class="text-center text-muted">Loading...</td></tr>');
            $.ajax({
                method: 'GET',
                url: listUrl,
                dataType: 'json'
            }).done(function (result) {
                var directions = result && result.directions ? result.directions : [];
                renderTable(directions);
                refreshSelects(directions);
            }).fail(function (xhr) {
                $tbody.html('<tr><td colspan="4" class="text-center text-danger">Failed to load groups.</td></tr>');
                toastr.error(errorMessage(xhr));
            });
        }

        $modal.on('show.bs.modal', function () {
            loadList();
        });

        $('#nc_direction_add_btn').on('click', function () {
            var name = $.trim($newName.val());
            if (!name) {
                toastr.warning('Please enter a group name.');
                return;
            }
            post(storeUrl, { name: name }, function () {
                $newName.val('');
            });
        });

        $newName.on('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                $('#nc_direction_add_btn').click();
            }
        });

        $tbody.on('click', '.nc-direction-update', function () {
            var $row = $(this).closest('tr');
            var code = $row.attr('data-code');
            var name = $.trim($row.find('.nc-direction-name').val());
            if (!name) {
                toastr.warning('Please enter a group name.');
                return;
            }
            post(codeUrl(updateUrl, code), { _method: 'PUT', name: name });
        });

        $tbody.on('click', '.nc-direction-delete', function onDirectionDelete(e, confirmed) {
            var $btn = $(this);
            var $row = $btn.closest('tr');
            var code = $row.attr('data-code');
            var used = parseInt($row.attr('data-used'), 10) || 0;
            var message = used > 0
                ? 'Delete this group? ' + used + ' Telegram group(s) using it will be moved to "Both / All".'
                : 'Delete this group? Groups using it will be moved to "Both / All".';

            if (!confirmed) {
                window.ncConfirm({ title: 'Delete Group', message: message }, function () {
                    // The list may have been redrawn while the dialog was open: use the row that is there now.
                    var $live = $tbody.find('tr').filter(function () { return $(this).attr('data-code') === code; }).find('.nc-direction-delete');
                    onDirectionDelete.call(($live.length ? $live : $btn)[0], null, true);
                });
                return;
            }

            post(codeUrl(destroyUrl, code), { _method: 'DELETE' });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
