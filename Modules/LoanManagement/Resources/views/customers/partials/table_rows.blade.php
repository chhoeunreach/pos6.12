{{-- Customer table rows; used by the list page and by the "All" lazy loader. --}}
@php
    $lmText = $lmText ?? (fn ($en, $km) => session('user.language', config('app.locale')) === 'km' ? $km : $en);
    $locations = $locations ?? [];
@endphp
@foreach($customers as $index => $c)
                            @php
                                $khmerName = trim((string) ($c->khmer_name ?? ''));
                                $latinName = trim((string) ($c->name ?? $c->customer_name ?? ''));
                                $displayName = $khmerName ?: ($latinName ?: ('Customer #' . $c->id));
                                $status = strtolower((string)($c->status ?? 'active'));
                                $statusClass = match($status) {
                                    'active' => 'lm-badge-active',
                                    'suspended' => 'lm-badge-suspended',
                                    'pending' => 'lm-badge-pending',
                                    default => 'lm-badge-inactive'
                                };
                            @endphp
                            <tr>
                                <td style="text-align: center; color: #94a3b8; font-weight: 600;">
                                    {{ ($customers->currentPage() - 1) * $customers->perPage() + $index + 1 }}
                                </td>
                                <td style="text-align: center;">
                                    <div class="lm-customer-actions">
                                        <button type="button" class="btn btn-xs btn-primary btn-flat lm-customer-actions-toggle" id="customerActionsButton-{{ $c->id }}" aria-haspopup="menu" aria-expanded="false" aria-controls="customerActions-{{ $c->id }}" aria-label="{{ $lmText('Actions for', 'សកម្មភាពសម្រាប់') }} {{ $displayName }}">
                                            <i class="fa fa-ellipsis-v" aria-hidden="true"></i>
                                        </button>
                                        <div class="lm-customer-actions-menu" id="customerActions-{{ $c->id }}" role="menu" aria-labelledby="customerActionsButton-{{ $c->id }}" hidden>
                                            <a role="menuitem" class="js-customer-modal" data-title="{{ $lmText('Customer Detail', 'ព័ត៌មានអតិថិជន') }}" href="{{ route('loan-management.customers.show', $c->id) }}"><i class="fa fa-eye" aria-hidden="true"></i> {{ $lmText('View Customer Detail', 'មើលព័ត៌មានអតិថិជន') }}</a>
                                            @if(\Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan('loan_management.loans.view|loan_management.payments.view|loan_management.payment|loan_management.view'))
                                                <a role="menuitem" class="js-customer-modal" data-title="{{ $lmText('Customer Ledger', 'បញ្ជីគណនីអតិថិជន') }}" href="{{ route('loan-management.customers.ledger', $c->id) }}"><i class="fa fa-book" aria-hidden="true"></i> {{ $lmText('Ledger', 'បញ្ជីគណនី') }}</a>
                                            @endif
                                            @if(auth()->user()->can('loan_management.customers.edit') || auth()->user()->can('loan_management.edit'))
                                                <a role="menuitem" class="js-customer-modal" data-title="{{ $lmText('Edit Customer', 'កែប្រែអតិថិជន') }}" href="{{ route('loan-management.customers.edit', $c->id) }}"><i class="fa fa-edit" aria-hidden="true"></i> {{ $lmText('Edit Customer', 'កែប្រែព័ត៌មាន') }}</a>
                                            @endif
                                            @if(auth()->user()->can('loan_management.customers.delete') || auth()->user()->can('loan_management.delete'))
                                                <form method="POST" action="{{ route('loan-management.customers.destroy', $c->id) }}" onsubmit="return confirm('{{ $lmText('Are you sure you want to delete this customer record?', 'តើអ្នកប្រាកដជាចង់លុបអតិថិជននេះមែនទេ?') }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" role="menuitem" class="lm-customer-delete"><i class="fa fa-trash" aria-hidden="true"></i> {{ $lmText('Delete Customer', 'លុបអតិថិជន') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="lm-cust-cell">
                                        @if(!empty($c->photo_url))
                                            <img src="{{ $c->photo_url }}" class="lm-cust-avatar" alt="Avatar" onerror="this.onerror=null; this.style.display='none'; if(this.nextElementSibling){this.nextElementSibling.style.display='flex';}">
                                            <div class="lm-cust-avatar-icon" style="display:none;">
                                                <i class="fa fa-user"></i>
                                            </div>
                                        @else
                                            <div class="lm-cust-avatar-icon">
                                                <i class="fa fa-user"></i>
                                            </div>
                                        @endif
                                        <div class="lm-cust-names">
                                            <a href="{{ route('loan-management.customers.show', $c->id) }}" class="lm-cust-primary js-customer-modal" data-title="{{ $lmText('Customer Detail', 'ព័ត៌មានអតិថិជន') }}">
                                                {{ $displayName }}
                                            </a>
                                            @if($khmerName && $latinName && $khmerName !== $latinName)
                                                <div class="lm-cust-secondary">{{ $latinName }}</div>
                                            @endif
                                            <div style="margin-top: 3px;">
                                                <span class="lm-badge-code">
                                                    <i class="fa fa-hashtag" style="font-size: 9px; opacity: 0.6;"></i> {{ $c->customer_code ?: ('CUST-' . $c->id) }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if(!empty($c->phone))
                                        <div>
                                            <a href="tel:{{ $c->phone }}" class="lm-phone-link">
                                                <i class="fa fa-phone text-success" style="font-size: 11px;"></i> {{ $c->phone }}
                                            </a>
                                        </div>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                    @if(!empty($c->alternate_phone))
                                        <div style="font-size: 11px; color: #64748b; margin-top: 2px;">
                                            <i class="fa fa-phone-square"></i> {{ $c->alternate_phone }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if(!empty($c->id_card_number))
                                        <div style="font-weight: 700; color: #334155; font-size: 12px;">
                                            <i class="fa fa-id-card-o text-muted"></i> {{ $c->id_card_number }}
                                        </div>
                                    @endif
                                    @php
                                        $locAddr = array_filter([$c->village ?? '', $c->commune ?? '', $c->district ?? '', $c->province ?? '']);
                                        $fullAddr = !empty($c->address) ? $c->address : implode(', ', $locAddr);
                                    @endphp
                                    <div style="font-size: 11.5px; color: #64748b; max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; margin-top: 2px;" title="{{ $fullAddr }}">
                                        {{ $fullAddr ?: '-' }}
                                    </div>
                                </td>
                                <td>
                                    <span style="font-size: 12px; font-weight: 600; color: #475569;">
                                        {{ $c->business_location_name_snapshot ?? ($locations[$c->business_location_id ?? 0] ?? '-') }}
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    @if(!empty($c->can_login))
                                        <span class="label label-success" style="font-size: 10px; border-radius: 4px; padding: 3px 6px;">
                                            <i class="fa fa-check"></i> Enabled
                                        </span>
                                    @else
                                        <span class="label label-default" style="font-size: 10px; border-radius: 4px; padding: 3px 6px; color: #94a3b8;">
                                            Off
                                        </span>
                                    @endif
                                </td>
                                <td style="text-align: center;">
                                    @if(!empty($c->allow_gps_tracking))
                                        <span class="label label-info" style="font-size: 10px; border-radius: 4px; padding: 3px 6px;">
                                            <i class="fa fa-map-marker"></i> On
                                        </span>
                                    @else
                                        <span class="label label-default" style="font-size: 10px; border-radius: 4px; padding: 3px 6px; color: #94a3b8;">
                                            Off
                                        </span>
                                    @endif
                                </td>
                                <td style="text-align: center;">
                                    <span class="lm-badge-status {{ $statusClass }}">
                                        <span style="width: 6px; height: 6px; border-radius: 50%; background: currentColor; display: inline-block;"></span>
                                        {{ $c->status ?? 'Active' }}
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    @if(!empty($c->blacklist_status))
                                        <span class="lm-badge-status lm-badge-blacklist" title="Customer is flagged on blacklist">
                                            <i class="fa fa-ban"></i> Blacklist
                                        </span>
                                    @else
                                        <span style="font-size: 11px; color: #10b981; font-weight: 600;">
                                            <i class="fa fa-check-circle"></i> Clean
                                        </span>
                                    @endif
                                </td>
                                <td style="font-size: 11.5px; color: #64748b; white-space: nowrap;">
                                    {{ !empty($c->created_at) ? date('M d, Y', strtotime($c->created_at)) : '-' }}
                                </td>
                            </tr>
@endforeach
