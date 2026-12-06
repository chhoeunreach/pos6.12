<?php

namespace Modules\LoanManagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Services\LoanCollectionService;
use Modules\LoanManagement\Support\LoanCollectionConstants;

class LoanCollectionController extends Controller
{
    public function __construct(protected LoanCollectionService $service)
    {
    }

    public function index(Request $request, string $page)
    {
        $filters = $this->service->filters($request);
        $definition = $this->service->pageDefinition($page);
        $loans = $this->service->loansForPage($page, $filters);
        $metrics = $this->service->pageMetrics($page, $filters);
        $options = $this->service->options();
        $badges = LoanCollectionConstants::class;

        return view('loanmanagement::collections.index', compact('page', 'definition', 'filters', 'loans', 'options', 'badges', 'metrics'));
    }

    public function reports(Request $request)
    {
        $filters = $this->service->filters($request);
        $options = $this->service->options();
        $cards = $this->service->dashboardCards($filters);

        return view('loanmanagement::collections.reports', compact('filters', 'options', 'cards'));
    }

    public function report(Request $request, string $report)
    {
        $filters = $this->service->filters($request);
        $options = $this->service->options();
        $title = LoanCollectionConstants::REPORTS[$report] ?? 'Collection Report';
        $page = $this->service->reportToPage($report);
        $definition = $this->service->pageDefinition($page);
        $loans = $this->service->reportRows($report, $filters);
        $metrics = $this->service->pageMetrics($page, $filters);
        $badges = LoanCollectionConstants::class;

        return view('loanmanagement::collections.report', compact('report', 'title', 'page', 'definition', 'filters', 'options', 'loans', 'badges', 'metrics'));
    }

    public function actionModal(int $loan)
    {
        $loanRow = DB::connection('mysql_loan')->table('loans')->where('id', $loan)->first();
        abort_if(! $loanRow, 404);

        return view('loanmanagement::collections.partials.action_modal', compact('loanRow'));
    }

