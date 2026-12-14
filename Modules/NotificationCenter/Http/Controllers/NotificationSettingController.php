<?php

namespace Modules\NotificationCenter\Http\Controllers;

use App\BusinessLocation;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Modules\NotificationCenter\Entities\NotificationGroup;
use Modules\NotificationCenter\Entities\NotificationSetting;
use Modules\NotificationCenter\Entities\StockReportSchedule;
use Modules\NotificationCenter\Services\StockReportService;

class NotificationSettingController extends Controller
{
    use \Modules\NotificationCenter\Http\Controllers\Concerns\RespondsToModal;

    public function index()
    {
        $this->authorizeSettings();

        $savedToken = trim((string) NotificationSetting::getValue('telegram_bot_token', ''));
        $settings = [
            // The token itself is never sent to the browser (write-only field).
            'token_saved' => $savedToken !== '',
            'token_hint' => $savedToken !== '' ? '…'.substr($savedToken, -4) : null,
            'env_token_set' => trim((string) config('notificationcenter.telegram_bot_token')) !== '',
            'can_manage_token' => $this->canManageToken(),
            'queue_enabled' => NotificationSetting::getValue('queue_enabled', config('notificationcenter.queue_enabled')),
            'pdf_engine' => NotificationSetting::getValue('pdf_engine', config('notificationcenter.pdf_engine')),
            'cleanup_days' => NotificationSetting::getValue('cleanup_days', config('notificationcenter.cleanup_days')),
            'retry_attempts' => NotificationSetting::getValue('retry_attempts', config('notificationcenter.retry_attempts')),
        ];

        $stockReport = StockReportService::settings();
        $stockReport['location_ids'] = array_filter(array_map('intval', explode(',', (string) $stockReport['stock_report_location_ids'])));
        $stockReport['daily_last_run'] = NotificationSetting::getValue('stock_report_daily_last_run');
        $stockReport['weekly_last_run'] = NotificationSetting::getValue('stock_report_weekly_last_run');
        $stockReport['daily_groups'] = NotificationGroup::active()->forModule(StockReportService::MODULE_DAILY)->count();
        $stockReport['weekly_groups'] = NotificationGroup::active()->forModule(StockReportService::MODULE_WEEKLY)->count();

        $business_id = request()->session()->get('user.business_id');
        $business_locations = BusinessLocation::forDropdown($business_id, false);
        $stockSchedules = StockReportSchedule::query()
            ->when($business_id, fn ($q) => $q->where(fn ($w) => $w->where('business_id', $business_id)->orWhereNull('business_id')))
            ->orderBy('schedule_time')
            ->orderBy('id')
            ->get();
        $telegramGroups = NotificationGroup::active()
            ->when($business_id, fn ($q) => $q->where(fn ($w) => $w->where('business_id', $business_id)->orWhereNull('business_id')))
            ->orderBy('name')
            ->get(['id', 'name', 'chat_id']);

        return view('notificationcenter::settings.index', compact('settings', 'stockReport', 'business_locations', 'stockSchedules', 'telegramGroups'));
    }

    public function update(Request $request)
    {
        $this->authorizeSettings();

        $data = $request->validate([
            'telegram_bot_token' => ['nullable', 'string', 'max:100', 'regex:/^\d{5,15}:[A-Za-z0-9_-]{20,80}$/'],
            'clear_telegram_bot_token' => 'nullable|boolean',
            'queue_enabled' => 'boolean',
            'pdf_engine' => 'nullable|string|max:50',
            'cleanup_days' => 'nullable|integer|min:1|max:90',
            'retry_attempts' => 'nullable|integer|min:0|max:10',
        ]);

        $data['queue_enabled'] = $request->boolean('queue_enabled', false);

        // The bot token is shared by every business: only the platform superadmin may change it.
        // Blank = keep the saved token; "clear" = fall back to .env TELEGRAM_BOT_TOKEN.
        $newToken = trim((string) ($data['telegram_bot_token'] ?? ''));
        $clear = $request->boolean('clear_telegram_bot_token');
        unset($data['telegram_bot_token'], $data['clear_telegram_bot_token']);
        if (($newToken !== '' || $clear) && $this->canManageToken()) {
            NotificationSetting::setValue('telegram_bot_token', $clear ? '' : $newToken);
        }

        foreach ($data as $key => $value) {
            NotificationSetting::setValue($key, (string) $value);
        }

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.success')], redirect()->route('notificationcenter.settings.index'));
    }

    public function updateStockReport(Request $request)
    {
        $this->authorizeSettings();

        $request->validate([
            'stock_report_daily_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'stock_report_weekly_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'stock_report_weekly_day' => 'required|integer|min:1|max:7',
            'stock_report_top_products' => 'nullable|integer|min:0|max:50',
            'stock_report_location_ids' => 'nullable|array',
            'stock_report_location_ids.*' => 'integer',
        ]);

        $values = [
            'stock_report_daily_enabled' => $request->boolean('stock_report_daily_enabled') ? '1' : '0',
            'stock_report_daily_time' => $request->input('stock_report_daily_time'),
            'stock_report_weekly_enabled' => $request->boolean('stock_report_weekly_enabled') ? '1' : '0',
            'stock_report_weekly_day' => (string) (int) $request->input('stock_report_weekly_day'),
            'stock_report_weekly_time' => $request->input('stock_report_weekly_time'),
            'stock_report_low_stock_enabled' => $request->boolean('stock_report_low_stock_enabled') ? '1' : '0',
            'stock_report_skip_empty' => $request->boolean('stock_report_skip_empty') ? '1' : '0',
            'stock_report_top_products' => (string) (int) $request->input('stock_report_top_products', 10),
            'stock_report_location_ids' => implode(',', array_map('intval', (array) $request->input('stock_report_location_ids', []))),
        ];

        foreach ($values as $key => $value) {
            NotificationSetting::setValue($key, $value);
        }

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.success')], redirect()->route('notificationcenter.settings.index'));
    }

