@extends('layouts.app')
@section('title', 'Notification Settings')
@section('content')
@php
    $days = [1 => 'ច័ន្ទ (Mon)', 2 => 'អង្គារ (Tue)', 3 => 'ពុធ (Wed)', 4 => 'ព្រហស្បតិ៍ (Thu)', 5 => 'សុក្រ (Fri)', 6 => 'សៅរ៍ (Sat)', 7 => 'អាទិត្យ (Sun)'];
    // Which modal failed validation (reopened with its old input), if any.
    $failed = $errors->any() && is_string(old('_nc_form')) ? old('_nc_form') : null;
    $o = function ($form, $key, $default) use ($failed) {
        if ($failed !== $form) {
            return $default;
        }
        $v = old($key);

        return is_scalar($v) ? (string) $v : $default;
    };
    $on = fn ($form, $key, $current) => $failed === $form ? (bool) old($key) : (bool) $current;

    $tokenStatus = $settings['token_saved']
        ? 'Saved ('.$settings['token_hint'].')'
        : ($settings['env_token_set'] ? 'From .env' : 'Not set');
    $selectedLocations = collect($business_locations)->only($stockReport['location_ids'])->values();
    // After a failed save, show what was submitted: nothing sent means none selected (= all branches).
    $oldLocations = $failed === 'stock'
        ? (is_array(old('stock_report_location_ids')) ? array_map('intval', array_filter(old('stock_report_location_ids'), 'is_scalar')) : [])
        : $stockReport['location_ids'];