    public function storeAction(Request $request, int $loan)
    {
        $payload = $request->validate([
            'action_type' => 'required|in:contacted_ptp,contacted_refused,unreachable,field_visit,escalate',
            'ptp_date' => 'nullable|date',
            'ptp_amount' => 'nullable|numeric|min:0',
            'next_followup_date' => 'nullable|date',
            'mark_skip' => 'nullable|boolean',
            'skip_level' => 'nullable|in:soft_skip,hard_skip',
            'visit_result' => 'nullable|string|max:60',
            'visit_date' => 'nullable|date',
            'collection_status' => 'nullable|string|max:50',
            'risk_level' => 'nullable|string|max:50',
            'stage_detail' => 'nullable|string|max:120',
            'blacklist_customer' => 'nullable|boolean',
            'note' => 'nullable|string|max:1000',
        ]);

        $conn = 'mysql_loan';
        $schema = Schema::connection($conn);
        $loanRow = DB::connection($conn)->table('loans')->where('id', $loan)->first();
        abort_if(! $loanRow, 404);

        $staffName = trim((string) ((auth()->user()->first_name ?? '') . ' ' . (auth()->user()->last_name ?? ''))) ?: (auth()->user()->username ?? 'Officer');
        $note = trim((string) ($payload['note'] ?? ''));

        DB::connection($conn)->transaction(function () use ($conn, $schema, $loan, $loanRow, $payload, $staffName, $note) {
            $cols = $schema->getColumnListing('loans');
            $attempts = (int) ($loanRow->contact_attempt_count ?? 0) + 1;
            $loanUpdate = [
                'last_contact_at' => now(),
                'contact_attempt_count' => $attempts,
                'updated_at' => now(),
            ];
            $followupType = 'call';
            $followupDate = now()->toDateString();

            switch ($payload['action_type']) {
                case 'contacted_ptp':
                    $ptpDate = $payload['ptp_date'] ?: now()->addDay()->toDateString();
                    $ptpAmt = round((float) ($payload['ptp_amount'] ?? $loanRow->balance_amount ?? 0), 2);
                    $loanUpdate['ptp_date'] = $ptpDate;
                    $loanUpdate['ptp_amount'] = $ptpAmt;
                    $loanUpdate['ptp_note'] = $note ?: null;
                    $loanUpdate['ptp_status'] = 'active';
                    $loanUpdate['collection_status'] = 'ptp';
                    $loanUpdate['last_contact_result'] = 'promise_to_pay';
                    $followupType = 'promise_to_pay';
                    $followupDate = $ptpDate;
                    break;

                case 'contacted_refused':
                    $nextDate = $payload['next_followup_date'] ?: now()->addDays(2)->toDateString();
                    $loanUpdate['last_contact_result'] = 'refused_or_delay';
                    $loanUpdate['next_followup_at'] = $nextDate . ' 09:00:00';
                    $followupType = 'call_follow_up';
                    $followupDate = $nextDate;
                    break;

                case 'unreachable':
                    $loanUpdate['last_contact_result'] = 'phone_unreachable';
                    $loanUpdate['next_followup_at'] = now()->addDay()->format('Y-m-d 09:00:00');
                    if (! empty($payload['mark_skip']) || $attempts >= 3) {
                        $skipLevel = $payload['skip_level'] ?: ($attempts >= 6 ? 'hard_skip' : 'soft_skip');
                        $loanUpdate['collection_status'] = 'skip_customer';
                        $loanUpdate['skip_level'] = $skipLevel;
                        $loanUpdate['risk_level'] = $skipLevel;
                    }
                    $followupType = 'unreachable';
                    break;

                case 'field_visit':
                    $visitResult = $payload['visit_result'] ?: 'scheduled';
                    $visitDate = ($payload['visit_date'] ?: now()->toDateString()) . ' ' . now()->format('H:i:s');
                    $loanUpdate['field_visit_required'] = in_array($visitResult, ['scheduled', 'customer_not_home'], true) ? 1 : 0;
                    $loanUpdate['last_contact_result'] = $visitResult;
                    if ($visitResult === 'scheduled') {
                        $loanUpdate['collection_status'] = 'field_visit_required';
                    } elseif ($visitResult === 'promised_payment') {
                        $loanUpdate['collection_status'] = 'ptp';
                    }
                    if ($schema->hasTable('loan_collection_visits')) {
                        $vCols = $schema->getColumnListing('loan_collection_visits');
                        DB::connection($conn)->table('loan_collection_visits')->insert(array_intersect_key([
                            'loan_id' => $loan,
                            'customer_id' => (int) ($loanRow->customer_id ?? 0),
                            'collector_id' => auth()->id(),
                            'collector_name_snapshot' => $staffName,
                            'result' => $visitResult,
                            'status' => $visitResult === 'scheduled' ? 'scheduled' : 'completed',
                            'note' => $note ?: null,
                            'visited_at' => $visitDate,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ], array_flip($vCols)));
                    }
                    $followupType = 'field_visit';
                    break;

                case 'escalate':
                    if (! empty($payload['collection_status'])) {
                        $loanUpdate['collection_status'] = $payload['collection_status'];
                        if ($payload['collection_status'] === 'legal' && ! empty($payload['stage_detail'])) {
                            $loanUpdate['legal_stage'] = $payload['stage_detail'];
                        }
                        if ($payload['collection_status'] === 'repossession') {
                            $loanUpdate['repossession_status'] = $payload['stage_detail'] ?: 'pending';
                            $loanUpdate['repossession_date'] = now()->toDateString();
                            $loanUpdate['repossession_reason'] = $note ?: null;
                        }
                        if ($payload['collection_status'] === 'blacklisted') {
                            $loanUpdate['blacklisted_at'] = now();
                        }
                    }
                    if (! empty($payload['risk_level'])) {
                        $loanUpdate['risk_level'] = $payload['risk_level'];
                    }
                    if ((! empty($payload['blacklist_customer']) || ($payload['collection_status'] ?? '') === 'blacklisted')
                        && ! empty($loanRow->customer_id)
                        && $schema->hasTable('loan_customers')) {
                        $cCols = $schema->getColumnListing('loan_customers');
                        DB::connection($conn)->table('loan_customers')
                            ->where('id', (int) $loanRow->customer_id)
                            ->update(array_intersect_key([
                                'blacklist_status' => 1,
                                'blacklist_reason' => $note ?: ('Escalated from loan ' . ($loanRow->loan_number ?? ('#' . $loan))),
                                'blacklist_date' => now(),
                                'blacklist_by' => auth()->id(),
                                'updated_at' => now(),
                            ], array_flip($cCols)));
                    }
                    $followupType = 'escalation';
                    break;
            }

            DB::connection($conn)->table('loans')
                ->where('id', $loan)
                ->update(array_intersect_key($loanUpdate, array_flip($cols)));

            if ($schema->hasTable('loan_customer_followups')) {
                $fCols = $schema->getColumnListing('loan_customer_followups');
                DB::connection($conn)->table('loan_customer_followups')->insert(array_intersect_key([
                    'customer_id' => (int) ($loanRow->customer_id ?? 0),
                    'loan_id' => $loan,
                    'follow_up_date' => $followupDate,
                    'follow_up_type' => $followupType,
                    'status' => $payload['action_type'] === 'contacted_ptp' ? 'pending' : 'completed',
                    'assigned_staff_id' => auth()->id(),
                    'assigned_staff_name_snapshot' => $staffName,
                    'note' => $note ?: str_replace('_', ' ', ucfirst($payload['action_type'])),
                    'created_at' => now(),
                    'updated_at' => now(),
                ], array_flip($fCols)));
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Collection action recorded successfully.',
        ]);
    }
}

