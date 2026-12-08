@php
    $cur = $report['currency'];
    $isWeekly = $report['period'] === 'weekly';
    $m = fn ($v) => ($v < 0 ? '-' : '') . $cur . number_format(abs($v), 2);
    $q = fn ($v) => rtrim(rtrim(number_format($v, 2), '0'), '.');
    $d = fn ($v) => \Carbon\Carbon::parse($v)->format('d/m/Y');
    $branches = $report['branches'];
    $t = $report['totals'];
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Stock Report</title>
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        @font-face { font-family: 'Khmer OS Battambang'; src: url('fonts/KhmerOSbattambang.ttf') format("truetype"); }
        @font-face { font-family: 'NotoSansKhmer'; src: url('fonts/NotoSansKhmer-Regular.ttf') format("truetype"); }
        html, body, * { font-family: 'Khmer OS Battambang', 'NotoSansKhmer', sans-serif; }
        body { font-size: 11px; color: #222; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 14px; margin: 16px 0 6px; border-bottom: 2px solid #2b6cb0; padding-bottom: 3px; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; page-break-inside: auto; }
        tr { page-break-inside: avoid; }
        th, td { border: 1px solid #bbb; padding: 4px 5px; vertical-align: top; }
        th { background: #2b6cb0; color: #fff; font-weight: normal; }
        td.n { text-align: right; white-space: nowrap; }
        tr.total td { background: #edf2f7; font-weight: bold; }
        .warn { color: #c53030; }
        .up { color: #2f855a; }
        .down { color: #c53030; }
    </style>
</head>
<body>
    <h1>{{ $isWeekly ? 'របាយការណ៍ស្តុកប្រចាំសប្តាហ៍' : 'របាយការណ៍ស្តុកប្រចាំថ្ងៃ' }} — {{ $report['business_name'] }}</h1>
    <div class="muted">
        កាលបរិច្ឆេទ: {{ $isWeekly ? $d($report['start']) . ' – ' . $d($report['end']) : $d($report['end']) }}
        &nbsp;|&nbsp; បង្កើតនៅ: {{ $report['generated_at'] }}
    </div>

    <h2>សង្ខេបតាមសាខា</h2>
    <table>
        <thead>
            <tr>
                <th>សាខា</th>
                @if($isWeekly)<th>ស្តុកដើមគ្រា (ចំនួន)</th>@endif
                <th>ទិញចូល (ចំនួន)</th>
                <th>ទិញចូល (តម្លៃ)</th>
                <th>លក់ចេញ (ចំនួន)</th>
                <th>លក់ចេញ (តម្លៃ)</th>
                <th>ចំណេញដុល</th>
                <th>ត្រឡប់</th>
                <th>ផ្ទេរចូល</th>
                <th>ផ្ទេរចេញ</th>
                <th>កែតម្រូវ</th>
                <th>ស្តុកសល់ (ចំនួន)</th>
                <th>ស្តុកសល់ (តម្លៃដើម)</th>
                @if($isWeekly)<th>លក់ធៀបសប្តាហ៍មុន</th>@endif
                <th>ជិតអស់</th>
            </tr>
        </thead>
        <tbody>
            @forelse($branches as $b)
                @php
                    $pct = $b['prev_sell_total'] > 0 ? ($b['sell_total'] - $b['prev_sell_total']) / $b['prev_sell_total'] * 100 : null;
                @endphp
                <tr>
                    <td>{{ $b['name'] }}</td>
                    @if($isWeekly)<td class="n">{{ $q($b['opening_qty']) }}</td>@endif
                    <td class="n">{{ $q($b['purchase_qty']) }}</td>
                    <td class="n">{{ $m($b['purchase_total']) }}</td>
                    <td class="n">{{ $q($b['sell_qty']) }}</td>
                    <td class="n">{{ $m($b['sell_total']) }}</td>
                    <td class="n">{{ $m($b['gross_profit']) }}</td>
                    <td class="n">{{ $m($b['sell_return_total']) }}</td>
                    <td class="n">{{ $q($b['transfer_in_qty']) }}</td>
                    <td class="n">{{ $q($b['transfer_out_qty']) }}</td>
                    <td class="n">{{ $q($b['adjust_qty']) }}</td>
                    <td class="n">{{ $q($b['closing_qty']) }}</td>
                    <td class="n">{{ $m($b['closing_value']) }}</td>
                    @if($isWeekly)
                        <td class="n {{ $pct === null ? '' : ($pct >= 0 ? 'up' : 'down') }}">
                            {{ $pct === null ? '—' : (($pct >= 0 ? '+' : '') . number_format($pct, 1) . '%') }}
                        </td>
                    @endif
                    <td class="n {{ count($b['low_stock']) ? 'warn' : '' }}">{{ count($b['low_stock']) }}</td>
                </tr>
            @empty
                <tr><td colspan="16">គ្មានប្រតិបត្តិការ</td></tr>
            @endforelse
            @if(! $single && count($branches) > 1)
                @php
                    $tp = $t['prev_sell_total'] > 0 ? ($t['sell_total'] - $t['prev_sell_total']) / $t['prev_sell_total'] * 100 : null;
                @endphp
                <tr class="total">
                    <td>សរុប</td>
                    @if($isWeekly)<td class="n">{{ $q($t['opening_qty']) }}</td>@endif
                    <td class="n">{{ $q($t['purchase_qty']) }}</td>
                    <td class="n">{{ $m($t['purchase_total']) }}</td>
                    <td class="n">{{ $q($t['sell_qty']) }}</td>
                    <td class="n">{{ $m($t['sell_total']) }}</td>
                    <td class="n">{{ $m($t['gross_profit']) }}</td>
                    <td class="n">{{ $m($t['sell_return_total']) }}</td>
                    <td class="n">{{ $q($t['transfer_in_qty']) }}</td>
                    <td class="n">{{ $q($t['transfer_out_qty']) }}</td>
                    <td class="n">{{ $q($t['adjust_qty']) }}</td>
                    <td class="n">{{ $q($t['closing_qty']) }}</td>
                    <td class="n">{{ $m($t['closing_value']) }}</td>
                    @if($isWeekly)<td class="n">{{ $tp === null ? '—' : (($tp >= 0 ? '+' : '') . number_format($tp, 1) . '%') }}</td>@endif
                    <td class="n">{{ $t['low_stock_count'] }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    @if(! empty($report['top_products']))
        <h2>ទំនិញលក់ដាច់ជាងគេ (គ្រប់សាខា)</h2>
        <table>
            <thead><tr><th>#</th><th>ទំនិញ</th><th>SKU</th><th>ចំនួនលក់</th><th>ទឹកប្រាក់</th></tr></thead>
            <tbody>
                @foreach($report['top_products'] as $i => $p)
                    <tr>
                        <td class="n">{{ $i + 1 }}</td>
                        <td>{{ $p['name'] }}</td>
                        <td>{{ $p['sku'] }}</td>
                        <td class="n">{{ $q($p['qty']) }}</td>
                        <td class="n">{{ $m($p['amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if(! empty($report['adjustments']))
        <h2>ការកែតម្រូវស្តុក</h2>
        <table>
            <thead><tr><th>កាលបរិច្ឆេទ</th><th>សាខា</th><th>លេខយោង</th><th>តម្លៃ</th><th>អ្នកធ្វើ</th><th>កំណត់សម្គាល់</th></tr></thead>
            <tbody>
                @foreach($report['adjustments'] as $a)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($a['transaction_date'])->format('d/m/Y H:i') }}</td>
                        <td>{{ $branches[$a['location_id']]['name'] ?? $a['location_id'] }}</td>
                        <td>{{ $a['ref_no'] }}</td>
                        <td class="n">{{ $m((float) $a['final_total']) }}</td>
                        <td>{{ $a['user'] }}</td>
                        <td>{{ $a['additional_notes'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @php $hasLow = collect($branches)->contains(fn ($b) => ! empty($b['low_stock'])); @endphp
    @if($hasLow)
        <h2>ទំនិញជិតអស់ពីស្តុក (ស្តុកបច្ចុប្បន្ន ≤ កម្រិតជូនដំណឹង)</h2>
        @foreach($branches as $b)
            @continue(empty($b['low_stock']))
            <div style="margin-top:8px;"><b>{{ $b['name'] }}</b> ({{ count($b['low_stock']) }})</div>
            <table>
                <thead><tr><th>ទំនិញ</th><th>SKU</th><th>នៅសល់</th><th>កម្រិតជូនដំណឹង</th></tr></thead>
                <tbody>
                    @foreach(array_slice($b['low_stock'], 0, 50) as $item)
                        <tr>
                            <td>{{ $item['name'] }}</td>
                            <td>{{ $item['sku'] }}</td>
                            <td class="n warn">{{ $q($item['qty']) }}</td>
                            <td class="n">{{ $q($item['alert']) }}</td>
                        </tr>
                    @endforeach
                    @if(count($b['low_stock']) > 50)
                        <tr><td colspan="4" class="muted">... និង {{ count($b['low_stock']) - 50 }} មុខទៀត</td></tr>
                    @endif
                </tbody>
            </table>
        @endforeach
    @endif
</body>
</html>
