<?php

namespace Modules\LoanManagement\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Entities\LoanDeviceToken;
use Modules\LoanManagement\Entities\LoanNotification;

/**
 * Handles in-app notifications, device token registration, and optional FCM / broadcast dispatch.
 */
class LoanNotificationService
{
    public function registerToken(
        string $userType,
        int $userId,
        string $fcmToken,
        ?int $businessId = null,
        ?string $deviceId = null,
        string $platform = 'android'
    ): LoanDeviceToken {
        $token = LoanDeviceToken::query()->updateOrCreate(
            [
                'user_type' => $userType,
                'user_id' => $userId,
                'fcm_token' => $fcmToken,
            ],
            [
                'business_id' => $businessId,
                'device_id' => $deviceId,
                'platform' => $platform,
                'is_active' => true,
                'last_used_at' => now(),
            ]
        );

        // A phone has one FCM token: when another person logs in on it, the
        // previous owner must stop receiving pushes there. Done after saving,
        // so a race can only leave the phone silent, never on two accounts.
        LoanDeviceToken::query()
            ->where('fcm_token', $fcmToken)
            ->where('id', '!=', $token->id)
            ->update(['is_active' => false]);

        return $token;
    }

    public function deactivateToken(string $userType, int $userId, ?string $fcmToken = null): void
    {
        $query = LoanDeviceToken::query()
            ->where('user_type', $userType)
            ->where('user_id', $userId);

        if ($fcmToken !== null && trim($fcmToken) !== '') {
            $query->where('fcm_token', trim($fcmToken));
        }

        $query->update(['is_active' => false]);
    }

    public function notifyUser(
        string $recipientType,
        int $recipientId,
        string $category,
        string $title,
        string $body,
        array $data = [],
        ?int $businessId = null,
        ?int $locationId = null
    ): ?LoanNotification {
        if ($recipientId <= 0) {
            return null;
        }

        $notification = LoanNotification::create([
            'business_id' => $businessId,
            'location_id' => $locationId,
            'recipient_type' => $recipientType,
            'recipient_id' => $recipientId,
            'category' => $category,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'is_read' => false,
        ]);

        $this->dispatchPush($recipientType, $recipientId, $notification);

        return $notification;
    }

