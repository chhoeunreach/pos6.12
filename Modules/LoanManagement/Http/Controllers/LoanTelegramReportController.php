<?php

namespace Modules\LoanManagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\LoanManagement\Services\Reports\LoanPortfolioReportService;
use Modules\LoanManagement\Services\Reports\LoanTelegramReportService;
use Modules\LoanManagement\Services\TelegramSettingsService;

/**
 * Telegram reports: the groups that receive reports (chat, branches, which reports), when each report is sent,
 * test / send now / preview, and the send log. A branch manager only sees and edits groups of their own branches.
 */
class LoanTelegramReportController extends Controller
{
    public function __construct(protected LoanTelegramReportService $telegram, protected LoanPortfolioReportService $reports)
    {
    }

    public function index(Request $request)
    {
        if (! $this->telegram->ready()) {
            return view('loanmanagement::reports.telegram_setup', [
                'canInstall' => $this->can('loan_management.telegram_reports.manage|loan_management.setting'),
                'isKhmer' => session('user.language', config('app.locale')) === 'km',
            ]);
        }
        $allowed = $this->reports->allowedBranchIds($request->user());
        $groups = $this->visibleGroups($allowed);

        return view('loanmanagement::reports.telegram_reports', [
            'groups' => $groups,
            'schedules' => $this->telegram->schedules(),
            'logs' => $this->telegram->logs(50, $allowed),
            'branches' => $this->reports->branches($allowed),
            'allBranches' => $allowed === null,
            'types' => LoanTelegramReportService::TYPES,
            'botReady' => TelegramSettingsService::botToken() !== '',
            'botUsername' => TelegramSettingsService::botUsername(),
            'canManage' => $this->can('loan_management.telegram_reports.manage|loan_management.setting'),
            'canSend' => $this->can('loan_management.telegram_reports.send|loan_management.telegram_reports.manage|loan_management.setting'),
            'isKhmer' => session('user.language', config('app.locale')) === 'km',
        ]);
    }

