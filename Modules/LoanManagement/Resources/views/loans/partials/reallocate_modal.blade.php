@php
    $lmIsKhmer = session('user.language', config('app.locale')) === 'km';
    $lmText = fn ($en, $km) => $lmIsKhmer ? $km : $en;
    $loan = $plan['loan'];
    $t = $plan['totals'];
    $m = fn ($v) => number_format((float) $v, 2);
    $statusKm = [
        'paid' => $lmText('Paid', 'បានបង់'), 'partial' => $lmText('Partial', 'បង់ខ្លះ'), 'overdue' => $lmText('Overdue', 'ហួសកំណត់'),
        'unpaid' => $lmText('Unpaid', 'មិនទាន់បង់'), 'pending' => $lmText('Pending', 'រង់ចាំ'), 'pay off' => $lmText('Paid off', 'បង់ផ្ដាច់'),
    ];
    $statusLabel = fn ($s) => $statusKm[strtolower((string) $s)] ?? ucfirst((string) $s);
    $typeKm = ['monthly' => $lmText('Monthly', 'ប្រចាំខែ'), 'loan' => $lmText('Deposit', 'ប្រាក់កក់')];
    $balanceDiff = round($t['balance_after'] - $t['loan_balance'], 2);
    $blockedText = [
        'payoff' => $lmText('This installment has a pay-off / settlement or write-off recovery. Those rewrote the schedule, so payments cannot be re-spread here. Please contact an administrator.', 'រំលស់នេះមានការបង់ផ្ដាច់ ឬប្រមូលក្រោយបិទដោយខាត ដែលបានសរសេរតារាងខែឡើងវិញរួចហើយ ដូច្នេះមិនអាចចែកការបង់ឡើងវិញនៅទីនេះបានទេ។ សូមទាក់ទងអ្នកគ្រប់គ្រងប្រព័ន្ធ។'),
        'written_off' => $lmText('Written-off or cancelled installments cannot be re-spread.', 'រំលស់ដែលបិទដោយខាត ឬលុបចោល មិនអាចចែកឡើងវិញបានទេ។'),
        'no_schedules' => $lmText('This installment has no payment schedule.', 'រំលស់នេះគ្មានតារាងបង់ប្រាក់ទេ។'),
    ];