@endphp
<style>
    .nc-branches-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
    .nc-branches-actions .btn-link { padding: 0 4px; font-weight: 600; }
    .nc-branches-search { margin-bottom: 6px; border-radius: 8px; }
    .nc-branches-list { max-height: 228px; overflow-y: auto; border: 1px solid #e5e7eb; border-radius: 9px; padding: 4px; background: #fff; }
    .nc-branch { display: flex; align-items: center; gap: 9px; margin: 0; padding: 7px 9px; border-radius: 7px; font-weight: 500; color: #1f2937; cursor: pointer; }
    .nc-branch:hover { background: #f5f7ff; }
    .nc-branch input { margin: 0; accent-color: #4f46e5; flex: none; }
    .nc-branch.is-checked { background: #eef2ff; color: #3730a3; font-weight: 600; }
    .nc-branches-summary { margin: 6px 0 0; }
    #nc_set_schedule .select2-container--default .select2-selection--single,
    #nc_set_schedule .select2-container--default .select2-selection--multiple,
    #nc_set_schedule .select2-dropdown,
    #nc_set_schedule .select2-search--dropdown .select2-search__field,
    #nc_set_schedule .select2-search--inline .select2-search__field {
        background-color: #fff !important;
        color: #1f2937 !important;
        border-color: #d1d5db !important;
    }
    #nc_set_schedule .select2-results__option {
        background-color: #fff !important;
        color: #1f2937 !important;
    }
    #nc_set_schedule .select2-results__option--highlighted[aria-selected] {
        background-color: #4f46e5 !important;
        color: #fff !important;
    }
</style>
<div class="tw-px-3 lg:tw-px-5 tw-mx-auto tw-max-w-5xl">
    @include('notificationcenter::partials.nav')
    <div class="nc-page-head">
        <div>
            <h1 class="nc-page-title">Settings</h1>
            <p class="nc-page-sub">Telegram delivery and the per-branch stock report. Each section opens in its own form.</p>
        </div>
    </div>

    <div data-nc-region="settings-cards">
    {{-- 1. Telegram & delivery --}}
    <div class="nc-card">
        <div class="nc-card-head">
            <h2 class="nc-card-title"><span class="nc-card-icon"><i class="fa fa-paper-plane"></i></span> Telegram &amp; delivery</h2>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary" data-toggle="modal" data-target="#nc_set_general">
                <i class="fa fa-pencil"></i> Edit
            </button>
        </div>
        <div class="nc-card-body">
            <dl class="nc-kv">
                <div>
                    <dt>Main bot token</dt>
                    <dd><span class="nc-pill {{ $settings['token_saved'] || $settings['env_token_set'] ? 'nc-pill-on' : 'nc-pill-off' }}">{{ $tokenStatus }}</span></dd>
                </div>
                <div><dt>Queue notifications</dt><dd><span class="nc-pill {{ $settings['queue_enabled'] ? 'nc-pill-on' : '' }}">{{ $settings['queue_enabled'] ? 'On' : 'Off' }}</span></dd></div>
                <div><dt>PDF engine</dt><dd>{{ $settings['pdf_engine'] === 'mpdf' ? 'mPDF' : 'wkhtmltopdf' }}</dd></div>
                <div><dt>Log cleanup</dt><dd>{{ $settings['cleanup_days'] }} days</dd></div>
                <div><dt>Retry attempts</dt><dd>{{ $settings['retry_attempts'] }}</dd></div>
            </dl>
        </div>
    </div>

    {{-- 2. Stock report schedule --}}
    <div class="nc-card">
        <div class="nc-card-head">
            <h2 class="nc-card-title"><span class="nc-card-icon"><i class="fa fa-bar-chart"></i></span> Stock report schedule / កាលវិភាគរបាយការណ៍ស្តុក</h2>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary" data-toggle="modal" data-target="#nc_set_stock">
                <i class="fa fa-pencil"></i> Edit schedule
            </button>
        </div>
        <div class="nc-card-body">
            <dl class="nc-kv">
                <div>
                    <dt>Daily</dt>
                    <dd>
                        <span class="nc-pill {{ $stockReport['stock_report_daily_enabled'] === '1' ? 'nc-pill-on' : '' }}">{{ $stockReport['stock_report_daily_enabled'] === '1' ? 'On' : 'Off' }}</span>
                        {{ $stockReport['stock_report_daily_time'] }}
                    </dd>
                </div>
                <div>
                    <dt>Weekly</dt>
                    <dd>
                        <span class="nc-pill {{ $stockReport['stock_report_weekly_enabled'] === '1' ? 'nc-pill-on' : '' }}">{{ $stockReport['stock_report_weekly_enabled'] === '1' ? 'On' : 'Off' }}</span>
                        {{ $days[(int) $stockReport['stock_report_weekly_day']] ?? '' }} {{ $stockReport['stock_report_weekly_time'] }}
                    </dd>
                </div>
                <div><dt>Groups (daily / weekly)</dt><dd>{{ $stockReport['daily_groups'] }} / {{ $stockReport['weekly_groups'] }}</dd></div>
                <div><dt>Last sent (daily)</dt><dd>{{ $stockReport['daily_last_run'] ?: '—' }}</dd></div>
                <div><dt>Last sent (weekly)</dt><dd>{{ $stockReport['weekly_last_run'] ?: '—' }}</dd></div>
                <div>
                    <dt>Branches</dt>
                    <dd>{{ $selectedLocations->isEmpty() ? 'All active branches' : $selectedLocations->implode(', ') }}</dd>
                </div>
                <div><dt>Low stock list</dt><dd>{{ $stockReport['stock_report_low_stock_enabled'] === '1' ? 'Shown' : 'Hidden' }}</dd></div>
                <div><dt>Empty branches</dt><dd>{{ $stockReport['stock_report_skip_empty'] === '1' ? 'Hidden' : 'Shown' }}</dd></div>
                <div><dt>Top products (PDF)</dt><dd>{{ $stockReport['stock_report_top_products'] }}</dd></div>
            </dl>
            <p class="tw-text-xs tw-text-gray-500 tw-mt-4 tw-mb-0">
                ផ្ញើរបាយការណ៍ ទិញចូល / លក់ចេញ / ផ្ទេរ / កែតម្រូវ / ស្តុកនៅសល់ តាមសាខា ទៅ Telegram។
                បង្កើត Group នៅ <a class="tw-text-blue-600" href="{{ route('notificationcenter.groups.index', ['new' => 1]) }}">Groups</a> ដោយជ្រើស Module
                <b>Stock Report – Daily</b> ឬ <b>Stock Report – Weekly</b>។ Location ទទេ = គ្រប់សាខា, ជ្រើសសាខា = តែសាខានោះ។
            </p>
            <p class="tw-text-xs tw-text-amber-600 tw-mt-2 tw-mb-0">
                ⚠️ ការផ្ញើស្វ័យប្រវត្តិ ត្រូវការ <code>php artisan schedule:run</code> ដំណើរការរៀងរាល់ ១ នាទី (Cron / Windows Task Scheduler)។
            </p>
        </div>
    </div>

    {{-- 2b. Per-Location & Telegram Group Schedules --}}
    <div class="nc-card">
        <div class="nc-card-head">
            <h2 class="nc-card-title"><span class="nc-card-icon"><i class="fa fa-clock-o"></i></span> Multi-location Telegram schedules / កាលវិភាគតាមសាខា &amp; Telegram</h2>
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary" id="nc_add_schedule_btn">
                <i class="fa fa-plus"></i> Add schedule
            </button>
        </div>
        <div class="nc-card-body">
            @if($stockSchedules->isEmpty())
                <p class="tw-text-sm tw-text-gray-500 tw-mb-0">
                    No custom location schedules yet. Click <b>Add schedule</b> to send Location A at 08:00 to Telegram Group 1, Location B at 08:10 to Telegram Group 2, etc.
                </p>
            @else
                <div class="table-responsive">
                    <table class="table table-striped table-condensed nc-table" style="margin-bottom:0;">
                        <thead>
                            <tr>
                                <th>Location</th>
                                <th>Schedule</th>
                                <th>Telegram Group / Chat ID</th>
                                <th>Format</th>
                                <th>Status</th>
                                <th>Last sent</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($stockSchedules as $sched)
                                @php
                                    $locIds = $sched->getLocationIdsArray();
                                    $locName = empty($locIds)
                                        ? 'All active branches'
                                        : collect($locIds)->map(fn ($id) => $business_locations[$id] ?? ('Location #'.$id))->implode(', ');
                                    $schedData = [
                                        'id' => $sched->id,
                                        'name' => $sched->name,
                                        'period' => $sched->period,
                                        'schedule_time' => $sched->schedule_time,
                                        'schedule_weekday' => $sched->schedule_weekday ?: 1,
                                        'location_ids' => $locIds,
                                        'chat_id' => $sched->chat_id,
                                        'chat_label' => $sched->chat_label,
                                        'send_text' => (bool) $sched->send_text,
                                        'send_pdf' => (bool) $sched->send_pdf,
                                        'is_active' => (bool) $sched->is_active,
                                    ];
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $locName }}</strong>
                                        @if($sched->name)
                                            <div class="tw-text-xs tw-text-gray-500">{{ $sched->name }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="label label-default">{{ ucfirst($sched->period) }}</span>
                                        @if($sched->period === 'weekly')
                                            {{ $days[(int) $sched->schedule_weekday] ?? '' }}
                                        @endif
                                        <strong>{{ $sched->schedule_time }}</strong>
                                    </td>
                                    <td>
                                        {{ $sched->chat_label ?: $sched->chat_id }}
                                        @if($sched->chat_label)
                                            <div class="tw-text-xs tw-text-gray-500"><code>{{ $sched->chat_id }}</code></div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($sched->send_text)<span class="label label-info">Text</span>@endif
                                        @if($sched->send_pdf)<span class="label label-primary">PDF</span>@endif
                                    </td>
                                    <td>
                                        <form action="{{ route('notificationcenter.settings.stock-schedules.toggle', $sched->id) }}" method="POST" style="display:inline;" data-nc-ajax>
                                            @csrf
                                            <button type="submit" class="btn btn-xs {{ $sched->is_active ? 'btn-success' : 'btn-default' }}">
                                                {{ $sched->is_active ? 'Active' : 'Paused' }}
                                            </button>
                                        </form>
                                    </td>
                                    <td>{{ $sched->last_sent_on ?: '—' }}</td>
                                    <td class="text-right" style="white-space:nowrap;">
                                        <form action="{{ route('notificationcenter.settings.stock-schedules.send-now', $sched->id) }}" method="POST" style="display:inline;" data-nc-ajax>
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-default" title="Send now">
                                                <i class="fa fa-paper-plane"></i>
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-xs btn-primary nc-edit-schedule-btn" data-schedule='@json($schedData)' title="Edit">
                                            <i class="fa fa-pencil"></i>
                                        </button>
                                        <form action="{{ route('notificationcenter.settings.stock-schedules.destroy', $sched->id) }}" method="POST" style="display:inline;" data-nc-ajax onsubmit="return confirm('Delete this schedule?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-xs btn-danger" title="Delete">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- 3. Send now --}}
    <div class="nc-card tw-mb-8">
        <div class="nc-card-head">
            <h2 class="nc-card-title"><span class="nc-card-icon"><i class="fa fa-send-o"></i></span> Send a report now / ផ្ញើឥឡូវនេះ</h2>
            <div class="tw-flex tw-gap-2">
                <a href="{{ route('notificationcenter.logs.index') }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-ghost">មើល Logs</a>
                <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary" data-toggle="modal" data-target="#nc_set_send">
                    <i class="fa fa-paper-plane"></i> Send now
                </button>
            </div>
        </div>
        <div class="nc-card-body tw-text-sm tw-text-gray-600">
            Send a daily or weekly stock report for a chosen day to every stock report Group, without waiting for the schedule.
        </div>
    </div>
    </div>
