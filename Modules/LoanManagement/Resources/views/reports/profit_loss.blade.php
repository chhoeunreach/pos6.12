@extends('loanmanagement::layouts.app')
@section('title', $isKhmer ? 'របាយការណ៍ចំណេញ និង ខាត (P&L)' : 'Loan Profit & Loss Report (P&L)')
@section('hide_breadcrumb', '1')

@section('loan_css')
<style>
    .pl-wrap {
        display: flex;
        flex-direction: column;
        gap: 16px;
        font-family: 'Kantumruy Pro', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    }
    .pl-header {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-left: 4px solid #0f766e;
        border-radius: 12px;
        padding: 18px 22px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }
    .pl-header h1 {
        margin: 0;
        font-size: 20px;
        font-weight: 800;
        color: #0f172a;
    }
    .pl-header p {
        margin: 4px 0 0 0;
        font-size: 13px;
        color: #64748b;
    }
    .pl-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
        gap: 12px;
    }
    .pl-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 16px 18px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.02);
    }
    .pl-card span {
        font-size: 11px;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
    }
    .pl-card h3 {
        margin: 6px 0 0 0;
        font-size: 22px;
        font-weight: 800;
    }
    .pl-box {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        overflow: hidden;
    }
    .pl-filters {
        padding: 14px 18px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
    }
    .pl-table th {
        background: #f8fafc;
        color: #475569;
        font-size: 12px;
        font-weight: 700;
        padding: 11px 12px;
        border-bottom: 1px solid #e2e8f0;
        white-space: nowrap;
    }
    .pl-table td {
        padding: 10px 12px;
        border-bottom: 1px solid #f1f5f9;
        font-size: 13px;
        font-variant-numeric: tabular-nums;
    }
</style>
@endsection

@section('content_body')
@php
    $bi = fn ($en, $km) => $isKhmer ? $km : $en;
    $money = fn ($v) => '$' . number_format((float) $v, 2);
    $netPositive = ((float) ($totals['net_profit_loss'] ?? 0)) >= 0;
@endphp

