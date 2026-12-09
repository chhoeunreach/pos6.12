<?php

namespace Modules\LoanManagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\LoanManagement\Services\Reports\LoanCustomerGradeService;
use Modules\LoanManagement\Services\Reports\LoanPortfolioReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customer report by branch: new loans, repayments, active, fully paid / paid off, late and bad customers,
 * for a day, week, month, year or any range. A branch manager only sees the branches they may access.
 */
class LoanCustomerReportController extends Controller
{
    public function __construct(protected LoanPortfolioReportService $reports, protected LoanCustomerGradeService $grades)
    {
    }

    public function index(Request $request)
    {
        [$range, $branchIds, $allowed, $branch] = $this->filters($request);

        return view('loanmanagement::reports.customer_report', [
            'report' => $this->reports->build($range, $branchIds),
            'grades' => $this->grades->branchCounts($branchIds, $allowed),
            'range' => $range,
            'branches' => $this->reports->branches($allowed),
            'branch' => $branch,
            'filters' => [
                'period' => $range['period'],
                'date' => in_array($range['period'], ['daily', 'weekly'], true) ? $this->dateParam($request, $range) : $range['from']->toDateString(),
                'from' => $range['from']->toDateString(),
                'to' => $range['to']->toDateString(),
                'branch' => $branch,
            ],
            'isKhmer' => session('user.language', config('app.locale')) === 'km',
        ]);
    }

    /** One customer list (JSON, 50 a page) for the tabs of the page. */
    public function customers(Request $request, string $list)
    {
        $grade = $this->gradeList($list);
        abort_unless($grade !== null || in_array($list, LoanPortfolioReportService::LISTS, true), 404);
        [$range, $branchIds, $allowed] = $this->filters($request);
        $page = min(100000, max(1, (int) $this->scalar($request->query('page', 1))));
        $search = trim(mb_substr((string) $request->query('q', ''), 0, 100));
        $res = $grade !== null
            ? $this->grades->list($grade, $branchIds, $search, 50, ($page - 1) * 50, $this->reports->branches($branchIds), $allowed)
            : $this->reports->customers($list, $range, $branchIds, $search, 50, ($page - 1) * 50);
        if ($grade === null && in_array($list, ['active', 'late', 'bad', 'new', 'repaid', 'closed'], true)) {
            $res['rows'] = $this->withGrades($res['rows']);
        }

        return response()->json([
            'success' => true,
            'list' => $list,
            'rows' => $res['rows'],
            'total' => $res['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($res['total'] / 50)),
            'as_of' => $range['as_of']->toDateString(),
        ]);
    }

    /** CSV (opens in Excel): the branch summary, or one customer list (?list=bad ...). */
    public function export(Request $request): StreamedResponse
    {
        [$range, $branchIds, $allowed] = $this->filters($request);
        $list = (string) $request->query('list', '');
        $stamp = $range['from']->format('Ymd').($range['to']->ne($range['from']) ? '-'.$range['to']->format('Ymd') : '');

        $grade = $this->gradeList($list);
        if ($grade !== null || in_array($list, LoanPortfolioReportService::LISTS, true)) {
            $rows = $grade !== null
                ? $this->grades->list($grade, $branchIds, '', PHP_INT_MAX, 0, $this->reports->branches($branchIds), $allowed)['rows']
                : $this->withGrades($this->reports->customers($list, $range, $branchIds, '', PHP_INT_MAX)['all']);
            $columns = $rows ? array_keys($rows[0]) : ['loan_number'];
            $data = array_map(fn ($r) => array_map(fn ($c) => $r[$c] ?? '', $columns), $rows);

            return $this->csv("loan-customers-{$list}-{$stamp}.csv", $columns, $data);
        }

        $report = $this->reports->build($range, $branchIds);
        $columns = array_keys($report['total']);
        $data = [];
        foreach ($report['rows'] as $row) {
            $data[] = array_map(fn ($c) => $row[$c] ?? '', $columns);
        }
        $data[] = array_map(fn ($c) => $report['total'][$c] ?? '', $columns);

        return $this->csv("loan-branch-report-{$stamp}.csv", $columns, $data);
    }

    /**
     * @return array{0: array, 1: int[], 2: ?int[], 3: ?int}  range, branches to report, branches allowed (null = all), chosen branch
     */
    protected function filters(Request $request): array
    {
        $range = $this->reports->range(
            (string) $request->query('period', 'daily'),
            $this->scalar($request->query('date')),
            $this->scalar($request->query('from')),
            $this->scalar($request->query('to'))
        );

        $allowed = $this->reports->allowedBranchIds($request->user());
        $visible = array_keys($this->reports->branches($allowed));
        $branch = ctype_digit((string) $this->scalar($request->query('branch'))) ? (int) $request->query('branch') : null;
        if ($branch !== null && ! in_array($branch, $visible, true)) {
            abort(403, 'You do not have permission to access this branch.');
        }

        return [$range, $branch !== null ? [$branch] : $visible, $allowed, $branch];
    }

    /** "grade_A" … "grade_N" → the grade, otherwise null. */
    protected function gradeList(string $list): ?string
    {
        return preg_match('/^grade_([ABCDN])$/', $list, $m) ? $m[1] : null;
    }

    /** Adds each row's customer grade. */
    protected function withGrades(array $rows): array
    {
        $map = $this->grades->gradesOf(array_values(array_filter(array_map(fn ($r) => (int) ($r['customer_id'] ?? 0), $rows))));
        foreach ($rows as &$r) {
            $r['grade'] = $map[(int) ($r['customer_id'] ?? 0)] ?? '';
        }
        unset($r);

        return $rows;
    }

    protected function scalar($value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    protected function dateParam(Request $request, array $range): string
    {
        // The day picked inside the week, or the week's Monday.
        $date = $this->scalar($request->query('date'));
        if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $date >= $range['from']->toDateString() && $date <= $range['to']->toDateString()) {
            return $date;
        }

        return $range['from']->toDateString();
    }

    protected function csv(string $filename, array $columns, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Khmer names
            fputcsv($out, $columns);
            foreach ($rows as $row) {
                // Keep spreadsheet formulas out of text cells.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