</div>

{{-- ===== Modal: Telegram & delivery ===== --}}
<div class="modal fade" id="nc_set_general" tabindex="-1" role="dialog" aria-labelledby="nc_set_general_title">
    <div class="modal-dialog" role="document">
        <form class="modal-content" action="{{ route('notificationcenter.settings.update') }}" method="POST" autocomplete="off" data-nc-ajax>
            @csrf
            <input type="hidden" name="_nc_form" value="general">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                <h4 class="modal-title" id="nc_set_general_title">Telegram &amp; delivery</h4>
            </div>
            <div class="modal-body" data-nc-region="settings-general-body">
                @if($failed === 'general')
                    <div class="alert alert-danger"><ul class="list-unstyled" style="margin:0;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="form-group">
                    <label for="nc_s_token">Main bot token</label>
                    @if($settings['can_manage_token'])
                        <input type="password" name="telegram_bot_token" id="nc_s_token" class="form-control" value="" autocomplete="new-password"
                               placeholder="{{ $settings['token_saved'] ? 'Saved token '.$settings['token_hint'].' — type a new one to replace' : ($settings['env_token_set'] ? 'Using TELEGRAM_BOT_TOKEN from .env' : 'Not set') }}">
                        <p class="help-block">Shared by all businesses. Leave empty to keep the current token. .env TELEGRAM_BOT_TOKEN: {{ $settings['env_token_set'] ? 'set' : 'not set' }}.</p>
                        @if($settings['token_saved'])
                            <label class="nc-check">
                                <input type="checkbox" name="clear_telegram_bot_token" value="1" @if($failed === 'general' && old('clear_telegram_bot_token')) checked @endif>
                                <span>Remove saved token<small>Use TELEGRAM_BOT_TOKEN from .env instead.</small></span>
                            </label>
                        @endif
                    @else
                        <p class="form-control-static text-muted">
                            {{ $settings['token_saved'] ? 'A bot token is configured' : ($settings['env_token_set'] ? 'Using the bot token from .env' : 'No bot token configured') }}
                            — managed by the system administrator.
                        </p>
                    @endif
                </div>
                <label class="nc-check">
                    <input type="hidden" name="queue_enabled" value="0">
                    <input type="checkbox" name="queue_enabled" value="1" @if($on('general', 'queue_enabled', $settings['queue_enabled'])) checked @endif>
                    <span>Queue notifications<small>Send in the background queue instead of during the request.</small></span>
                </label>
                <div class="row" style="margin-top:8px;">
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="nc_s_pdf">PDF engine</label>
                            @php $engine = $o('general', 'pdf_engine', (string) $settings['pdf_engine']); @endphp
                            <select name="pdf_engine" id="nc_s_pdf" class="form-control">
                                <option value="wkhtmltopdf" @if($engine === 'wkhtmltopdf') selected @endif>wkhtmltopdf</option>
                                <option value="mpdf" @if($engine === 'mpdf') selected @endif>mPDF</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="nc_s_cleanup">Log cleanup (days)</label>
                            <input type="number" name="cleanup_days" id="nc_s_cleanup" class="form-control" min="1" max="90"
                                   value="{{ $o('general', 'cleanup_days', (string) $settings['cleanup_days']) }}">
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="nc_s_retry">Retry attempts</label>
                            <input type="number" name="retry_attempts" id="nc_s_retry" class="form-control" min="0" max="10"
                                   value="{{ $o('general', 'retry_attempts', (string) $settings['retry_attempts']) }}">
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Save</button>
            </div>
        </form>
    </div>
