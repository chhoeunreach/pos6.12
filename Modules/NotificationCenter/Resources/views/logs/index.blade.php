@extends('layouts.app')
@section('title', 'Notification Logs')
@section('content')
@php
    $ncJson = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    $ncStatus = [
        'sent' => ['Sent', 'nc-pill-on', 'fa-check'],
        'failed' => ['Failed', 'nc-pill-off', 'fa-times'],
        'pending' => ['Pending', 'nc-pill-warn', 'fa-clock-o'],
        'retried' => ['Retried', '', 'fa-repeat'],
    ];
@endphp
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-7xl">
    @include('notificationcenter::partials.nav')
    <div class="nc-page-head">
        <div>
            <h1 class="nc-page-title">Notification Logs</h1>
            <p class="nc-page-sub">Every message sent to Telegram, newest first. Open a row for the full message; a failed one can be sent again.</p>
        </div>
    </div>
    <div data-nc-region="logs-list"@if($logs->isEmpty() && $logs->currentPage() > 1) data-nc-page-gone="{{ $logs->url(max(1, $logs->lastPage())) }}"@endif>
    <div class="nc-card tw-overflow-x-auto">
        <table class="tw-w-full tw-text-sm">
            <thead class="tw-bg-gray-50 tw-border-b">
                <tr>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">#</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Module</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Reference</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Sent to</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Message</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Status</th>
                    <th class="tw-px-4 tw-py-3 tw-text-left tw-font-medium tw-text-gray-600">Time</th>
                    <th class="tw-px-4 tw-py-3 tw-text-right tw-font-medium tw-text-gray-600">Actions</th>
                </tr>
            </thead>
            <tbody class="tw-divide-y">
                @forelse($logs as $log)
                @php
                    $st = $ncStatus[$log->status] ?? [ucfirst((string) $log->status), '', 'fa-circle-o'];
                    $to = $log->destination ? $log->destination->name : ($log->group->name ?? 'N/A');
                    $chat = $log->destination ? $log->destination->chat_id : ($log->group->chat_id ?? null);
                    $detail = [
                        'id' => $log->id,
                        'module' => (string) $log->module_type,
                        'reference' => trim(($log->reference_type ? $log->reference_type.'#'.$log->reference_id : '').' '.($log->reference_no ?? '')),
                        'to' => (string) $to,
                        'via' => $log->destination ? 'Rule' : 'Group',
                        'chat' => (string) $chat,
                        'thread' => (string) ($log->message_thread_id ?? ''),
                        'status' => $st[0],
                        'status_class' => $st[1],
                        'time' => optional($log->created_at)->format('Y-m-d H:i:s'),
                        'message' => (string) $log->message,
                        'response' => (string) $log->response,
                    ];
                @endphp
                <tr class="hover:tw-bg-gray-50 @if($log->status === 'failed') tw-bg-red-50 @endif">
                    <td class="tw-px-4 tw-py-3 tw-text-gray-400">{{ $log->id }}</td>
                    <td class="tw-px-4 tw-py-3">{{ $log->module_type }}</td>
                    <td class="tw-px-4 tw-py-3">
                        <span class="tw-text-xs tw-bg-gray-100 tw-rounded tw-px-1 tw-py-0.5">{{ $log->reference_type }}#{{ $log->reference_id }}</span>
                        @if($log->reference_no)<br><span class="tw-text-xs tw-text-gray-400">{{ $log->reference_no }}</span>@endif
                    </td>
                    <td class="tw-px-4 tw-py-3">
                        {{ $to }}
                        @if($log->destination)<span class="label label-info">Rule</span>@endif
                    </td>
                    <td class="tw-px-4 tw-py-3 tw-max-w-xs tw-truncate">{{ \Illuminate\Support\Str::limit($log->message, 80) }}</td>
                    <td class="tw-px-4 tw-py-3">
                        <span class="nc-pill {{ $st[1] }}"><i class="fa {{ $st[2] }}"></i> {{ $st[0] }}</span>
                        @if($log->response)<br><span class="tw-text-xs tw-text-red-400">{{ \Illuminate\Support\Str::limit($log->response, 60) }}</span>@endif
                    </td>
                    <td class="tw-px-4 tw-py-3 tw-text-gray-500 tw-text-xs tw-whitespace-nowrap">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                    <td class="tw-px-4 tw-py-3 tw-text-right tw-whitespace-nowrap">
                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info nc-log-view"
                                data-log="{{ json_encode($detail, $ncJson) }}">View</button>
                        @if($log->status === 'failed')
                        <form action="{{ route('notificationcenter.logs.retry', $log->id) }}" method="POST" class="tw-inline" data-nc-ajax
                              data-nc-confirm="Send message #{{ $log->id }} to {{ $to }} again?"
                              data-nc-confirm-title="Retry message" data-nc-confirm-text="Retry" data-nc-confirm-type="warning">
                            @csrf
                            <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-warning">Retry</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="tw-px-4 tw-py-8 tw-text-center tw-text-gray-400">No logs yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="tw-mt-3">{{ $logs->links() }}</div>
    </div>
</div>

{{-- Log details --}}
<div class="modal fade" id="nc_log_modal" tabindex="-1" role="dialog" aria-labelledby="nc_log_title">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                <h4 class="modal-title" id="nc_log_title">Message <span data-f="id"></span></h4>
            </div>
            <div class="modal-body">
                <dl class="nc-kv" style="margin-bottom:16px;">
                    <div><dt>Status</dt><dd><span class="nc-pill" data-f="status"></span></dd></div>
                    <div><dt>Time</dt><dd data-f="time"></dd></div>
                    <div><dt>Module</dt><dd data-f="module"></dd></div>
                    <div><dt>Reference</dt><dd data-f="reference"></dd></div>
                    <div><dt>Sent to</dt><dd><span data-f="to"></span> <small class="text-muted">(<span data-f="via"></span>)</small></dd></div>
                    <div><dt title="The log keeps the topic, not the chat: this is the recipient's chat ID today.">Chat ID (current) / Topic</dt><dd><code data-f="chat"></code> <span data-f="thread"></span></dd></div>
                </dl>
                <p class="nc-section-title">Message</p>
                <pre data-f="message" style="white-space:pre-wrap; max-height:320px; overflow:auto; border-radius:8px; background:#f8fafc;"></pre>
                <div data-f-wrap="response">
                    <p class="nc-section-title">Telegram response</p>
                    <pre data-f="response" style="white-space:pre-wrap; max-height:160px; overflow:auto; border-radius:8px; background:#fef2f2; color:#991b1b;"></pre>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('javascript')
<script>
    $(document).ready(function () {
        $(document).on('click', '.nc-log-view', function () {
            var d = $(this).data('log') || {};
            var $m = $('#nc_log_modal');
            $m.find('[data-f]').each(function () {
                var key = $(this).attr('data-f');
                var value = d[key] === undefined || d[key] === null ? '' : String(d[key]);
                if (key === 'id') { value = '#' + value; }
                if (key === 'thread') { value = value ? '· topic ' + value : ''; }
                $(this).text(value || (key === 'thread' ? '' : '—'));
            });
            $m.find('[data-f="status"]').attr('class', 'nc-pill ' + String(d.status_class || ''));
            $m.find('[data-f-wrap="response"]').toggle(!!d.response);
            $m.modal('show');
        });
    });
</script>
@endsection
