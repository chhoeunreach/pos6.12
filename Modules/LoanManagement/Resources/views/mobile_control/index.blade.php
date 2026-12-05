@extends('loanmanagement::layouts.app')
@section('title', 'Mobile App Control')

@section('loan_css')
<style>
    .mc-shell { color: #0f172a; padding-bottom: 48px; }
    .mc-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
    .mc-header h1 { margin: 0; font-size: 24px; font-weight: 800; color: #0f172a; }
    .mc-header p { margin: 4px 0 0; font-size: 13px; color: #64748b; }
    .mc-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 20px; }
    .mc-kpi { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; }
    .mc-kpi .mc-kpi-label { font-size: 12px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .04em; }
    .mc-kpi .mc-kpi-value { font-size: 24px; font-weight: 800; margin-top: 6px; color: #0f172a; }
    .mc-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
    .mc-tab-btn { border: 1px solid #cbd5e1; background: #fff; color: #334155; padding: 9px 16px; border-radius: 999px; font-weight: 600; font-size: 13px; text-decoration: none !important; cursor: pointer; }
    .mc-tab-btn.active { background: #2563eb; border-color: #2563eb; color: #fff; }
    .mc-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 22px; margin-bottom: 18px; box-shadow: 0 1px 2px rgba(15, 23, 42, .04); }
    .mc-card h3 { margin-top: 0; font-size: 17px; font-weight: 700; color: #0f172a; margin-bottom: 14px; }
    .mc-switch-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; margin-bottom: 12px; }
    .mc-badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
    .mc-badge-pending { background: #fef3c7; color: #92400e; }
    .mc-badge-approved { background: #dcfce7; color: #166534; }
    .mc-badge-terminated, .mc-badge-rejected { background: #fee2e2; color: #991b1b; }
</style>
@endsection

@section('content')
<div class="mc-shell">
    <div class="mc-header">
        <div>
            <h1>Mobile App Control Center</h1>
            <p>Manage app versions, maintenance mode, push alert broadcasts, direct Live Chat to customers, and device session security.</p>
        </div>
        <div>
            <span class="mc-badge {{ !empty($config['mobile_maintenance_mode']) ? 'mc-badge-terminated' : 'mc-badge-approved' }}">
                {{ !empty($config['mobile_maintenance_mode']) ? 'Maintenance Active' : 'App Online · v'.$config['mobile_latest_version'] }}
            </span>
        </div>
    </div>

    @if(session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul style="margin:0;padding-left:18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mc-kpis">
        <div class="mc-kpi">
            <div class="mc-kpi-label">Latest / Min Version</div>
            <div class="mc-kpi-value">{{ $config['mobile_latest_version'] }} / {{ $config['mobile_min_version'] }}</div>
        </div>
        <div class="mc-kpi">
            <div class="mc-kpi-label">Pending Device Logins</div>
            <div class="mc-kpi-value" style="color:#d97706;">{{ $counts['pending'] }}</div>
        </div>
        <div class="mc-kpi">
            <div class="mc-kpi-label">Active Approved Devices</div>
            <div class="mc-kpi-value" style="color:#16a34a;">{{ $counts['approved'] }}</div>
        </div>
        <div class="mc-kpi">
            <div class="mc-kpi-label">Terminated / Rejected</div>
            <div class="mc-kpi-value" style="color:#dc2626;">{{ $counts['terminated'] }}</div>
        </div>
    </div>

    <div class="mc-tabs">
        <a href="{{ route('loan-management.mobile-control.index', ['tab' => 'version']) }}" class="mc-tab-btn {{ $activeTab === 'version' ? 'active' : '' }}">App Version &amp; Security</a>
        <a href="{{ route('loan-management.mobile-control.index', ['tab' => 'alerts']) }}" class="mc-tab-btn {{ $activeTab === 'alerts' ? 'active' : '' }}">Alert Notifications</a>
        <a href="{{ route('loan-management.mobile-control.index', ['tab' => 'chat']) }}" class="mc-tab-btn {{ $activeTab === 'chat' ? 'active' : '' }}">Live Chat to Customer</a>
        <a href="{{ route('loan-management.mobile-control.index', ['tab' => 'devices']) }}" class="mc-tab-btn {{ $activeTab === 'devices' ? 'active' : '' }}">Device Logins ({{ $counts['pending'] }} Pending)</a>
    </div>

    @if($activeTab === 'version')
    <div class="mc-card">
        <h3>App Version &amp; Access Control</h3>
        <form method="POST" action="{{ route('loan-management.mobile-control.version.update') }}">
            @csrf
            <div class="row">
                <div class="col-md-4 form-group">
                    <label>Latest App Version (e.g. 1.2.0)</label>
                    <input type="text" name="mobile_latest_version" class="form-control" value="{{ old('mobile_latest_version', $config['mobile_latest_version']) }}" required>
                </div>
                <div class="col-md-4 form-group">
                    <label>Minimum Supported Version (Force Update below this)</label>
                    <input type="text" name="mobile_min_version" class="form-control" value="{{ old('mobile_min_version', $config['mobile_min_version']) }}" required>
                </div>
                <div class="col-md-4 form-group">
                    <label>Store / APK Update URL</label>
                    <input type="text" name="mobile_update_url" class="form-control" placeholder="https://play.google.com/store/apps/..." value="{{ old('mobile_update_url', $config['mobile_update_url']) }}">
                </div>
            </div>

            <div class="form-group">
                <label>Update / Maintenance Message</label>
                <textarea name="mobile_update_message" rows="3" class="form-control" placeholder="Please update KNEAYERNG LOAN app to the latest version for better performance and security.">{{ old('mobile_update_message', $config['mobile_update_message']) }}</textarea>
            </div>

            <div class="mc-switch-row">
                <div>
                    <strong>Force Update Now</strong>
                    <div class="text-muted small">Requires all mobile users to update before using the app.</div>
                </div>
                <input type="checkbox" name="mobile_force_update" value="1" {{ !empty($config['mobile_force_update']) ? 'checked' : '' }} style="width:20px;height:20px;">
            </div>

            <div class="mc-switch-row">
                <div>
                    <strong>Maintenance Mode</strong>
                    <div class="text-muted small">Temporarily pauses mobile app usage and shows the maintenance message.</div>
                </div>
                <input type="checkbox" name="mobile_maintenance_mode" value="1" {{ !empty($config['mobile_maintenance_mode']) ? 'checked' : '' }} style="width:20px;height:20px;">
            </div>

            <div class="mc-switch-row">
                <div>
                    <strong>Require Admin Approval for New Device Logins</strong>
                    <div class="text-muted small">When enabled, logins from unapproved devices pause until you approve them under Device Logins.</div>
                </div>
                <input type="checkbox" name="mobile_require_login_approval" value="1" {{ !empty($config['mobile_require_login_approval']) ? 'checked' : '' }} style="width:20px;height:20px;">
            </div>

            <button type="submit" class="btn btn-primary">Save App Control Settings</button>
        </form>
    </div>
    @endif

    @if($activeTab === 'alerts')
    <div class="alert {{ !empty($pushStatus['fcm_v1_ready']) ? 'alert-success' : 'alert-info' }}" style="margin-bottom:16px;">
        <strong>Push Notification Status:</strong>
        @if(!empty($pushStatus['fcm_v1_ready']))
            Firebase Cloud Messaging (HTTP v1 · {{ $pushStatus['project_id'] }}) is <strong>Active</strong> · {{ $pushStatus['registered_devices'] }} device token(s) registered.
        @elseif(!empty($pushStatus['legacy_key_set']))
            FCM Legacy Key configured · {{ $pushStatus['registered_devices'] }} device token(s) registered. (Tip: place <code>storage/app/firebase-service-account.json</code> for FCM v1.)
        @else
            Running in <strong>In-App Live Alert Mode</strong> ({{ $pushStatus['registered_devices'] }} device token(s) registered). Every Alert &amp; Live Chat automatically pops up inside the app. To also wake closed/background phones via Firebase Push, upload your Service Account JSON to <code>storage/app/firebase-service-account.json</code>.
        @endif
    </div>
    <div class="row">
        <div class="col-md-7">
            <div class="mc-card">
                <h3>Send Alert Notification</h3>
                <form method="POST" action="{{ route('loan-management.mobile-control.alert.send') }}">
                    @csrf
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>Target Audience</label>
                            <select name="target_scope" id="mc_alert_scope" class="form-control">
                                <option value="all_customers">All Customers</option>
                                <option value="specific_customer">Specific Customer</option>
                                <option value="all_staff">All Staff Users</option>
                            </select>
                        </div>
                        <div class="col-md-6 form-group">
                            <label>Severity</label>
                            <select name="severity" class="form-control">
                                <option value="info">Info</option>
                                <option value="warning">Warning</option>
                                <option value="urgent">Urgent Alert (Popup)</option>
                                <option value="promo">Announcement / Promo</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group" id="mc_alert_customer_wrap" style="display:none;">
                        <label>Select Customer</label>
                        <select name="customer_id" class="form-control">
                            <option value="">-- Choose customer --</option>
                            @foreach($customers as $c)
                                <option value="{{ $c->id }}">{{ $c->name ?: $c->khmer_name }} ({{ $c->phone }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Alert Title</label>
                        <input type="text" name="title" class="form-control" placeholder="Important notice from KNEAYERNG" required>
                    </div>

                    <div class="form-group">
                        <label>Alert Message</label>
                        <textarea name="message" rows="4" class="form-control" placeholder="Write the alert notification body here..." required></textarea>
                    </div>

                    <button type="submit" class="btn btn-warning">Send Alert Notification</button>
                </form>
            </div>
        </div>
        <div class="col-md-5">
            <div class="mc-card">
                <h3>Recent Alert Broadcasts</h3>
                @forelse($recentAlerts as $alert)
                    <div style="padding:10px 0;border-bottom:1px solid #f1f5f9;">
                        <strong>{{ $alert->title }}</strong>
                        <div class="text-muted small">{{ \Illuminate\Support\Str::limit($alert->body, 110) }}</div>
                        <div class="text-muted" style="font-size:11px;">{{ $alert->recipient_type }} #{{ $alert->recipient_id }} · {{ $alert->created_at }}</div>
                    </div>
                @empty
                    <p class="text-muted mb-0">No alert notifications sent yet.</p>
                @endforelse
            </div>
        </div>
    </div>
    @endif

    @if($activeTab === 'chat')
    <div class="mc-card">
        <h3>Send Live Chat Message to Customer</h3>
        <p class="text-muted small">Sends directly into the customer's Live Chat inbox and triggers a real-time chat push notification.</p>
        <form method="POST" action="{{ route('loan-management.mobile-control.chat.send') }}">
            @csrf
            <div class="row">
                <div class="col-md-5 form-group">
                    <label>Customer</label>
                    <select name="customer_id" class="form-control" required>
                        <option value="">-- Choose customer --</option>
                        @foreach($customers as $c)
                            <option value="{{ $c->id }}">{{ $c->name ?: $c->khmer_name }} ({{ $c->phone }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 form-group">
                    <label>Optional Loan ID</label>
                    <input type="number" name="loan_id" class="form-control" placeholder="Optional">
                </div>
                <div class="col-md-4 form-group">
                    <label>Thread Subject (for new thread)</label>
                    <input type="text" name="subject" class="form-control" placeholder="Customer Support Chat">
                </div>
            </div>
            <div class="form-group">
                <label>Message</label>
                <textarea name="message" rows="4" class="form-control" placeholder="Type live chat message to send to customer..." required></textarea>
            </div>
            <div class="mc-switch-row">
                <div>
                    <strong>Send with Alert Notification Popup &amp; Push</strong>
                    <div class="text-muted small">Pops up an immediate Alert Notification with an "Open Chat" button and dispatches FCM push if configured.</div>
                </div>
                <input type="hidden" name="with_alert" value="0">
                <input type="checkbox" name="with_alert" value="1" checked style="width:20px;height:20px;">
            </div>
            <button type="submit" class="btn btn-success">Send Live Chat Message</button>
        </form>
    </div>
    @endif

    @if($activeTab === 'devices')
    <div class="mc-card">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;">
            <h3 style="margin:0;">Device Logins &amp; Active Sessions</h3>
            <form method="GET" action="{{ route('loan-management.mobile-control.index') }}" class="form-inline" style="display:flex;gap:8px;">
                <input type="hidden" name="tab" value="devices">
                <select name="status" class="form-control input-sm">
                    <option value="">All Statuses</option>
                    <option value="pending" {{ $statusFilter === 'pending' ? 'selected' : '' }}>Pending Approval</option>
                    <option value="approved" {{ $statusFilter === 'approved' ? 'selected' : '' }}>Approved / Active</option>
                    <option value="terminated" {{ $statusFilter === 'terminated' ? 'selected' : '' }}>Terminated</option>
                    <option value="rejected" {{ $statusFilter === 'rejected' ? 'selected' : '' }}>Rejected</option>
                </select>
                <input type="text" name="q" value="{{ $search }}" class="form-control input-sm" placeholder="Search user, phone, device...">
                <button type="submit" class="btn btn-default btn-sm">Filter</button>
            </form>
        </div>

        @if(!$hasSessionsTable)
            <div class="alert alert-warning">Run module migrations (`php artisan module:migrate LoanManagement`) to create the `loan_device_sessions` table.</div>
        @else
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Role</th>
                            <th>Device</th>
                            <th>App Version</th>
                            <th>IP / Last Active</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($deviceSessions as $item)
                        <tr>
                            <td>
                                <strong>{{ $item->user_name ?: ('User #'.$item->user_id) }}</strong>
                                <div class="text-muted small">{{ $item->user_phone ?: '-' }}</div>
                            </td>
                            <td>{{ strtoupper($item->user_type) }}</td>
                            <td>
                                <div>{{ $item->device_name ?: 'mobile-app' }} ({{ $item->platform ?: 'unknown' }})</div>
                                <code style="font-size:11px;">{{ $item->device_id }}</code>
                            </td>
                            <td>{{ $item->app_version ?: '-' }}</td>
                            <td>
                                <div>{{ $item->ip_address ?: '-' }}</div>
                                <div class="text-muted small">{{ $item->last_active_at ? $item->last_active_at->diffForHumans() : ($item->created_at ? $item->created_at->diffForHumans() : '-') }}</div>
                            </td>
                            <td>
                                <span class="mc-badge mc-badge-{{ $item->approval_status }}">{{ $item->approval_status }}</span>
                                @if(!empty($item->termination_reason))
                                    <div class="text-muted small" style="margin-top:4px;">{{ $item->termination_reason }}</div>
                                @endif
                            </td>
                            <td style="white-space:nowrap;">
                                @if($item->approval_status !== 'approved')
                                    <form method="POST" action="{{ route('loan-management.mobile-control.device.approve', $item->id) }}" style="display:inline-block;">
                                        @csrf
                                        <button type="submit" class="btn btn-success btn-xs">Approve</button>
                                    </form>
                                @endif
                                @if($item->approval_status === 'pending')
                                    <form method="POST" action="{{ route('loan-management.mobile-control.device.reject', $item->id) }}" style="display:inline-block;">
                                        @csrf
                                        <button type="submit" class="btn btn-warning btn-xs">Reject</button>
                                    </form>
                                @endif
                                @if($item->approval_status === 'approved')
                                    <form method="POST" action="{{ route('loan-management.mobile-control.device.terminate', $item->id) }}" style="display:inline-block;" onsubmit="return confirm('Terminate this active device session immediately?');">
                                        @csrf
                                        <button type="submit" class="btn btn-danger btn-xs">Terminate</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted">No device login sessions recorded yet.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    @endif
</div>
@endsection

@section('loan_js')
<script>
    (function () {
        var scopeSelect = document.getElementById('mc_alert_scope');
        var customerWrap = document.getElementById('mc_alert_customer_wrap');
        if (scopeSelect && customerWrap) {
            function syncScope() {
                customerWrap.style.display = scopeSelect.value === 'specific_customer' ? 'block' : 'none';
            }
            scopeSelect.addEventListener('change', syncScope);
            syncScope();
        }
    })();
</script>
@endsection