</div>

{{-- ===== Modal: Stock report schedule ===== --}}
<div class="modal fade" id="nc_set_stock" tabindex="-1" role="dialog" aria-labelledby="nc_set_stock_title">
    <div class="modal-dialog modal-lg" role="document">
        <form class="modal-content" action="{{ route('notificationcenter.settings.stock-report') }}" method="POST" data-nc-ajax>
            @csrf
            <input type="hidden" name="_nc_form" value="stock">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                <h4 class="modal-title" id="nc_set_stock_title">Stock report schedule / កាលវិភាគរបាយការណ៍ស្តុក</h4>
            </div>
            <div class="modal-body">
                @if($failed === 'stock')
                    <div class="alert alert-danger"><ul class="list-unstyled" style="margin:0;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="row">
                    <div class="col-sm-6">
                        <p class="nc-section-title">Daily</p>
                        <label class="nc-check">
                            <input type="checkbox" name="stock_report_daily_enabled" value="1" @if($on('stock', 'stock_report_daily_enabled', $stockReport['stock_report_daily_enabled'] === '1')) checked @endif>
                            <span>ផ្ញើប្រចាំថ្ងៃ (Daily)<small>Yesterday's report, every day.</small></span>
                        </label>
                        <div class="form-group">
                            <label for="nc_s_daily_time">ម៉ោងផ្ញើ (Send time)</label>
                            <input type="time" name="stock_report_daily_time" id="nc_s_daily_time" class="form-control" required
                                   value="{{ $o('stock', 'stock_report_daily_time', (string) $stockReport['stock_report_daily_time']) }}">
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <p class="nc-section-title">Weekly</p>
                        <label class="nc-check">
                            <input type="checkbox" name="stock_report_weekly_enabled" value="1" @if($on('stock', 'stock_report_weekly_enabled', $stockReport['stock_report_weekly_enabled'] === '1')) checked @endif>
                            <span>ផ្ញើប្រចាំសប្តាហ៍ (Weekly)<small>The last 7 days, once a week.</small></span>
                        </label>
                        <div class="row">
                            <div class="col-xs-6">
                                <div class="form-group">
                                    <label for="nc_s_weekly_day">ថ្ងៃ (Day)</label>
                                    @php $wd = $o('stock', 'stock_report_weekly_day', (string) $stockReport['stock_report_weekly_day']); @endphp
                                    <select name="stock_report_weekly_day" id="nc_s_weekly_day" class="form-control">
                                        @foreach($days as $num => $label)
                                            <option value="{{ $num }}" @if($wd === (string) $num) selected @endif>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-xs-6">
                                <div class="form-group">
                                    <label for="nc_s_weekly_time">ម៉ោង (Time)</label>
                                    <input type="time" name="stock_report_weekly_time" id="nc_s_weekly_time" class="form-control" required
                                           value="{{ $o('stock', 'stock_report_weekly_time', (string) $stockReport['stock_report_weekly_time']) }}">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <hr style="margin:6px 0 14px;">
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group nc-branches" id="nc_s_locations">
                            <div class="nc-branches-head">
                                <label style="margin:0;">សាខាដែលត្រូវរាប់បញ្ចូល (Branches)</label>
                                <span class="nc-branches-actions">
                                    <button type="button" class="btn btn-link btn-xs" data-nc-branches="all">Select all</button>
                                    <button type="button" class="btn btn-link btn-xs" data-nc-branches="none">Clear</button>
                                </span>
                            </div>
                            @if(count($business_locations) > 6)
                                <input type="search" class="form-control input-sm nc-branches-search" placeholder="Search branch…" aria-label="Search branch">
                            @endif
                            <div class="nc-branches-list" role="group" aria-label="Branches">
                                @forelse($business_locations as $id => $name)
                                    <label class="nc-branch" data-name="{{ \Illuminate\Support\Str::lower($name) }}">
                                        <input type="checkbox" name="stock_report_location_ids[]" value="{{ $id }}" @if(in_array((int) $id, $oldLocations, true)) checked @endif>
                                        <span>{{ $name }}</span>
                                    </label>
                                @empty
                                    <p class="text-muted" style="margin:6px 0;">No branches.</p>
                                @endforelse
                            </div>
                            <p class="help-block nc-branches-summary"></p>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <label class="nc-check">
                            <input type="checkbox" name="stock_report_low_stock_enabled" value="1" @if($on('stock', 'stock_report_low_stock_enabled', $stockReport['stock_report_low_stock_enabled'] === '1')) checked @endif>
                            <span>បង្ហាញទំនិញជិតអស់<small>Uses each product's Alert Quantity.</small></span>
                        </label>
                        <label class="nc-check">
                            <input type="checkbox" name="stock_report_skip_empty" value="1" @if($on('stock', 'stock_report_skip_empty', $stockReport['stock_report_skip_empty'] === '1')) checked @endif>
                            <span>លាក់សាខាដែលគ្មានប្រតិបត្តិការ<small>Hide branches with no activity and no stock.</small></span>
                        </label>
                        <div class="form-group" style="margin-top:10px;">
                            <label for="nc_s_top">ចំនួនទំនិញលក់ដាច់ជាងគេ (PDF)</label>
                            <input type="number" name="stock_report_top_products" id="nc_s_top" class="form-control" min="0" max="50" style="max-width:140px;"
                                   value="{{ $o('stock', 'stock_report_top_products', (string) $stockReport['stock_report_top_products']) }}">
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Save schedule</button>
            </div>
        </form>
    </div>
