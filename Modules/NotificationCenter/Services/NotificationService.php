<?php

namespace Modules\NotificationCenter\Services;

use Illuminate\Support\Facades\Log;
use Modules\NotificationCenter\Entities\NotificationGroup;
use Modules\NotificationCenter\Entities\NotificationLog;
use Modules\NotificationCenter\Entities\NotificationTemplate;
use Modules\NotificationCenter\Jobs\SendNotificationJob;

class NotificationService
{
    public TelegramService $telegram;

    public PdfService $pdf;

    public function __construct()
    {
        $this->telegram = app(TelegramService::class);
        $this->pdf = app(PdfService::class);
    }

    /**
     * Send a notification for a given module type.
     *
     * @param  string  $moduleType  e.g. 'stock_transfer', 'loan_payment', 'loan_installment'
     * @param  array  $data  Payload, e.g. ['transfer' => $transfer] or ['transfer_id' => 123]
     * @param  array  $options  Optional overrides
     * @return array
     */
    public function send(string $moduleType, array $data, array $options = []): array
    {
        $data = $this->resolveEntities($moduleType, $data);

        $recipients = $this->resolveRecipients($moduleType, $data, $options);

        // Phase 3: record legacy vs rules (nothing is sent here; never throws).
        try {
            app(ShadowCompareService::class)->compareEvent($moduleType, $data, $recipients, $options);
        } catch (\Throwable $e) {
            try {
                Log::warning('NotificationCenter shadow compare skipped: '.$e->getMessage());
            } catch (\Throwable $ignored) {
            }
        }

        // Phase 4: this business switched the event to Rules → the rules decide the recipients.
        // Any error here falls back to the legacy Groups so nothing is lost.
        $businessId = (int) ($data['business_id'] ?? $options['business_id'] ?? 0);
        if ($businessId > 0) {
            try {
                $routing = app(RoutingService::class);
                if ($routing->mode($businessId, $moduleType) === RoutingService::RULES) {
                    $recipients = $routing->eventRecipients($moduleType, $businessId, RuleService::payloadFrom($data, $options));
                }
            } catch (\Throwable $e) {
                try {
                    Log::error('NotificationCenter rules routing failed, using Groups: '.$e->getMessage());
                } catch (\Throwable $ignored) {
                }
            }
        }

        if (empty($recipients)) {
            return ['success' => false, 'msg' => 'No recipients resolved'];
        }

        $message = $this->buildMessage($moduleType, $data);
        // Phase 5b: a rule can pick its own template; unknown/inactive → the default message.
        $messages = [];
        $messageFor = function (array $recipient) use (&$messages, $message, $moduleType, $data) {
            $tid = (int) ($recipient['template_id'] ?? 0);
            if ($tid <= 0) {
                return $message;
            }
            if (! array_key_exists($tid, $messages)) {
                $template = NotificationTemplate::active()->forModule($moduleType)->whereKey($tid)->first();
                $messages[$tid] = $template ? $this->interpolate($template->message_template, $data) : $message;
            }

            return $messages[$tid];
        };
        $pdfPath = null;

        if (empty($options['skip_pdf'])) {
            $pdfPath = $this->generatePdf($moduleType, $data, $options);
        }

        if (config('notificationcenter.queue_enabled', true) && empty($options['sync'])) {
            $results = [];
            foreach ($recipients as $recipient) {
                SendNotificationJob::dispatch(
                    $recipient,
                    $messageFor($recipient),
                    $pdfPath,
                    $moduleType,
                    $data,
                    $options
                );
                $results[] = [
                    'group_id' => $recipient['group_id'] ?? null,
                    'chat_id' => $recipient['chat_id'],
                    'queued' => true,
                ];
            }

            return [
                'success' => true,
                'queued' => true,
                'recipients' => $results,
            ];
        }

        $results = [];
        foreach ($recipients as $recipient) {
            $results[] = $this->sendToRecipient($recipient, $messageFor($recipient), $pdfPath, $moduleType, $data);
        }

        return ['success' => true, 'queued' => false, 'results' => $results];
    }

