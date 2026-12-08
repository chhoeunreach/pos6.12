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

    });
</script>
@endsection
