{{--
    Add / Edit Notification Template in one modal (platform admin only; the page includes it behind PlatformAdmin::check()).
    The form posts normally; on a validation error the controller redirects back here and the
    modal reopens with the old input ($ntOld('_nc_template_id') says whether it was an edit).
--}}
@php
    $ntOld = fn ($key) => is_scalar(old($key)) ? (string) old($key) : '';
    $ntFromOld = old('_nc_form') === 'template';
    $ntModules = [
        'stock_transfer' => 'Stock Transfer',
        'loan_payment' => 'Loan Payment',
        'loan_installment' => 'Loan Installment',
    ];
@endphp
<div class="modal fade" id="nt_form_modal" tabindex="-1" role="dialog" aria-labelledby="nt_form_title">
    <div class="modal-dialog modal-lg" role="document">
        <form class="modal-content" id="nt_form" method="POST" data-nc-ajax
              action="{{ route('notificationcenter.templates.store') }}"
              data-store-url="{{ route('notificationcenter.templates.store') }}"
              data-update-url="{{ route('notificationcenter.templates.update', '__ID__') }}">
            @csrf
            <input type="hidden" name="_method" id="nt_form_method" value="POST">
            <input type="hidden" name="_nc_form" value="template">
            <input type="hidden" name="_nc_template_id" id="nt_form_id" value="{{ $ntFromOld ? $ntOld('_nc_template_id') : '' }}">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                <h4 class="modal-title" id="nt_form_title">Add Notification Template</h4>
            </div>
            <div class="modal-body">
                @if($ntFromOld && $errors->any())
                    <div class="alert alert-danger">
                        <ul class="list-unstyled" style="margin:0;">
                            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                @endif
                <div class="row">
                    <div class="col-sm-7">
                        <div class="form-group">
                            <label for="nt_f_title">Title</label>
                            <input type="text" name="title" id="nt_f_title" class="form-control" required maxlength="255"
                                   value="{{ $ntFromOld ? $ntOld('title') : '' }}" placeholder="e.g. Stock Transfer Notification">
                        </div>
                    </div>
                    <div class="col-sm-5">
                        <div class="form-group">
                            <label for="nt_f_module">Module Type</label>
                            <select name="module_type" id="nt_f_module" class="form-control" required>
                                @foreach($ntModules as $code => $label)
                                    <option value="{{ $code }}" @if($ntFromOld && $ntOld('module_type') === $code) selected @endif>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label for="nt_f_message">Message Template</label>
                    <textarea name="message_template" id="nt_f_message" rows="7" class="form-control" required
                              placeholder="e.g. Stock Transfer @{{ref_no}} from @{{from_location}} to @{{to_location}}">{{ $ntFromOld ? $ntOld('message_template') : '' }}</textarea>
                    <p class="help-block">Available variables: @{{ref_no}}, @{{from_location}}, @{{to_location}}, @{{date}}, @{{status}}, @{{total_qty}}, @{{user}}</p>
                </div>
                <div class="form-group">
                    <label for="nt_f_pdf">PDF Template View (optional)</label>
                    <input type="text" name="pdf_template_view" id="nt_f_pdf" class="form-control" maxlength="255"
                           value="{{ $ntFromOld ? $ntOld('pdf_template_view') : '' }}" placeholder="e.g. pdf.stock_transfer">
                </div>
                <div class="checkbox" style="margin-bottom:0;">
                    <label>
                        <input type="hidden" name="active" value="0">
                        <input type="checkbox" name="active" id="nt_f_active" value="1" @if(! $ntFromOld || old('active')) checked @endif> Active
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="nt_form_submit"><i class="fa fa-save"></i> Save</button>
            </div>
        </form>
    </div>
</div>