    /**
     * Resolve entity IDs into full data before template interpolation.
     */
    protected function resolveEntities(string $moduleType, array $data): array
    {
        if ($moduleType === 'stock_transfer' && ! empty($data['transfer_id']) && empty($data['transfer'])) {
            $transfer = \App\Transaction::with(['location', 'transferParent.location', 'sell_lines', 'contact'])
                ->find($data['transfer_id']);
            if ($transfer) {
                $data['transfer'] = $transfer;
                $data['ref_no'] = $transfer->ref_no;
                $data['from_location'] = optional($transfer->location)->name ?? '';
                $data['from_location_id'] = $transfer->location_id;
                $data['to_location'] = optional($transfer->transferParent->location ?? null)->name ?? '';
                $data['to_location_id'] = optional($transfer->transferParent->location ?? null)->id;
                $data['date'] = optional($transfer->transaction_date)->format('Y-m-d H:i') ?? '';
                $data['status'] = $transfer->status === 'final' ? 'completed' : ($transfer->status ?? '');
                $data['total_qty'] = $transfer->sell_lines->sum('quantity') ?? 0;
                $data['user'] = trim((string) optional($transfer->createdByUser)->first_name . ' ' . optional($transfer->createdByUser)->last_name);
                $data['business_id'] = $transfer->business_id;
                $data['reference_type'] = 'stock_transfer';
                $data['reference_id'] = $transfer->id;
                $data['reference_no'] = $transfer->ref_no;
            }
        }

        return $data;
    }

    /**
     * Send synchronously (used by queue job or when queue is disabled).
     */
    public function sendSync(array $recipients, string $message, ?string $pdfPath, string $moduleType, array $data): array
    {
        $results = [];
        foreach ($recipients as $recipient) {
            $result = $this->sendToRecipient($recipient, $message, $pdfPath, $moduleType, $data);
            $results[] = $result;
        }

        return [
            'success' => true,
            'queued' => false,
            'results' => $results,
        ];
    }

