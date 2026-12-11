<?php

namespace App\Services;

use App\Models\SalesAppDeviceToken;
use App\Models\SalesAppNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Sales App notifications.
 *
 * 1. Every notification is stored in `sales_app_notifications` (in-app feed + sound,
 *    works even without Firebase).
 * 2. When FCM is configured (FCM_CREDENTIALS = path to the Firebase service-account
 *    JSON), a push is also sent to every device token of the user (FCM HTTP v1).
 */
class SalesAppPushService
{
    public const TYPE_CHAT = 'chat';

    public const TYPE_ORDER = 'order';

    public const TYPE_GENERAL = 'general';

    /**
     * @param  list<int>|int  $userIds
     * @param  array<string, scalar|null>  $data  e.g. ['screen' => 'order', 'order_id' => 12]
     */
    public function notify(int $companyId, array|int $userIds, string $type, string $title, string $body = '', array $data = [], bool $important = true): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $userIds))));
        if ($ids === [] || ! $this->tablesReady()) {
            return;
        }

        try {
            foreach ($ids as $userId) {
                SalesAppNotification::query()->create([
                    'company_id' => $companyId,
                    'user_id' => $userId,
                    'type' => $type,
                    'title' => mb_substr($title, 0, 191),
                    'body' => mb_substr($body, 0, 500),
                    'important' => $important,
                    'data' => $data,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('SalesAppPush: could not store notification: '.$e->getMessage());
        }

        if (! $this->fcmConfigured()) {
            return;
        }

        try {
            $tokens = SalesAppDeviceToken::query()->whereIn('user_id', $ids)->pluck('token')->all();
            foreach ($tokens as $token) {
                $this->sendToToken($token, $type, $title, $body, $data, $important);
            }
        } catch (\Throwable $e) {
            Log::warning('SalesAppPush: send failed: '.$e->getMessage());
        }
    }

    public function fcmConfigured(): bool
    {
        $path = $this->credentialsPath();

        return $path !== null && is_file($path);
    }

    protected function tablesReady(): bool
    {
        return Cache::remember('sales_app_push.tables_ready', 600, fn () => Schema::hasTable('sales_app_notifications')
            && Schema::hasTable('sales_app_device_tokens'));
    }

    protected function credentialsPath(): ?string
    {
        $path = (string) config('services.fcm.credentials', '');
        if ($path === '') {
            return null;
        }

        return str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) ? $path : base_path($path);
    }

    /** @return array<string, mixed>|null */
    protected function credentials(): ?array
    {
        $path = $this->credentialsPath();
        if (! $path || ! is_file($path)) {
            return null;
        }
        $json = json_decode((string) file_get_contents($path), true);

        return is_array($json) ? $json : null;
    }

    protected function accessToken(): ?string
    {
        $creds = $this->credentials();
        if (! $creds || empty($creds['private_key']) || empty($creds['client_email'])) {
            return null;
        }

        return Cache::remember('sales_app_push.fcm_token', 3000, function () use ($creds) {
            $now = time();
            $header = $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->b64(json_encode([
                'iss' => $creds['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));
            $signature = '';
            openssl_sign($header.'.'.$claims, $signature, $creds['private_key'], 'sha256WithRSAEncryption');
            $jwt = $header.'.'.$claims.'.'.$this->b64($signature);

            $res = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            return $res->successful() ? (string) $res->json('access_token') : null;
        });
    }

    protected function sendToToken(string $token, string $type, string $title, string $body, array $data, bool $important): void
    {
        $creds = $this->credentials();
        $access = $this->accessToken();
        if (! $creds || ! $access) {
            return;
        }

        $payloadData = ['type' => $type];
        foreach ($data as $k => $v) {
            $payloadData[(string) $k] = (string) $v;
        }

        $channel = $important ? 'sales_important' : 'sales_general';
        $res = Http::withToken($access)->timeout(10)->post(
            'https://fcm.googleapis.com/v1/projects/'.$creds['project_id'].'/messages:send',
            ['message' => [
                'token' => $token,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => $payloadData,
                'android' => [
                    'priority' => 'HIGH',
                    'notification' => ['channel_id' => $channel, 'sound' => 'default'],
                ],
                'apns' => [
                    'headers' => ['apns-priority' => '10'],
                    'payload' => ['aps' => ['sound' => 'default', 'badge' => 1]],
                ],
            ]]
        );

        if ($res->status() === 404 || str_contains((string) $res->body(), 'UNREGISTERED')) {
            SalesAppDeviceToken::query()->where('token', $token)->delete();
        } elseif ($res->status() === 401) {
            Cache::forget('sales_app_push.fcm_token');
        }
    }

    protected function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
