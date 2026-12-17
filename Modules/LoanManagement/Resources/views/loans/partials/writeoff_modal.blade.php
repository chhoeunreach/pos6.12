<div class="modal-dialog modal-md" role="document">
    <div class="modal-content" style="border-radius:12px;overflow:hidden;">
        <form method="POST" action="{{ route('loan-management.loans.writeoff.process', $loanRow->id) }}" id="loanWriteOffForm">
            @csrf
            <div class="modal-header" style="background:#7f1d1d;color:#fff;padding:16px 20px;">
                <button type="button" class="close" data-dismiss="modal" style="color:#fff;opacity:0.8;">&times;</button>
                <h4 class="modal-title" style="font-weight:700;">
                    <i class="fa fa-exclamation-triangle" style="color:#fca5a5;margin-right:8px;"></i>
                    Write-Off / Close at Loss — បិទកម្ចីដោយខាត
                </h4>
            </div>

            <div class="modal-body" style="padding:20px;">
                <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:12px 16px;margin-bottom:16px;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;">
                        <span class="text-muted">Loan Account:</span>
                        <strong>{{ $loanRow->loan_number ?? ('#'.$loanRow->id) }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;margin-bottom:4px;">
                        <span class="text-muted">Customer:</span>
                        <strong>{{ $loanRow->customer_name_snapshot ?? '-' }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;border-top:1px dashed #fca5a5;padding-top:6px;margin-top:6px;">
                        <span class="text-muted">Unpaid Principal / ប្រាក់ដើមនៅសល់:</span>
                        <strong>${{ number_format($principalBalance, 2) }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;margin-top:4px;">
                        <span class="text-muted">Unpaid Interest / ការប្រាក់នៅសល់:</span>
                        <span>${{ number_format($interestBalance, 2) }}</span>
                    </div>
                    @if($penaltyBalance > 0)
                    <div style="display:flex;justify-content:space-between;margin-top:4px;">
                        <span class="text-muted">Unpaid Penalty / ប្រាក់ពិន័យ:</span>
                        <span>${{ number_format($penaltyBalance, 2) }}</span>
                    </div>
                    @endif
                    <div style="display:flex;justify-content:space-between;border-top:1px solid #fca5a5;padding-top:6px;margin-top:6px;">
                        <strong>Total Outstanding / សមតុល្យសរុប:</strong>
                        <strong style="color:#b91c1c;">${{ number_format($totalOutstanding, 2) }}</strong>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group">
                        <label>Partial Recovery Received ($) <small class="text-muted">(Optional)</small></label>
                        <input type="number" step="0.01" min="0" max="{{ number_format($totalOutstanding, 2, '.', '') }}" name="recovery_amount" id="wo_recovery_amount" class="form-control" value="0.00">
                    </div>
                    <div class="col-md-6 form-group">
                        <label>Recovery Method</label>
                        <select name="payment_method" class="form-control">
                            @foreach($paymentTypes as $code => $label)
                                <option value="{{ $code }}" @selected($code === $defaultPaymentMethod)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 form-group">
                        <label>Write-Off Date / ថ្ងៃបិទខាត <span class="text-danger">*</span></label>
                        <input type="date" name="write_off_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                    </div>
                    <div class="col-md-6 form-group">
                        <label>Net Write-Off Loss / ទឹកប្រាក់ខាតសុទ្ធ</label>
                        <input type="text" id="wo_net_loss_display" class="form-control" value="${{ number_format($totalOutstanding, 2) }}" readonly style="font-weight:800;color:#b91c1c;background:#fff5f5;">
                    </div>
                </div>

                <div class="form-group">
                    <label>Write-Off Reason / មូលហេតុបិទខាត <span class="text-danger">*</span></label>
                    <textarea name="write_off_reason" class="form-control" rows="2" required placeholder="ឧ. ភ្ញៀវរត់ចោលមិនអាចទាក់ទងបាន / បិទព្រមព្រៀងដោយខាត..."></textarea>
                </div>

                <div class="checkbox" style="margin:6px 0 0 0;">
                    <label style="font-weight:700;color:#991b1b;">
                        <input type="checkbox" name="blacklist_customer" value="1" checked>
                        Also add customer to Blacklist / ដាក់ភ្ញៀវចូលបញ្ជីខ្មៅ (Blacklist)
                    </label>
                </div>
            </div>

            <div class="modal-footer" style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:14px 20px;">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel / បោះបង់</button>
                <button type="submit" class="btn btn-danger" style="font-weight:700;" id="btnSubmitWriteOff">
                    <i class="fa fa-ban"></i> Confirm Close at Loss / បញ្ជាក់បិទដោយខាត
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function($){
    var totalOutstanding = {{ number_format($totalOutstanding, 2, '.', '') }};

    $('#wo_recovery_amount').on('input change', function () {
        var rec = parseFloat($(this).val() || 0);
        if (!Number.isFinite(rec) || rec < 0) rec = 0;
        if (rec > totalOutstanding) {
            rec = totalOutstanding;
            $(this).val(rec.toFixed(2));
        }
        var netLoss = Math.max(0, totalOutstanding - rec);
        $('#wo_net_loss_display').val('$' + netLoss.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    });

    $('#loanWriteOffForm').on('submit', function(e) {
        e.preventDefault();
        if (!confirm('Are you sure you want to close this loan as Written-Off (Bad Debt / Loss)?')) return;

        var btn = $('#btnSubmitWriteOff').prop('disabled', true);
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
                    alert(resp.message || 'Error occurred');
                }
            },
            error: function(xhr) {
                btn.prop('disabled', false);
                alert(xhr.responseJSON ? xhr.responseJSON.message : 'Error processing write-off');
            }
        });
    });
})(jQuery);
</script>