    public function listForRecipient(string $recipientType, int $recipientId, int $limit = 50)
    {
        return LoanNotification::query()
            ->where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 200)))
            ->get();
    }

    public function unreadCount(string $recipientType, int $recipientId): int
    {
        return LoanNotification::query()
            ->where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->where('is_read', false)
            ->count();
    }

    public function markRead(string $recipientType, int $recipientId, int $notificationId): void
    {
        $item = LoanNotification::query()
            ->where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->findOrFail($notificationId);

        if (!$item->is_read) {
            $item->is_read = true;
            $item->read_at = now();
            $item->save();
        }
    }

    public function markAllRead(string $recipientType, int $recipientId): void
    {
        LoanNotification::query()
            ->where('recipient_type', $recipientType)
            ->where('recipient_id', $recipientId)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
    }

    public static function pushConfigurationStatus(): array
    {
        $v1Creds = self::resolveServiceAccount();
        $legacyKey = (string) config('services.fcm.server_key', env('FCM_SERVER_KEY', ''));
        $registeredDevices = 0;

        try {
            if (Schema::connection('mysql_loan')->hasTable('loan_device_tokens')) {
                $registeredDevices = (int) LoanDeviceToken::query()->where('is_active', true)->count();
            }
        } catch (\Throwable $e) {
            $registeredDevices = 0;
        }

        if ($v1Creds !== null) {
            $mode = 'fcm_v1';
        } elseif ($legacyKey !== '') {
            $mode = 'fcm_legacy';
        } else {
            $mode = 'in_app_polling';
        }

        return [
            'mode' => $mode,
            'fcm_v1_ready' => $v1Creds !== null,
            'project_id' => $v1Creds['project_id'] ?? null,
            'legacy_key_set' => $legacyKey !== '',
            'registered_devices' => $registeredDevices,
        ];
    }

    protected function dispatchPush(string $recipientType, int $recipientId, LoanNotification $notification): void
    {
        try {
            $tokens = LoanDeviceToken::query()
                ->where('user_type', $recipientType)
                ->where('user_id', $recipientId)
                ->where('is_active', true)
                ->pluck('fcm_token')
                ->filter()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return;
        }

        if (empty($tokens)) {
            return;
        }

        $dataPayload = [];
        foreach (array_merge($notification->data ?? [], [
            'notification_id' => $notification->id,
            'category' => $notification->category,
        ]) as $k => $v) {
            if (is_bool($v)) {
                $dataPayload[$k] = $v ? 'true' : 'false';
            } elseif (is_scalar($v)) {
                $dataPayload[$k] = (string) $v;
            } elseif ($v !== null) {
                $dataPayload[$k] = json_encode($v, JSON_UNESCAPED_UNICODE);
            }
        }

        $serviceAccount = self::resolveServiceAccount();
        if ($serviceAccount !== null) {
            $sentAny = $this->sendViaFcmV1($serviceAccount, $tokens, $notification, $dataPayload);
            if ($sentAny) {
                $notification->pushed_at = now();
                $notification->save();

                return;
            }
        }

        $serverKey = (string) config('services.fcm.server_key', env('FCM_SERVER_KEY', ''));
        if ($serverKey === '') {
            return;
        }

        try {
            Http::timeout(5)->withHeaders([
                'Authorization' => 'key=' . $serverKey,
                'Content-Type' => 'application/json',
            ])->post('https://fcm.googleapis.com/fcm/send', [
                'registration_ids' => $tokens,
                'priority' => 'high',
                'notification' => [
                    'title' => $notification->title,
                    'body' => $notification->body,
                ],
                'data' => $dataPayload,
            ]);

            $notification->pushed_at = now();
            $notification->save();
        } catch (\Throwable $e) {
            Log::warning('FCM push failed: ' . $e->getMessage());
        }
    }

    protected static function resolveServiceAccount(): ?array
    {
        $configured = (string) config('services.fcm.credentials', env('FIREBASE_CREDENTIALS', ''));
        $candidates = array_filter([
            $configured,
            storage_path('app/firebase-service-account.json'),
            storage_path('app/firebase/service-account.json'),
        ]);

        foreach ($candidates as $path) {
            if (! is_file($path)) {
                continue;
            }
            $decoded = json_decode((string) file_get_contents($path), true);
            if (
                is_array($decoded)
                && ! empty($decoded['project_id'])
                && ! empty($decoded['client_email'])
                && ! empty($decoded['private_key'])
            ) {
                return $decoded;
            }
        }

        return null;
    }

    protected function sendViaFcmV1(
        array $serviceAccount,
        array $tokens,
        LoanNotification $notification,
        array $dataPayload
    ): bool {
        $accessToken = $this->fetchGoogleAccessToken($serviceAccount);
        if (! $accessToken) {
            return false;
        }

        $endpoint = 'https://fcm.googleapis.com/v1/projects/' . $serviceAccount['project_id'] . '/messages:send';
        $sentAny = false;

        foreach ($tokens as $token) {
            try {
                $response = Http::timeout(6)
                    ->withToken($accessToken)
                    ->post($endpoint, [
                        'message' => [
                            'token' => $token,
                            'notification' => [
                                'title' => (string) $notification->title,
                                'body' => (string) $notification->body,
                            ],
                            'data' => $dataPayload,
                            'android' => [
                                'priority' => 'HIGH',
                                'notification' => [
                                    'sound' => 'default',
                                    'channel_id' => 'kneayerng_alerts',
                                ],
                            ],
                            'apns' => [
                                'payload' => [
                                    'aps' => ['sound' => 'default'],
                                ],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $sentAny = true;
                } elseif ($response->status() === 404 || str_contains($response->body(), 'UNREGISTERED')) {
                    LoanDeviceToken::query()->where('fcm_token', $token)->update(['is_active' => false]);
                }
            } catch (\Throwable $e) {
                Log::warning('FCM HTTP v1 send error: ' . $e->getMessage());
            }
        }

        return $sentAny;
    }

    protected function fetchGoogleAccessToken(array $serviceAccount): ?string
    {
        $cacheKey = 'fcm_v1_oauth_token_' . md5((string) $serviceAccount['client_email']);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($serviceAccount) {
            $now = time();
            $header = rtrim(strtr(base64_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])), '+/', '-_'), '=');
            $claim = rtrim(strtr(base64_encode(json_encode([
                'iss' => $serviceAccount['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ])), '+/', '-_'), '=');

            $unsigned = $header . '.' . $claim;
            $signature = '';
            $ok = openssl_sign($unsigned, $signature, (string) $serviceAccount['private_key'], OPENSSL_ALGO_SHA256);
            if (! $ok) {
                return null;
            }

            $jwt = $unsigned . '.' . rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
            $res = Http::asForm()->timeout(6)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if (! $res->successful()) {
                Log::warning('FCM OAuth token error: ' . $res->body());

                return null;
            }

            return $res->json('access_token');
        });
    }
}
