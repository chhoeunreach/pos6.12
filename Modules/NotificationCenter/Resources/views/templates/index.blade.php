@extends('layouts.app')
@section('title', 'Notification Templates')
@section('content')
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-7xl">
    @include('notificationcenter::partials.nav')
    <div class="nc-page-head">
        <div>
            <h1 class="nc-page-title">Notification Templates</h1>
            <p class="nc-page-sub">Message layouts with placeholders, shared by every business.</p>
        </div>
        @if(\Modules\NotificationCenter\Services\PlatformAdmin::check())
        <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary" id="nt_new_btn">+ New Template</button>
        @else
        <span class="tw-text-xs tw-text-gray-500">Shared by all businesses — only the platform admin can change them.</span>
        @endif
    </div>
    <div data-nc-region="templates-list"@if($templates->isEmpty() && $templates->currentPage() > 1) data-nc-page-gone="{{ $templates->url(max(1, $templates->lastPage())) }}"@endif>
    <div class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border">
        <table class="tw-w-full tw-text-sm">
            <thead class="tw-bg-gray-50 tw-border-b">
                <tr>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Title</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Module</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">PDF View</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Active</th>
                    <th class="tw-px-4 tw-py-3 tw-text-right tw-font-medium tw-text-gray-600">Actions</th>
                </tr>
            </thead>
            <tbody class="tw-divide-y">
                @forelse($templates as $template)
                <tr class="hover:tw-bg-gray-50">
                    <td class="tw-px-4 tw-py-3">{{ $template->title }}</td>
                    <td class="tw-px-4 tw-py-3">{{ $template->module_type }}</td>
                    <td class="tw-px-4 tw-py-3">{{ $template->pdf_template_view ?? '-' }}</td>
                    <td class="tw-px-4 tw-py-3">@if($template->active)<span class="tw-text-green-600">Active</span>@else<span class="tw-text-red-500">Inactive</span>@endif</td>
                    <td class="tw-px-4 tw-py-3 tw-text-right tw-space-x-1">
                        @if(\Modules\NotificationCenter\Services\PlatformAdmin::check())
                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info nt-edit-btn"
                                data-template="{{ json_encode(['id' => $template->id, 'title' => $template->title, 'module_type' => $template->module_type, 'message_template' => $template->message_template, 'pdf_template_view' => (string) $template->pdf_template_view, 'active' => (bool) $template->active], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}">Edit</button>
                        <form action="{{ route('notificationcenter.templates.destroy', $template->id) }}" method="POST" class="tw-inline" data-nc-ajax
                              data-nc-confirm="Delete the template {{ $template->title }}? Rules that use it go back to the default message."
                              data-nc-confirm-title="Delete template">
                            @csrf @method('DELETE')
                            <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error">Delete</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">No templates yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="tw-mt-3">{{ $templates->links() }}</div>
    </div>
</div>

@if(\Modules\NotificationCenter\Services\PlatformAdmin::check())
@include('notificationcenter::templates.form_modal')
@endif
@endsection

@if(\Modules\NotificationCenter\Services\PlatformAdmin::check())
@section('javascript')
<script>
    $(document).ready(function() {
        var $ntForm = $('#nt_form');
        function setMode(id) {
            $ntForm.attr('action', id
                ? String($ntForm.data('update-url')).replace('__ID__', encodeURIComponent(id))
                : $ntForm.data('store-url'));
            $('#nt_form_method').val(id ? 'PUT' : 'POST');
            $('#nt_form_id').val(id || '');
            $('#nt_form_title').text(id ? 'Edit Notification Template' : 'Add Notification Template');
            $('#nt_form_submit').html('<i class="fa fa-save"></i> ' + (id ? 'Update' : 'Save'));
        }
        function openTemplateForm(t) {
            var editing = !!(t && t.id);
            setMode(editing ? t.id : null);
            $ntForm.find('.alert-danger').remove();
            $('#nt_f_title').val(editing ? t.title : '');
            $('#nt_f_module').val(editing ? t.module_type : 'stock_transfer');
            if ($('#nt_f_module').val() === null) { $('#nt_f_module').prop('selectedIndex', 0); }
            $('#nt_f_message').val(editing ? t.message_template : '');
            $('#nt_f_pdf').val(editing ? t.pdf_template_view : '');
            $('#nt_f_active').prop('checked', editing ? !!t.active : true);
            $('#nt_form_modal').modal('show');
        }
        $('#nt_new_btn').on('click', function() { openTemplateForm(null); });
        $(document).on('click', '.nt-edit-btn', function() { openTemplateForm($(this).data('template')); });
        $('#nt_form_modal').on('shown.bs.modal', function() { $('#nt_f_title').trigger('focus'); });

        // Reopen with the old input after a validation error; ?new=1 / ?edit=ID open it from a link.
        var ntOldId = @json(old('_nc_form') === 'template' ? (is_string(old('_nc_template_id')) && ctype_digit(old('_nc_template_id')) ? old('_nc_template_id') : '') : null);
        var ntOpen = @json($open_form ?? null);
        if (ntOldId !== null) {
            setMode(ntOldId);
            $('#nt_form_modal').modal('show');
        } else if (ntOpen === 'new') {
            openTemplateForm(null);
        } else if (ntOpen && typeof ntOpen === 'object') {
            openTemplateForm(ntOpen);
        }
    });
</script>
@endsection
@endif