</div>

{{-- ===== Modal: Send now ===== --}}
<div class="modal fade" id="nc_set_send" tabindex="-1" role="dialog" aria-labelledby="nc_set_send_title">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="nc_send_now_form" action="{{ route('notificationcenter.settings.stock-report.send-now') }}" method="POST" data-nc-ajax>
            @csrf
            <input type="hidden" name="_nc_form" value="send">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                <h4 class="modal-title" id="nc_set_send_title">Send a stock report now</h4>
            </div>
            <div class="modal-body">
                @if($failed === 'send')
                    <div class="alert alert-danger"><ul class="list-unstyled" style="margin:0;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nc_s_period">ប្រភេទ (Type)</label>
                            @php $period = $o('send', 'period', 'daily'); @endphp
                            <select name="period" id="nc_s_period" class="form-control">
                                <option value="daily" @if($period === 'daily') selected @endif>Daily</option>
                                <option value="weekly" @if($period === 'weekly') selected @endif>Weekly</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nc_s_date">ថ្ងៃចុងក្រោយនៃរបាយការណ៍ (Last day)</label>
                            <input type="date" name="date" id="nc_s_date" class="form-control"
                                   value="{{ $o('send', 'date', \Carbon\Carbon::yesterday()->toDateString()) }}">
                        </div>
                    </div>
                </div>
                <p class="help-block" style="margin:0;">The report goes out right away to every active stock report Group of this business.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="nc_send_now_btn"><i class="fa fa-paper-plane"></i> ផ្ញើឥឡូវនេះ (Send now)</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('javascript')
