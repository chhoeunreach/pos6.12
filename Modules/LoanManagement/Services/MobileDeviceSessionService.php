<?php

namespace Modules\LoanManagement\Services;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\LoanManagement\Entities\LoanCustomer;
use Modules\LoanManagement\Entities\LoanDeviceSession;

class MobileDeviceSessionService
{
    public function __construct(
        protected LoanNotificationService $notifications,
    ) {
    }

    public function evaluateAppAccess(?string $appVersion, ?int $businessId = null): array
    {
        $config = BusinessSettingsService::mobileControlConfig($businessId);
        $currentVersion = $this->cleanVersion($appVersion);
        $minVersion = $this->cleanVersion($config['mobile_min_version'] ?? '1.0.0') ?: '1.0.0';
        $latestVersion = $this->cleanVersion($config['mobile_latest_version'] ?? '1.0.0') ?: '1.0.0';

        $maintenanceMode = (bool) ($config['mobile_maintenance_mode'] ?? false);
        $forceFlag = (bool) ($config['mobile_force_update'] ?? false);
        $belowMin = $currentVersion !== null && version_compare($currentVersion, $minVersion, '<');
        $belowLatest = $currentVersion !== null && version_compare($currentVersion, $latestVersion, '<');
        $updateRequired = ! $maintenanceMode && ($forceFlag || $belowMin);

        return [
            'module' => 'LoanManagement',
            'version' => $latestVersion,
            'min_flutter_version' => $minVersion,
            'latest_version' => $latestVersion,
            'min_version' => $minVersion,
            'current_version' => $currentVersion,
            'force_update' => $forceFlag,
            'update_required' => $updateRequired,
            'optional_update_available' => ! $maintenanceMode && ! $updateRequired && $belowLatest,
            'maintenance_mode' => $maintenanceMode,
            'update_message' => (string) ($config['mobile_update_message'] ?? ''),
            'update_url' => (string) ($config['mobile_update_url'] ?? ''),
            'require_login_approval' => (bool) ($config['mobile_require_login_approval'] ?? false),
        ];
    }

