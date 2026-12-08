<?php

namespace Modules\NotificationCenter\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\NotificationCenter\Entities\NotificationLog;
use Modules\NotificationCenter\Services\NotificationService;

class NotificationLogController extends Controller
{
    use \Modules\NotificationCenter\Http\Controllers\Concerns\RespondsToModal;

    public function index(Request $request)
    {
        $this->authorizeLogs();
        $businessId = $this->businessId($request);

        $logs = $this->scoped($businessId)->with(['group', 'destination'])->latest('id')->paginate(50);

        return view('notificationcenter::logs.index', compact('logs'));
    }

    public function retry(Request $request, $id, NotificationService $service)
    {
        $this->authorizeLogs();
        $businessId = $this->businessId($request);

        $log = $this->scoped($businessId)->with(['group', 'destination'])->findOrFail($id);
        if ($log->status !== 'failed') {
            return $this->respondStatus(['success' => false, 'msg' => 'Only failed messages can be retried'], redirect()->back());
        }

        $recipient = [];
        if ($log->destination_id && $log->destination && (int) $log->destination->business_id === $businessId) {
            $d = $log->destination;
            $recipient = [
                'group_id' => null,
                'destination_id' => $d->id,
                // the bot it was sent with; if that bot is gone/inactive the retry fails closed
                'bot_id' => $log->bot_id ?: null,
                'business_id' => $businessId,
                'chat_id' => $d->chat_id,
                // exactly the topic the message went to (none stays none)
                'message_thread_id' => $log->message_thread_id ?: null,
                'send_text' => true,
                'send_pdf' => ! empty($log->pdf_path),
            ];
        } elseif ($log->group_id && $log->group) {
            $group = $log->group;
            $recipient = [
                'group_id' => $group->id,
                'business_id' => $businessId,
                'chat_id' => $group->chat_id,
                'send_text' => $group->send_text,
                'send_pdf' => $group->send_pdf,
            ];
        }

        if (empty($recipient)) {
            return $this->respondStatus(['success' => false, 'msg' => 'Cannot retry: no recipient found'], redirect()->back());
        }

        // Claim it so a double click or a second tab cannot send it twice.
        if (NotificationLog::where('id', $log->id)->where('status', 'failed')->update(['status' => 'retried']) !== 1) {
            return $this->respondStatus(['success' => false, 'msg' => 'Already retried'], redirect()->back());
        }

        $result = $service->sendToRecipient(
            $recipient,
            $log->message ?? '',
            $log->pdf_path,
            $log->module_type,
            [
                'business_id' => $businessId,
                'reference_type' => $log->reference_type,
                'reference_id' => $log->reference_id,
                'reference_no' => $log->reference_no,
            ]
        );

        return $this->respondStatus(['success' => $result['success'], 'msg' => $result['success'] ? 'Retry sent' : 'Retry failed'], redirect()->back());
    }

    /**
     * Logs of this business: rows that carry the business, or older rows whose Group belongs to it.
     */
    protected function scoped(int $businessId)
    {
        return NotificationLog::query()->where(function ($q) use ($businessId) {
            $q->where('business_id', $businessId)
                ->orWhere(function ($q) use ($businessId) {
                    $q->whereNull('business_id')
                        ->whereHas('group', fn ($g) => $g->where('business_id', $businessId));
                });
        });
    }

    protected function businessId(Request $request): int
    {
        $id = (int) $request->session()->get('user.business_id');
        if ($id <= 0) {
            abort(403, 'No business selected.');
        }

        return $id;
    }

    protected function authorizeLogs(): void
    {
        $user = auth()->user();
        if (! $user || ! ($user->can('notification_center.logs') || $user->can('notification_center.access')
            || $user->can('business_settings.access'))) {
            abort(403, 'Unauthorized action.');
        }
    }
}
