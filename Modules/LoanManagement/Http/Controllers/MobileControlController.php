<?php

namespace Modules\LoanManagement\Http\Controllers;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\LoanManagement\Entities\LoanChatThread;
use Modules\LoanManagement\Entities\LoanCustomer;
use Modules\LoanManagement\Entities\LoanDeviceSession;
use Modules\LoanManagement\Services\BusinessSettingsService;
use Modules\LoanManagement\Services\LoanChatService;
use Modules\LoanManagement\Services\LoanNotificationService;
use Modules\LoanManagement\Services\MobileDeviceSessionService;

class MobileControlController extends Controller
{
    public function __construct(
        protected MobileDeviceSessionService $sessions,
        protected LoanNotificationService $notifications,
        protected LoanChatService $chatService,
    ) {
    }

    public function index(Request $request)
    {
        $config = BusinessSettingsService::mobileControlConfig();
        $statusFilter = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));
        $activeTab = trim((string) $request->query('tab', 'version'));

        $customers = collect();
        try {
            $customers = LoanCustomer::query()
                ->orderByDesc('id')
                ->limit(300)
                ->get(['id', 'customer_code', 'name', 'khmer_name', 'phone']);
        } catch (\Throwable $e) {
            $customers = collect();
        }

        $hasSessionsTable = $this->hasSessionsTable();
        $deviceSessions = collect();
        $counts = [
            'pending' => 0,
            'approved' => 0,
            'terminated' => 0,
            'total' => 0,
        ];

        if ($hasSessionsTable) {
            $base = LoanDeviceSession::query();
            $counts['pending'] = (clone $base)->where('approval_status', 'pending')->count();
            $counts['approved'] = (clone $base)->where('approval_status', 'approved')->count();
            $counts['terminated'] = (clone $base)->whereIn('approval_status', ['terminated', 'rejected'])->count();
            $counts['total'] = (clone $base)->count();

            $query = LoanDeviceSession::query();
            if ($statusFilter !== '') {
                $query->where('approval_status', $statusFilter);
            }
            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('user_name', 'like', "%{$search}%")
                        ->orWhere('user_phone', 'like', "%{$search}%")
                        ->orWhere('device_name', 'like', "%{$search}%")
                        ->orWhere('device_id', 'like', "%{$search}%");
                });
            }

            $deviceSessions = $query
                ->orderByRaw("CASE WHEN approval_status = 'pending' THEN 0 WHEN approval_status = 'approved' THEN 1 ELSE 2 END")
                ->orderByDesc('last_active_at')
                ->orderByDesc('id')
                ->limit(150)
                ->get();
        }

        $recentAlerts = collect();
        try {
            if (Schema::connection('mysql_loan')->hasTable('loan_notifications')) {
                $recentAlerts = DB::connection('mysql_loan')
                    ->table('loan_notifications')
                    ->where('category', 'admin_alert')
                    ->orderByDesc('id')
                    ->limit(15)
                    ->get();
            }
        } catch (\Throwable $e) {
            $recentAlerts = collect();
        }

        $pushStatus = LoanNotificationService::pushConfigurationStatus();

        return view('loanmanagement::mobile_control.index', compact(
            'config',
            'customers',
            'hasSessionsTable',
            'deviceSessions',
            'counts',
            'statusFilter',
            'search',
            'activeTab',
            'recentAlerts',
            'pushStatus'
        ));
    }

    public function updateVersionSettings(Request $request)
    {
        $validated = $request->validate([
            'mobile_latest_version' => ['required', 'string', 'max:32'],
            'mobile_min_version' => ['required', 'string', 'max:32'],
            'mobile_update_url' => ['nullable', 'string', 'max:500'],
            'mobile_update_message' => ['nullable', 'string', 'max:1000'],
        ]);

        BusinessSettingsService::save([
            'mobile_latest_version' => trim((string) $validated['mobile_latest_version']),
            'mobile_min_version' => trim((string) $validated['mobile_min_version']),
            'mobile_force_update' => $request->boolean('mobile_force_update'),
            'mobile_maintenance_mode' => $request->boolean('mobile_maintenance_mode'),
            'mobile_require_login_approval' => $request->boolean('mobile_require_login_approval'),
            'mobile_update_url' => trim((string) ($validated['mobile_update_url'] ?? '')),
            'mobile_update_message' => trim((string) ($validated['mobile_update_message'] ?? '')),
        ]);

        return redirect()
            ->route('loan-management.mobile-control.index', ['tab' => 'version'])
            ->with('status', 'Mobile app version & security controls updated successfully.');
    }

    public function sendAlert(Request $request)
    {
        $validated = $request->validate([
            'target_scope' => ['required', 'in:all_customers,specific_customer,all_staff'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'severity' => ['required', 'in:info,warning,urgent,promo'],
            'title' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $scope = $validated['target_scope'];
        $severity = $validated['severity'];
        $title = trim((string) $validated['title']);
        $message = trim((string) $validated['message']);
        $payloadData = [
            'is_alert' => true,
            'severity' => $severity,
            'sent_by' => (int) auth()->id(),
            'sent_at' => now()->toIso8601String(),
        ];

        $sentCount = 0;

        if ($scope === 'specific_customer') {
            $customerId = (int) ($validated['customer_id'] ?? 0);
            $customer = LoanCustomer::query()->find($customerId);
            if (! $customer) {
                return back()->withInput()->withErrors(['customer_id' => 'Please select a valid customer.']);
            }
            $this->notifications->notifyUser('customer', (int) $customer->id, 'admin_alert', $title, $message, $payloadData, $customer->business_id);
            $sentCount = 1;
        } elseif ($scope === 'all_customers') {
            LoanCustomer::query()
                ->select(['id', 'business_id'])
                ->chunkById(100, function ($customers) use ($title, $message, $payloadData, &$sentCount) {
                    foreach ($customers as $customer) {
                        $this->notifications->notifyUser('customer', (int) $customer->id, 'admin_alert', $title, $message, $payloadData, $customer->business_id);
                        $sentCount++;
                    }
                });
        } else {
            User::query()
                ->select(['id', 'business_id'])
                ->chunkById(100, function ($users) use ($title, $message, $payloadData, &$sentCount) {
                    foreach ($users as $staff) {
                        $this->notifications->notifyUser('staff', (int) $staff->id, 'admin_alert', $title, $message, $payloadData, $staff->business_id);
                        $sentCount++;
                    }
                });
        }

        return redirect()
            ->route('loan-management.mobile-control.index', ['tab' => 'alerts'])
            ->with('status', "Alert notification sent to {$sentCount} recipient(s).");
    }

    public function sendLiveChat(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'min:1'],
            'loan_id' => ['nullable', 'integer', 'min:1'],
            'subject' => ['nullable', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        $customer = LoanCustomer::query()->findOrFail((int) $validated['customer_id']);
        $staffId = (int) auth()->id();
        $loanId = ! empty($validated['loan_id']) ? (int) $validated['loan_id'] : null;
        $text = trim((string) $validated['message']);
        $subject = trim((string) ($validated['subject'] ?? ''));

        $threadQuery = LoanChatThread::query()
            ->where('type', 'customer_staff')
            ->where('customer_id', (int) $customer->id)
            ->where('status', '!=', 'closed');

        if ($loanId !== null) {
            $threadQuery->where('loan_id', $loanId);
        }

        $thread = $threadQuery->orderByDesc('last_message_at')->orderByDesc('id')->first();
        if (! $thread) {
            $thread = $this->chatService->createThread([
                'customer_id' => (int) $customer->id,
                'staff_id' => $staffId,
                'loan_id' => $loanId,
                'subject' => $subject !== '' ? $subject : 'Customer Support Chat',
                'type' => 'customer_staff',
                'status' => 'open',
                'created_by_type' => 'staff',
                'created_by_id' => $staffId,
            ]);
        } else {
            $this->chatService->addParticipant($thread, 'staff', $staffId, auth()->user()?->name);
        }

        $withAlert = $request->boolean('with_alert', true);
        $this->chatService->sendTextMessage($thread, 'staff', $staffId, $text, [
            'source' => 'mobile_control_admin',
            'with_alert' => $withAlert,
        ]);

        return redirect()
            ->route('loan-management.mobile-control.index', ['tab' => 'chat'])
            ->with('status', 'Live chat message + notification sent to '.($customer->full_name ?: $customer->name)." (Thread #{$thread->id}).");
    }

    public function approveDevice(int $session)
    {
        $record = $this->sessions->approveSession($session, (int) auth()->id());
        if (! $record) {
            return back()->withErrors(['device' => 'Device session not found.']);
        }

        return redirect()
            ->route('loan-management.mobile-control.index', ['tab' => 'devices'])
            ->with('status', 'Approved login for '.($record->user_name ?: $record->device_id).'.');
    }

    public function rejectDevice(Request $request, int $session)
    {
        $reason = trim((string) $request->input('reason', ''));
        $record = $this->sessions->rejectSession($session, (int) auth()->id(), $reason !== '' ? $reason : null);
        if (! $record) {
            return back()->withErrors(['device' => 'Device session not found.']);
        }

        return redirect()
            ->route('loan-management.mobile-control.index', ['tab' => 'devices'])
            ->with('status', 'Rejected login request for '.($record->user_name ?: $record->device_id).'.');
    }

    public function terminateDevice(Request $request, int $session)
    {
        $reason = trim((string) $request->input('reason', ''));
        $record = $this->sessions->terminateSession($session, (int) auth()->id(), $reason !== '' ? $reason : null);
        if (! $record) {
            return back()->withErrors(['device' => 'Device session not found.']);
        }

        return redirect()
            ->route('loan-management.mobile-control.index', ['tab' => 'devices'])
            ->with('status', 'Terminated active session for '.($record->user_name ?: $record->device_id).'.');
    }

    protected function hasSessionsTable(): bool
    {
        try {
            return Schema::connection('mysql_loan')->hasTable('loan_device_sessions');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
