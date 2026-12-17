@php
    $loanLanguage = session('user.language', config('app.locale'));
    $lmIsKhmer = request('lang') === 'km' || $loanLanguage === 'km' || request()->cookie('lm_lang') === 'km';
    $lmText = fn ($en, $km) => $lmIsKhmer ? $km : $en;
    $money = fn ($value) => number_format((float) $value, 2);
    $totals = $detail['totals'] ?? [];
    $loans = $detail['loans'] ?? [];
    $payments = $detail['payments'] ?? [];
    $visits = $detail['visits'] ?? [];
    $collectorLabel = $collector !== '' ? $collector : '-';
    $detailTitle = $lmText('Installment Detail', 'ព័ត៌មានលម្អិតរំលស់');
    $paymentTitle = $lmText('Payment Detail', 'ព័ត៌មានលម្អិតការបង់ប្រាក់');
    $tabId = 'lmCollectorDetail'.substr(md5($collectorLabel), 0, 8);
@endphp
<div class="modal-dialog modal-lg lm-collector-detail-modal" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <h4 class="modal-title">
                <i class="fa fa-user-circle"></i>
                {{ $lmText('Collector Performance', 'ប្រសិទ្ធភាពអ្នកប្រមូលប្រាក់') }}: <strong>{{ $collectorLabel }}</strong>
            </h4>
            <small class="text-muted">
                {{ $lmText('Period', 'រយៈពេល') }}: {{ $filters['date_from'] ?? '-' }} &rarr; {{ $filters['date_to'] ?? '-' }}
            </small>
        </div>
        <div class="modal-body">
            @if($detail === null)
                <div class="alert alert-warning" style="margin-bottom:0;">
                    {{ $lmText('Unable to load collector detail right now.', 'មិនអាចផ្ទុកព័ត៌មានលម្អិតអ្នកប្រមូលប្រាក់បានទេនៅពេលនេះ។') }}
                </div>
            @else
                <div class="lm-collector-detail-stats">
                    <div class="lm-collector-detail-stat">
                        <small>{{ $lmText('Assigned Installments', 'រំលស់ដែលបានចាត់តាំង') }}</small>
                        <strong>{{ (int) ($totals['assigned_loans'] ?? 0) }}</strong>
                    </div>
                    <div class="lm-collector-detail-stat">
                        <small>{{ $lmText('Collected', 'ប្រមូលបាន') }}</small>
                        <strong>{{ $money($totals['collected_amount'] ?? 0) }}</strong>
                        <span>{{ (int) ($totals['payment_count'] ?? 0) }} {{ $lmText('payments', 'ការបង់ប្រាក់') }}</span>
                    </div>
                    <div class="lm-collector-detail-stat">
                        <small>{{ $lmText('Visits', 'ចំនួនចុះជួប') }}</small>
                        <strong>{{ (int) ($totals['visit_count'] ?? 0) }}</strong>
                    </div>
                </div>

                <ul class="nav nav-tabs" role="tablist">
                    <li role="presentation" class="{{ count($payments) || ! count($loans) ? 'active' : '' }}">
                        <a href="#{{ $tabId }}Payments" role="tab" data-toggle="tab">
                            <i class="fa fa-money"></i> {{ $lmText('Payments Collected', 'ការបង់ប្រាក់ដែលបានប្រមូល') }} ({{ (int) ($totals['payment_count'] ?? 0) }})
                        </a>
                    </li>
                    <li role="presentation" class="{{ ! count($payments) && count($loans) ? 'active' : '' }}">
                        <a href="#{{ $tabId }}Loans" role="tab" data-toggle="tab">
                            <i class="fa fa-files-o"></i> {{ $lmText('Assigned Installments', 'រំលស់ដែលបានចាត់តាំង') }} ({{ (int) ($totals['assigned_loans'] ?? 0) }})
                        </a>
                    </li>
                    <li role="presentation">
                        <a href="#{{ $tabId }}Visits" role="tab" data-toggle="tab">
                            <i class="fa fa-map-marker"></i> {{ $lmText('Visits', 'ចំនួនចុះជួប') }} ({{ (int) ($totals['visit_count'] ?? 0) }})
                        </a>
                    </li>
                </ul>

                <div class="tab-content lm-collector-detail-tabs">
                    {{-- Payments collected --}}
                    <div role="tabpanel" class="tab-pane {{ count($payments) || ! count($loans) ? 'active' : '' }}" id="{{ $tabId }}Payments">
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered table-condensed">
                                <thead>
                                    <tr>
                                        <th>{{ $lmText('Date', 'កាលបរិច្ឆេទ') }}</th>
                                        <th>{{ $lmText('Receipt #', 'លេខបង្កាន់ដៃ') }}</th>
                                        <th>{{ $lmText('Customer', 'អតិថិជន') }}</th>
                                        <th>{{ $lmText('Installment #', 'លេខរំលស់') }}</th>
                                        <th>{{ $lmText('Method', 'វិធីបង់') }}</th>
                                        <th class="text-right">{{ $lmText('Amount', 'ទឹកប្រាក់') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @forelse($payments as $row)
                                    <tr>
                                        <td>{{ $row['paid_date'] ?? '-' }}</td>
                                        <td>
                                            @if(!empty($row['id']))
                                                <a href="#" class="js-loan-detail-modal" data-title="{{ $paymentTitle }}" data-url="{{ route('loan-management.payments.show', ['payment' => $row['id'], '_lm_modal' => 1]) }}">{{ $row['receipt_number'] ?? '-' }}</a>
                                            @else
                                                {{ $row['receipt_number'] ?? '-' }}
                                            @endif
                                        </td>
                                        <td>{{ $row['customer_name_snapshot'] ?? '-' }}</td>
                                        <td>
                                            @if(!empty($row['loan_id']))
                                                <a href="#" class="js-loan-detail-modal" data-title="{{ $detailTitle }}" data-url="{{ url('loan-management/loans/'.$row['loan_id'].'/view?_lm_modal=1') }}">{{ $row['loan_number'] ?? ('#'.$row['loan_id']) }}</a>
                                            @else
                                                {{ $row['loan_number'] ?? '-' }}
                                            @endif
                                        </td>
                                        <td>{{ $row['payment_method'] ?? '-' }}</td>
                                        <td class="text-right">{{ $money($row['paid_amount'] ?? 0) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted">{{ $lmText('No payments collected in this period.', 'មិនមានការបង់ប្រាក់ដែលបានប្រមូលក្នុងរយៈពេលនេះទេ។') }}</td></tr>
                                @endforelse
                                </tbody>
                                @if(count($payments))
                                    <tfoot>
                                        <tr>
                                            <th colspan="5" class="text-right">{{ $lmText('Total', 'សរុប') }}</th>
                                            <th class="text-right">{{ $money($totals['collected_amount'] ?? 0) }}</th>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>

                    {{-- Assigned installments --}}
                    <div role="tabpanel" class="tab-pane {{ ! count($payments) && count($loans) ? 'active' : '' }}" id="{{ $tabId }}Loans">
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered table-condensed">
                                <thead>
                                    <tr>
                                        <th>{{ $lmText('Installment #', 'លេខរំលស់') }}</th>
                                        <th>{{ $lmText('Customer', 'អតិថិជន') }}</th>
                                        <th>{{ $lmText('Date', 'កាលបរិច្ឆេទ') }}</th>
                                        <th>{{ $lmText('Status', 'ស្ថានភាព') }}</th>
                                        <th class="text-right">{{ $lmText('Principal', 'ប្រាក់ដើម') }}</th>
                                        <th class="text-right">{{ $lmText('Paid', 'បានបង់') }}</th>
                                        <th class="text-right">{{ $lmText('Balance', 'នៅសល់') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @forelse($loans as $row)
                                    <tr>
                                        <td><a href="#" class="js-loan-detail-modal" data-title="{{ $detailTitle }}" data-url="{{ url('loan-management/loans/'.$row['id'].'/view?_lm_modal=1') }}">{{ $row['loan_number'] ?? ('#'.$row['id']) }}</a></td>
                                        <td>
                                            <a href="#" class="js-loan-detail-modal" data-title="{{ $detailTitle }}" data-url="{{ url('loan-management/loans/'.$row['id'].'/view?_lm_modal=1') }}">{{ $row['customer'] ?? '-' }}</a>
                                            @if(!empty($row['phone']) && $row['phone'] !== '-')
                                                <br><small class="text-muted">{{ $row['phone'] }}</small>
                                            @endif
                                        </td>
                                        <td>{{ !empty($row['loan_date']) ? substr((string) $row['loan_date'], 0, 10) : '-' }}</td>
                                        <td>{{ ucfirst((string) ($row['status'] ?? '-')) }}</td>
                                        <td class="text-right">{{ $money($row['principal_amount'] ?? 0) }}</td>
                                        <td class="text-right">{{ $money($row['paid_amount'] ?? 0) }}</td>
                                        <td class="text-right">{{ $money($row['balance_amount'] ?? 0) }} <small class="text-muted">{{ $row['currency'] ?? '' }}</small></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted">{{ $lmText('No installments assigned in this period.', 'មិនមានរំលស់ដែលបានចាត់តាំងក្នុងរយៈពេលនេះទេ។') }}</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Visits --}}
                    <div role="tabpanel" class="tab-pane" id="{{ $tabId }}Visits">
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered table-condensed">
                                <thead>
                                    <tr>
                                        <th>{{ $lmText('Visited At', 'ថ្ងៃចុះជួប') }}</th>
                                        <th>{{ $lmText('Customer', 'អតិថិជន') }}</th>
                                        <th>{{ $lmText('Installment #', 'លេខរំលស់') }}</th>
                                        <th>{{ $lmText('Result', 'លទ្ធផល') }}</th>
                                        <th>{{ $lmText('Note', 'កំណត់ចំណាំ') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                @forelse($visits as $row)
                                    <tr>
                                        <td>{{ $row['visited_at'] ?? '-' }}</td>
                                        <td>{{ $row['customer'] ?? '-' }}</td>
                                        <td>
                                            @if(!empty($row['loan_id']))
                                                <a href="#" class="js-loan-detail-modal" data-title="{{ $detailTitle }}" data-url="{{ url('loan-management/loans/'.$row['loan_id'].'/view?_lm_modal=1') }}">{{ $row['loan_number'] ?? ('#'.$row['loan_id']) }}</a>
                                            @else
                                                -
                                            @endif
                                        </td>
                                        <td>{{ ucfirst(str_replace('_', ' ', (string) ($row['result'] ?? $row['status'] ?? '-'))) }}</td>
                                        <td>{{ $row['note'] ?? '' }}@if(!empty($row['address']))<br><small class="text-muted"><i class="fa fa-map-marker"></i> {{ $row['address'] }}</small>@endif</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted">{{ $lmText('No visits recorded.', 'មិនមានការចុះជួបត្រូវបានកត់ត្រាទេ។') }}</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                @if(count($loans) >= 300 || count($payments) >= 300 || count($visits) >= 300)
                    <p class="text-muted" style="margin:8px 0 0;font-size:11px;">{{ $lmText('Showing the latest 300 rows per tab.', 'បង្ហាញ 300 ជួរចុងក្រោយក្នុងផ្ទាំងនីមួយៗ។') }}</p>
                @endif
            @endif
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-default" data-dismiss="modal">{{ $lmText('Close', 'បិទ') }}</button>
        </div>
    </div>
</div>
<style>
    .lm-collector-detail-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
    .lm-collector-detail-stat { border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 12px; background: #f8fafc; }
    .lm-collector-detail-stat small { display: block; color: #64748b; font-size: 11px; font-weight: 600; }
    .lm-collector-detail-stat strong { display: block; font-size: 18px; color: #0f172a; }
    .lm-collector-detail-stat span { font-size: 11px; color: #64748b; }
    .lm-collector-detail-tabs { padding-top: 10px; max-height: 60vh; overflow: auto; }
    @media (max-width: 767px) { .lm-collector-detail-stats { grid-template-columns: 1fr; } }
</style>
