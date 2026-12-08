@extends('layouts.app')
@section('title', 'Notification Settings')
@section('content')
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-3xl">
    <h1 class="tw-text-lg tw-font-semibold tw-text-gray-800 tw-mb-4">Notification Settings</h1>
    <form action="{{ route('notificationcenter.settings.update') }}" method="POST" class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-6 tw-space-y-4">
        @csrf
        <div>
            <label class="tw-block tw-text-sm tw-font-medium tw-text-gray-700">Telegram Bot Token</label>
            @if($settings['can_manage_token'])
                <input type="password" name="telegram_bot_token" value="" autocomplete="new-password"
                       placeholder="{{ $settings['token_saved'] ? 'Saved token '.$settings['token_hint'].' — type a new one to replace' : ($settings['env_token_set'] ? 'Using TELEGRAM_BOT_TOKEN from .env' : 'Not set') }}"
                       class="tw-w-full tw-border tw-border-gray-300 tw-rounded-lg tw-px-3 tw-py-2 tw-text-sm">
                @error('telegram_bot_token')<p class="tw-text-xs tw-text-red-500 tw-mt-1">Invalid token format (expected 123456789:ABC...)</p>@enderror
                @if($settings['token_saved'])
                    <label class="tw-flex tw-items-center tw-gap-2 tw-text-xs tw-mt-1">
                        <input type="checkbox" name="clear_telegram_bot_token" value="1"> Remove saved token (use .env)
                    </label>
                @endif
                <p class="tw-text-xs tw-text-gray-400 tw-mt-1">
                    Shared by all businesses. Leave empty to keep the current token. .env TELEGRAM_BOT_TOKEN: {{ $settings['env_token_set'] ? 'set' : 'not set' }}.
                </p>
            @else
                <p class="tw-text-sm tw-text-gray-500">
                    {{ $settings['token_saved'] ? 'A bot token is configured' : ($settings['env_token_set'] ? 'Using the bot token from .env' : 'No bot token configured') }}
                    — managed by the system administrator.
                </p>
            @endif
        </div>
        <div>
            <label class="tw-flex tw-items-center tw-gap-2 tw-text-sm">
                <input type="hidden" name="queue_enabled" value="0">
                <input type="checkbox" name="queue_enabled" value="1" @if($settings['queue_enabled']) checked @endif> Queue Notifications
            </label>
        </div>
        <div>
            <label class="tw-block tw-text-sm tw-font-medium tw-text-gray-700">PDF Engine</label>
            <select name="pdf_engine" class="tw-w-full tw-border tw-border-gray-300 tw-rounded-lg tw-px-3 tw-py-2 tw-text-sm">
                <option value="wkhtmltopdf" @if($settings['pdf_engine'] === 'wkhtmltopdf') selected @endif>wkhtmltopdf</option>
                <option value="mpdf" @if($settings['pdf_engine'] === 'mpdf') selected @endif>mPDF</option>
            </select>
        </div>
        <div>
            <label class="tw-block tw-text-sm tw-font-medium tw-text-gray-700">Log Cleanup (days)</label>
            <input type="number" name="cleanup_days" value="{{ $settings['cleanup_days'] }}" min="1" max="90" class="tw-w-full tw-border tw-border-gray-300 tw-rounded-lg tw-px-3 tw-py-2 tw-text-sm">
        </div>
        <div>
            <label class="tw-block tw-text-sm tw-font-medium tw-text-gray-700">Retry Attempts</label>
            <input type="number" name="retry_attempts" value="{{ $settings['retry_attempts'] }}" min="0" max="10" class="tw-w-full tw-border tw-border-gray-300 tw-rounded-lg tw-px-3 tw-py-2 tw-text-sm">
        </div>
        <div class="tw-flex tw-gap-2">
            <button type="submit" class="tw-dw-btn tw-dw-btn-primary">Save</button>
            <a href="{{ route('notificationcenter.groups.index') }}" class="tw-dw-btn tw-dw-btn-ghost">Back to Groups</a>
        </div>
    </form>

    @php
        $days = [1 => 'ច័ន្ទ (Mon)', 2 => 'អង្គារ (Tue)', 3 => 'ពុធ (Wed)', 4 => 'ព្រហស្បតិ៍ (Thu)', 5 => 'សុក្រ (Fri)', 6 => 'សៅរ៍ (Sat)', 7 => 'អាទិត្យ (Sun)'];
        $input = 'tw-border tw-border-gray-300 tw-rounded-lg tw-px-3 tw-py-2 tw-text-sm';
    @endphp

    <h2 class="tw-text-lg tw-font-semibold tw-text-gray-800 tw-mt-8 tw-mb-1">📊 Stock Report Schedule / កាលវិភាគរបាយការណ៍ស្តុក</h2>
    <p class="tw-text-xs tw-text-gray-500 tw-mb-4">
        ផ្ញើរបាយការណ៍ ទិញចូល / លក់ចេញ / ផ្ទេរ / កែតម្រូវ / ស្តុកនៅសល់ តាមសាខា ទៅ Telegram។
        បង្កើត Group នៅ <a class="tw-text-blue-600" href="{{ route('notificationcenter.groups.index', ['new' => 1]) }}">Groups</a> ដោយជ្រើស Module
        <b>Stock Report – Daily</b> ឬ <b>Stock Report – Weekly</b>។
        Location ទទេ = របាយការណ៍គ្រប់សាខា (សម្រាប់មេ), ជ្រើសសាខា = តែសាខានោះ។
    </p>

    <form action="{{ route('notificationcenter.settings.stock-report') }}" method="POST" class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-6 tw-space-y-5">
        @csrf
        <div class="tw-grid tw-grid-cols-1 md:tw-grid-cols-2 tw-gap-4">
            <div class="tw-border tw-rounded-lg tw-p-4">
                <label class="tw-flex tw-items-center tw-gap-2 tw-text-sm tw-font-medium">
                    <input type="checkbox" name="stock_report_daily_enabled" value="1" @if($stockReport['stock_report_daily_enabled'] === '1') checked @endif>
                    ផ្ញើប្រចាំថ្ងៃ (Daily)
                </label>
                <label class="tw-block tw-text-xs tw-text-gray-600 tw-mt-3">ម៉ោងផ្ញើ (របាយការណ៍ថ្ងៃម្សិលមិញ)</label>
                <input type="time" name="stock_report_daily_time" value="{{ $stockReport['stock_report_daily_time'] }}" class="{{ $input }} tw-w-full" required>
                <p class="tw-text-xs tw-text-gray-400 tw-mt-2">
                    Groups: {{ $stockReport['daily_groups'] }} · ផ្ញើចុងក្រោយ: {{ $stockReport['daily_last_run'] ?: '—' }}
                </p>
            </div>
            <div class="tw-border tw-rounded-lg tw-p-4">
                <label class="tw-flex tw-items-center tw-gap-2 tw-text-sm tw-font-medium">
                    <input type="checkbox" name="stock_report_weekly_enabled" value="1" @if($stockReport['stock_report_weekly_enabled'] === '1') checked @endif>
                    ផ្ញើប្រចាំសប្តាហ៍ (Weekly — ៧ថ្ងៃមុន)
                </label>
                <div class="tw-flex tw-gap-2 tw-mt-3">
                    <div class="tw-flex-1">
                        <label class="tw-block tw-text-xs tw-text-gray-600">ថ្ងៃ</label>
                        <select name="stock_report_weekly_day" class="{{ $input }} tw-w-full">
                            @foreach($days as $num => $label)
                                <option value="{{ $num }}" @if((string) $stockReport['stock_report_weekly_day'] === (string) $num) selected @endif>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tw-flex-1">
                        <label class="tw-block tw-text-xs tw-text-gray-600">ម៉ោង</label>
                        <input type="time" name="stock_report_weekly_time" value="{{ $stockReport['stock_report_weekly_time'] }}" class="{{ $input }} tw-w-full" required>
                    </div>
                </div>
                <p class="tw-text-xs tw-text-gray-400 tw-mt-2">
                    Groups: {{ $stockReport['weekly_groups'] }} · ផ្ញើចុងក្រោយ: {{ $stockReport['weekly_last_run'] ?: '—' }}
                </p>
            </div>
        </div>

        <div class="tw-grid tw-grid-cols-1 md:tw-grid-cols-2 tw-gap-4">
            <div>
                <label class="tw-block tw-text-sm tw-font-medium tw-text-gray-700">សាខាដែលត្រូវរាប់បញ្ចូល</label>
                <select name="stock_report_location_ids[]" multiple size="8" class="{{ $input }} tw-w-full">
                    @foreach($business_locations as $id => $name)
                        <option value="{{ $id }}" @if(in_array((int) $id, $stockReport['location_ids'], true)) selected @endif>{{ $name }}</option>
                    @endforeach
                </select>
                <p class="tw-text-xs tw-text-gray-400 tw-mt-1">មិនជ្រើសសោះ = គ្រប់សាខាសកម្ម។ Ctrl + Click ដើម្បីជ្រើសច្រើន។</p>
            </div>
            <div class="tw-space-y-3">
                <label class="tw-flex tw-items-center tw-gap-2 tw-text-sm">
                    <input type="checkbox" name="stock_report_low_stock_enabled" value="1" @if($stockReport['stock_report_low_stock_enabled'] === '1') checked @endif>
                    បង្ហាញទំនិញជិតអស់ (តាម Alert Quantity របស់ទំនិញ)
                </label>
                <label class="tw-flex tw-items-center tw-gap-2 tw-text-sm">
                    <input type="checkbox" name="stock_report_skip_empty" value="1" @if($stockReport['stock_report_skip_empty'] === '1') checked @endif>
                    លាក់សាខាដែលគ្មានប្រតិបត្តិការ និងគ្មានស្តុក
                </label>
                <div>
                    <label class="tw-block tw-text-sm tw-font-medium tw-text-gray-700">ចំនួនទំនិញលក់ដាច់ជាងគេ (PDF)</label>
                    <input type="number" name="stock_report_top_products" min="0" max="50" value="{{ $stockReport['stock_report_top_products'] }}" class="{{ $input }} tw-w-32">
                </div>
            </div>
        </div>

        <div class="tw-flex tw-gap-2">
            <button type="submit" class="tw-dw-btn tw-dw-btn-primary">Save Schedule</button>
        </div>
        <p class="tw-text-xs tw-text-amber-600">
            ⚠️ ការផ្ញើស្វ័យប្រវត្តិ ត្រូវការ <code>php artisan schedule:run</code> ដំណើរការរៀងរាល់ ១ នាទី (Cron / Windows Task Scheduler)។
        </p>
    </form>

    <form action="{{ route('notificationcenter.settings.stock-report.send-now') }}" method="POST"
          class="tw-bg-white tw-rounded-lg tw-shadow-sm tw-border tw-p-6 tw-mt-4 tw-mb-8 tw-flex tw-flex-wrap tw-items-end tw-gap-3"
          onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').innerText = 'កំពុងផ្ញើ...';">
        @csrf
        <div>
            <label class="tw-block tw-text-xs tw-text-gray-600">ប្រភេទ</label>
            <select name="period" class="{{ $input }}">
                <option value="daily">Daily</option>
                <option value="weekly">Weekly</option>
            </select>
        </div>
        <div>
            <label class="tw-block tw-text-xs tw-text-gray-600">ថ្ងៃចុងក្រោយនៃរបាយការណ៍</label>
            <input type="date" name="date" value="{{ \Carbon\Carbon::yesterday()->toDateString() }}" class="{{ $input }}">
        </div>
        <button type="submit" class="tw-dw-btn tw-dw-btn-secondary">📤 ផ្ញើឥឡូវនេះ (Send now)</button>
        <a href="{{ route('notificationcenter.logs.index') }}" class="tw-dw-btn tw-dw-btn-ghost">មើល Logs</a>
    </form>
</div>
@endsection
