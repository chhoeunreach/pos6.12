<?php

namespace Modules\NotificationCenter\Http\Controllers;

use App\BusinessLocation;
use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Modules\NotificationCenter\Entities\NotificationGroup;
use Modules\NotificationCenter\Entities\NotificationSetting;
use Modules\NotificationCenter\Services\StockReportService;

class NotificationSettingController extends Controller
{
    public function index()
    {
        $settings = [
            'telegram_bot_token' => NotificationSetting::getValue('telegram_bot_token', config('notificationcenter.telegram_bot_token')),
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

        return view('notificationcenter::settings.index', compact('settings', 'stockReport', 'business_locations'));
    }

    public function update(Request $request)
    {
        $this->authorizeSettings();

        $data = $request->validate([
            'telegram_bot_token' => 'nullable|string',
            'queue_enabled' => 'boolean',
            'pdf_engine' => 'nullable|string|max:50',
            'cleanup_days' => 'nullable|integer|min:1|max:90',
            'retry_attempts' => 'nullable|integer|min:0|max:10',
        ]);

        $data['queue_enabled'] = $request->boolean('queue_enabled', false);

        foreach ($data as $key => $value) {
            NotificationSetting::setValue($key, (string) $value);
        }

        return redirect()->route('notificationcenter.settings.index')
            ->with('status', ['success' => true, 'msg' => __('lang_v1.success')]);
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

        return redirect()->route('notificationcenter.settings.index')
            ->with('status', ['success' => true, 'msg' => __('lang_v1.success')]);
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

        return redirect()->route('notificationcenter.settings.index')
            ->with('status', ['success' => $ok, 'msg' => $msg]);
    }

    protected function authorizeSettings(): void
    {
        if (! auth()->user() || ! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }
    }
}
