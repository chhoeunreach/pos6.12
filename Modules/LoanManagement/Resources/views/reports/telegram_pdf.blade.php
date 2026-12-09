@php
    $t = $report['total'];
    $money = fn ($v) => number_format((float) $v, 2);
    $num = fn ($v) => number_format((int) $v);
    $branchName = array_column($report['rows'], 'branch', 'branch_id');
    $rows = array_filter($report['rows'], fn ($r) => $r['new_count'] || $r['repay_count'] || $r['active_count'] || $r['closed_count'] || $r['due_count']);
    $listLimit = 1000;
@endphp
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: khmeros, sans-serif; font-size: 9pt; color: #1f2937; }
    h1 { font-size: 15pt; margin: 0 0 2px; color: #0f4c81; }
    h2 { font-size: 11pt; margin: 14px 0 4px; color: #0f4c81; }
    .muted { color: #6b7280; font-size: 8.5pt; }
    table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    th { background: #0f4c81; color: #fff; font-weight: bold; padding: 4px 3px; font-size: 8pt; text-align: center; }
    td { border-bottom: 1px solid #e5e7eb; padding: 3px; font-size: 8pt; }
    td.n { text-align: right; }
    tr.total td { font-weight: bold; background: #eef4fb; border-top: 1.5px solid #0f4c81; }
    .cards td { border: 1px solid #d1d5db; padding: 6px; text-align: center; width: 16.6%; }
    .cards b { font-size: 12pt; display: block; }
    .bad { color: #b91c1c; }
    .late { color: #c2410c; }
    .ok { color: #15803d; }
</style>
</head>
<body>
    <h1>{{ $title }} · {{ $range['label'] }}</h1>
    <div class="muted">
        {{ $range['from']->format('d/m/Y') }} – {{ $range['to']->format('d/m/Y') }}
        · យឺត ១–{{ $report['late_days'] }} ថ្ងៃ · ខូច លើស {{ $report['bad_days'] }} ថ្ងៃ
        · បោះពុម្ព {{ now()->format('d/m/Y H:i') }}
    </div>

    <table class="cards" style="margin-top:8px">
        <tr>
            <td>ភ្ញៀវរំលស់ថ្មី<b>{{ $num($t['new_count']) }}</b>${{ $money($t['new_principal']) }}</td>
            <td>ភ្ញៀវសងប្រាក់<b>{{ $num($t['repay_customers']) }}</b>${{ $money($t['repay_amount']) }}@if($t['collection_rate'] !== null) · {{ $t['collection_rate'] }}%@endif</td>
            <td>កំពុងដំណើរការ<b class="ok">{{ $num($t['active_count']) }}</b>${{ $money($t['outstanding']) }}</td>
            <td>សងគ្រប់ / បង់ផ្តាច់<b>{{ $num($t['closed_count']) }}</b>បង់ផ្តាច់ {{ $num($t['payoff_count']) }}</td>
            <td>ភ្ញៀវយឺត<b class="late">{{ $num($t['late1_count'] + $t['late_count']) }}</b>${{ $money($t['late1_arrears'] + $t['late_arrears']) }}</td>
            <td>ភ្ញៀវខូច / គេចវេស<b class="bad">{{ $num($t['bad_count']) }}</b>@if($t['par_rate'] !== null)PAR {{ $t['par_rate'] }}%@endif</td>
        </tr>
    </table>

    <h2>តាមសាខា</h2>
    <table>
        <thead>
            <tr>
                <th>សាខា</th>
                <th>ថ្មី</th><th>ដើមទុន</th><th>កក់</th>
                <th>សង (ដង)</th><th>ភ្ញៀវសង</th><th>ប្រាក់សង</th><th>ត្រូវបង់</th><th>% ប្រមូល</th>
                <th>បិទ</th><th>បង់ផ្តាច់</th>
                <th>ដំណើរការ</th><th>ជំពាក់</th>
                <th>យឺត ១–{{ $report['late_days'] }}</th><th>យឺត {{ $report['late_days'] + 1 }}–{{ $report['bad_days'] }}</th><th>ខូច</th><th>PAR</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $r)
                <tr>
                    <td>{{ $r['branch'] }}</td>
                    <td class="n">{{ $num($r['new_count']) }}</td><td class="n">{{ $money($r['new_principal']) }}</td><td class="n">{{ $money($r['new_down']) }}</td>
                    <td class="n">{{ $num($r['repay_count']) }}</td><td class="n">{{ $num($r['repay_customers']) }}</td><td class="n">{{ $money($r['repay_amount']) }}</td>
                    <td class="n">{{ $money($r['due_amount']) }}</td><td class="n">{{ $r['collection_rate'] !== null ? $r['collection_rate'].'%' : '–' }}</td>
                    <td class="n">{{ $num($r['closed_count']) }}</td><td class="n">{{ $num($r['payoff_count']) }}</td>
                    <td class="n">{{ $num($r['active_count']) }}</td><td class="n">{{ $money($r['outstanding']) }}</td>
                    <td class="n">{{ $num($r['late1_count']) }}</td><td class="n">{{ $num($r['late_count']) }}</td><td class="n bad">{{ $num($r['bad_count']) }}</td>
                    <td class="n">{{ $r['par_rate'] !== null ? $r['par_rate'].'%' : '–' }}</td>
                </tr>
            @empty
                <tr><td colspan="17" class="muted">គ្មានទិន្នន័យ</td></tr>
            @endforelse
            <tr class="total">
                <td>សរុប</td>
                <td class="n">{{ $num($t['new_count']) }}</td><td class="n">{{ $money($t['new_principal']) }}</td><td class="n">{{ $money($t['new_down']) }}</td>
                <td class="n">{{ $num($t['repay_count']) }}</td><td class="n">{{ $num($t['repay_customers']) }}</td><td class="n">{{ $money($t['repay_amount']) }}</td>
                <td class="n">{{ $money($t['due_amount']) }}</td><td class="n">{{ $t['collection_rate'] !== null ? $t['collection_rate'].'%' : '–' }}</td>
                <td class="n">{{ $num($t['closed_count']) }}</td><td class="n">{{ $num($t['payoff_count']) }}</td>
                <td class="n">{{ $num($t['active_count']) }}</td><td class="n">{{ $money($t['outstanding']) }}</td>
                <td class="n">{{ $num($t['late1_count']) }}</td><td class="n">{{ $num($t['late_count']) }}</td><td class="n bad">{{ $num($t['bad_count']) }}</td>
                <td class="n">{{ $t['par_rate'] !== null ? $t['par_rate'].'%' : '–' }}</td>
            </tr>
        </tbody>
    </table>

    @if($report['method_totals'])
        <h2>ប្រាក់ទទួលតាមវិធីបង់</h2>
        <table style="width:50%">
            <thead><tr><th>វិធីបង់</th><th>ទឹកប្រាក់</th></tr></thead>
            <tbody>
                @foreach($report['method_totals'] as $method => $amount)
                    <tr><td>{{ $method }}</td><td class="n">{{ $money($amount) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if(! empty($data['lists']['closed']))
        @php $closed = $data['lists']['closed']; @endphp
        <h2>បញ្ជីគណនីបិទ ({{ $num(count($closed)) }})</h2>
        <table>
            <thead><tr><th>#</th><th>លេខកិច្ចសន្យា</th><th>អតិថិជន</th><th>ទូរស័ព្ទ</th><th>សាខា</th><th>ថ្ងៃខ្ចី</th><th>ថ្ងៃបិទ</th><th>ប្រភេទ</th><th>ទឹកប្រាក់</th></tr></thead>
            <tbody>
                @foreach($closed as $i => $r)
                    <tr>
                        <td class="n">{{ $i + 1 }}</td><td>{{ $r['loan_number'] }}</td><td>{{ $r['customer'] }}</td><td>{{ $r['phone'] }}</td>
                        <td>{{ $branchName[$r['branch_id']] ?? '' }}</td><td>{{ $r['loan_date'] ?? '' }}</td><td>{{ substr((string) $r['date'], 0, 10) }}</td>
                        <td>{{ ($r['kind'] ?? '') === 'payoff' ? 'បង់ផ្តាច់' : 'សងគ្រប់' }}</td><td class="n">{{ $money($r['total']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if(! empty($data['lists']['new']))
        @php $list = array_slice($data['lists']['new'], 0, $listLimit); @endphp
        <h2>ភ្ញៀវរំលស់ថ្មី ({{ $num(count($data['lists']['new'])) }})</h2>
        <table>
            <thead><tr><th>#</th><th>លេខកិច្ចសន្យា</th><th>អតិថិជន</th><th>ទូរស័ព្ទ</th><th>សាខា</th><th>ទំនិញ</th><th>ដើមទុន</th><th>កក់</th><th>ចំនួនខែ</th></tr></thead>
            <tbody>
                @foreach($list as $i => $r)
                    <tr>
                        <td class="n">{{ $i + 1 }}</td><td>{{ $r['loan_number'] }}</td><td>{{ $r['customer'] }}</td><td>{{ $r['phone'] }}</td>
                        <td>{{ $branchName[$r['branch_id']] ?? '' }}</td><td>{{ $r['product'] ?? '' }}</td>
                        <td class="n">{{ $money($r['principal'] ?? 0) }}</td><td class="n">{{ $money($r['down'] ?? 0) }}</td><td class="n">{{ $r['terms'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if(! empty($data['lists']['repaid']))
        @php $list = array_slice($data['lists']['repaid'], 0, $listLimit); @endphp
        <h2>ភ្ញៀវសងប្រាក់ ({{ $num(count($data['lists']['repaid'])) }})</h2>
        <table>
            <thead><tr><th>#</th><th>លេខកិច្ចសន្យា</th><th>អតិថិជន</th><th>ទូរស័ព្ទ</th><th>សាខា</th><th>ទឹកប្រាក់</th><th>ពិន័យ</th><th>វិធីបង់</th><th>វិក្កយបត្រ</th><th>អ្នកទទួល</th></tr></thead>
            <tbody>
                @foreach($list as $i => $r)
                    <tr>
                        <td class="n">{{ $i + 1 }}</td><td>{{ $r['loan_number'] }}</td><td>{{ $r['customer'] }}</td><td>{{ $r['phone'] }}</td>
                        <td>{{ $branchName[$r['branch_id']] ?? '' }}</td><td class="n">{{ $money($r['amount'] ?? 0) }}</td><td class="n">{{ $money($r['penalty'] ?? 0) }}</td>
                        <td>{{ $r['method'] ?? '' }}</td><td>{{ $r['receipt'] ?? '' }}</td><td>{{ $r['by'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