<script>
    $(document).ready(function () {
        // Reopen the form that failed validation.
        // Branches: tick any number of them; none ticked = every active branch.
        function branchesUi() {
            var $box = $('#nc_s_locations');
            var $boxes = $box.find('input[type="checkbox"]');
            var n = $boxes.filter(':checked').length;
            $boxes.each(function () { $(this).closest('.nc-branch').toggleClass('is-checked', this.checked); });
            $box.find('.nc-branches-summary').text(n === 0
                ? 'មិនជ្រើសសោះ = គ្រប់សាខាសកម្ម (all active branches).'
                : n + ' / ' + $boxes.length + ' branch(es) selected.');
        }
        $(document).on('change', '#nc_s_locations input[type="checkbox"]', branchesUi);
        $(document).on('click', '#nc_s_locations [data-nc-branches]', function () {
            var all = $(this).attr('data-nc-branches') === 'all';
            // "Select all" ticks only the branches the search shows.
            $('#nc_s_locations .nc-branch').filter(function () { return this.style.display !== 'none'; })
                .find('input[type="checkbox"]').prop('checked', all);
            if (!all) { $('#nc_s_locations input[type="checkbox"]').prop('checked', false); }
            branchesUi();
        });
        $(document).on('input', '#nc_s_locations .nc-branches-search', function () {
            var q = String($(this).val() || '').toLowerCase().trim();
            $('#nc_s_locations .nc-branch').each(function () {
                $(this).toggle(!q || String($(this).attr('data-name') || '').indexOf(q) !== -1);
            });
        });
        $('#nc_set_stock').on('show.bs.modal', function (e) {
            if (e.target !== this) { return; }
            $('#nc_s_locations .nc-branches-search').val('');
            $('#nc_s_locations .nc-branch').show();
            branchesUi();
        });
        branchesUi();

        var failed = @json($failed);
        var modals = { general: '#nc_set_general', stock: '#nc_set_stock', send: '#nc_set_send' };
        if (failed && modals[failed]) { $(modals[failed]).modal('show'); }

        function toggleScheduleWeekday() {
            var isWeekly = $('#nc_sched_period').val() === 'weekly';
            $('#nc_sched_weekday_wrap').toggle(isWeekly);
        }
        $('#nc_sched_period').on('change', toggleScheduleWeekday);

        if ($.fn.select2) {
            $('#nc_sched_location_id').select2({
                dropdownParent: $('#nc_set_schedule'),
                width: '100%',
                placeholder: 'All active branches (leave empty for all)',
                allowClear: true
            });
            $('#nc_sched_group_preset').select2({
                dropdownParent: $('#nc_set_schedule'),
                width: '100%',
                placeholder: '-- Select a saved group or enter Chat ID below --',
                allowClear: true
            });
        }

        $('#nc_sched_group_preset').on('change', function () {
            var $opt = $(this).find('option:selected');
            var chatId = $opt.val();
            if (chatId) {
                $('#nc_sched_chat_id').val(chatId);
                $('#nc_sched_chat_label').val($opt.data('label') || '');
            }
        });

        $('#nc_add_schedule_btn').on('click', function () {
            var $form = $('#nc_schedule_form');
            $form.attr('action', '{{ route('notificationcenter.settings.stock-schedules.store') }}');
            $form.find('input[name="_method"]').remove();
            $('#nc_set_schedule_title').text('Add Stock Report Schedule');
            $('#nc_sched_name').val('');
            $('#nc_sched_location_id').val([]).trigger('change');
            $('#nc_sched_period').val('daily');
            $('#nc_sched_weekday').val('1');
            $('#nc_sched_time').val('08:00');
            $('#nc_sched_group_preset').val('').trigger('change');
            $('#nc_sched_chat_id').val('');
            $('#nc_sched_chat_label').val('');
            $('#nc_sched_send_text').prop('checked', true);
            $('#nc_sched_send_pdf').prop('checked', true);
            $('#nc_sched_is_active').prop('checked', true);
            toggleScheduleWeekday();
            $('#nc_set_schedule').modal('show');
        });

        $(document).on('click', '.nc-edit-schedule-btn', function () {
            var d = $(this).data('schedule');
            var $form = $('#nc_schedule_form');
            var updateUrl = '{{ route('notificationcenter.settings.stock-schedules.update', ['id' => '__ID__']) }}'.replace('__ID__', d.id);
            $form.attr('action', updateUrl);
            if (!$form.find('input[name="_method"]').length) {
                $form.append('<input type="hidden" name="_method" value="PUT">');
            }
            $('#nc_set_schedule_title').text('Edit Stock Report Schedule');
            $('#nc_sched_name').val(d.name || '');
            $('#nc_sched_location_id').val((d.location_ids || []).map(String)).trigger('change');
            $('#nc_sched_period').val(d.period || 'daily');
            $('#nc_sched_weekday').val(d.schedule_weekday || 1);
            $('#nc_sched_time').val(d.schedule_time || '08:00');
            $('#nc_sched_group_preset').val('').trigger('change');
            $('#nc_sched_chat_id').val(d.chat_id || '');
            $('#nc_sched_chat_label').val(d.chat_label || '');
            $('#nc_sched_send_text').prop('checked', !!d.send_text);
            $('#nc_sched_send_pdf').prop('checked', !!d.send_pdf);
            $('#nc_sched_is_active').prop('checked', !!d.is_active);
            toggleScheduleWeekday();
            $('#nc_set_schedule').modal('show');
        });

    });