    /**
     * Send a stock report immediately (for testing / manual resend).
     */
    public function sendStockReportNow(Request $request, StockReportService $service)
    {
        $this->authorizeSettings();

        $request->validate([
            'period' => 'required|in:daily,weekly',
            'date' => 'nullable|date_format:Y-m-d',
        ]);

        @set_time_limit(300);

        $result = $service->send($request->input('period'), [
            'date' => $request->input('date') ?: 'yesterday',
            'business_id' => $request->session()->get('user.business_id'),
        ]);

        $ok = $result['groups'] > 0 && $result['failed'] === 0 && $result['sent'] > 0;
        $msg = sprintf('%s %s → %s: groups %d, sent %d, failed %d',
            $result['period'], $result['start'], $result['end'], $result['groups'], $result['sent'], $result['failed']);
        if (! empty($result['errors'])) {
            $msg .= ' — '.implode('; ', array_slice($result['errors'], 0, 3));
        }

        return $this->respondStatus(['success' => $ok, 'msg' => $msg], redirect()->route('notificationcenter.settings.index'));
    }

    public function storeStockSchedule(Request $request)
    {
        $this->authorizeSettings();
        $data = $this->validateStockSchedule($request);
        $data['business_id'] = $request->session()->get('user.business_id');

        StockReportSchedule::create($data);

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.success')], redirect()->route('notificationcenter.settings.index'));
    }

    public function updateStockSchedule(Request $request, int $id)
    {
        $this->authorizeSettings();
        $schedule = $this->findSchedule($request, $id);
        $data = $this->validateStockSchedule($request);

        $schedule->update($data);

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.success')], redirect()->route('notificationcenter.settings.index'));
    }

    public function destroyStockSchedule(Request $request, int $id)
    {
        $this->authorizeSettings();
        $schedule = $this->findSchedule($request, $id);
        $schedule->delete();

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.success')], redirect()->route('notificationcenter.settings.index'));
    }

    public function toggleStockSchedule(Request $request, int $id)
    {
        $this->authorizeSettings();
        $schedule = $this->findSchedule($request, $id);
        $schedule->update(['is_active' => ! $schedule->is_active]);

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.success')], redirect()->route('notificationcenter.settings.index'));
    }

    public function sendStockScheduleNow(Request $request, int $id, StockReportService $service)
    {
        $this->authorizeSettings();
        $schedule = $this->findSchedule($request, $id);
        @set_time_limit(300);

        $period = $schedule->period === 'weekly' ? 'weekly' : 'daily';
        $result = $service->send($period, [
            'date' => $request->input('date') ?: 'yesterday',
            'business_id' => $schedule->business_id ?: $request->session()->get('user.business_id'),
            'targets' => $schedule->toTargets(),
        ]);

        $ok = $result['failed'] === 0 && $result['sent'] > 0;
        $msg = sprintf('%s %s → %s: sent %d, failed %d',
            $result['period'], $result['start'], $result['end'], $result['sent'], $result['failed']);
        if (! empty($result['errors'])) {
            $msg .= ' — '.implode('; ', array_slice($result['errors'], 0, 3));
        }

        return $this->respondStatus(['success' => $ok, 'msg' => $msg], redirect()->route('notificationcenter.settings.index'));
    }

    protected function validateStockSchedule(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:120',
            'period' => 'required|in:daily,weekly',
            'schedule_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'schedule_weekday' => 'nullable|integer|min:1|max:7',
            'location_id' => 'nullable|integer',
            'location_ids' => 'nullable|array',
            'location_ids.*' => 'integer',
            'chat_id' => 'required|string|max:64',
            'chat_label' => 'nullable|string|max:120',
        ]);

        $locationIds = array_values(array_filter(array_map('intval', (array) ($validated['location_ids'] ?? []))));
        if (empty($locationIds) && ! empty($validated['location_id'])) {
            $locationIds = [(int) $validated['location_id']];
        }

        return [
            'name' => $validated['name'] ?? null,
            'period' => $validated['period'],
            'schedule_time' => $validated['schedule_time'],
            'schedule_weekday' => $validated['period'] === 'weekly' ? (int) ($validated['schedule_weekday'] ?? 1) : null,
            'location_id' => count($locationIds) === 1 ? $locationIds[0] : null,
            'location_ids' => $locationIds ? implode(',', $locationIds) : null,
            'chat_id' => trim($validated['chat_id']),
            'chat_label' => $validated['chat_label'] ?? null,
            'send_text' => $request->boolean('send_text', true),
            'send_pdf' => $request->boolean('send_pdf', true),
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    protected function findSchedule(Request $request, int $id): StockReportSchedule
    {
        $business_id = $request->session()->get('user.business_id');

        return StockReportSchedule::query()
            ->when($business_id, fn ($q) => $q->where(fn ($w) => $w->where('business_id', $business_id)->orWhereNull('business_id')))
            ->findOrFail($id);
    }

    protected function canManageToken(): bool
    {
        return \Modules\NotificationCenter\Services\PlatformAdmin::check();
    }

    protected function authorizeSettings(): void
    {
        $user = auth()->user();
        if (! $user || ! ($user->can('business_settings.access') || $user->can('notification_center.settings'))) {
            abort(403, 'Unauthorized action.');
        }
    }
}