@endphp
<div class="modal-dialog modal-lg lm-realloc-modal" role="document" style="width:96%;max-width:1100px;">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title">
                <i class="fa fa-random"></i>
                {{ $lmText('Re-spread payments into the schedule', 'ចែកការបង់ចូលតារាងខែឡើងវិញ') }} —
                <strong>{{ $loan->loan_number ?? ('#'.$loan->id) }}</strong>
            </h4>
            <small class="text-muted">{{ $loan->customer_name_snapshot ?? '' }}</small>
        </div>
        <div class="modal-body">
            <p class="lm-realloc-intro">
                {{ $lmText(
                    'Month amounts and due dates stay the same. Every recorded payment (oldest first) is spread again over the months, and principal / interest are recalculated. This is a preview: nothing is saved until you press Confirm.',
                    'ចំនួនត្រូវបង់ និងថ្ងៃកំណត់របស់ខែនីមួយៗ នៅដដែល។ ការបង់ទាំងអស់ (ពីចាស់ទៅថ្មី) ត្រូវបានចែកចូលខែឡើងវិញ ហើយប្រាក់ដើម / ការប្រាក់ ត្រូវបានគណនាឡើងវិញ។ នេះគ្រាន់តែជាការមើលមុន៖ គ្មានអ្វីត្រូវបានរក្សាទុកទេ រហូតដល់អ្នកចុច «បញ្ជាក់»។'
                ) }}
            </p>

            @if($plan['blocked'])
                <div class="alert alert-warning" style="margin-bottom:0;">{{ $blockedText[$plan['blocked']] ?? $plan['blocked'] }}</div>
            @else
                <div class="lm-realloc-stats">
                    <div class="lm-realloc-stat">
                        <small>{{ $lmText('Payments received (not deposits)', 'ប្រាក់បានទទួល (មិនរាប់ប្រាក់កក់)') }}</small>
                        <strong>{{ $m($t['schedule_payments']) }}</strong>
                    </div>
                    <div class="lm-realloc-stat">
                        <small>{{ $lmText('Paid in schedule', 'បានបង់ក្នុងតារាងខែ') }}</small>
                        <strong>{{ $m($t['paid_before']) }} <i class="fa fa-long-arrow-right"></i> {{ $m($t['paid_after']) }}</strong>
                    </div>
                    <div class="lm-realloc-stat {{ abs($balanceDiff) > 0.005 ? 'is-changed' : '' }}">
                        <small>{{ $lmText('Remaining balance', 'ប្រាក់នៅសល់') }}</small>
                        <strong>{{ $m($t['loan_balance']) }} <i class="fa fa-long-arrow-right"></i> {{ $m($t['balance_after']) }}</strong>
                        @if(abs($balanceDiff) > 0.005)
                            <span>{{ $balanceDiff > 0 ? '+' : '' }}{{ $m($balanceDiff) }}</span>
                        @endif
                    </div>
                    <div class="lm-realloc-stat {{ abs($t['interest_after'] - $t['interest_before']) > 0.005 ? 'is-note' : '' }}">
                        <small>{{ $lmText('Interest in these payments', 'ការប្រាក់ក្នុងការបង់ទាំងនេះ') }}</small>
                        <strong>{{ $m($t['interest_before']) }} <i class="fa fa-long-arrow-right"></i> {{ $m($t['interest_after']) }}</strong>
                    </div>
                </div>

                @if(! $plan['has_changes'])
                    <div class="alert alert-success">{{ $lmText('The schedule already matches the payments. Nothing to change.', 'តារាងខែត្រូវនឹងការបង់រួចហើយ។ គ្មានអ្វីត្រូវកែទេ។') }}</div>
                @endif
                @if(in_array('overpaid', $plan['warnings'], true))
                    <div class="alert alert-danger">
                        {{ $lmText('The payments are more than the whole schedule. Amount that fits in no month:', 'ការបង់ច្រើនជាងតារាងខែទាំងមូល។ ចំនួនដែលមិនអាចចូលខែណាមួយបាន៖') }}
                        <strong>{{ $m($t['unapplied']) }}</strong>.
                        {{ $lmText('Check for a duplicate or wrong payment first.', 'សូមពិនិត្យរកការបង់ស្ទួន ឬខុស ជាមុនសិន។') }}
                    </div>
                @endif
                @if(abs($t['interest_after'] - $t['interest_before']) > 0.005)
                    <div class="alert alert-info">
                        {{ $lmText('The principal / interest split of these payments will change, so interest income in past reports for this installment will change too.', 'ការបែងចែក ប្រាក់ដើម / ការប្រាក់ របស់ការបង់ទាំងនេះនឹងប្រែប្រួល ដូច្នេះចំណូលការប្រាក់ក្នុងរបាយការណ៍ចាស់ៗ សម្រាប់រំលស់នេះក៏នឹងប្រែប្រួលដែរ។') }}
                    </div>
                @endif

                <h5 class="lm-realloc-heading">{{ $lmText('Months', 'តារាងខែ') }}
                    <small>({{ $t['schedules_changed'] }} {{ $lmText('change', 'ប្រែប្រួល') }})</small></h5>
                <div class="table-responsive lm-realloc-table">
                    <table class="table table-bordered table-condensed">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>{{ $lmText('Due date', 'ថ្ងៃកំណត់') }}</th>
                                <th class="text-right">{{ $lmText('Amount due', 'ត្រូវបង់') }}</th>
                                <th class="text-right">{{ $lmText('Paid now', 'បានបង់ (បច្ចុប្បន្ន)') }}</th>
                                <th class="text-right">{{ $lmText('Paid after', 'បានបង់ (ក្រោយកែ)') }}</th>
                                <th class="text-right">{{ $lmText('Balance after', 'នៅសល់ (ក្រោយកែ)') }}</th>
                                <th>{{ $lmText('Status', 'ស្ថានភាព') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($plan['schedules'] as $s)
                            <tr class="{{ $s['changed'] ? 'lm-realloc-changed' : '' }}">
                                <td>{{ $s['no'] ?? '-' }}</td>
                                <td>{{ $s['due_date'] ? substr($s['due_date'], 0, 10) : '-' }}</td>
                                <td class="text-right">{{ $m($s['due']) }}@if($s['discount'] > 0)<br><small class="text-muted">−{{ $m($s['discount']) }}</small>@endif</td>
                                <td class="text-right">{{ $m($s['paid_before']) }}</td>
                                <td class="text-right"><strong>{{ $m($s['paid_after']) }}</strong></td>
                                <td class="text-right">{{ $m($s['balance_after']) }}</td>
                                <td>
                                    @if($s['status_before'] !== $s['status_after'])
                                        {{ $statusLabel($s['status_before']) }} <i class="fa fa-long-arrow-right"></i> <strong>{{ $statusLabel($s['status_after']) }}</strong>
                                    @else
                                        {{ $statusLabel($s['status_after']) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <h5 class="lm-realloc-heading">{{ $lmText('Payments', 'ការបង់') }}</h5>
                <div class="table-responsive lm-realloc-table">
                    <table class="table table-bordered table-condensed">
                        <thead>
                            <tr>
                                <th>{{ $lmText('Date', 'ថ្ងៃបង់') }}</th>
                                <th>{{ $lmText('Receipt', 'បង្កាន់ដៃ') }}</th>
                                <th>{{ $lmText('Type', 'ប្រភេទ') }}</th>
                                <th class="text-right">{{ $lmText('Amount', 'ចំនួន') }}</th>
                                <th>{{ $lmText('Goes into months', 'ចូលខែ') }}</th>
                                <th class="text-right">{{ $lmText('Principal', 'ប្រាក់ដើម') }}</th>
                                <th class="text-right">{{ $lmText('Interest', 'ការប្រាក់') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($plan['payments'] as $p)
                            <tr class="{{ ! empty($p['deposit']) ? 'text-muted' : '' }}">
                                <td>{{ $p['paid_date'] ?: '-' }}</td>
                                <td>{{ $p['receipt'] ?: ('#'.$p['id']) }}</td>
                                <td>{{ $typeKm[$p['type']] ?? $p['type'] }}</td>
                                <td class="text-right">{{ $m($p['amount']) }}</td>
                                <td>
                                    @if(! empty($p['deposit']))
                                        {{ $lmText('not in the schedule', 'មិនចូលតារាងខែ') }}
                                    @else
                                        {{ $p['months'] ? implode(', ', $p['months']) : '-' }}
                                        @if($p['unapplied'] > 0.005)
                                            <span class="text-danger">({{ $lmText('left over', 'នៅសល់') }} {{ $m($p['unapplied']) }})</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if(empty($p['deposit']))
                                        @if(abs($p['principal_before'] - $p['principal_after']) > 0.005)<small class="text-muted"><s>{{ $m($p['principal_before']) }}</s></small> @endif{{ $m($p['principal_after']) }}
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if(empty($p['deposit']))
                                        @if(abs($p['interest_before'] - $p['interest_after']) > 0.005)<small class="text-muted"><s>{{ $m($p['interest_before']) }}</s></small> @endif{{ $m($p['interest_after']) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">{{ $lmText('Cancel', 'បោះបង់') }}</button>
            @if(! $plan['blocked'] && $plan['has_changes'])
                <button type="button" class="btn btn-primary" id="lmReallocConfirm"
                        data-url="{{ route('loan-management.loans.schedules.reallocate.apply', $loan->id) }}"
                        data-loan-id="{{ (int) $loan->id }}"
                        data-expected="{{ number_format($t['balance_after'], 2, '.', '') }}">
                    <i class="fa fa-check"></i> {{ $lmText('Confirm and save', 'បញ្ជាក់ និងរក្សាទុក') }}
                </button>
            @endif
        </div>
    </div>
</div>
<style>
    .lm-realloc-intro { color: #475569; font-size: 12px; margin-bottom: 12px; }
    .lm-realloc-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin-bottom: 12px; }
    .lm-realloc-stat { border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 10px; background: #f8fafc; }
    .lm-realloc-stat small { display: block; color: #64748b; font-size: 11px; font-weight: 600; }
    .lm-realloc-stat strong { font-size: 15px; color: #0f172a; }
    .lm-realloc-stat span { display: block; font-size: 11px; font-weight: 700; color: #b45309; }
    .lm-realloc-stat.is-changed { border-color: #f59e0b; background: #fffbeb; }
    .lm-realloc-stat.is-note { border-color: #93c5fd; background: #eff6ff; }
    .lm-realloc-heading { font-weight: 700; margin: 14px 0 6px; }
    .lm-realloc-table { max-height: 36vh; overflow: auto; }
    .lm-realloc-table .lm-realloc-changed td { background: #fffbeb; }
    @media (max-width: 767px) { .lm-realloc-stats { grid-template-columns: 1fr 1fr; } }
</style>
<script>
(function ($) {
    $(document).off('click.lmRealloc').on('click.lmRealloc', '#lmReallocConfirm', function () {
        var $btn = $(this);
        var loanId = $btn.data('loan-id');
        var original = $btn.html();
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> {{ $lmText('Saving...', 'កំពុងរក្សាទុក...') }}');

        $.ajax({
            url: $btn.data('url'),
            method: 'POST',
            dataType: 'json',
            data: { _token: $('meta[name="csrf-token"]').attr('content') || '{{ csrf_token() }}', expected_balance_after: $btn.data('expected') },
            success: function (res) {
                if (window.toastr) { toastr.success(res.message); }
                var $modal = $btn.closest('.modal');
                $modal.modal('hide');
                // Dashboard: refresh its blocks and reopen the detail. Elsewhere: reload the page.
                if (!(window.lmLoanActionCompleted && window.lmLoanActionCompleted(loanId))) {
                    window.location.reload();
                }
            },
            error: function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || '{{ $lmText('Could not save. Nothing was changed.', 'មិនអាចរក្សាទុកបានទេ។ គ្មានអ្វីត្រូវបានកែប្រែទេ។') }}';
                if (window.toastr) { toastr.error(msg); } else { alert(msg); }
                $btn.prop('disabled', false).html(original);
            }
        });
    });
})(jQuery);
</script>
