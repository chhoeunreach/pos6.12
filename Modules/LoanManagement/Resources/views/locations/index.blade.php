@extends('loanmanagement::layouts.app')
@section('title', 'Installment Locations')

@section('loan_css')
    <style>
        .loan-location-thumb { max-height: 44px; max-width: 90px; }
        .loan-location-qr { max-height: 54px; max-width: 54px; }
        .loan-location-actions .btn { margin: 0 3px 4px 0; }
        .text-ellipsis {
            display: block;
            max-width: 220px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .loan-asset-field { display: flex; gap: 6px; align-items: center; }
        .loan-asset-field input[type="file"] { flex: 1; min-width: 0; }
        .loan-telegram-test-field { display: flex; gap: 6px; align-items: center; }
        .loan-telegram-test-field input { flex: 1; min-width: 0; }
        .loan-telegram-test-status { margin-top: 6px; font-size: 12px; min-height: 16px; }
        .loan-telegram-test-status.text-success { color: #16a34a; }
        .loan-telegram-test-status.text-danger { color: #dc2626; }
        .loan-asset-preview { margin-top: 8px; min-height: 48px; }
        .loan-asset-preview img { max-width: 96px; max-height: 64px; border: 1px solid #ddd; border-radius: 4px; padding: 2px; background: #fff; }
        .loan-asset-gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(118px, 1fr));
            gap: 10px;
            max-height: 60vh;
            overflow: auto;
        }
        .loan-asset-gallery-item {
            width: 100%;
            border: 1px solid #ddd;
            border-radius: 6px;
            background: #fff;
            padding: 6px;
            text-align: left;
        }
        .loan-asset-gallery-item:hover { border-color: #3c8dbc; }
        .loan-asset-gallery-item img {
            width: 100%;
            height: 86px;
            object-fit: contain;
            background: #f7f7f7;
            border-radius: 4px;
        }
        .loan-asset-gallery-name {
            display: block;
            margin-top: 5px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 12px;
        }
        .loan-asset-gallery-date { display: block; color: #777; font-size: 11px; }

        /* =========================================================
           MOBILE CARD GRID VIEW
           ========================================================= */
        .lm-mobile-cards {
            display: none;
        }
        @media (max-width: 768px) {
            .lm-desktop-table {
                display: none !important;
            }
            .lm-mobile-cards {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
                gap: 12px;
                padding: 4px 0;
            }
        }
        @media (max-width: 400px) {
            .lm-mobile-cards {
                grid-template-columns: 1fr;
            }
        }

        .lm-mcard {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px 16px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
            position: relative;
            overflow: hidden;
        }
        .lm-mcard:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(15, 23, 42, 0.08);
        }
        .lm-mcard::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #0284c7, #7c3aed);
            border-radius: 12px 12px 0 0;
        }

        .lm-mcard-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-top: 4px;
        }
        .lm-mcard-title {
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
            line-height: 1.3;
        }
        .lm-mcard-title small {
            display: block;
            font-size: 11px;
            font-weight: 400;
            color: #94a3b8;
        }

        .lm-mcard-body {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .lm-mcard-row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            font-size: 12.5px;
            color: #334155;
            line-height: 1.4;
        }
        .lm-mcard-row i {
            width: 16px;
            text-align: center;
            color: #94a3b8;
            flex-shrink: 0;
            margin-top: 2px;
        }
        .lm-mcard-row strong {
            color: #0f172a;
        }

        .lm-mcard-assets {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px dashed #e2e8f0;
        }
        .lm-mcard-assets img {
            max-height: 36px;
            max-width: 72px;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            padding: 2px;
            background: #fff;
        }

        .lm-mcard-footer {
            margin-top: 10px;
            padding-top: 8px;
            border-top: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 6px;
            flex-wrap: wrap;
        }
        .lm-mcard-footer .btn,
        .lm-mcard-footer .tw-dw-btn {
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            padding: 4px 10px;
        }

        .lm-mobile-empty {
            text-align: center;
            padding: 32px 16px;
            color: #94a3b8;
            font-size: 13px;
        }
        .lm-mobile-empty i {
            display: block;
            font-size: 32px;
            margin-bottom: 8px;
            color: #cbd5e1;
        }
    </style>
@endsection

@section('content_body')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">
        Installment Locations
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">Manage loan branches, invoice prefixes, print assets, and Telegram routing</small>
    </h1>
</section>

<section class="content">
    @if(session('status'))
        @php $status = session('status'); @endphp
        <div class="alert alert-{{ !empty($status['success']) ? 'success' : 'danger' }}">
            {{ $status['msg'] ?? '' }}
        </div>
    @endif

    @if(isset($errors) && $errors->any())
        <div class="alert alert-danger">
            <ul style="margin-bottom:0;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @component('components.filters', ['title' => lm_label('report.filters', 'Filters', 'តម្រង')])
        <form method="GET" action="{{ route('loan-management.locations.index') }}" id="loan_location_filter_form">
            <div class="row">
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Name</label>
                        <input type="text" name="name" class="form-control" value="{{ $filters['name'] ?? '' }}" placeholder="Location name">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Location ID</label>
                        <input type="text" name="location_code" class="form-control" value="{{ $filters['location_code'] ?? '' }}" placeholder="Location ID">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" name="phone" class="form-control" value="{{ $filters['phone'] ?? '' }}" placeholder="Phone">
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <option value="">All</option>
                            <option value="active" {{ ($filters['status'] ?? '') === 'active' ? 'selected' : '' }}>Active</option>
                            <option value="inactive" {{ ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-12 text-right">
                    <button type="submit" class="btn btn-primary"><i class="fa fa-filter"></i> Apply</button>
                    <a href="{{ route('loan-management.locations.index') }}" class="btn btn-default">Reset</a>
                </div>
            </div>
        </form>
    @endcomponent

    @component('components.widget', ['class' => 'box-primary', 'title' => 'All Installment Locations'])
        @slot('tool')
            <div class="box-tools">
                <a href="{{ route('loan-management.locations.template') }}"
                    class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-info pull-right tw-mb-2 tw-mr-2">
                    <i class="fa fa-download"></i> Template
                </a>
                <a href="{{ route('loan-management.locations.export') }}"
                    class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-success pull-right tw-mb-2 tw-mr-2">
                    <i class="fa fa-file-excel-o"></i> Export
                </a>
                <button type="button"
                    class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-warning pull-right tw-mb-2 tw-mr-2"
                    data-toggle="modal" data-target="#loan_location_import_modal">
                    <i class="fa fa-upload"></i> Import
                </button>
                <form method="POST" action="{{ route('loan-management.locations.sync-pos') }}" class="pull-right tw-mb-2 tw-mr-2" style="display:inline-block;">
                    @csrf
                    <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary">
                        <i class="fa fa-refresh"></i> Sync POS Locations
                    </button>
                </form>
                <button type="button"
                    class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full pull-right tw-mb-2"
                    data-toggle="modal" data-target="#loan_location_add_modal">
                    <i class="fa fa-plus"></i> Add
                </button>
            </div>
        @endslot

        {{-- DESKTOP: Table View --}}
        <div class="table-responsive lm-desktop-table">
            <table class="table table-bordered table-striped" id="loan_location_table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Location ID</th>
                        <th>Address</th>
                        <th>Phone</th>
                        <th>Telegram Number</th>
                        <th>Installment Invoice Prefix</th>
                        <th>Assets</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($locations as $location)
                        @php
                            $invoicePrefixExample = rtrim(trim((string) ($location->loan_invoice_prefix ?? '')), '-/');
                            $invoicePrefixExample = $invoicePrefixExample !== '' ? $invoicePrefixExample : 'LN';
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $location->name ?? '-' }}</strong>
                                @if(! empty($location->main_location_id))
                                    <br><small class="text-muted">POS Location #{{ $location->main_location_id }}</small>
                                @endif
                            </td>
                            <td>{{ $location->location_code ?? '-' }}</td>
                            <td><span class="text-ellipsis" title="{{ $location->address ?? '' }}">{{ $location->address ?? '-' }}</span></td>
                            <td>{{ $location->phone ?? '-' }}</td>
                            <td>{{ $location->telegram_number ?? '-' }}</td>
                            <td>
                                {{ $location->loan_invoice_prefix ?? '-' }}<br>
                                <small class="text-muted">{{ $invoicePrefixExample }}-{{ date('Ymd') }}-000001</small>
                            </td>
                            <td>
                                @if(! empty($location->logo_asset_url))
                                    <img src="{{ $location->logo_asset_url }}" alt="Logo" class="loan-location-thumb" onerror="this.style.display='none';">
                                @endif
                                @if(! empty($location->payment_qr_asset_url))
                                    <img src="{{ $location->payment_qr_asset_url }}" alt="Payment QR" class="loan-location-qr" onerror="this.style.display='none';">
                                @endif
                                @if(! empty($location->telegram_qr_asset_url))
                                    <img src="{{ $location->telegram_qr_asset_url }}" alt="Telegram QR" class="loan-location-qr" onerror="this.style.display='none';">
                                @endif
                                @if(empty($location->logo_asset_url) && empty($location->payment_qr_asset_url) && empty($location->telegram_qr_asset_url))
                                    <span class="text-muted">Not set</span>
                                @endif
                            </td>
                            <td>
                                <span class="label label-{{ ($location->status ?? 'active') === 'active' ? 'success' : 'default' }}">
                                    {{ ucfirst($location->status ?? 'active') }}
                                </span>
                            </td>
                            <td class="loan-location-actions">
                                <button type="button"
                                    class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary loan-location-edit-btn"
                                    data-toggle="modal"
                                    data-target="#loan_location_edit_modal"
                                    data-id="{{ $location->id }}"
                                    data-name="{{ $location->name ?? '' }}"
                                    data-location_code="{{ $location->location_code ?? '' }}"
                                    data-loan_invoice_prefix="{{ $location->loan_invoice_prefix ?? '' }}"
                                    data-phone="{{ $location->phone ?? '' }}"
                                    data-telegram_number="{{ $location->telegram_number ?? '' }}"
                                    data-status="{{ $location->status ?? 'active' }}"
                                    data-address="{{ $location->address ?? '' }}">
                                    <i class="glyphicon glyphicon-edit"></i> Edit
                                </button>
                                <button type="button"
                                    class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info loan-location-assets-btn"
                                    data-toggle="modal"
                                    data-target="#loan_location_assets_modal"
                                    data-id="{{ $location->id }}"
                                    data-name="{{ $location->name ?? '' }}"
                                    data-logo_path="{{ $location->logo_path ?? '' }}"
                                    data-logo_url="{{ $location->logo_asset_url ?? '' }}"
                                    data-payment_qr_path="{{ $location->payment_qr_path ?? '' }}"
                                    data-payment_qr_url="{{ $location->payment_qr_asset_url ?? '' }}"
                                    data-telegram_qr_path="{{ $location->telegram_qr_path ?? '' }}"
                                    data-telegram_qr_url="{{ $location->telegram_qr_asset_url ?? '' }}"
                                    data-telegram_payment_chat_id="{{ $location->telegram_payment_chat_id ?? '' }}"
                                    data-telegram_installment_chat_id="{{ $location->telegram_installment_chat_id ?? '' }}"
                                    data-telegram_notify_payment="{{ ! empty($location->telegram_notify_payment) ? 1 : 0 }}"
                                    data-telegram_notify_installment="{{ ! empty($location->telegram_notify_installment) ? 1 : 0 }}">
                                    <i class="fa fa-image"></i> Assets
                                </button>
                                <form method="POST" action="{{ route('loan-management.locations.destroy', $location->id) }}" onsubmit="return confirm('Delete this location?');" style="display:inline-block;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error">
                                        <i class="fa fa-trash"></i> Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- MOBILE: Card Grid View --}}
        <div class="lm-mobile-cards">
            @forelse($locations as $location)
                @php
                    $invoicePrefixExample = rtrim(trim((string) ($location->loan_invoice_prefix ?? '')), '-/');
                    $invoicePrefixExample = $invoicePrefixExample !== '' ? $invoicePrefixExample : 'LN';
                @endphp
                <div class="lm-mcard">
                    <div class="lm-mcard-header">
                        <div class="lm-mcard-title">
                            {{ $location->name ?? '-' }}
                            @if(! empty($location->main_location_id))
                                <small>POS Location #{{ $location->main_location_id }}</small>
                            @endif
                        </div>
                        <span class="label label-{{ ($location->status ?? 'active') === 'active' ? 'success' : 'default' }}" style="font-size: 10px; padding: 3px 8px; border-radius: 20px;">
                            {{ ucfirst($location->status ?? 'active') }}
                        </span>
                    </div>

                    <div class="lm-mcard-body">
                        {{-- Location ID --}}
                        @if(!empty($location->location_code))
                            <div class="lm-mcard-row">
                                <i class="fa fa-hashtag"></i>
                                <span><strong>{{ $location->location_code }}</strong></span>
                            </div>
                        @endif

                        {{-- Address --}}
                        <div class="lm-mcard-row">
                            <i class="fa fa-map-marker"></i>
                            <span>{{ \Illuminate\Support\Str::limit($location->address ?? '-', 80) }}</span>
                        </div>

                        {{-- Phone --}}
                        @if(!empty($location->phone))
                            <div class="lm-mcard-row">
                                <i class="fa fa-phone"></i>
                                <span>{{ $location->phone }}</span>
                            </div>
                        @endif

                        {{-- Telegram --}}
                        @if(!empty($location->telegram_number))
                            <div class="lm-mcard-row">
                                <i class="fa fa-paper-plane"></i>
                                <span>{{ $location->telegram_number }}</span>
                            </div>
                        @endif

                        {{-- Invoice Prefix --}}
                        <div class="lm-mcard-row">
                            <i class="fa fa-file-text-o"></i>
                            <span>
                                {{ $location->loan_invoice_prefix ?? '-' }}
                                <br><small style="color: #94a3b8;">{{ $invoicePrefixExample }}-{{ date('Ymd') }}-000001</small>
                            </span>
                        </div>
                    </div>

                    {{-- Assets thumbnails --}}
                    @if(!empty($location->logo_asset_url) || !empty($location->payment_qr_asset_url) || !empty($location->telegram_qr_asset_url))
                        <div class="lm-mcard-assets">
                            @if(!empty($location->logo_asset_url))
                                <img src="{{ $location->logo_asset_url }}" alt="Logo" onerror="this.style.display='none';">
                            @endif
                            @if(!empty($location->payment_qr_asset_url))
                                <img src="{{ $location->payment_qr_asset_url }}" alt="Payment QR" onerror="this.style.display='none';">
                            @endif
                            @if(!empty($location->telegram_qr_asset_url))
                                <img src="{{ $location->telegram_qr_asset_url }}" alt="Telegram QR" onerror="this.style.display='none';">
                            @endif
                        </div>
                    @endif

                    {{-- Action Buttons --}}
                    <div class="lm-mcard-footer">
                        <button type="button"
                            class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary loan-location-edit-btn"
                            data-toggle="modal"
                            data-target="#loan_location_edit_modal"
                            data-id="{{ $location->id }}"
                            data-name="{{ $location->name ?? '' }}"
                            data-location_code="{{ $location->location_code ?? '' }}"
                            data-loan_invoice_prefix="{{ $location->loan_invoice_prefix ?? '' }}"
                            data-phone="{{ $location->phone ?? '' }}"
                            data-telegram_number="{{ $location->telegram_number ?? '' }}"
                            data-status="{{ $location->status ?? 'active' }}"
                            data-address="{{ $location->address ?? '' }}">
                            <i class="glyphicon glyphicon-edit"></i> Edit
                        </button>
                        <button type="button"
                            class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info loan-location-assets-btn"
                            data-toggle="modal"
                            data-target="#loan_location_assets_modal"
                            data-id="{{ $location->id }}"
                            data-name="{{ $location->name ?? '' }}"
                            data-logo_path="{{ $location->logo_path ?? '' }}"
                            data-logo_url="{{ $location->logo_asset_url ?? '' }}"
                            data-payment_qr_path="{{ $location->payment_qr_path ?? '' }}"
                            data-payment_qr_url="{{ $location->payment_qr_asset_url ?? '' }}"
                            data-telegram_qr_path="{{ $location->telegram_qr_path ?? '' }}"
                            data-telegram_qr_url="{{ $location->telegram_qr_asset_url ?? '' }}"
                            data-telegram_payment_chat_id="{{ $location->telegram_payment_chat_id ?? '' }}"
                            data-telegram_installment_chat_id="{{ $location->telegram_installment_chat_id ?? '' }}"
                            data-telegram_notify_payment="{{ ! empty($location->telegram_notify_payment) ? 1 : 0 }}"
                            data-telegram_notify_installment="{{ ! empty($location->telegram_notify_installment) ? 1 : 0 }}">
                            <i class="fa fa-image"></i> Assets
                        </button>
                        <form method="POST" action="{{ route('loan-management.locations.destroy', $location->id) }}" onsubmit="return confirm('Delete this location?');" style="display:inline-block;">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error">
                                <i class="fa fa-trash"></i> Delete
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="lm-mobile-empty">
                    <i class="fa fa-map-marker"></i>
                    No locations found.
                </div>
            @endforelse
        </div>
    @endcomponent

    <div class="modal fade" id="loan_location_add_modal" tabindex="-1" role="dialog" aria-labelledby="loanLocationAddModalLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <form method="POST" action="{{ route('loan-management.locations.store') }}">
                    @csrf
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="loanLocationAddModalLabel">Add Installment Location</h4>
                    </div>
                    <div class="modal-body">
                        @include('loanmanagement::locations.partials.form', ['location' => null])
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">Save</button>
                        <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">Close</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="loan_location_import_modal" tabindex="-1" role="dialog" aria-labelledby="loanLocationImportModalLabel">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <form method="POST" action="{{ route('loan-management.locations.import') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="loanLocationImportModalLabel">Import Installment Locations</h4>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info">
                            Required column: <code>name</code><br>
                            Optional columns: <code>location_code</code>, <code>loan_invoice_prefix</code>, <code>address</code>, <code>phone</code>, <code>telegram_number</code>, <code>status</code>
                        </div>
                        <div class="form-group">
                            <label>Import File</label>
                            <input type="file" name="file" class="form-control" accept=".csv,.txt,.xlsx" required>
                            <p class="help-block">Use the template file for best results.</p>
                        </div>
                        <div class="form-group">
                            <label>Duplicate Records</label>
                            <select name="duplicate_mode" class="form-control">
                                <option value="skip">Skip duplicate</option>
                                <option value="replace">Replace existing</option>
                            </select>
                            <p class="help-block">Existing records match by <code>location_code</code> first, then by <code>name</code>.</p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">Import</button>
                        <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">Close</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="loan_location_edit_modal" tabindex="-1" role="dialog" aria-labelledby="loanLocationEditModalLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <form method="POST" action="" id="loan_location_edit_form">
                    @csrf
                    @method('PUT')
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="loanLocationEditModalLabel">Edit Installment Location</h4>
                    </div>
                    <div class="modal-body">
                        @include('loanmanagement::locations.partials.form', ['location' => null])
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">Save</button>
                        <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">Close</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="loan_location_assets_modal" tabindex="-1" role="dialog" aria-labelledby="loanLocationAssetsModalLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                {!! Form::open(['url' => '', 'method' => 'post', 'files' => true, 'id' => 'loan_location_assets_form']) !!}
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="loanLocationAssetsModalLabel">Location Assets & Telegram</h4>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label>Logo</label>
                                <div class="loan-asset-field">
                                    <input type="file" name="logo" class="form-control" accept="image/*">
                                    <button type="button" class="btn btn-default loan-asset-gallery-open" title="Choose from gallery" data-target-input="logo_existing_shared" data-preview="logo_preview_shared">
                                        <i class="fa fa-picture-o"></i>
                                    </button>
                                </div>
                                <input type="hidden" name="logo_existing" id="logo_existing_shared">
                                <div class="loan-asset-preview" id="logo_preview_shared"></div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label>Payment QR Code</label>
                                <div class="loan-asset-field">
                                    <input type="file" name="payment_qr" class="form-control" accept="image/*">
                                    <button type="button" class="btn btn-default loan-asset-gallery-open" title="Choose from gallery" data-target-input="payment_qr_existing_shared" data-preview="payment_qr_preview_shared">
                                        <i class="fa fa-picture-o"></i>
                                    </button>
                                </div>
                                <input type="hidden" name="payment_qr_existing" id="payment_qr_existing_shared">
                                <div class="loan-asset-preview" id="payment_qr_preview_shared"></div>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <div class="form-group">
                                <label>Telegram QR Code</label>
                                <div class="loan-asset-field">
                                    <input type="file" name="telegram_qr" class="form-control" accept="image/*">
                                    <button type="button" class="btn btn-default loan-asset-gallery-open" title="Choose from gallery" data-target-input="telegram_qr_existing_shared" data-preview="telegram_qr_preview_shared">
                                        <i class="fa fa-picture-o"></i>
                                    </button>
                                </div>
                                <input type="hidden" name="telegram_qr_existing" id="telegram_qr_existing_shared">
                                <div class="loan-asset-preview" id="telegram_qr_preview_shared"></div>
                            </div>
                        </div>
                        <div class="clearfix"></div>
                        <hr>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>Payment Telegram Chat ID</label>
                                <div class="loan-telegram-test-field">
                                    <input type="text" name="telegram_payment_chat_id" class="form-control" value="" placeholder="-100xxxxxxxxxx">
                                    <button type="button" class="btn btn-default loan-telegram-test-btn" data-type="payment">
                                        <i class="fa fa-paper-plane"></i> Test
                                    </button>
                                </div>
                                <div class="loan-telegram-test-status" data-status-for="payment"></div>
                                <div class="checkbox">
                                    <label>
                                        <input type="checkbox" name="telegram_notify_payment" value="1">
                                        Send Telegram when payment is received
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>Installment Telegram Chat ID</label>
                                <div class="loan-telegram-test-field">
                                    <input type="text" name="telegram_installment_chat_id" class="form-control" value="" placeholder="-100xxxxxxxxxx">
                                    <button type="button" class="btn btn-default loan-telegram-test-btn" data-type="installment">
                                        <i class="fa fa-paper-plane"></i> Test
                                    </button>
                                </div>
                                <div class="loan-telegram-test-status" data-status-for="installment"></div>
                                <div class="checkbox">
                                    <label>
                                        <input type="checkbox" name="telegram_notify_installment" value="1">
                                        Send Telegram when installment loan is created
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">Save</button>
                    <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">Close</button>
                </div>
                {!! Form::close() !!}
            </div>
        </div>
    </div>

    <div class="modal fade" id="loan_asset_gallery_modal" tabindex="-1" role="dialog" aria-labelledby="loanAssetGalleryModalLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="loanAssetGalleryModalLabel">Choose Existing Image</h4>
                </div>
                <div class="modal-body" id="loanAssetGalleryModalBody">
                    <div class="text-center text-muted" style="padding: 24px 0;">
                        <i class="fa fa-spinner fa-spin"></i> Loading image gallery...
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@section('loan_js')
    <script>
        (function($) {
            var galleryTargetInput = null;
            var galleryPreview = null;
            var galleryFileInput = null;
            var locationBaseUrl = "{{ url('loan-management/locations') }}";
            var galleryUrl = "{{ route('loan-management.locations.asset-gallery') }}";
            var galleryLoaded = false;

            function setPreview(container, url, altText) {
                if (!container || !container.length) {
                    return;
                }

                container.empty();
                if (!url) {
                    return;
                }

                // A saved path whose file is gone (e.g. lost on redeploy) must say so, not show a broken image.
                $('<img>', { src: url, alt: altText || 'Preview' })
                    .on('error', function() {
                        container.html('<div class="text-danger" style="font-size:13px;padding:6px 0;">'
                            + '<i class="fa fa-exclamation-triangle"></i> រកមិនឃើញឯកសាររូបភាព។ សូម Upload ម្តងទៀត។'
                            + '<br><small>Image file not found. Please upload it again.</small></div>');
                    })
                    .appendTo(container);
            }

            $(function() {
                var hasLocations = @json($locations->isNotEmpty());
                if (hasLocations && $.fn.DataTable && !$.fn.DataTable.isDataTable('#loan_location_table')) {
                    $('#loan_location_table').DataTable({
                        pageLength: parseInt(window.__default_datatable_page_entries || 25, 10),
                        order: [[0, 'asc']],
                        columnDefs: [
                            { targets: [6, 8], orderable: false }
                        ]
                    });
                }
            });

            $(document).on('click', '.loan-location-edit-btn', function() {
                var button = $(this);
                var form = $('#loan_location_edit_form');

                form.attr('action', locationBaseUrl + '/' + button.data('id'));
                form.find('input[name="name"]').val(button.data('name') || '');
                form.find('input[name="location_code"]').val(button.data('location_code') || '');
                form.find('input[name="loan_invoice_prefix"]').val(button.data('loan_invoice_prefix') || '');
                form.find('input[name="phone"]').val(button.data('phone') || '');
                form.find('input[name="telegram_number"]').val(button.data('telegram_number') || '');
                form.find('select[name="status"]').val(button.data('status') || 'active');
                form.find('textarea[name="address"]').val(button.data('address') || '');
                $('#loanLocationEditModalLabel').text('Edit Installment Location: ' + (button.data('name') || ''));
            });

            $(document).on('click', '.loan-location-assets-btn', function() {
                var button = $(this);
                var form = $('#loan_location_assets_form');

                form.attr('action', locationBaseUrl + '/' + button.data('id') + '/assets');
                form.find('input[type="file"]').val('');
                form.find('input[name="logo_existing"]').val(button.data('logo_path') || '');
                form.find('input[name="payment_qr_existing"]').val(button.data('payment_qr_path') || '');
                form.find('input[name="telegram_qr_existing"]').val(button.data('telegram_qr_path') || '');
                form.find('input[name="telegram_payment_chat_id"]').val(button.data('telegram_payment_chat_id') || '');
                form.find('input[name="telegram_installment_chat_id"]').val(button.data('telegram_installment_chat_id') || '');
                form.find('input[name="telegram_notify_payment"]').prop('checked', Number(button.data('telegram_notify_payment')) === 1);
                form.find('input[name="telegram_notify_installment"]').prop('checked', Number(button.data('telegram_notify_installment')) === 1);
                form.find('.loan-telegram-test-status').removeClass('text-success text-danger').text('');

                setPreview($('#logo_preview_shared'), button.data('logo_url') || '', 'Logo');
                setPreview($('#payment_qr_preview_shared'), button.data('payment_qr_url') || '', 'Payment QR Code');
                setPreview($('#telegram_qr_preview_shared'), button.data('telegram_qr_url') || '', 'Telegram QR Code');
                $('#loanLocationAssetsModalLabel').text('Location Assets & Telegram: ' + (button.data('name') || ''));
            });

            $(document).on('click', '.loan-asset-gallery-open', function() {
                galleryTargetInput = $('#' + $(this).data('target-input'));
                galleryPreview = $('#' + $(this).data('preview'));
                galleryFileInput = $(this).closest('.loan-asset-field').find('input[type="file"]');
                if (!galleryLoaded) {
                    $('#loanAssetGalleryModalBody').html('<div class="text-center text-muted" style="padding: 24px 0;"><i class="fa fa-spinner fa-spin"></i> Loading image gallery...</div>');
                    $.get(galleryUrl, function(result) {
                        $('#loanAssetGalleryModalBody').html(result);
                        galleryLoaded = true;
                    }).fail(function() {
                        $('#loanAssetGalleryModalBody').html('<div class="alert alert-warning" style="margin-bottom:0;">Unable to load the image gallery right now.</div>');
                    });
                }
                $('#loan_asset_gallery_modal').modal('show');
            });

            // The gallery opens on top of the Assets modal (Bootstrap 3 has no stacked modals):
            // keep it and its backdrop above, and give the scroll lock back to the Assets modal on close.
            $('#loan_asset_gallery_modal').on('shown.bs.modal', function() {
                $(this).css('z-index', 1060);
                $('.modal-backdrop').last().css('z-index', 1055);
            }).on('hidden.bs.modal', function() {
                if ($('#loan_location_assets_modal').hasClass('in')) {
                    $('body').addClass('modal-open');
                }
            });

            $(document).on('click', '.loan-asset-gallery-item', function() {
                var path = $(this).data('path');
                var url = $(this).data('url');

                if (galleryTargetInput && galleryTargetInput.length) {
                    galleryTargetInput.val(path);
                }
                if (galleryPreview && galleryPreview.length) {
                    galleryPreview.html('<img src="' + url + '" alt="Selected image">');
                }
                if (galleryFileInput && galleryFileInput.length) {
                    galleryFileInput.val('');
                }

                $('#loan_asset_gallery_modal').modal('hide');
            });

            $(document).on('change', '.loan-asset-field input[type="file"]', function() {
                $(this).closest('.form-group').find('input[type="hidden"]').val('');
            });

            $(document).on('click', '.loan-telegram-test-btn', function() {
                var button = $(this);
                var type = button.data('type');
                var form = $('#loan_location_assets_form');
                var action = form.attr('action') || '';
                var locationId = (action.match(/\/locations\/(\d+)\/assets/) || [])[1];
                var inputName = type === 'payment' ? 'telegram_payment_chat_id' : 'telegram_installment_chat_id';
                var chatId = form.find('input[name="' + inputName + '"]').val() || '';
                var status = form.find('.loan-telegram-test-status[data-status-for="' + type + '"]');

                status.removeClass('text-success text-danger').text('Sending test...');
                button.prop('disabled', true);

                if (!locationId) {
                    status.addClass('text-danger').text('Please reopen this location and try again.');
                    button.prop('disabled', false);
                    return;
                }

                $.ajax({
                    method: 'POST',
                    url: locationBaseUrl + '/' + locationId + '/telegram-test',
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        type: type,
                        chat_id: chatId
                    },
                    dataType: 'json',
                    success: function(response) {
                        status.removeClass('text-danger').addClass('text-success').text(response.msg || 'Telegram test sent.');
                        if (window.toastr) {
                            toastr.success(response.msg || 'Telegram test sent.');
                        }
                    },
                    error: function(xhr) {
                        var msg = xhr.responseJSON && xhr.responseJSON.msg ? xhr.responseJSON.msg : 'Telegram test failed.';
                        status.removeClass('text-success').addClass('text-danger').text(msg);
                        if (window.toastr) {
                            toastr.error(msg);
                        }
                    },
                    complete: function() {
                        button.prop('disabled', false);
                    }
                });
            });
        })(jQuery);
    </script>
@endsection