    /** Creates the Telegram report tables (the module's migrations are not run by a plain php artisan migrate). */
    public function install()
    {
        if (! $this->telegram->ready()) {
            $file = '2026_12_09_000001_create_loan_report_telegram_tables.php';
            $dir = is_dir(module_path('LoanManagement', 'Database/Migrations')) ? 'Database/Migrations' : 'Database/migrations';
            try {
                \Illuminate\Support\Facades\Artisan::call('migrate', [
                    '--database' => 'mysql_loan', '--path' => [module_path('LoanManagement', $dir.'/'.$file)],
                    '--realpath' => true, '--force' => true,
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Loan Telegram reports install failed', ['error' => $e->getMessage()]);

                return redirect()->route('loan-management.reports.telegram')->with('status', ['success' => 0, 'msg' => 'Install failed: '.$e->getMessage()]);
            }
        }

        return redirect()->route('loan-management.reports.telegram')->with('status', ['success' => 1, 'msg' => 'Telegram reports installed']);
    }

    public function storeGroup(Request $request)
    {
        $data = $this->validatedGroup($request);
        $id = DB::connection('mysql_loan')->table('loan_report_telegram_groups')->insertGetId(array_merge($data, [
            'created_by' => auth()->id(), 'updated_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
        ]));

        return response()->json(['success' => true, 'msg' => 'Saved', 'group' => $this->present($this->telegram->group($id))]);
    }

    public function updateGroup(Request $request, int $id)
    {
        $this->visibleGroup($request, $id);
        $data = $this->validatedGroup($request);
        DB::connection('mysql_loan')->table('loan_report_telegram_groups')->where('id', $id)->update(array_merge($data, [
            'updated_by' => auth()->id(), 'updated_at' => now(),
        ]));

        return response()->json(['success' => true, 'msg' => 'Saved', 'group' => $this->present($this->telegram->group($id))]);
    }

    public function toggleGroup(Request $request, int $id)
    {
        $group = $this->visibleGroup($request, $id);
        DB::connection('mysql_loan')->table('loan_report_telegram_groups')->where('id', $id)->update([
            'is_active' => (int) $group->is_active ? 0 : 1, 'updated_by' => auth()->id(), 'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'group' => $this->present($this->telegram->group($id))]);
    }

    public function destroyGroup(Request $request, int $id)
    {
        $this->visibleGroup($request, $id);
        DB::connection('mysql_loan')->table('loan_report_telegram_groups')->where('id', $id)->delete();

        return response()->json(['success' => true, 'msg' => 'Deleted']);
    }

    public function testGroup(Request $request, int $id)
    {
        $group = $this->visibleGroup($request, $id);
        $res = $this->telegram->sendTest($group, auth()->id());

        return response()->json(['success' => $res['ok'], 'msg' => $res['ok'] ? 'Test message sent' : $res['error'], 'group' => $this->present($this->telegram->group($id))]);
    }

    /** Sends one report now, to one group or to every group (that the user sees) which receives it. */
    public function sendNow(Request $request)
    {
        $request->validate([
            'type' => ['required', Rule::in(LoanTelegramReportService::TYPES)],
            'date' => ['nullable', 'string', 'max:10', 'regex:/^\d{4}(-\d{2}(-\d{2})?)?$/'],
            'group_id' => ['nullable', 'integer'],
        ]);
        $type = (string) $request->input('type');
        $range = $this->range($type, $request->input('date'));
        $allowed = $this->reports->allowedBranchIds($request->user());

        if ($request->filled('group_id')) {
            $groups = [$this->visibleGroup($request, (int) $request->input('group_id'))];
        } else {
            $groups = array_filter($this->visibleGroups($allowed), fn ($g) => (int) $g->is_active && in_array($type, $g->report_types, true));
        }
        if (! $groups) {
            return response()->json(['success' => false, 'msg' => 'No active group receives this report. Tick it in a group first.'], 422);
        }

        @set_time_limit(600);
        $sent = 0;
        $errors = [];
        foreach ($groups as $group) {
            $r = $this->telegram->sendToGroup($group, $type, $range, 'manual', auth()->id());
            if ($r['ok']) {
                $sent++;
            } else {
                $errors[] = $group->name.': '.$r['error'];
            }
        }
        $this->telegram->cleanup();

        return response()->json([
            'success' => ! $errors,
            'msg' => LoanTelegramReportService::typeLabel($type).' '.$range['label'].": sent {$sent}/".count($groups).($errors ? ' — '.implode(' | ', $errors) : ''),
            'sent' => $sent,
            'failed' => count($errors),
        ], $errors && ! $sent ? 422 : 200);
    }

    /** The message a report would send (JSON), or its PDF (?pdf=1). Nothing is sent. */
    public function preview(Request $request)
    {
        $request->validate([
            'type' => ['required', Rule::in(LoanTelegramReportService::TYPES)],
            'date' => ['nullable', 'string', 'max:10', 'regex:/^\d{4}(-\d{2}(-\d{2})?)?$/'],
            'group_id' => ['nullable', 'integer'],
        ]);
        $type = (string) $request->input('type');
        $range = $this->range($type, $request->input('date'));
        if ($request->filled('group_id')) {
            $branchIds = $this->telegram->groupBranchIds($this->visibleGroup($request, (int) $request->input('group_id')));
        } else {
            $branchIds = array_keys($this->reports->branches($this->reports->allowedBranchIds($request->user())));
        }

        @set_time_limit(300);
        $data = $this->telegram->reportData($type, $range, $branchIds);
        if ($request->boolean('pdf')) {
            $path = $this->telegram->pdf($type, $data, $branchIds);

            return response()->download($path, $this->telegram->pdfName($type, $range), ['Content-Type' => 'application/pdf'])->deleteFileAfterSend(true);
        }

        return response()->json(['success' => true, 'message' => $this->telegram->message($type, $data, $branchIds), 'label' => $range['label']]);
    }

    public function saveSchedules(Request $request)
    {
        // Schedules apply to every group, so only someone who sees every branch may change them.
        abort_unless($this->reports->allowedBranchIds($request->user()) === null, 403, 'Only head office can change the report schedule.');
        $request->validate([
            'schedules' => ['required', 'array'],
            'schedules.*.send_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'schedules.*.weekday' => ['nullable', 'integer', 'between:1,7'],
            'schedules.*.day_of_month' => ['nullable', 'integer', 'between:1,28'],
            'schedules.*.covers' => ['nullable', Rule::in(['today', 'yesterday'])],
        ]);

        $now = now();
        $table = DB::connection('mysql_loan')->table('loan_report_telegram_schedules');
        foreach (LoanTelegramReportService::TYPES as $type) {
            $in = (array) $request->input("schedules.{$type}", []);
            if (! $in) {
                continue;
            }
            $row = [
                'is_enabled' => ! empty($in['is_enabled']) ? 1 : 0,
                'send_time' => (string) $in['send_time'],
                'weekday' => $type === 'weekly' ? (int) ($in['weekday'] ?? 1) : null,
                'day_of_month' => $type === 'monthly' ? (int) ($in['day_of_month'] ?? 1) : null,
                'covers' => $type === 'daily' ? (($in['covers'] ?? 'today') === 'yesterday' ? 'yesterday' : 'today') : null,
                'updated_by' => auth()->id(),
                'updated_at' => $now,
            ];
            if ($table->clone()->where('report_type', $type)->exists()) {
                $table->clone()->where('report_type', $type)->update($row);
            } else {
                $table->clone()->insert(array_merge($row, ['report_type' => $type, 'created_at' => $now]));
            }
        }

        return response()->json(['success' => true, 'msg' => 'Schedule saved', 'schedules' => $this->telegram->schedules()]);
    }

    public function logs(Request $request)
    {
        return response()->json(['success' => true, 'logs' => $this->telegram->logs(50, $this->reports->allowedBranchIds($request->user()))]);
    }

    // ------------------------------------------------------------------

    protected function range(string $type, $date): array
    {
        try {
            return $this->telegram->manualRange($type, is_scalar($date) ? (string) $date : null);
        } catch (\InvalidArgumentException $e) {
            abort(response()->json(['success' => false, 'msg' => $e->getMessage(), 'message' => $e->getMessage()], 422));
        }
    }

    protected function validatedGroup(Request $request): array
    {
        $allowed = $this->reports->allowedBranchIds($request->user());
        $visible = array_keys($this->reports->branches($allowed));
        $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'chat_id' => ['required', 'string', 'max:64', 'regex:/^(-?\d{5,20}|@[A-Za-z][A-Za-z0-9_]{4,63})$/'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', Rule::in($visible)],
            'report_types' => ['nullable', 'array'],
            'report_types.*' => [Rule::in(LoanTelegramReportService::TYPES)],
        ], [
            'chat_id.regex' => 'Chat ID must be a number such as -1001234567890, or @channelname.',
            'branch_ids.*.in' => 'You do not have permission to use one of these branches.',
        ]);

        $branches = array_values(array_unique(array_map('intval', (array) $request->input('branch_ids', []))));
        if (! $branches && $allowed !== null) {
            abort(422, 'Choose at least one of your branches.');
        }
        sort($branches);

        return [
            'name' => trim((string) $request->input('name')),
            'chat_id' => trim((string) $request->input('chat_id')),
            'branch_ids' => $branches ? json_encode($branches) : null,
            'report_types' => json_encode(array_values(array_intersect(LoanTelegramReportService::TYPES, (array) $request->input('report_types', [])))),
            'send_pdf' => $request->boolean('send_pdf') ? 1 : 0,
            'is_active' => $request->has('is_active') ? ($request->boolean('is_active') ? 1 : 0) : 1,
        ];
    }

    /** Groups the user may see: all for head office, otherwise groups whose branches are all theirs. */
    protected function visibleGroups(?array $allowed): array
    {
        return array_values(array_filter($this->telegram->groups(), fn ($g) => $this->groupVisible($g, $allowed)));
    }

    protected function groupVisible(object $group, ?array $allowed): bool
    {
        if ($allowed === null) {
            return true;
        }

        return $group->branch_ids !== null && $group->branch_ids && ! array_diff($group->branch_ids, $allowed);
    }

    protected function visibleGroup(Request $request, int $id): object
    {
        $group = $this->telegram->group($id);
        abort_unless($group, 404);
        abort_unless($this->groupVisible($group, $this->reports->allowedBranchIds($request->user())), 403, 'You do not have permission to access this group.');

        return $group;
    }

    protected function present(?object $group): ?array
    {
        if (! $group) {
            return null;
        }

        return [
            'id' => (int) $group->id, 'name' => $group->name, 'chat_id' => $group->chat_id,
            'branch_ids' => $group->branch_ids, 'report_types' => $group->report_types,
            'send_pdf' => (bool) $group->send_pdf, 'is_active' => (bool) $group->is_active,
            'last_sent_at' => $group->last_sent_at, 'last_status' => $group->last_status, 'last_error' => $group->last_error,
        ];
    }

    protected function can(string $permissions): bool
    {
        return \Modules\LoanManagement\Helpers\LoanMenuHelper::loanUserCan($permissions);
    }
}