    /**
     * Send to one recipient group.
     */
    public function sendToRecipient(array $recipient, string $message, ?string $pdfPath, string $moduleType, array $data): array
    {
        $chatId = $recipient['chat_id'];
        $sendText = $recipient['send_text'] ?? true;
        $sendPdf = $recipient['send_pdf'] ?? true;
        $groupId = $recipient['group_id'] ?? null;
        $threadId = ! empty($recipient['message_thread_id']) ? (int) $recipient['message_thread_id'] : null;
        $telegram = $this->telegram->forBot(
            ! empty($recipient['bot_id']) ? (int) $recipient['bot_id'] : null,
            isset($recipient['business_id']) ? (int) $recipient['business_id'] : (isset($data['business_id']) ? (int) $data['business_id'] : null)
        );

        $refType = $data['reference_type'] ?? $moduleType;
        $refId = $data['reference_id'] ?? null;
        $refNo = $data['reference_no'] ?? null;

        $log = $this->logResult([
            'module_type' => $moduleType,
            'reference_type' => $refType,
            'reference_id' => $refId,
            'reference_no' => $refNo,
            'group_id' => $groupId,
            'destination_id' => $recipient['destination_id'] ?? null,
            'bot_id' => ! empty($recipient['bot_id']) ? (int) $recipient['bot_id'] : null,
            'message_thread_id' => $threadId,
            'business_id' => $recipient['business_id'] ?? $data['business_id'] ?? null,
            'message' => $message,
            'pdf_path' => $pdfPath,
            'status' => 'pending',
            'response' => null,
            'attempts' => 0,
        ]);

        try {
            $usePdf = $sendPdf && $pdfPath !== null && file_exists($pdfPath);

            if ($usePdf) {
                $caption = $sendText ? $message : null;
                $result = $telegram->sendDocument($chatId, $pdfPath, $caption, $this->pdfFilename($data, $pdfPath), $threadId);
            } elseif ($sendText) {
                $result = $telegram->sendText($chatId, $message, $threadId);
            } else {
                $result = ['success' => false, 'status' => 'skipped', 'error' => 'No text or PDF configured for group'];
            }

            $log->update([
                'status' => $result['success'] ? 'sent' : 'failed',
                'response' => json_encode($result),
                'sent_at' => $result['success'] ? now() : null,
            ]);

            return $result;
        } catch (\Exception $e) {
            Log::error('NotificationCenter sendToRecipient failed', [
                'chat_id' => $chatId,
                'error' => $e->getMessage(),
            ]);

            $log->update([
                'status' => 'failed',
                'response' => $e->getMessage(),
            ]);

            return ['success' => false, 'status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    /**
     * Resolve recipient groups for a module type and optional location.
     */
    public function resolveRecipients(string $moduleType, array $data, array $options = []): array
    {
        $groups = collect();

        if ($moduleType === 'stock_transfer' && (! empty($data['from_location']) || ! empty($data['to_location']))) {
            // Only this business's groups (the name fallback below used to match other businesses).
            $businessId = $data['business_id'] ?? $options['business_id'] ?? null;
            $base = function (string $direction) use ($moduleType, $businessId) {
                $q = NotificationGroup::active()->forModule($moduleType)->forDirection($direction);

                return $businessId ? $q->forBusiness($businessId) : $q;
            };

            $fromGroups = collect();
            $toGroups = collect();

            if (! empty($data['from_location_id'])) {
                $fromGroups = $base('from')->forLocation($data['from_location_id'])->get();
            }
            if ($fromGroups->isEmpty() && ! empty($data['from_location'])) {
                $fromGroups = $base('from')->forLocationName($data['from_location'])->get();
            }

            if (! empty($data['to_location_id'])) {
                $toGroups = $base('to')->forLocation($data['to_location_id'])->get();
            }
            if ($toGroups->isEmpty() && ! empty($data['to_location'])) {
                $toGroups = $base('to')->forLocationName($data['to_location'])->get();
            }

            $groups = $fromGroups->concat($toGroups);
        } else {
            $query = NotificationGroup::active()->forModule($moduleType);

            if (! empty($options['location_id'])) {
                $query->forLocation($options['location_id']);
            }

            if (! empty($options['business_id'])) {
                $query->forBusiness($options['business_id']);
            }

            $groups = $query->get();
        }

        if ($groups->isEmpty()) {
            Log::warning('NotificationCenter: no active groups for module', [
                'module_type' => $moduleType,
                'from_location' => $data['from_location'] ?? null,
                'to_location' => $data['to_location'] ?? null,
            ]);
        }

        return $groups->map(function ($group) {
            return [
                'group_id' => $group->id,
                'chat_id' => $group->chat_id,
                'send_text' => $group->send_text,
                'send_pdf' => $group->send_pdf,
            ];
        })->toArray();
    }

    /**
     * Build message from template or fallback.
     */
    public function buildMessage(string $moduleType, array $data): string
    {
        $template = NotificationTemplate::active()->forModule($moduleType)->first();

        if ($template) {
            return $this->interpolate($template->message_template, $data);
        }

        return $this->fallbackMessage($moduleType, $data);
    }

    /**
     * Generate PDF if a template view exists.
     */
    public function generatePdf(string $moduleType, array $data, array $options = []): ?string
    {
        $template = NotificationTemplate::active()->forModule($moduleType)->first();
        if (! $template || empty($template->pdf_template_view)) {
            return null;
        }

        $prefix = $options['pdf_prefix'] ?? $this->pdfPrefix($data);

        return $this->pdf->generate($template->pdf_template_view, $data, $prefix);
    }

    /**
     * Convenience: send a text notification directly to a chat ID without a group.
     * Used by LoanManagement module for backward compatibility.
     */
    public function sendToChat(string $moduleType, string $chatId, string $message, array $data = []): array
    {
        $recipient = [
            'group_id' => null,
            'chat_id' => $chatId,
            'send_text' => true,
            'send_pdf' => false,
        ];

        return $this->sendToRecipient($recipient, $message, null, $moduleType, $data);
    }

    /**
     * Log a notification result.
     */
    public function logResult(array $attributes): NotificationLog
    {
        return NotificationLog::create($attributes);
    }

    /**
     * Replace {{key}} placeholders in template with data values.
     */
    protected function interpolate(string $template, array $data): string
    {
        $message = $template;

        foreach ($data as $key => $value) {
            if (is_scalar($value) || (is_object($value) && method_exists($value, '__toString'))) {
                $message = str_replace('{{'.$key.'}}', (string) $value, $message);
            }
        }

        return $message;
    }

    /**
     * Fallback plain message when no template is configured.
     */
    protected function fallbackMessage(string $moduleType, array $data): string
    {
        $map = [
            'stock_transfer' => 'Stock Transfer notification',
            'loan_payment' => 'Loan Payment notification',
            'loan_installment' => 'Loan Installment notification',
        ];

        return $map[$moduleType] ?? "Notification [$moduleType]";
    }

    protected function pdfPrefix(array $data): ?string
    {
        $refNo = $data['reference_no'] ?? $data['ref_no'] ?? null;

        return $refNo ? $this->safeFilename((string) $refNo) : null;
    }

    protected function pdfFilename(array $data, string $pdfPath): string
    {
        $refNo = $data['reference_no'] ?? $data['ref_no'] ?? pathinfo($pdfPath, PATHINFO_FILENAME);

        return $this->safeFilename((string) $refNo).'.pdf';
    }

    protected function safeFilename(string $filename): string
    {
        $filename = trim($filename);
        $filename = preg_replace('/[\\\\\/:*?"<>|]+/', '-', $filename);
        $filename = preg_replace('/\s+/', ' ', $filename);
        $filename = trim($filename, " .\t\n\r\0\x0B");

        return $filename !== '' ? $filename : 'stock-transfer';
    }
}
