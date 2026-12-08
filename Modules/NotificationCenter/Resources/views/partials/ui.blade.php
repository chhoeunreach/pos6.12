{{--
    Shared look and behaviour of every Notification Center page (included once, by partials.nav).
    - Styles: page header, cards, tabs, modals and form controls, scoped to body.nc-page.
    - window.ncConfirm(options, onOk): a confirm dialog as a modal instead of the browser's confirm().
      options: a message string, or { title, message, confirmText, type: 'danger'|'warning'|'primary' }.
    - <form data-nc-confirm="Message" [data-nc-confirm-title] [data-nc-confirm-text] [data-nc-confirm-type]>
      asks in that modal before the form is submitted.
--}}
@once
<style>
    body.nc-page .content { background: #f4f6fb; }
    /* Tabs */
    body.nc-page .nc-tabs { border-bottom: 1px solid #e5e7eb; margin-bottom: 18px; display: flex; flex-wrap: wrap; gap: 2px; }
    body.nc-page .nc-tabs > li { float: none; margin-bottom: -1px; }
    body.nc-page .nc-tabs > li > a {
        border: 0 !important; border-bottom: 2px solid transparent !important; border-radius: 0 !important;
        background: transparent !important; color: #64748b; font-weight: 600; font-size: 13px;
        padding: 10px 14px; margin: 0; transition: color .15s ease, border-color .15s ease;
    }
    body.nc-page .nc-tabs > li > a:hover { color: #1e293b; border-bottom-color: #cbd5e1 !important; }
    body.nc-page .nc-tabs > li.active > a,
    body.nc-page .nc-tabs > li.active > a:hover,
    body.nc-page .nc-tabs > li.active > a:focus { color: #4f46e5; border-bottom-color: #4f46e5 !important; }
    body.nc-page .nc-tabs > li > a i { margin-right: 4px; opacity: .85; }
    /* Page header and cards */
    body.nc-page .nc-page-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
    body.nc-page .nc-page-title { margin: 0; font-size: 20px; font-weight: 700; color: #0f172a; }
    body.nc-page .nc-page-sub { margin: 4px 0 0; color: #64748b; font-size: 13px; }
    body.nc-page .nc-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; box-shadow: 0 1px 2px rgba(15, 23, 42, .04); }
    body.nc-page .nc-card + .nc-card { margin-top: 16px; }
    body.nc-page .nc-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 20px; border-bottom: 1px solid #eef0f4; }
    body.nc-page .nc-card-title { margin: 0; font-size: 15px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 10px; }
    body.nc-page .nc-card-icon { width: 34px; height: 34px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; background: #eef2ff; color: #4f46e5; font-size: 15px; flex: none; }
    body.nc-page .nc-card-body { padding: 16px 20px; }
    body.nc-page .nc-kv { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 14px; }
    body.nc-page .nc-kv dt { font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #94a3b8; margin-bottom: 3px; }
    body.nc-page .nc-kv dd { margin: 0; font-size: 14px; color: #1e293b; font-weight: 600; word-break: break-word; }
    body.nc-page .nc-pill { display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 999px; font-size: 12px; font-weight: 600; background: #f1f5f9; color: #475569; }
    body.nc-page .nc-pill-on { background: #dcfce7; color: #15803d; }
    body.nc-page .nc-pill-off { background: #fee2e2; color: #b91c1c; }
    body.nc-page .nc-pill-warn { background: #fef3c7; color: #b45309; }
    /* Modals */
    body.nc-page .modal-content { border: 0; border-radius: 14px; box-shadow: 0 24px 60px rgba(15, 23, 42, .25); overflow: hidden; }
    body.nc-page .modal-header { padding: 16px 22px; border-bottom: 1px solid #eef0f4; background: #fff; }
    body.nc-page .modal-header .modal-title { font-size: 16px; font-weight: 700; color: #0f172a; }
    body.nc-page .modal-header .close { font-size: 24px; opacity: .45; margin-top: -2px; }
    body.nc-page .modal-header .close:hover { opacity: .8; }
    body.nc-page .modal-body { padding: 20px 22px; }
    body.nc-page .modal-footer { padding: 12px 22px; background: #f8fafc; border-top: 1px solid #eef0f4; }
    body.nc-page .modal-backdrop.in { opacity: .45; }
    body.nc-page .modal .form-group > label, body.nc-page .modal .nc-label { font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px; }
    body.nc-page .modal .form-control { height: 38px; border-radius: 8px; border-color: #d1d5db; box-shadow: none; font-size: 14px; }
    body.nc-page .modal textarea.form-control { height: auto; }
    body.nc-page .modal select[multiple].form-control { height: auto; }
    body.nc-page .modal .form-control:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99, 102, 241, .15); }
    body.nc-page .modal .help-block { font-size: 12px; color: #64748b; margin-top: 5px; }
    body.nc-page .modal .btn { border-radius: 8px; font-weight: 600; padding: 7px 16px; }
    body.nc-page .modal .btn-primary { background: #4f46e5; border-color: #4f46e5; }
    body.nc-page .modal .btn-primary:hover, body.nc-page .modal .btn-primary:focus { background: #4338ca; border-color: #4338ca; }
    body.nc-page .modal .nc-section-title { font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #94a3b8; margin: 4px 0 10px; }
    body.nc-page .modal .nc-check { display: flex; align-items: flex-start; gap: 9px; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 9px; background: #f9fafb; font-weight: 600; color: #1f2937; cursor: pointer; margin: 0 0 8px; }
    body.nc-page .modal .nc-check input { margin-top: 3px; accent-color: #4f46e5; }
    body.nc-page .modal .nc-check small { display: block; font-weight: 400; color: #64748b; }
    /* Confirm modal */
    #nc_confirm_modal .modal-dialog { max-width: 440px; }
    #nc_confirm_modal .modal-body { display: flex; gap: 14px; align-items: flex-start; padding: 24px 22px 18px; }
    #nc_confirm_modal .nc-confirm-icon { width: 42px; height: 42px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 18px; flex: none; }
    #nc_confirm_modal .nc-confirm-icon.is-danger { background: #fee2e2; color: #dc2626; }
    #nc_confirm_modal .nc-confirm-icon.is-warning { background: #fef3c7; color: #d97706; }
    #nc_confirm_modal .nc-confirm-icon.is-primary { background: #eef2ff; color: #4f46e5; }
    #nc_confirm_modal .nc-confirm-title { margin: 0 0 6px; font-size: 16px; font-weight: 700; color: #0f172a; }
    #nc_confirm_modal .nc-confirm-message { margin: 0; color: #475569; font-size: 14px; white-space: pre-line; word-break: break-word; }
    @media (min-width: 768px) { #nc_confirm_modal .modal-dialog { margin-top: 12vh; } }
</style>

<div class="modal fade" id="nc_confirm_modal" tabindex="-1" role="dialog" aria-labelledby="nc_confirm_title">
    <div class="modal-dialog modal-sm" role="document">
        <div class="modal-content">
            <div class="modal-body">
                <span class="nc-confirm-icon is-danger"><i class="fa fa-exclamation-triangle"></i></span>
                <div>
                    <h4 class="nc-confirm-title" id="nc_confirm_title">Are you sure?</h4>
                    <p class="nc-confirm-message"></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger nc-confirm-ok">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script>
    document.body.classList.add('nc-page');
    (function () {
        var ICONS = { danger: 'fa-exclamation-triangle', warning: 'fa-exclamation-circle', primary: 'fa-question-circle' };
        var BUTTONS = { danger: 'btn-danger', warning: 'btn-warning', primary: 'btn-primary' };

        window.ncConfirm = function (options, onOk) {
            var $ = window.jQuery;
            var opts = (typeof options === 'string') ? { message: options } : (options || {});
            var type = ICONS[opts.type] ? opts.type : 'danger';
            if (!$ || !$.fn || !$.fn.modal) {
                if (window.confirm(String(opts.message || opts.title || 'Continue?')) && onOk) { onOk(); }
                return;
            }
            var $m = $('#nc_confirm_modal');
            var confirmed = false;
            $m.find('.nc-confirm-title').text(String(opts.title || 'Are you sure?'));
            $m.find('.nc-confirm-message').text(String(opts.message || ''));
            $m.find('.nc-confirm-icon').attr('class', 'nc-confirm-icon is-' + type)
                .html('<i class="fa ' + ICONS[type] + '"></i>');
            $m.find('.nc-confirm-ok').attr('class', 'btn nc-confirm-ok ' + BUTTONS[type])
                .text(String(opts.confirmText || (type === 'danger' ? 'Delete' : 'Confirm')))
                .off('click.nc').on('click.nc', function () { confirmed = true; $m.modal('hide'); });
            var opener = document.activeElement;
            $m.off('hidden.bs.modal.nc').on('hidden.bs.modal.nc', function () {
                // Another modal still open underneath: keep the page from scrolling behind it, and give it
                // back its focus trap (Bootstrap 3 removed it when this dialog opened) and the focus.
                var $under = $('.modal.in').not($m).last();
                if ($under.length) {
                    $('body').addClass('modal-open');
                    var inst = $under.data('bs.modal');
                    if (inst && typeof inst.enforceFocus === 'function') { inst.enforceFocus(); }
                    if (opener && $.contains($under[0], opener) && $(opener).is(':visible')) {
                        opener.focus();
                    } else {
                        $under.trigger('focus');
                    }
                }
                if (confirmed && onOk) { onOk(); }
            });
            $m.off('shown.bs.modal.nc').on('shown.bs.modal.nc', function () {
                $m.find('.nc-confirm-ok').trigger('focus');
            });
            // Stack above a modal that is already open.
            $m.css('z-index', 1070);
            $m.one('show.bs.modal', function () {
                setTimeout(function () { $('.modal-backdrop').last().css('z-index', 1065); }, 0);
            });
            $m.modal('show');
        };

        function escapeText(value) {
            return String(value === undefined || value === null ? '' : value)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }
        function toast(type, msg) {
            if (window.toastr && typeof window.toastr[type] === 'function') {
                window.toastr[type](escapeText(msg));
            }
        }

        /**
         * Re-render the parts of this tab marked data-nc-region="name" from a fresh GET of the page,
         * so a save shows up without leaving or reloading the page.
         */
        var pendingSubmits = 0;   // background saves still running
        var refreshWanted = false; // a refresh asked for while saves were running
        var refreshSeq = 0;        // only the newest refresh may change the page
        window.ncRefreshRegions = function () {
            var $ = window.jQuery;
            if (!$('[data-nc-region]').length) { return; }
            // Never redraw rows whose own request is still running (their buttons would come back enabled).
            if (pendingSubmits > 0) { refreshWanted = true; return; }
            refreshWanted = false;
            var seq = ++refreshSeq;
            $.ajax({ url: window.location.href, method: 'GET', dataType: 'html', cache: false }).done(function (html) {
                if (seq !== refreshSeq || pendingSubmits > 0) {
                    if (pendingSubmits > 0) { refreshWanted = true; }
                    return;
                }
                var $doc = $('<div>').append($.parseHTML(String(html)));
                // This page of the list became empty (its last row was deleted): show the last page that has rows.
                var gone = $doc.find('[data-nc-page-gone]').first().attr('data-nc-page-gone');
                if (gone && window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', gone);
                    window.ncRefreshRegions();
                    return;
                }
                $('[data-nc-region]').each(function () {
                    var key = $(this).attr('data-nc-region');
                    var $fresh = $doc.find('[data-nc-region]').filter(function () { return $(this).attr('data-nc-region') === key; }).first();
                    if ($fresh.length) { $(this).replaceWith($fresh); }
                });
            });
        };

        function showErrors($form, messages) {
            var $ = window.jQuery;
            $form.find('.nc-ajax-errors').remove();
            if (!messages.length) { return; }
            var $body = $form.find('.modal-body').first();
            if (!$body.length) { return; }
            var $list = $('<ul class="list-unstyled" style="margin:0;"></ul>');
            $.each(messages, function (i, msg) { $list.append($('<li></li>').text(String(msg))); });
            $body.prepend($('<div class="alert alert-danger nc-ajax-errors"></div>').append($list));
            $body.scrollTop(0);
        }

        function ajaxSubmit(form) {
            var $ = window.jQuery;
            var $f = $(form);
            if (form.ncBusy) { return; }
            form.ncBusy = true;
            // The modal may be closed and reopened for another record while this request runs:
            // then its answer must not close the new form or show errors in it.
            var openSeq = form.ncOpenSeq || 0;
            var isCurrent = function () { return (form.ncOpenSeq || 0) === openSeq; };
            var $btn = $f.find('button[type="submit"]');
            var label = $btn.map(function () { return this.innerHTML; }).get();
            $btn.prop('disabled', true).first().html('<i class="fa fa-spinner fa-spin"></i> ' + escapeText($btn.first().text().trim() || 'Saving'));
            $f.find('.nc-ajax-errors').remove();
            pendingSubmits++;

            $.ajax({
                url: form.getAttribute('action'),
                method: 'POST',
                data: new FormData(form),
                processData: false,
                contentType: false,
                dataType: 'json',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).done(function (res) {
                if (res && res.success) {
                    toast('success', res.msg || 'Saved');
                    if (isCurrent()) {
                        $f.find('input[type="password"]').val('');
                        var $modal = $f.closest('.modal');
                        if ($modal.length) { $modal.modal('hide'); }
                    }
                    $f.trigger('nc:saved', [res]);
                } else {
                    var msg = (res && res.msg) ? res.msg : 'Something went wrong';
                    toast('error', msg);
                    if (isCurrent()) { showErrors($f, [msg]); }
                }
                // Refresh after a refused action too: the server may still have changed the row (e.g. a retry).
                refreshWanted = true;
            }).fail(function (xhr) {
                var json = xhr.responseJSON || {};
                var messages = [];
                if (xhr.status === 422 && json.errors) {
                    $.each(json.errors, function (field, list) { messages = messages.concat(list); });
                } else if (xhr.status === 419) {
                    messages = ['Your session expired. Please reload the page and try again.'];
                } else if (xhr.status === 403) {
                    messages = [json.message || 'You are not allowed to do this.'];
                } else {
                    messages = [json.msg || json.message || ('Something went wrong (HTTP ' + xhr.status + ')')];
                }
                if (isCurrent()) { showErrors($f, messages); }
                toast('error', messages[0]);
            }).always(function () {
                form.ncBusy = false;
                $btn.each(function (i) { this.innerHTML = label[i]; }).prop('disabled', false);
                pendingSubmits = Math.max(0, pendingSubmits - 1);
                if (pendingSubmits === 0 && refreshWanted) { window.ncRefreshRegions(); }
            });
        }

        function bindForms() {
            var $ = window.jQuery;
            if (!$) { return; }
            // Forms marked data-nc-ajax stay on the page; data-nc-confirm asks first.
            $(document).on('submit', 'form[data-nc-ajax], form[data-nc-confirm]', function (e) {
                var form = this;
                var $f = $(form);
                var ajax = form.hasAttribute('data-nc-ajax');
                var go = function () {
                    if (ajax) {
                        ajaxSubmit(form);
                    } else {
                        form.setAttribute('data-nc-confirmed', '1');
                        $f.find('button[type="submit"]').prop('disabled', true);
                        form.submit();
                    }
                };
                if (!ajax && form.getAttribute('data-nc-confirmed') === '1') { return; }
                e.preventDefault();
                if (form.hasAttribute('data-nc-confirm')) {
                    window.ncConfirm({
                        title: $f.attr('data-nc-confirm-title') || 'Are you sure?',
                        message: $f.attr('data-nc-confirm') || '',
                        confirmText: $f.attr('data-nc-confirm-text') || '',
                        type: $f.attr('data-nc-confirm-type') || 'danger'
                    }, go);
                } else {
                    go();
                }
            });
            // A modal form opens without the errors of its last attempt.
            $(document).on('show.bs.modal', '.modal', function (e) {
                if (e.target !== this) { return; }
                $(this).find('.nc-ajax-errors').remove();
                $(this).find('form[data-nc-ajax]').each(function () { this.ncOpenSeq = (this.ncOpenSeq || 0) + 1; });
            });
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', bindForms);
        } else {
            bindForms();
        }
    })();
</script>
@endonce