</script>

{{-- ===== Modal: Add / Edit Stock Report Schedule ===== --}}
<div class="modal fade" id="nc_set_schedule" tabindex="-1" role="dialog" aria-labelledby="nc_set_schedule_title">
    <div class="modal-dialog" role="document">
        <form id="nc_schedule_form" class="modal-content" action="{{ route('notificationcenter.settings.stock-schedules.store') }}" method="POST" autocomplete="off" data-nc-ajax>
            @csrf
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                <h4 class="modal-title" id="nc_set_schedule_title">Add Stock Report Schedule</h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="nc_sched_name">Label / Name (optional)</label>
                    <input type="text" class="form-control" id="nc_sched_name" name="name" placeholder="e.g. Location A Morning">
                </div>
                <div class="form-group">
                    <label for="nc_sched_location_id">Location / Branch <small class="text-muted">(leave empty = all active branches)</small></label>
                    <select class="form-control" id="nc_sched_location_id" name="location_ids[]" multiple="multiple">
                        @foreach($business_locations as $locId => $locName)
                            <option value="{{ $locId }}">{{ $locName }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="row">
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="nc_sched_period">Period</label>
                            <select class="form-control" id="nc_sched_period" name="period">
                                <option value="daily">Daily</option>
                                <option value="weekly">Weekly</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-4" id="nc_sched_weekday_wrap" style="display:none;">
                        <div class="form-group">
                            <label for="nc_sched_weekday">Day</label>
                            <select class="form-control" id="nc_sched_weekday" name="schedule_weekday">
                                @foreach($days as $dNum => $dLabel)
                                    <option value="{{ $dNum }}">{{ $dLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="nc_sched_time">Time (HH:MM)</label>
                            <input type="time" class="form-control" id="nc_sched_time" name="schedule_time" value="08:00" required>
                        </div>
                    </div>
                </div>
                @if($telegramGroups->isNotEmpty())
                <div class="form-group">
                    <label for="nc_sched_group_preset">Pick existing Telegram Group (optional)</label>
                    <select class="form-control" id="nc_sched_group_preset">
                        <option value="">-- Select a saved group or enter Chat ID below --</option>
                        @foreach($telegramGroups as $tg)
                            <option value="{{ $tg->chat_id }}" data-label="{{ $tg->name }}">{{ $tg->name }} ({{ $tg->chat_id }})</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nc_sched_chat_id">Telegram Chat ID <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="nc_sched_chat_id" name="chat_id" placeholder="-1001234567890" required>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label for="nc_sched_chat_label">Telegram Group Name</label>
                            <input type="text" class="form-control" id="nc_sched_chat_label" name="chat_label" placeholder="e.g. Group 1">
                        </div>
                    </div>
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" id="nc_sched_send_text" name="send_text" value="1" checked> Send text summary</label>
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" id="nc_sched_send_pdf" name="send_pdf" value="1" checked> Send PDF attachment</label>
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" id="nc_sched_is_active" name="is_active" value="1" checked> Active</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save schedule</button>
            </div>
        </form>
    </div>
</div>
@endsection
