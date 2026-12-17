<div class="modal-dialog modal-md" role="document">
    <div class="modal-content" style="border-radius:12px;overflow:hidden;">
        <form method="POST" action="{{ route('loan-management.collection.action.store', $loanRow->id) }}" id="loanCollectionActionForm">
            @csrf
            <div class="modal-header" style="background:#0f172a;color:#fff;padding:16px 20px;">
                <button type="button" class="close" data-dismiss="modal" style="color:#fff;opacity:0.8;">&times;</button>
                <h4 class="modal-title" style="font-weight:700;">
                    <i class="fa fa-gavel" style="color:#38bdf8;margin-right:8px;"></i>
                    Collection &amp; Risk Action — {{ $loanRow->loan_number ?? ('#'.$loanRow->id) }}
                </h4>
            </div>

            <div class="modal-body" style="padding:20px;">
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;margin-bottom:16px;font-size:12.5px;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;">
                        <span><strong>Customer:</strong> {{ $loanRow->customer_name_snapshot ?? '-' }}</span>
                        <span><strong>Phone:</strong> {{ $loanRow->customer_phone_snapshot ?? '-' }}</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;">
                        <span><strong>DPD:</strong> {{ (int) ($loanRow->days_past_due ?? 0) }} days | <strong>Attempts:</strong> {{ (int) ($loanRow->contact_attempt_count ?? 0) }}</span>
                        <span><strong>Balance:</strong> <strong class="text-danger">${{ number_format((float) ($loanRow->balance_amount ?? 0), 2) }}</strong></span>
                    </div>
                </div>

                <div class="form-group">
                    <label><strong>Action Type / ប្រភេទសកម្មភាព</strong> <span class="text-danger">*</span></label>
                    <select name="action_type" id="ca_action_type" class="form-control" required>
                        <option value="contacted_ptp">Contacted — Promise to Pay (ទាក់ទងបាន - សន្យាសង)</option>
                        <option value="contacted_refused">Contacted — Follow-up / Refused / Delay (ទាក់ទងបាន - តាមដានបន្ត)</option>
                        <option value="unreachable">Unreachable / No Answer / Power Off (មិនអាចទាក់ទងបាន)</option>
                        <option value="field_visit">Schedule / Record Field Visit (ចុះជួបអតិថិជន)</option>
                        <option value="escalate">Escalate Risk / Legal / Repossession / Blacklist (ដំឡើងហានិភ័យ / ផ្លូវច្បាប់ / ដកហូត)</option>
                    </select>
                </div>

                <div id="ca_ptp_fields" class="ca-section">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>PTP Date / ថ្ងៃសន្យាសង <span class="text-danger">*</span></label>
                            <input type="date" name="ptp_date" class="form-control" value="{{ \Carbon\Carbon::tomorrow()->toDateString() }}" min="{{ date('Y-m-d') }}">
                        </div>
                        <div class="col-md-6 form-group">
                            <label>PTP Amount ($) / ទឹកប្រាក់សន្យា</label>
                            <input type="number" step="0.01" min="0" name="ptp_amount" class="form-control" value="{{ number_format((float) ($loanRow->balance_amount ?? 0), 2, '.', '') }}">
                        </div>
                    </div>
                </div>

                <div id="ca_followup_fields" class="ca-section" style="display:none;">
                    <div class="form-group">
                        <label>Next Follow-up Date / ថ្ងៃតាមដានបន្ទាប់</label>
                        <input type="date" name="next_followup_date" class="form-control" value="{{ \Carbon\Carbon::tomorrow()->toDateString() }}">
                    </div>
                </div>

                <div id="ca_unreachable_fields" class="ca-section" style="display:none;">
                    <div class="alert alert-warning" style="padding:8px 12px;font-size:12px;margin-bottom:10px;">
                        Current unreachable/contact attempts: <strong>{{ (int) ($loanRow->contact_attempt_count ?? 0) }}</strong>. At 3+ unreachable attempts (or if checked below), status automatically moves to <strong>Skip Customer (មិនអាចទាក់ទងបាន)</strong>.
                    </div>
                    <div class="checkbox" style="margin:0 0 10px 0;">
                        <label style="font-weight:700;">
                            <input type="checkbox" name="mark_skip" value="1" @checked(((int) ($loanRow->contact_attempt_count ?? 0)) >= 2)>
                            Immediately flag as Skip Customer (ភ្ញៀវមិនអាចទាក់ទងបាន)
                        </label>
                    </div>
                    <div class="form-group">
                        <label>Skip Level</label>
                        <select name="skip_level" class="form-control">
                            <option value="soft_skip" @selected(($loanRow->skip_level ?? '') === 'soft_skip')>Soft Skip (មិនទាន់ទាក់ទងបាន)</option>
                            <option value="hard_skip" @selected(($loanRow->skip_level ?? '') === 'hard_skip')>Hard Skip (រត់ចោល / បិទទូរស័ព្ទរហូត)</option>
                        </select>
                    </div>
                </div>

                <div id="ca_visit_fields" class="ca-section" style="display:none;">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>Visit Status / លទ្ធផលចុះជួប</label>
                            <select name="visit_result" class="form-control">
                                <option value="scheduled">Scheduled (កំណត់ថ្ងៃចុះជួប)</option>
                                <option value="customer_met">Customer Met (បានជួបអតិថិជន)</option>
                                <option value="customer_not_home">Customer Not Home (មិននៅផ្ទះ)</option>
                                <option value="wrong_address">Wrong / Moved Address (ប្តូរអាសយដ្ឋាន)</option>
                                <option value="promised_payment">Promised Payment (សន្យាបង់ប្រាក់)</option>
                                <option value="refused_payment">Refused Payment (បដិសេធមិនបង់)</option>
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label>Visit Date / កាលបរិច្ឆេទ</label>
                            <input type="date" name="visit_date" class="form-control" value="{{ date('Y-m-d') }}">
                        </div>
                    </div>
                </div>

                <div id="ca_escalate_fields" class="ca-section" style="display:none;">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>Collection Status / ស្ថានភាពប្រមូលប្រាក់</label>
                            <select name="collection_status" class="form-control">
                                <option value="delinquent" @selected(($loanRow->collection_status ?? '') === 'delinquent')>Delinquent (យឺតយ៉ាវធ្ងន់)</option>
                                <option value="recovery" @selected(($loanRow->collection_status ?? '') === 'recovery')>Recovery (ការស្ដារបំណុល)</option>
                                <option value="debt_collection" @selected(($loanRow->collection_status ?? '') === 'debt_collection')>Debt Collection (ប្រមូលបំណុល)</option>
                                <option value="legal" @selected(($loanRow->collection_status ?? '') === 'legal')>Legal Case (ករណីផ្លូវច្បាប់)</option>
                                <option value="repossession" @selected(($loanRow->collection_status ?? '') === 'repossession')>Repossession (ដកហូតទ្រព្យ)</option>
                                <option value="blacklisted" @selected(($loanRow->collection_status ?? '') === 'blacklisted')>Blacklisted (បញ្ជីខ្មៅ)</option>
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label>Risk Level / កម្រិតហានិភ័យ</label>
                            <select name="risk_level" class="form-control">
                                <option value="high_risk" @selected(($loanRow->risk_level ?? '') === 'high_risk')>High Risk (ហានិភ័យខ្ពស់)</option>
                                <option value="critical" @selected(($loanRow->risk_level ?? '') === 'critical')>Critical (ធ្ងន់ធ្ងរ)</option>
                                <option value="fraud_risk" @selected(($loanRow->risk_level ?? '') === 'fraud_risk')>Fraud Risk (សង្ស័យក្លែងបន្លំ)</option>
                                <option value="hard_skip" @selected(($loanRow->risk_level ?? '') === 'hard_skip')>Hard Skip</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>Legal Stage / Repossession Status</label>
                            <input type="text" name="stage_detail" class="form-control" value="{{ $loanRow->legal_stage ?: $loanRow->repossession_status }}" placeholder="e.g. Demand Letter Sent / Pending Pickup">
                        </div>
                        <div class="col-md-6 form-group">
                            <label>Blacklist Customer Too?</label>
                            <div class="checkbox" style="margin-top:6px;">
                                <label><input type="checkbox" name="blacklist_customer" value="1"> Sync to Customer Blacklist</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label>Notes / កំណត់សម្គាល់</label>
                    <textarea name="note" class="form-control" rows="2" placeholder="Record call outcome, promise details, or escalation reason..."></textarea>
                </div>
            </div>

            <div class="modal-footer" style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:12px 20px;">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="btnSubmitCollectionAction" style="font-weight:700;">
                    <i class="fa fa-save"></i> Save Action
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function($){
    function toggleCaSections() {
        var val = $('#ca_action_type').val();
        $('.ca-section').hide();
        if (val === 'contacted_ptp') $('#ca_ptp_fields').show();
        else if (val === 'contacted_refused') $('#ca_followup_fields').show();
        else if (val === 'unreachable') $('#ca_unreachable_fields').show();
        else if (val === 'field_visit') $('#ca_visit_fields').show();
        else if (val === 'escalate') $('#ca_escalate_fields').show();
    }

    $('#ca_action_type').on('change', toggleCaSections);
    toggleCaSections();

    $('#loanCollectionActionForm').on('submit', function(e){
        e.preventDefault();
        var btn = $('#btnSubmitCollectionAction').prop('disabled', true);
        $.ajax({
            url: $(this).attr('action'),
            method: 'POST',
            data: $(this).serialize(),
            success: function(resp) {
                btn.prop('disabled', false);
                if (resp && resp.success) {
                    if (window.toastr) toastr.success(resp.message);
                    $('.modal').modal('hide');
                    if (!(window.lmLoanActionCompleted && window.lmLoanActionCompleted({{ (int) $loanRow->id }}))) {
                        window.location.reload();
                    }
                } else {
                    alert(resp.message || 'Action failed');
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false);
                alert(xhr.responseJSON ? xhr.responseJSON.message : 'Error saving collection action');
            }
        });
    });
})(jQuery);
</script>
