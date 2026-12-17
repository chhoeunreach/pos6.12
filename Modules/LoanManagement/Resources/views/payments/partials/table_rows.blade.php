@php
    $lmIsKhmer = $lmIsKhmer ?? (session('user.language', config('app.locale')) === 'km');
    $lmText = $lmText ?? fn ($en, $km) => $lmIsKhmer ? $km : $en;
@endphp
{{-- One <tr> per payment: used by the first page and by the infinite-scroll "load more" requests. --}}
@foreach($payments as $payment)
                    @php
                        $paymentStatus = strtolower((string)($payment->status ?? 'confirmed'));
                        $isPaid = in_array($paymentStatus, ['paid', 'confirmed', 'completed']);

                        $rawType = strtolower(trim((string)($payment->payment_type ?? 'monthly')));
                        $typeLabel = \Modules\LoanManagement\Http\Controllers\LoanPaymentController::paymentTypeLabel($rawType);
                        $typeClass = match($rawType) {
                            'payoff', 'pay_off' => 'lm-type-payoff',
                            'loan', 'down_payment', 'downpayment', 'deposit', 'initial' => 'lm-type-deposit',
                            'advance', 'prepayment' => 'lm-type-advance',
                            'penalty', 'late_fee' => 'lm-type-penalty',
                            default => 'lm-type-monthly',
                        };
                        $typeIcon = match($rawType) {
                            'payoff', 'pay_off' => 'fa fa-check-circle',
                            'loan', 'down_payment', 'downpayment', 'deposit', 'initial' => 'fa fa-bookmark',
                            'advance', 'prepayment' => 'fa fa-forward',
                            'penalty', 'late_fee' => 'fa fa-exclamation-circle',
                            default => 'fa fa-calendar-check-o',
                        };

                        $methodStyleFor = static function (string $value): array {
                            $lower = strtolower(trim($value));
                            $cls = match (true) {
                                str_contains($lower, 'cash') => 'lm-method-cash',
                                str_contains($lower, 'aba') => 'lm-method-aba',
                                str_contains($lower, 'acleda') => 'lm-method-acleda',
                                str_contains($lower, 'wing') => 'lm-method-wing',
                                str_contains($lower, 'bank') || str_contains($lower, 'transfer') => 'lm-method-bank',
                                default => '',
                            };
                            $icon = match (true) {
                                str_contains($lower, 'cash') => 'fa fa-money',
                                str_contains($lower, 'aba') || str_contains($lower, 'acleda') || str_contains($lower, 'bank') || str_contains($lower, 'transfer') => 'fa fa-university',
                                str_contains($lower, 'wing') => 'fa fa-mobile',
                                str_contains($lower, 'card') => 'fa fa-credit-card',
                                default => 'fa fa-credit-card-alt',
                            };

                            return [$cls, $icon];
                        };
                        $loanDeleted = ! empty($payment->loan_deleted_at);
                        $methodParts = is_array($payment->payment_method_parts ?? null) ? $payment->payment_method_parts : [];
                        [$methodClass, $methodIcon] = $methodStyleFor((string) ($payment->payment_method_raw ?? $payment->payment_method ?? 'cash'));
                    @endphp
                    
                    <tr @if($loanDeleted) class="lm-row-loan-deleted" @endif>
                        <td>
                            <a href="{{ route('loan-management.payments.show', $payment->id) }}"
                               class="js-payment-modal"
                               data-title="{{ $lmText('Payment Receipt', 'បង្កាន់ដៃទូទាត់') }} #{{ $payment->receipt_number ?? $payment->id }}"
                               style="font-weight: 700; color: #2563eb;">
                                {{ $payment->receipt_number ?? ('#'.$payment->id) }}
                            </a>
                        </td>
                        @php
                            $paidDateDisplay = ! empty($payment->paid_date) ? \Carbon\Carbon::parse($payment->paid_date)->format('Y-m-d') : '-';
                            $paidTimeSource = $payment->paid_at ?? ($payment->created_at ?? $payment->paid_date ?? null);
                            $paidTimestampKey = ! empty($paidTimeSource) ? \Carbon\Carbon::parse($paidTimeSource)->format('YmdHis') : '00000000000000';
                            $paidSortKey = ($paidDateDisplay !== '-' ? str_replace('-', '', $paidDateDisplay) : '00000000').'-'.$paidTimestampKey.'-'.str_pad((string) ((int) ($payment->id ?? 0)), 10, '0', STR_PAD_LEFT);
                        @endphp
                        <td data-order="{{ $paidSortKey }}">{{ $paidDateDisplay }}</td>
                        <td>
                            @if($loanDeleted)
                                @if(Route::has('loan-management.loans.view') && ! empty($payment->loan_id))
                                    <a href="{{ route('loan-management.loans.view', $payment->loan_id) }}" target="_blank"
                                       title="{{ $lmText('View deleted contract', 'មើលកិច្ចសន្យាដែលបានលុប') }}"
                                       style="font-weight: 600; color: #b91c1c; text-decoration: line-through;">{{ $payment->loan_number ?? ('#'.$payment->loan_id) }}</a>
                                @else
                                    <span style="font-weight: 600; color: #64748b; text-decoration: line-through;">{{ $payment->loan_number ?? ('#'.$payment->loan_id) }}</span>
                                @endif
                                <span class="lm-badge lm-badge-danger" style="display: block; margin-top: 2px; font-size: 10px; width: fit-content;"
                                      title="{{ $lmText('Not counted in the totals above', 'មិនរាប់បញ្ចូលក្នុងសរុបខាងលើ') }}">
                                    <i class="fa fa-trash"></i> {{ $lmText('Contract deleted', 'កិច្ចសន្យាត្រូវបានលុប') }}
                                </span>
                            @elseif(Route::has('loan-management.loans.view') && ! empty($payment->loan_id))
                                <a href="{{ route('loan-management.loans.view', $payment->loan_id) }}" target="_blank" style="font-weight: 600; color: #0f172a;">
                                    {{ $payment->loan_number ?? ('#'.$payment->loan_id) }}
                                </a>
                            @else
                                {{ $payment->loan_number ?? '-' }}
                            @endif
                        </td>
                        <td>
                            <strong>{{ $payment->customer_name ?? '-' }}</strong>
                            @if(!empty($payment->customer_phone))
                                <small class="text-muted" style="display: block; font-size: 10px;">{{ $payment->customer_phone }}</small>
                            @endif
                        </td>
                        <td>
                            <span class="lm-type-badge {{ $typeClass }}">
                                <i class="{{ $typeIcon }}"></i> {{ $typeLabel }}
                            </span>
                        </td>
                        <td>
                            @if(count($methodParts) > 1)
                                <div style="display:flex; flex-wrap:wrap; gap:4px;">
                                    @foreach($methodParts as $part)
                                        @php([$partClass, $partIcon] = $methodStyleFor((string) ($part['key'] ?: $part['label'])))
                                        <span class="lm-method-badge {{ $partClass }}">
                                            <i class="{{ $partIcon }}"></i> {{ $part['label'] }} ({{ $part['formatted_amount'] }})
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <span class="lm-method-badge {{ $methodClass }}">
                                    <i class="{{ $methodIcon }}"></i> {{ $payment->payment_method ?: '-' }}
                                </span>
                            @endif
                        </td>
                        @php($rowCurrSymbol = match (strtoupper((string) ($payment->currency ?? 'USD'))) { 'KHR' => '៛', 'THB' => '฿', default => '$' })
                        <td class="text-right" style="font-weight: 700; color: #16a34a; font-size: 13px;">
                            {{ $rowCurrSymbol }} {{ number_format((float) ($payment->amount ?? 0), 2) }}
                        </td>
                        <td class="text-center">
                            <span class="lm-badge {{ $isPaid ? 'lm-badge-success' : 'lm-badge-warning' }}">
                                {{ ucfirst($payment->status ?? '-') }}
                            </span>
                        </td>
                        <td>{{ $payment->reference_number ?? '-' }}</td>
                        <td>{{ $payment->received_by ?? '-' }}</td>
                        <td class="text-center" style="white-space: nowrap;">
                            <a href="{{ route('loan-management.payments.show', $payment->id) }}"
                               class="lm-btn-tbl lm-btn-tbl-info js-payment-modal"
                               data-title="{{ $lmText('Payment Receipt', 'បង្កាន់ដៃទូទាត់') }} #{{ $payment->receipt_number ?? $payment->id }}"
                               title="{{ $lmText('View Receipt', 'មើល') }}">
                                <i class="fa fa-eye"></i>
                            </a>
                            @if(! $loanDeleted && \Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan('loan_management.payment|loan_management.payments.create|loan_management.edit'))
                                <a href="{{ route('loan-management.payments.edit', $payment->id) }}"
                                   class="lm-btn-tbl lm-btn-tbl-edit js-payment-modal"
                                   data-title="{{ $lmText('Edit Payment', 'កែប្រែការទូទាត់') }} #{{ $payment->receipt_number ?? $payment->id }}"
                                   title="{{ $lmText('Edit', 'កែប្រែ') }}">
                                    <i class="fa fa-pencil"></i>
                                </a>
                                <form method="POST" action="{{ route('loan-management.payments.destroy', $payment->id) }}" style="display:inline;" onsubmit="return confirm('{{ $lmText('Delete this payment? This will update loan balance.', 'តើអ្នកពិតជាចង់លុបការទូទាត់នេះមែនទេ?') }}');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="lm-btn-tbl lm-btn-tbl-del" title="{{ $lmText('Delete', 'លុប') }}">
                                        <i class="fa fa-trash"></i>
                                    </button>
                                </form>
                            @endif
                        </td>
                    </tr>
@endforeach
