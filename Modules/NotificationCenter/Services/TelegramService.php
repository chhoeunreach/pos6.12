<?php

namespace Modules\NotificationCenter\Services;

use App\Services\TelegramBotService;
use Illuminate\Support\Facades\Log;

class TelegramService
{
    protected ?TelegramBotService $client = null;

    protected ?string $botToken = null;

    public function __construct()
    {
        // Token saved in Notification Center › Settings wins; otherwise .env (TELEGRAM_BOT_TOKEN).
        $saved = '';
        try {
            $saved = trim((string) \Modules\NotificationCenter\Entities\NotificationSetting::getValue('telegram_bot_token', ''));
        } catch (\Throwable $e) {
            // settings table missing (module not installed yet) → fall back to config
        }

        $this->botToken = $saved !== ''
            ? $saved
            : (string) config('notificationcenter.telegram_bot_token', env('TELEGRAM_BOT_TOKEN', ''));
    }

    protected function client(): TelegramBotService
    {
        if ($this->client === null) {
            $this->client = new TelegramBotService($this->botToken);
        }

        return $this->client;
    }

    public function sendText(string $chatId, string $message, ?int $threadId = null): array
    {
        $chatId = trim($chatId);
        if ($chatId === '' || $this->botToken === '') {
            return $this->failure('Telegram not configured (or the chosen bot is inactive/deleted) or empty chat_id');
        }

        try {
            $this->client()->sendMessageToChat($chatId, $message, $threadId);

            return $this->success('sent');
        } catch (\Exception $e) {
            Log::error('NotificationCenter Telegram sendText failed', [
                'chat_id' => $chatId,
                'error' => $this->scrub($e->getMessage()),
            ]);

            return $this->failure($this->scrub($e->getMessage()));
        }
    }

    public function sendDocument(string $chatId, string $filePath, ?string $caption = null, ?string $filename = null, ?int $threadId = null): array
    {
        $chatId = trim($chatId);
        if ($chatId === '' || $this->botToken === '') {
            return $this->failure('Telegram not configured or empty chat_id');
        }

        if (! is_readable($filePath)) {
            return $this->failure('File not readable: '.$filePath);
        }

        try {
            $this->client()->sendDocumentToChat($chatId, $filePath, $caption, $filename, $threadId);

            return $this->success('sent');
        } catch (\Exception $e) {
            Log::error('NotificationCenter Telegram sendDocument failed', [
                'chat_id' => $chatId,
                'file' => $filePath,
                'error' => $this->scrub($e->getMessage()),
            ]);

            return $this->failure($this->scrub($e->getMessage()));
        }
    }

    public function sendPhoto(string $chatId, string $filePath, ?string $caption = null, ?string $filename = null): array
    {
        $chatId = trim($chatId);
        if ($chatId === '' || $this->botToken === '') {
            return $this->failure('Telegram not configured or empty chat_id');
        }

        if (! is_readable($filePath)) {
            return $this->failure('File not readable: '.$filePath);
        }

        try {
            $this->client()->sendPhotoToChat($chatId, $filePath, $caption, $filename);

            return $this->success('sent');
        } catch (\Exception $e) {
            Log::error('NotificationCenter Telegram sendPhoto failed', [
                'chat_id' => $chatId,
                'file' => $filePath,
                'error' => $this->scrub($e->getMessage()),
            ]);

            return $this->failure($this->scrub($e->getMessage()));
        }
    }

    public function validateChatId(string $chatId): array
    {
        $chatId = trim($chatId);
        if ($chatId === '' || $this->botToken === '') {
            return $this->failure('Empty chat_id or token');
        }

        try {
            $response = \Illuminate\Support\Facades\Http::timeout(10)
                ->post("https://api.telegram.org/bot{$this->botToken}/sendChatAction", [
                    'chat_id' => $chatId,
                    'action' => 'typing',
                ]);

            if ($response->successful()) {
                return $this->success('valid');
            }

            return $this->failure('HTTP '.$response->status().': '.$response->body());
        } catch (\Exception $e) {
            return $this->failure($this->scrub($e->getMessage()));
        }
    }

    /**
     * Look up a chat (title, type, is_forum, username).
     *
     * @return array{success: bool, chat: array, error: ?string}
     */
    public function getChat(string $chatId): array
    {
        $chatId = trim($chatId);
        if ($chatId === '' || $this->botToken === '') {
            return ['success' => false, 'chat' => [], 'error' => 'Telegram not configured or empty chat_id'];
        }

        try {
            return ['success' => true, 'chat' => $this->client()->getChat($chatId), 'error' => null];
        } catch (\Exception $e) {
            return ['success' => false, 'chat' => [], 'error' => $this->scrub($e->getMessage())];
        }
    }

    /**
     * Phase 5c: the same service, sending with a business's own bot. null = the main bot.
     * A bot that is missing, inactive or of another business fails closed (no fallback to another bot).
     */
    public function forBot(?int $botId, ?int $businessId): self
    {
        if (! $botId) {
            return $this;
        }
        $bot = \Modules\NotificationCenter\Entities\NotificationBot::query()
            ->whereKey($botId)->where('business_id', (int) $businessId)->active()->first();

        $clone = clone $this;
        $clone->client = null;
        $clone->botToken = $bot ? (string) $bot->token : '';

        return $clone;
    }

    /** Check a token with Telegram getMe. Returns ['success', 'bot' => [id, username, ...], 'error']. */
    public function getMe(string $token): array
    {
        $token = trim($token);
        if (! preg_match('/^\d{5,15}:[A-Za-z0-9_-]{20,}$/', $token)) {
            return ['success' => false, 'bot' => [], 'error' => 'This does not look like a bot token (123456789:ABC...).'];
        }
        try {
            $res = \Illuminate\Support\Facades\Http::timeout(15)->get("https://api.telegram.org/bot{$token}/getMe")->json();
            if (! empty($res['ok'])) {
                return ['success' => true, 'bot' => (array) $res['result'], 'error' => null];
            }

            return ['success' => false, 'bot' => [], 'error' => (string) ($res['description'] ?? 'Telegram rejected the token')];
        } catch (\Throwable $e) {
            $msg = str_replace($token, '***', $e->getMessage());

            return ['success' => false, 'bot' => [], 'error' => $this->scrub($msg)];
        }
    }

    public function isValid(): bool
    {
        return $this->botToken !== '';
    }

    protected function success(string $status): array
    {
        return ['success' => true, 'status' => $status, 'error' => null];
    }

    protected function failure(string $error): array
    {
        return ['success' => false, 'status' => 'failed', 'error' => $this->scrub($error)];
    }

    /**
     * Remove the bot token from error text: HTTP/cURL errors include the request URL
     * (https://api.telegram.org/bot<TOKEN>/...), which must never reach logs, the DB or the browser.
     */
    public function scrub(string $text): string
    {
        if ($this->botToken) {
            $text = str_replace($this->botToken, '***', $text);
        }

        return (string) preg_replace('/bot\d{5,15}:[A-Za-z0-9_-]{20,}/', 'bot***', $text);
    }
}
