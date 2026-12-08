{{--
    Add / Edit Telegram Group in one modal.
    The form posts normally; on a validation error the controller redirects back here and the
    modal reopens with the old input ($ncOld('_nc_group_id') says whether it was an edit).
--}}
@php
    $ncOld = fn ($key) => is_scalar(old($key)) ? (string) old($key) : '';
    $ncFromOld = old('_nc_form') === 'group';
    $ncModules = [
        'stock_transfer' => 'Stock Transfer',
        'loan_payment' => 'Loan Payment',
        'loan_installment' => 'Loan Installment',
        'stock_report_daily' => 'Stock Report – Daily',
        'stock_report_weekly' => 'Stock Report – Weekly',
    ];
    $ncChecked = function ($field) use ($ncFromOld) {
        return $ncFromOld ? (bool) old($field) : true;
    };
@endphp
<div class="modal fade" id="ng_form_modal" tabindex="-1" role="dialog" aria-labelledby="ng_form_title">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="ng_form" method="POST" data-nc-ajax
              action="{{ route('notificationcenter.groups.store') }}"
              data-store-url="{{ route('notificationcenter.groups.store') }}"
              data-update-url="{{ route('notificationcenter.groups.update', '__ID__') }}">
            @csrf
            <input type="hidden" name="_method" id="ng_form_method" value="POST">
            <input type="hidden" name="_nc_form" value="group">
            <input type="hidden" name="_nc_group_id" id="ng_form_id" value="{{ $ncFromOld ? $ncOld('_nc_group_id') : '' }}">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                <h4 class="modal-title" id="ng_form_title">Add Telegram Group</h4>
            </div>
            <div class="modal-body">
                @if($ncFromOld && $errors->any())
                    <div class="alert alert-danger">
                        <ul class="list-unstyled" style="margin:0;">
                            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                @endif
                <div class="form-group">
                    <label for="ng_f_name">Group Name</label>
                    <input type="text" name="name" id="ng_f_name" class="form-control" required maxlength="255"
                           value="{{ $ncFromOld ? $ncOld('name') : '' }}" placeholder="e.g. Main Stock Channel">
                </div>
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="ng_f_chat">Chat ID</label>
                            <input type="text" name="chat_id" id="ng_f_chat" class="form-control" required maxlength="255"
                                   value="{{ $ncFromOld ? $ncOld('chat_id') : '' }}" placeholder="e.g. -1001234567890">
                            <p class="help-block">Negative for groups/channels, positive for users.</p>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="ng_f_module">Module Type</label>
                            <select name="module_type" id="ng_f_module" class="form-control" required>
                                @foreach($ncModules as $code => $label)
                                    <option value="{{ $code }}" @if($ncFromOld && $ncOld('module_type') === $code) selected @endif>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="ng_f_direction">Group</label>
                            <select name="direction" id="ng_f_direction" class="form-control">
                                <option value="">Both / All</option>
                                @foreach($directions as $dirCode => $dirName)
                                    <option value="{{ $dirCode }}" @if($ncFromOld && $ncOld('direction') === (string) $dirCode) selected @endif>{{ $dirName }}</option>
                                @endforeach
                            </select>
                            <p class="help-block">Change the list with “Manage Group” on this page.</p>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="ng_f_location">Location</label>
                            <select name="location_id" id="ng_f_location" class="form-control">
                                @foreach($business_locations as $id => $name)
                                    <option value="{{ $id }}" @if($ncFromOld && $ncOld('location_id') === (string) $id) selected @endif>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    {{-- A hidden 0 first, so an unticked box is sent as false instead of being missing. --}}
                    <label class="checkbox-inline">
                        <input type="hidden" name="send_text" value="0">
                        <input type="checkbox" name="send_text" id="ng_f_text" value="1" @if($ncChecked('send_text')) checked @endif> Send Text
                    </label>
                    <label class="checkbox-inline">
                        <input type="hidden" name="send_pdf" value="0">
                        <input type="checkbox" name="send_pdf" id="ng_f_pdf" value="1" @if($ncChecked('send_pdf')) checked @endif> Send PDF
                    </label>
                    <label class="checkbox-inline">
                        <input type="hidden" name="active" value="0">
                        <input type="checkbox" name="active" id="ng_f_active" value="1" @if($ncChecked('active')) checked @endif> Active
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="ng_form_submit"><i class="fa fa-save"></i> Save</button>
            </div>
        </form>
    </div>
</div>