<div class="pl-wrap">
    <div class="pl-header">
        <div>
            <h1>
                <i class="fa fa-balance-scale text-success"></i>
                {{ $bi('Loan Profit & Loss Report (Daily / Monthly / Yearly)', 'របាយការណ៍ចំណេញ និង ខាត (ប្រចាំថ្ងៃ / ខែ / ឆ្នាំ)') }}
            </h1>
            <p>{{ $bi('Realized interest, penalties, prepayment fees, product margin minus write-off principal losses.', 'ការប្រាក់ប្រមូលបានពិត ពិន័យ ថ្លៃសេវា និងចំណេញទំនិញ ដកការខាតពីការបិទកម្ចីខូច (Write-Off)។') }}</p>
        </div>
        <div style="display:flex;gap:8px;">
            <a href="{{ route('loan-management.reports.profit-loss', array_merge(request()->query(), ['format' => 'csv'])) }}" class="btn btn-success btn-sm" style="font-weight:700;">
                <i class="fa fa-download"></i> {{ $bi('Export CSV', 'ទាញយក CSV') }}
            </a>
        </div>
    </div>

    <div class="pl-cards">
        <div class="pl-card">
            <span>{{ $bi('Interest Collected', 'ចំណូលការប្រាក់ប្រមូលបាន') }}</span>
            <h3 style="color:#2563eb;">{{ $money($totals['interest_collected'] ?? 0) }}</h3>
        </div>
        <div class="pl-card">
            <span>{{ $bi('Penalty & Fee Income', 'ចំណូលពិន័យ និងថ្លៃសេវា') }}</span>
            <h3 style="color:#0284c7;">{{ $money(($totals['penalty_collected'] ?? 0) + ($totals['fee_income'] ?? 0)) }}</h3>
        </div>
        <div class="pl-card">
            <span>{{ $bi('Product Margin Profit', 'ចំណេញលក់ទំនិញ') }}</span>
            <h3 style="color:#0d9488;">{{ $money($totals['product_margin'] ?? 0) }}</h3>
        </div>
        <div class="pl-card">
            <span>{{ $bi('Interest Waived (Discounts)', 'ការប្រាក់លើកលែង / បញ្ចុះតម្លៃ') }}</span>
            <h3 style="color:#d97706;">{{ $money($totals['discount_waived'] ?? 0) }}</h3>
        </div>
        <div class="pl-card">
            <span>{{ $bi('Write-Off Principal Loss', 'ខាតប្រាក់ដើម (Write-Off)') }}</span>
            <h3 style="color:#dc2626;">-{{ $money($totals['write_off_principal_loss'] ?? 0) }}</h3>
        </div>
        <div class="pl-card" style="background:{{ $netPositive ? '#f0fdf4' : '#fef2f2' }};border-color:{{ $netPositive ? '#86efac' : '#fca5a5' }};">
            <span>{{ $bi('Net Profit / Loss', 'ចំណេញ / ខាតសុទ្ធ') }}</span>
            <h3 style="color:{{ $netPositive ? '#15803d' : '#b91c1c' }};">{{ ($totals['net_profit_loss'] ?? 0) < 0 ? '-' : '' }}{{ $money(abs((float) ($totals['net_profit_loss'] ?? 0))) }}</h3>
        </div>
    </div>

    <div class="pl-box">
        <form method="GET" action="{{ route('loan-management.reports.profit-loss') }}" class="pl-filters">
            <select name="period" class="form-control input-sm" style="width:150px;">
                <option value="daily" @selected($period === 'daily')>{{ $bi('Daily / ប្រចាំថ្ងៃ', 'ប្រចាំថ្ងៃ (Daily)') }}</option>
                <option value="monthly" @selected($period === 'monthly')>{{ $bi('Monthly / ប្រចាំខែ', 'ប្រចាំខែ (Monthly)') }}</option>
                <option value="yearly" @selected($period === 'yearly')>{{ $bi('Yearly / ប្រចាំឆ្នាំ', 'ប្រចាំឆ្នាំ (Yearly)') }}</option>
            </select>
            <input type="date" name="date_from" value="{{ $dateFrom }}" class="form-control input-sm">
            <input type="date" name="date_to" value="{{ $dateTo }}" class="form-control input-sm">
            <select name="location_id" class="form-control input-sm" style="width:200px;">
                <option value="">{{ $bi('-- All Branches --', '-- គ្រប់សាខា --') }}</option>
                @foreach($locations as $locId => $locName)
                    <option value="{{ $locId }}" @selected((string) $selectedLocation === (string) $locId)>{{ $locName }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-sm btn-primary" style="font-weight:700;">
                <i class="fa fa-filter"></i> {{ $bi('Apply', 'ត្រងទិន្នន័យ') }}
            </button>
        </form>

        <div class="table-responsive">
            <table class="table table-hover pl-table" style="margin:0;">
                <thead>
                    <tr>
                        <th>{{ $bi('Period', 'កាលបរិច្ឆេទ') }}</th>
                        <th class="text-right">{{ $bi('Principal Collected', 'ប្រាក់ដើមប្រមូលបាន') }}</th>
                        <th class="text-right">{{ $bi('Interest Collected', 'ការប្រាក់ប្រមូលបាន') }}</th>
                        <th class="text-right">{{ $bi('Penalty Income', 'ពិន័យប្រមូលបាន') }}</th>
                        <th class="text-right">{{ $bi('Prepayment Fees', 'ថ្លៃសេវាផ្តាច់') }}</th>
                        <th class="text-right">{{ $bi('Product Margin', 'ចំណេញទំនិញ') }}</th>
                        <th class="text-right">{{ $bi('Gross Revenue', 'ចំណូលសរុប') }}</th>
                        <th class="text-right">{{ $bi('Waived Interest', 'លើកលែងការប្រាក់') }}</th>
                        <th class="text-center">{{ $bi('Write-Offs', 'ចំនួនបិទខាត') }}</th>
                        <th class="text-right">{{ $bi('Write-Off Loss', 'ខាតប្រាក់ដើម') }}</th>
                        <th class="text-right">{{ $bi('Net Profit / Loss', 'ចំណេញ / ខាតសុទ្ធ') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $r)
                        @php $isPos = ((float) $r['net_profit_loss']) >= 0; @endphp
                        <tr>
                            <td><strong>{{ $r['period'] }}</strong></td>
                            <td class="text-right">{{ $money($r['principal_collected']) }}</td>
                            <td class="text-right" style="color:#2563eb;font-weight:600;">{{ $money($r['interest_collected']) }}</td>
                            <td class="text-right">{{ $money($r['penalty_collected']) }}</td>
                            <td class="text-right">{{ $money($r['fee_income']) }}</td>
                            <td class="text-right" style="color:#0d9488;">{{ $money($r['product_margin']) }}</td>
                            <td class="text-right" style="font-weight:700;">{{ $money($r['gross_revenue']) }}</td>
                            <td class="text-right" style="color:#d97706;">{{ $money($r['discount_waived']) }}</td>
                            <td class="text-center">{{ $r['write_off_count'] }}</td>
                            <td class="text-right" style="color:#dc2626;font-weight:600;">-{{ $money($r['write_off_principal_loss']) }}</td>
                            <td class="text-right" style="font-weight:800;color:{{ $isPos ? '#15803d' : '#b91c1c' }};">
                                {{ $r['net_profit_loss'] < 0 ? '-' : '' }}{{ $money(abs((float) $r['net_profit_loss'])) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="text-center" style="padding:36px;color:#64748b;">
                                {{ $bi('No profit & loss records found for the selected period.', 'មិនមានទិន្នន័យចំណេញ-ខាតសម្រាប់កំឡុងពេលនេះទេ។') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if(!empty($rows))
                    <tfoot>
                        <tr style="background:#f1f5f9;font-weight:800;border-top:2px solid #cbd5e1;">
                            <td>{{ $bi('TOTAL', 'សរុប') }}</td>
                            <td class="text-right">{{ $money($totals['principal_collected']) }}</td>
                            <td class="text-right" style="color:#2563eb;">{{ $money($totals['interest_collected']) }}</td>
                            <td class="text-right">{{ $money($totals['penalty_collected']) }}</td>
                            <td class="text-right">{{ $money($totals['fee_income']) }}</td>
                            <td class="text-right" style="color:#0d9488;">{{ $money($totals['product_margin']) }}</td>
                            <td class="text-right">{{ $money($totals['gross_revenue']) }}</td>
                            <td class="text-right" style="color:#d97706;">{{ $money($totals['discount_waived']) }}</td>
                            <td class="text-center">{{ $totals['write_off_count'] }}</td>
                            <td class="text-right" style="color:#dc2626;">-{{ $money($totals['write_off_principal_loss']) }}</td>
                            <td class="text-right" style="color:{{ $netPositive ? '#15803d' : '#b91c1c' }};">
                                {{ $totals['net_profit_loss'] < 0 ? '-' : '' }}{{ $money(abs((float) $totals['net_profit_loss'])) }}
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