    public function handleLogin($actor, string $userType, Request $request, array $userPayload): array
    {
        $businessId = (int) ($actor->business_id ?? 0) ?: null;
        $deviceId = $this->resolveDeviceId($request, $userType, (int) $actor->id);
        $deviceName = $this->resolveDeviceName($request);
        $platform = $this->resolvePlatform($request);
        $appVersion = $this->cleanVersion((string) ($request->input('app_version') ?: $request->header('X-App-Version')));
        $config = BusinessSettingsService::mobileControlConfig($businessId);
        $requireApproval = (bool) ($config['mobile_require_login_approval'] ?? false);

        if (! $this->hasSessionsTable()) {
            $issued = $this->issueActorToken($actor, $deviceName);

            return [
                'status' => 'authenticated',
                'requires_approval' => false,
                'token' => $issued['token'],
                'token_id' => $issued['token_id'],
                'device_id' => $deviceId,
                'session_id' => null,
                'user' => $userPayload,
            ];
        }

        $existing = LoanDeviceSession::query()
            ->where('user_type', $userType)
            ->where('user_id', (int) $actor->id)
            ->where('device_id', $deviceId)
            ->orderByDesc('id')
            ->first();

        $alreadyAdminApproved = $existing
            && $existing->approval_status === 'approved'
            && $existing->approved_by !== null
            && $existing->terminated_at === null;

        if ($requireApproval && ! $alreadyAdminApproved) {
            $approvalCode = Str::random(48);
            $session = LoanDeviceSession::query()->updateOrCreate(
                [
                    'user_type' => $userType,
                    'user_id' => (int) $actor->id,
                    'device_id' => $deviceId,
                ],
                [
                    'business_id' => $businessId,
                    'user_name' => $this->resolveActorName($actor),
                    'user_phone' => $this->resolveActorPhone($actor),
                    'device_name' => $deviceName,
                    'platform' => $platform,
                    'app_version' => $appVersion,
                    'ip_address' => $request->ip(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                    'token_id' => null,
                    'approval_code' => $approvalCode,
                    'approval_status' => 'pending',
                    'approved_by' => null,
                    'approved_at' => null,
                    'terminated_by' => null,
                    'terminated_at' => null,
                    'termination_reason' => null,
                    'last_active_at' => now(),
                ]
            );

            return [
                'status' => 'pending_approval',
                'requires_approval' => true,
                'session_id' => (int) $session->id,
                'approval_code' => $approvalCode,
                'device_id' => $deviceId,
                'approval_status' => 'pending',
                'message' => 'This device login requires administrator approval.',
                'user' => $userPayload,
            ];
        }

        if ($existing && ! empty($existing->token_id)) {
            $this->revokeTokenById((string) $existing->token_id);
        }

        $issued = $this->issueActorToken($actor, $deviceName);

        $session = LoanDeviceSession::query()->updateOrCreate(
            [
                'user_type' => $userType,
                'user_id' => (int) $actor->id,
                'device_id' => $deviceId,
            ],
            [
                'business_id' => $businessId,
                'user_name' => $this->resolveActorName($actor),
                'user_phone' => $this->resolveActorPhone($actor),
                'device_name' => $deviceName,
                'platform' => $platform,
                'app_version' => $appVersion,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'token_id' => $issued['token_id'],
                'approval_code' => null,
                'approval_status' => 'approved',
                'approved_by' => $existing?->approved_by,
                'approved_at' => $existing?->approved_at ?? now(),
                'terminated_by' => null,
                'terminated_at' => null,
                'termination_reason' => null,
                'last_active_at' => now(),
            ]
        );

        return [
            'status' => 'authenticated',
            'requires_approval' => false,
            'token' => $issued['token'],
            'token_id' => $issued['token_id'],
            'device_id' => $deviceId,
            'session_id' => (int) $session->id,
            'user' => $userPayload,
        ];
    }

    public function formatCustomerUser(LoanCustomer $customer): array
    {
        return [
            'id' => (int) $customer->id,
            'customer_code' => (string) ($customer->customer_code ?? ''),
            'name' => (string) ($customer->name ?? ''),
            'khmer_name' => (string) ($customer->khmer_name ?? ''),
            'phone' => (string) ($customer->phone ?? ''),
            'login_phone' => (string) ($customer->login_phone ?? ''),
            'username' => (string) ($customer->username ?? ''),
            'email' => (string) ($customer->email ?? ''),
            'customer_type' => (string) ($customer->customer_type ?? ''),
            'status' => (string) ($customer->status ?? 'active'),
            'can_login' => (bool) ($customer->can_login ?? true),
            'customer_photo_url' => $customer->customer_photo_url,
        ];
    }

    public function checkPendingLogin(int $sessionId, string $approvalCode): array
    {
        if (! $this->hasSessionsTable()) {
            return ['found' => false, 'approval_status' => 'not_found'];
        }

        $session = LoanDeviceSession::query()->find($sessionId);
        if (! $session || empty($session->approval_code) || ! hash_equals((string) $session->approval_code, $approvalCode)) {
            return ['found' => false, 'approval_status' => 'not_found'];
        }

        if ($session->approval_status === 'pending') {
            return [
                'found' => true,
                'approval_status' => 'pending',
                'session_id' => (int) $session->id,
                'device_id' => $session->device_id,
            ];
        }

        if (in_array($session->approval_status, ['rejected', 'terminated'], true)) {
            return [
                'found' => true,
                'approval_status' => $session->approval_status,
                'session_id' => (int) $session->id,
                'reason' => $session->termination_reason,
            ];
        }

        $actor = $this->findActor($session->user_type, (int) $session->user_id);
        if (! $actor) {
            return ['found' => false, 'approval_status' => 'not_found'];
        }

        $issued = $this->issueActorToken($actor, $session->device_name ?: 'mobile-app');
        $session->token_id = $issued['token_id'];
        $session->approval_code = null;
        $session->last_active_at = now();
        $session->save();

        $userPayload = $session->user_type === 'customer' && $actor instanceof LoanCustomer
            ? $this->formatCustomerUser($actor)
            : $actor;

        return [
            'found' => true,
            'approval_status' => 'approved',
            'session_id' => (int) $session->id,
            'device_id' => $session->device_id,
            'user_type' => $session->user_type,
            'token' => $issued['token'],
            'user' => $userPayload,
        ];
    }

    public function approveSession(int $sessionId, ?int $adminId = null): ?LoanDeviceSession
    {
        $session = LoanDeviceSession::query()->find($sessionId);
        if (! $session) {
            return null;
        }

        $session->approval_status = 'approved';
        $session->approved_by = $adminId;
        $session->approved_at = now();
        $session->terminated_by = null;
        $session->terminated_at = null;
        $session->termination_reason = null;
        if (empty($session->approval_code)) {
            $session->approval_code = Str::random(48);
        }
        $session->save();

        $this->notifyDeviceOwner(
            $session,
            'Device login approved',
            'Your login on '.($session->device_name ?: 'your device').' was approved by administrator.',
            'device_approved'
        );

        return $session;
    }

    public function rejectSession(int $sessionId, ?int $adminId = null, ?string $reason = null): ?LoanDeviceSession
    {
        return $this->endSession($sessionId, 'rejected', $adminId, $reason ?: 'Login rejected by administrator');
    }

    public function terminateSession(int $sessionId, ?int $adminId = null, ?string $reason = null): ?LoanDeviceSession
    {
        return $this->endSession($sessionId, 'terminated', $adminId, $reason ?: 'Session terminated by administrator');
    }

    public function pingSession(Request $request, string $userType, int $userId): array
    {
        if (! $this->hasSessionsTable()) {
            return ['active' => true, 'approval_status' => 'approved'];
        }

        $tokenId = $this->extractCurrentTokenId($request);
        $deviceId = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id') ?: ''));
        $appVersion = $this->cleanVersion((string) ($request->input('app_version') ?: $request->header('X-App-Version')));

        $query = LoanDeviceSession::query()
            ->where('user_type', $userType)
            ->where('user_id', $userId);

        if (! empty($tokenId)) {
            $session = (clone $query)->where('token_id', $tokenId)->orderByDesc('id')->first();
        } elseif ($deviceId !== '') {
            $session = (clone $query)->where('device_id', $deviceId)->orderByDesc('id')->first();
        } else {
            $session = null;
        }

        if ($session && in_array($session->approval_status, ['terminated', 'rejected'], true)) {
            return [
                'active' => false,
                'approval_status' => $session->approval_status,
                'reason' => $session->termination_reason ?: 'Device session terminated',
            ];
        }

        if ($session) {
            $session->last_active_at = now();
            if ($appVersion !== null) {
                $session->app_version = $appVersion;
            }
            $session->ip_address = $request->ip();
            $session->save();
        }

        return [
            'active' => true,
            'approval_status' => $session?->approval_status ?? 'approved',
            'session_id' => $session?->id,
        ];
    }

    public function revokeByRequest(Request $request): void
    {
        if (! $this->hasSessionsTable()) {
            return;
        }

        $tokenId = $this->extractCurrentTokenId($request);
        if (! empty($tokenId)) {
            LoanDeviceSession::query()
                ->where('token_id', $tokenId)
                ->update([
                    'token_id' => null,
                    'last_active_at' => now(),
                ]);
        }
    }

    protected function endSession(int $sessionId, string $status, ?int $adminId, ?string $reason): ?LoanDeviceSession
    {
        $session = LoanDeviceSession::query()->find($sessionId);
        if (! $session) {
            return null;
        }

        if (! empty($session->token_id)) {
            $this->revokeTokenById((string) $session->token_id);
        }

        $session->approval_status = $status;
        $session->terminated_by = $adminId;
        $session->terminated_at = now();
        $session->termination_reason = Str::limit((string) $reason, 250, '');
        $session->token_id = null;
        $session->save();

        if (! empty($session->device_id)) {
            $this->notifications->deactivateToken($session->user_type, (int) $session->user_id);
        }

        $this->notifyDeviceOwner(
            $session,
            $status === 'rejected' ? 'Login request rejected' : 'Device session terminated',
            $session->termination_reason ?: 'Your device session was ended by administrator.',
            $status === 'rejected' ? 'device_rejected' : 'device_terminated'
        );

        return $session;
    }

    protected function notifyDeviceOwner(LoanDeviceSession $session, string $title, string $body, string $eventType): void
    {
        try {
            $this->notifications->notifyUser(
                $session->user_type,
                (int) $session->user_id,
                'system',
                $title,
                $body,
                [
                    'event' => $eventType,
                    'session_id' => (int) $session->id,
                    'device_id' => $session->device_id,
                    'is_alert' => true,
                    'severity' => $eventType === 'device_approved' ? 'info' : 'warning',
                ],
                $session->business_id
            );
        } catch (\Throwable $e) {
            // Best-effort notification.
        }
    }

    protected function issueActorToken($actor, string $deviceName): array
    {
        if (! method_exists($actor, 'createToken')) {
            return ['token' => null, 'token_id' => null];
        }

        $tokenResult = $actor->createToken($deviceName);
        $token = $tokenResult->accessToken ?? ($tokenResult->plainTextToken ?? null);
        $tokenId = $tokenResult->token->id ?? ($tokenResult->token?->getKey());

        return [
            'token' => $token,
            'token_id' => $tokenId ? (string) $tokenId : null,
        ];
    }

    protected function revokeTokenById(string $tokenId): void
    {
        if ($tokenId === '') {
            return;
        }

        try {
            if (Schema::hasTable('oauth_access_tokens')) {
                DB::table('oauth_access_tokens')
                    ->where('id', $tokenId)
                    ->update(['revoked' => true]);
            }
        } catch (\Throwable $e) {
            // Ignore when passport tables are unavailable in lightweight test environments.
        }
    }

    protected function extractCurrentTokenId(Request $request): ?string
    {
        try {
            $user = $request->user();
            if ($user && method_exists($user, 'token')) {
                $token = $user->token();
                if ($token && ! empty($token->id)) {
                    return (string) $token->id;
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    protected function findActor(string $userType, int $userId)
    {
        if ($userType === 'customer') {
            return LoanCustomer::query()->find($userId);
        }

        return User::query()->find($userId);
    }

    protected function resolveDeviceId(Request $request, string $userType, int $userId): string
    {
        $raw = trim((string) ($request->input('device_id') ?: $request->header('X-Device-Id') ?: ''));
        if ($raw !== '') {
            return Str::limit($raw, 128, '');
        }

        return substr(sha1($userType.'|'.$userId.'|'.($request->ip() ?? '').'|'.($request->userAgent() ?? '')), 0, 32);
    }

    protected function resolveDeviceName(Request $request): string
    {
        $raw = trim((string) ($request->input('device_name') ?: $request->header('X-Device-Name') ?: ''));

        return $raw !== '' ? Str::limit($raw, 180, '') : 'mobile-app';
    }

    protected function resolvePlatform(Request $request): string
    {
        $raw = strtolower(trim((string) ($request->input('platform') ?: $request->header('X-Platform') ?: 'android')));

        return in_array($raw, ['android', 'ios', 'web', 'macos', 'windows', 'linux'], true) ? $raw : 'android';
    }

    protected function resolveActorName($actor): ?string
    {
        $full = trim((string) ($actor->full_name ?? $actor->name ?? (($actor->first_name ?? '').' '.($actor->last_name ?? ''))));

        return $full !== '' ? Str::limit($full, 180, '') : null;
    }

    protected function resolveActorPhone($actor): ?string
    {
        $phone = trim((string) ($actor->phone ?? $actor->mobile ?? $actor->email ?? ''));

        return $phone !== '' ? Str::limit($phone, 60, '') : null;
    }

    protected function cleanVersion(?string $version): ?string
    {
        $v = trim((string) $version);
        if ($v === '') {
            return null;
        }

        $v = ltrim($v, 'vV');
        if (str_contains($v, '+')) {
            $v = explode('+', $v)[0];
        }

        return preg_match('/^\d+(\.\d+){0,3}/', $v, $matches) ? $matches[0] : null;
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
