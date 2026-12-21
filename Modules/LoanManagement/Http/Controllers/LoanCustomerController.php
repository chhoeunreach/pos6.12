<?php

namespace Modules\LoanManagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\LoanManagement\Http\Requests\StoreLoanCustomerRequest;
use Modules\LoanManagement\Http\Requests\UpdateLoanCustomerRequest;
use Modules\LoanManagement\Services\LoanCustomerService;

class LoanCustomerController extends Controller
{
    protected string $connection = 'mysql_loan';
    protected string $table = 'loan_customers';

    /** Rows fetched per request when the list shows "All". */
    protected const LAZY_BATCH_SIZE = 100;

    public function __construct(protected LoanCustomerService $customerService)
    {
    }

    public function index(Request $request)
    {
        $tableExists = Schema::connection($this->connection)->hasTable($this->table);
        $customers = collect();
        $stats = [
            'total' => 0,
            'active' => 0,
            'with_loans' => 0,
            'can_login' => 0,
            'blacklisted' => 0,
        ];

        if ($tableExists) {
            // Summary KPI stats
            $stats['total'] = DB::connection($this->connection)->table($this->table)->whereNull('deleted_at')->count();
            $stats['active'] = DB::connection($this->connection)->table($this->table)->whereNull('deleted_at')->where('status', 'active')->count();
            if (Schema::connection($this->connection)->hasColumn($this->table, 'can_login')) {
                $stats['can_login'] = DB::connection($this->connection)->table($this->table)->whereNull('deleted_at')->where('can_login', 1)->count();
            }
            if (Schema::connection($this->connection)->hasColumn($this->table, 'blacklist_status')) {
                $stats['blacklisted'] = DB::connection($this->connection)->table($this->table)->whereNull('deleted_at')->where('blacklist_status', 1)->count();
            }
            if (Schema::connection($this->connection)->hasTable('loans')) {
                $stats['with_loans'] = DB::connection($this->connection)->table('loans')->whereNull('deleted_at')->distinct('customer_id')->count('customer_id');
            }

            $q = DB::connection($this->connection)->table($this->table.' as c')
                ->whereNull('c.deleted_at')
                ->orderByDesc('c.id');

            foreach (['phone', 'customer_code', 'id_card_number', 'status'] as $f) {
                if ($request->filled($f) && Schema::connection($this->connection)->hasColumn($this->table, $f)) {
                    $q->where('c.'.$f, 'like', '%'.$request->input($f).'%');
                }
            }

            if ($request->filled('name')) {
                $q->where(function ($query) use ($request) {
                    $like = '%'.$request->input('name').'%';
                    if (Schema::connection($this->connection)->hasColumn($this->table, 'khmer_name')) {
                        $query->where('c.khmer_name', 'like', $like)
                            ->orWhere('c.name', 'like', $like);
                    } else {
                        $query->where('c.name', 'like', $like);
                    }
                });
            }

            if ($request->filled('location_id') && Schema::connection($this->connection)->hasColumn($this->table, 'business_location_id')) {
                $q->where('c.business_location_id', $request->input('location_id'));
            }

            if ($request->filled('blacklist_status') && Schema::connection($this->connection)->hasColumn($this->table, 'blacklist_status')) {
                $q->where('c.blacklist_status', (int) $request->input('blacklist_status'));
            }
            if ($request->filled('can_login') && Schema::connection($this->connection)->hasColumn($this->table, 'can_login')) {
                $q->where('c.can_login', (int) $request->input('can_login'));
            }
            if ($request->filled('allow_gps_tracking') && Schema::connection($this->connection)->hasColumn($this->table, 'allow_gps_tracking')) {
                $q->where('c.allow_gps_tracking', (int) $request->input('allow_gps_tracking'));
            }

            if ($request->input('per_page') === 'all') {
                // "All" loads lazily: one batch now, the rest as the user scrolls.
                $perPage = self::LAZY_BATCH_SIZE;
            } else {
                $perPage = (int) $request->input('per_page', 25);
                if ($perPage <= 0 || $perPage > 1000) {
                    $perPage = 25;
                }
            }

            $paginated = $q->paginate($perPage)->appends($request->query());

            $paginated->getCollection()->transform(function ($c) {
                $c->photo_url = $this->customerPhotoUrl($c);
                return $c;
            });

            $customers = $paginated;
        }

        $locations = [];
        try {
            if (Schema::hasTable('business_locations')) {
                $locations = DB::table('business_locations')->pluck('name', 'id')->all();
            }
        } catch (\Throwable $e) {}

        // Lazy loader asking for the next batch of "All": send only the rows.
        if ($request->boolean('lazy_rows') && $customers instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator) {
            return response()->json([
                'html' => view('loanmanagement::customers.partials.table_rows', compact('customers', 'locations'))->render(),
                'last_item' => $customers->lastItem() ?? 0,
                'total' => $customers->total(),
                'has_more' => $customers->hasMorePages(),
            ]);
        }

        return view('loanmanagement::customers.index', compact('customers', 'tableExists', 'locations', 'stats'));
    }

    public function create()
    {
        return view('loanmanagement::customers.create');
    }

    public function blacklistSearchCustomers(Request $request)
    {
        $term = trim((string) $request->input('q', $request->input('term', '')));
        $results = collect();

        if (Schema::connection($this->connection)->hasTable($this->table)) {
            $query = DB::connection($this->connection)->table($this->table)
                ->whereNull('deleted_at')
                ->where(function ($where) {
                    $where->whereNull('blacklist_status')
                        ->orWhere('blacklist_status', 0);
                });

            if ($term !== '') {
                $like = '%'.$term.'%';
                $query->where(function ($where) use ($like, $term) {
                    foreach (['name', 'khmer_name', 'phone', 'alternate_phone', 'customer_code', 'id_card_number'] as $column) {
                        if (Schema::connection($this->connection)->hasColumn($this->table, $column)) {
                            $where->orWhere($column, 'like', $like);
                        }
                    }

                    if (ctype_digit($term)) {
                        $where->orWhere('id', (int) $term);
                    }
                });
            }

            $select = ['id', 'customer_code', 'name', 'phone'];
            foreach ([
                'khmer_name',
                'alternate_phone',
                'id_card_number',
                'customer_photo_file_id',
                'photo_url',
                'profile_photo',
                'status',
            ] as $column) {
                if (Schema::connection($this->connection)->hasColumn($this->table, $column)) {
                    $select[] = $column;
                }
            }

            $results = $query->select($select)
                ->orderByRaw('CASE WHEN phone = ? OR customer_code = ? THEN 0 ELSE 1 END', [$term, $term])
                ->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(function ($customer) {
                    $photoUrl = $this->customerPhotoUrl($customer);

                    return [
                        'id' => (int) $customer->id,
                        'customer_code' => (string) ($customer->customer_code ?? ''),
                        'name' => (string) ($customer->name ?? ''),
                        'khmer_name' => (string) ($customer->khmer_name ?? ''),
                        'phone' => (string) ($customer->phone ?? ''),
                        'alternate_phone' => (string) ($customer->alternate_phone ?? ''),
                        'id_card_number' => (string) ($customer->id_card_number ?? ''),
                        'status' => (string) ($customer->status ?? 'active'),
                        'photo_url' => $photoUrl,
                    ];
                });
        }

        return response()->json([
            'success' => true,
            'data' => $results->values(),
            'results' => $results->values(),
        ]);
    }

    public function store(StoreLoanCustomerRequest $request)
    {
        $data = $request->validated();
        unset($data['customer_photo']);

        $snapshot = [];
        if (($data['create_mode'] ?? 'new') === 'clone' && ! empty($data['main_contact_id'])) {
            $snapshot = $this->getContactSnapshot((int) $data['main_contact_id']) ?? [];
        }
        $customerId = $this->customerService->create($data, $snapshot);
        if ($request->hasFile('customer_photo')) {
            $photoFileId = $this->storeCustomerPhoto($request, $customerId);
            if (Schema::connection($this->connection)->hasColumn($this->table, 'customer_photo_file_id')) {
                DB::connection($this->connection)
                    ->table($this->table)
                    ->where('id', $customerId)
                    ->update(['customer_photo_file_id' => $photoFileId, 'updated_at' => now()]);
            }
        }
        return redirect()->route('loan-management.customers')->with('status', ['success' => 1, 'msg' => 'Loan customer created successfully.']);
    }

    public function show(int $customer)
    {
        $customerRow = DB::connection($this->connection)->table($this->table)->where('id', $customer)->first();
        abort_if(! $customerRow, 404);
        $customerPhotoUrl = $this->customerPhotoUrl($customerRow);
        $latestLocation = Schema::connection($this->connection)->hasTable('loan_customer_location_latest')
            ? DB::connection($this->connection)->table('loan_customer_location_latest')->where('customer_id', $customer)->first()
            : null;
        $relatedData = $this->getCustomerRelatedData($customer);
        return view(request()->boolean('_customer_modal') ? 'loanmanagement::customers.modal_detail' : 'loanmanagement::customers.show', array_merge([
            'customerRow' => $customerRow,
            'customerPhotoUrl' => $customerPhotoUrl,
            'latestLocation' => $latestLocation,
        ], $relatedData));
    }

    public function ledger(Request $request, int $customer)
    {
        $filters = $request->validate([
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d'.($request->filled('start_date') ? '|after_or_equal:start_date' : ''),
            'loan_id' => 'nullable|integer|min:1',
            'currency' => 'nullable|string|max:10|regex:/^[A-Za-z0-9]+$/',
            'export' => 'nullable|in:csv',
            'print' => 'nullable|boolean',
        ]);
        $customerRow = DB::connection($this->connection)->table($this->table)->where('id', $customer)->first();
        abort_if(!$customerRow || !empty($customerRow->deleted_at), 404);
        $ledger = app(\Modules\LoanManagement\Services\LoanCustomerLedgerService::class)->statement($customer, $filters);
        $canExportLedger = auth()->user()->can('loan_management.export.view') || auth()->user()->can('view_export_buttons');
        if (($filters['export'] ?? '') === 'csv') {
            abort_unless($canExportLedger, 403);
            return response()->streamDownload(function () use ($ledger) {
                $file = fopen('php://output', 'w');
                fwrite($file, "\xEF\xBB\xBF");
                fputcsv($file, ['Date', 'Reference', 'Installment', 'Description', 'Method', 'Currency', 'Debit', 'Credit', 'Balance'], ',', '"', '');
                $safe = fn ($value) => preg_match('/^[\s]*[=+@\-]/u', (string) $value) ? "'".$value : $value;
                foreach ($ledger['summaries'] as $summary) {
                    fputcsv($file, ['', '', '', 'Opening balance', '', $safe($summary['currency']), '', '', number_format($summary['opening'] / 100, 2, '.', '')], ',', '"', '');
                }
                foreach ($ledger['rows'] as $row) {
                    fputcsv($file, [$row['date'] ?? 'Undated', $safe($row['reference']), $safe($row['loan_number']), $row['description'], $safe($row['method']), $safe($row['currency']), number_format($row['debit'] / 100, 2, '.', ''), number_format($row['credit'] / 100, 2, '.', ''), number_format($row['balance'] / 100, 2, '.', '')], ',', '"', '');
                }
                fclose($file);
            }, 'customer-'.$customer.'-ledger.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $posLedgerUrl = null;
        if (!empty($customerRow->main_contact_id) && (auth()->user()->can('customer.view') || auth()->user()->can('customer.view_own'))) {
            if (Schema::hasTable('contacts') && DB::table('contacts')->where('id', $customerRow->main_contact_id)->where('business_id', session('user.business_id'))->exists()) {
                $posLedgerUrl = action([\App\Http\Controllers\ContactController::class, 'show'], $customerRow->main_contact_id).'?view=ledger';
            }
        }
        $view = $request->boolean('print') ? 'loanmanagement::customers.ledger_print' : ($request->boolean('_customer_modal') ? 'loanmanagement::customers.modal_ledger' : 'loanmanagement::customers.ledger');
        return view($view, compact('customerRow', 'ledger', 'filters', 'canExportLedger', 'posLedgerUrl'));
    }

    public function edit(int $customer)
    {
        $customerRow = DB::connection($this->connection)->table($this->table)->where('id', $customer)->first();
        abort_if(! $customerRow, 404);
        $customerPhotoUrl = $this->customerPhotoUrl($customerRow);
        $latestLocation = Schema::connection($this->connection)->hasTable('loan_customer_location_latest')
            ? DB::connection($this->connection)->table('loan_customer_location_latest')->where('customer_id', $customer)->first()
            : null;
        $relatedData = $this->getCustomerRelatedData($customer);

        return view(request()->boolean('_customer_modal') ? 'loanmanagement::customers.modal_edit' : 'loanmanagement::customers.edit', array_merge([
            'customerRow' => $customerRow,
            'customerPhotoUrl' => $customerPhotoUrl,
            'latestLocation' => $latestLocation,
        ], $relatedData));
    }

    public function update(UpdateLoanCustomerRequest $request, int $customer)
    {
        $customerRow = DB::connection($this->connection)->table($this->table)->where('id', $customer)->first();
        abort_if(! $customerRow, 404);

        if ((int) $request->input('expected_customer_id', 0) > 0
            && (int) $request->input('expected_customer_id') !== (int) $customerRow->id) {
            abort(409, 'Customer form does not match the customer being updated. Please reload and try again.');
        }

        $expectedCustomerCode = trim((string) $request->input('expected_customer_code', ''));
        $currentCustomerCode = trim((string) ($customerRow->customer_code ?? ''));
        if ($expectedCustomerCode !== '' && $currentCustomerCode !== '' && $expectedCustomerCode !== $currentCustomerCode) {
            abort(409, 'Customer code changed or request target is wrong. Please reload and try again.');
        }

        $data = $request->validated();
        unset($data['customer_photo']);
        if ($request->hasFile('customer_photo')) {
            $data['customer_photo_file_id'] = $this->storeCustomerPhoto($request, $customer);
        }
        if (! empty($request->input('password'))) {
            $data['password'] = $request->input('password');
        }
        $this->customerService->update($customer, $data);
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Customer updated successfully.', 'detail_url' => route('loan-management.customers.show', $customer)]);
        }
        return redirect()->route('loan-management.customers.edit', $customer)->with('status', ['success' => 1, 'msg' => 'Loan customer updated successfully.']);
    }

    public function destroy(int $customer)
    {
        DB::connection($this->connection)->table($this->table)->where('id', $customer)->delete();
        return redirect()->route('loan-management.customers')->with('status', ['success' => 1, 'msg' => 'Loan customer deleted successfully.']);
    }

    public function blacklist(Request $request, int $customer)
    {
        $request->validate(['blacklist_status' => 'required|boolean', 'blacklist_reason' => 'nullable|string|max:1000']);
        $isBlacklisted = $request->boolean('blacklist_status');

        DB::connection($this->connection)->table($this->table)->where('id', $customer)->update($this->filterColumns([
            'blacklist_status' => (int) $isBlacklisted,
            'blacklist_reason' => $request->input('blacklist_reason'),
            'blacklist_date' => $isBlacklisted ? now() : null,
            'blacklist_by' => $isBlacklisted ? auth()->id() : null,
            'updated_at' => now(),
        ]));

        if (Schema::connection($this->connection)->hasTable('loans')) {
            $loanCols = Schema::connection($this->connection)->getColumnListing('loans');
            $loanQuery = DB::connection($this->connection)->table('loans')
                ->where('customer_id', $customer)
                ->whereNotIn('status', ['completed', 'closed', 'cancelled', 'written_off']);

            if ($isBlacklisted) {
                $loanQuery->update(array_intersect_key([
                    'collection_status' => 'blacklisted',
                    'blacklisted_at' => now(),
                    'updated_at' => now(),
                ], array_flip($loanCols)));
            } else {
                $loanQuery->where('collection_status', 'blacklisted')->update(array_intersect_key([
                    'collection_status' => 'overdue',
                    'blacklisted_at' => null,
                    'updated_at' => now(),
                ], array_flip($loanCols)));
            }
        }

        $msg = $isBlacklisted
            ? 'Customer has been added to blacklist.'
            : 'Customer has been removed from blacklist.';
        if ($request->boolean('return_to_blacklist')) {
            return redirect()->route('loan-management.blacklist.index')->with('status', ['success' => 1, 'msg' => $msg]);
        }

        return back()->with('status', ['success' => 1, 'msg' => $msg]);
    }

    public function blacklistStore(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|integer',
            'blacklist_status' => 'required|boolean',
            'blacklist_reason' => 'nullable|string|max:1000',
        ]);
        return $this->blacklist($request, (int) $request->input('customer_id'));
    }

    public function enableLogin(int $customer)
    {
        DB::connection($this->connection)->table($this->table)->where('id', $customer)->update($this->filterColumns(['can_login' => 1, 'updated_at' => now()]));
        return back()->with('status', ['success' => 1, 'msg' => 'Customer login enabled.']);
    }

    public function disableLogin(int $customer)
    {
        DB::connection($this->connection)->table($this->table)->where('id', $customer)->update($this->filterColumns(['can_login' => 0, 'updated_at' => now()]));
        return back()->with('status', ['success' => 1, 'msg' => 'Customer login disabled.']);
    }

    public function resetPassword(Request $request, int $customer)
    {
        $request->validate(['new_password' => 'required|string|min:8']);
        DB::connection($this->connection)->table($this->table)->where('id', $customer)->update($this->filterColumns([
            'password' => Hash::make((string) $request->input('new_password')),
            'updated_at' => now(),
        ]));
        return back()->with('status', ['success' => 1, 'msg' => 'Customer app password reset successfully.']);
    }

    public function enableGpsTracking(int $customer)
    {
        DB::connection($this->connection)->table($this->table)->where('id', $customer)->update($this->filterColumns(['allow_gps_tracking' => 1, 'gps_tracking_started_at' => now(), 'updated_at' => now()]));
        return back()->with('status', ['success' => 1, 'msg' => 'GPS tracking enabled.']);
    }

    public function disableGpsTracking(int $customer)
    {
        DB::connection($this->connection)->table($this->table)->where('id', $customer)->update($this->filterColumns(['allow_gps_tracking' => 0, 'gps_tracking_stopped_at' => now(), 'updated_at' => now()]));
        return back()->with('status', ['success' => 1, 'msg' => 'GPS tracking disabled.']);
    }

    public function generateTelegramLink(int $customer)
    {
        $row = DB::connection($this->connection)->table($this->table)->where('id', $customer)->first();
        abort_if(! $row, 404);
        abort_if(! empty($row->telegram_chat_id), 422, 'This customer is already connected to Telegram.');

        $botUsername = trim(\Modules\LoanManagement\Services\TelegramSettingsService::botUsername());
        abort_if($botUsername === '', 422, 'Telegram bot is not configured yet. Ask an admin to set it up under System Settings > Telegram Bot.');

        $token = \Illuminate\Support\Str::random(40);
        $expiresAt = now()->addMinutes(\Modules\LoanManagement\Services\TelegramSettingsService::linkTtlMinutes());

        DB::connection($this->connection)->table($this->table)->where('id', $customer)->update($this->filterColumns([
            'telegram_link_token' => $token,
            'telegram_link_token_expires_at' => $expiresAt,
            'updated_at' => now(),
        ]));

        return response()->json([
            'success' => true,
            'link' => 'https://t.me/'.$botUsername.'?start='.$token,
            'expires_at' => $expiresAt->toIso8601String(),
        ]);
    }

    public function unlinkTelegram(int $customer)
    {
        $row = DB::connection($this->connection)->table($this->table)->where('id', $customer)->first();
        abort_if(! $row, 404);

        DB::connection($this->connection)->table($this->table)->where('id', $customer)->update($this->filterColumns([
            'telegram_chat_id' => null,
            'telegram_username' => null,
            'telegram_linked_at' => null,
            'updated_at' => now(),
        ]));

        return response()->json(['success' => true]);
    }

    public function syncFromUltimatePos(int $customer)
    {
        $row = DB::connection($this->connection)->table($this->table)->where('id', $customer)->first();
        abort_if(! $row || empty($row->main_contact_id), 404);
        $snapshot = $this->getContactSnapshot((int) $row->main_contact_id);
        abort_if(! $snapshot, 404);
        $this->customerService->update($customer, $snapshot);
        return back()->with('status', ['success' => 1, 'msg' => 'Synced from Ultimate POS.']);
    }

    public function cloneFromUltimatePos()
    {
        return view('loanmanagement::customers.clone_from_pos');
    }

    public function cloneFromUltimatePosStore(Request $request)
    {
        $request->validate(['main_contact_id' => 'required|integer']);
        $snapshot = $this->getContactSnapshot((int) $request->input('main_contact_id'));
        abort_if(! $snapshot, 404);
        $id = $this->customerService->create([
            'name' => $snapshot['name'] ?? 'Unknown',
            'phone' => $snapshot['phone'] ?? '-',
            'status' => 'active',
            'create_mode' => 'clone',
            'main_contact_id' => $snapshot['main_contact_id'] ?? null,
            'business_location_id' => $snapshot['business_location_id'] ?? null,
        ], $snapshot);
        return redirect()->route('loan-management.customers.edit', $id)->with('status', ['success' => 1, 'msg' => 'Customer cloned from Ultimate POS.']);
    }

    public function searchMainContacts(Request $request)
    {
        abort_if(! Schema::hasTable('contacts'), 404);
        $q = trim((string) $request->input('q', ''));
        $query = DB::table('contacts as c')->where('c.type', 'customer');
        $query->select([
            'c.id',
            'c.name',
            'c.mobile',
            'c.alternate_number',
            'c.email',
            'c.contact_id as customer_code',
            'c.supplier_business_name',
            'c.address_line_1',
            'c.address_line_2',
            'c.city',
            'c.state',
            'c.country',
            'c.zip_code',
        ])->limit(50)->orderByDesc('c.id');
        if ($q !== '') {
            $query->where(function ($b) use ($q) {
                $b->where('c.name', 'like', '%'.$q.'%')
                    ->orWhere('c.mobile', 'like', '%'.$q.'%')
                    ->orWhere('c.contact_id', 'like', '%'.$q.'%')
                    ->orWhere('c.email', 'like', '%'.$q.'%');
            });
        }
        return response()->json(['data' => $query->get()]);
    }

    protected function getContactSnapshot(int $contactId): ?array
    {
        if (! Schema::hasTable('contacts')) return null;
        $q = DB::table('contacts as c')->where('c.id', $contactId);
        $select = [
            'c.id as main_contact_id', 'c.name', 'c.mobile', 'c.alternate_number', 'c.email', 'c.contact_id',
            'c.supplier_business_name', 'c.address_line_1', 'c.address_line_2', 'c.city', 'c.state', 'c.country', 'c.zip_code',
        ];
        if (Schema::hasColumn('contacts', 'gender')) $select[] = 'c.gender';
        if (Schema::hasColumn('contacts', 'dob')) $select[] = 'c.dob';
        if (Schema::hasColumn('contacts', 'date_of_birth')) $select[] = 'c.date_of_birth';
        if (Schema::hasColumn('contacts', 'id_card_number')) $select[] = 'c.id_card_number';
        if (Schema::hasColumn('contacts', 'custom_field1')) $select[] = 'c.custom_field1';
        if (Schema::hasColumn('contacts', 'business_id')) $select[] = 'c.business_id';
        $row = $q->select($select)->first();
        if (! $row) return null;
        $address = trim(implode(' ', array_filter([
            $row->address_line_1 ?? null, $row->address_line_2 ?? null, $row->city ?? null, $row->state ?? null, $row->country ?? null, $row->zip_code ?? null,
        ])));
        return [
            'main_contact_id' => $row->main_contact_id,
            'business_location_id' => $row->business_id ?? null,
            'name' => $row->name,
            'phone' => $row->mobile,
            'alternate_phone' => $row->alternate_number,
            'email' => $row->email,
            'gender' => $row->gender ?? null,
            'date_of_birth' => $row->dob ?? ($row->date_of_birth ?? null),
            'id_card_number' => $row->id_card_number ?? ($row->custom_field1 ?? null),
            'address' => $address,
            'business_name_snapshot' => $row->supplier_business_name ?? null,
        ];
    }

    protected function filterColumns(array $payload): array
    {
        $columns = Schema::connection($this->connection)->getColumnListing($this->table);
        return array_intersect_key($payload, array_flip($columns));
    }

    protected function storeCustomerPhoto(Request $request, ?int $customerId = null): int
    {
        abort_unless(Schema::connection($this->connection)->hasTable('loan_files'), 500, 'loan_files table is not available.');

        $file = $request->file('customer_photo');
        $disk = 'public';
        $folder = $customerId ? 'loan-customers/'.$customerId : 'loan-customers/temp';
        $path = $file->store($folder, $disk);

        $payload = [
            'fileable_type' => 'loan_customer',
            'fileable_id' => $customerId ?? 0,
            'category' => 'customer_photo',
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
            'uploaded_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $columns = Schema::connection($this->connection)->getColumnListing('loan_files');

        return (int) DB::connection($this->connection)->table('loan_files')->insertGetId(array_intersect_key($payload, array_flip($columns)));
    }

    protected function customerPhotoUrl(object $customer): ?string
    {
        $fileId = (int) ($customer->customer_photo_file_id ?? 0);
        if ($fileId > 0 && Schema::connection($this->connection)->hasTable('loan_files')) {
            $file = DB::connection($this->connection)->table('loan_files')->where('id', $fileId)->first();
            if ($file && ! empty($file->path)) {
                $path = ltrim(str_replace('\\', '/', $file->path), '/');
                $cleanPath = \Illuminate\Support\Str::startsWith($path, 'storage/') ? substr($path, 8) : $path;
                $candidates = [
                    public_path('storage/' . $cleanPath),
                    storage_path('app/public/' . $cleanPath),
                    public_path($path),
                    base_path('Modules/LoanManagement/storage/app/public/' . $cleanPath),
                ];
                foreach ($candidates as $cand) {
                    if (is_file($cand)) {
                        return url('loan-management/chat-files/' . $fileId);
                    }
                }
            }
        }

        if (! empty($customer->profile_photo)) {
            $path = ltrim(str_replace('\\', '/', $customer->profile_photo), '/');
            $cleanPath = \Illuminate\Support\Str::startsWith($path, 'storage/') ? substr($path, 8) : $path;
            $candidates = [
                public_path('storage/' . $cleanPath),
                storage_path('app/public/' . $cleanPath),
                public_path($path),
                base_path('Modules/LoanManagement/storage/app/public/' . $cleanPath),
            ];
            foreach ($candidates as $cand) {
                if (is_file($cand)) {
                    return asset('storage/' . $cleanPath);
                }
            }
        }

        return null;
    }

    protected function attachFileToCustomer(int $fileId, int $customerId): void
    {
        if (! Schema::connection($this->connection)->hasTable('loan_files')) {
            return;
        }

        DB::connection($this->connection)->table('loan_files')->where('id', $fileId)->update(array_intersect_key([
            'fileable_type' => 'loan_customer',
            'fileable_id' => $customerId,
            'updated_at' => now(),
        ], array_flip(Schema::connection($this->connection)->getColumnListing('loan_files'))));
    }

    protected function getCustomerRelatedData(int $customer): array
    {
        $schema = Schema::connection($this->connection);
        $db = DB::connection($this->connection);
        $loans = collect();
        $payments = collect();
        $loanSummary = ['count' => 0, 'principal' => 0.0, 'balance' => 0.0, 'currencies' => collect()];
        $paymentSummary = ['count' => 0, 'amount' => 0.0];

        if ($schema->hasTable('loans')) {
            $loanQuery = $db->table('loans')->where('customer_id', $customer);
            if ($schema->hasColumn('loans', 'deleted_at')) {
                $loanQuery->whereNull('deleted_at');
            }
            $currencyExpression = $schema->hasColumn('loans', 'currency') ? "COALESCE(NULLIF(currency, ''), 'USD')" : "'USD'";
            $groups = (clone $loanQuery)->selectRaw("$currencyExpression as currency, COUNT(*) as count, COALESCE(SUM(principal_amount), 0) as principal, COALESCE(SUM(balance_amount), 0) as balance")
                ->groupByRaw($currencyExpression)->orderBy('currency')->get();
            $loanSummary = ['count' => (int) $groups->sum('count'), 'principal' => (float) $groups->sum('principal'), 'balance' => (float) $groups->sum('balance'), 'currencies' => $groups];
            $loans = (clone $loanQuery)->orderByDesc('id')->limit(20)->get();
        }

        if ($schema->hasTable('loan_payments')) {
            $columns = $schema->getColumnListing('loan_payments');
            $paymentsQuery = $db->table('loan_payments as p');
            $hasLoans = $schema->hasTable('loans') && in_array('loan_id', $columns, true);
            if ($hasLoans) {
                $paymentsQuery->leftJoin('loans as l', 'l.id', '=', 'p.loan_id');
            }
            if (in_array('customer_id', $columns, true) || $hasLoans) {
                $paymentsQuery->where(function ($query) use ($customer, $columns, $hasLoans) {
                    if (in_array('customer_id', $columns, true)) {
                        $query->where('p.customer_id', $customer);
                        if ($hasLoans) {
                            $query->orWhere('l.customer_id', $customer);
                        }
                    } else {
                        $query->where('l.customer_id', $customer);
                    }
                });
                if (in_array('deleted_at', $columns, true)) {
                    $paymentsQuery->whereNull('p.deleted_at');
                }
                $amountColumns = array_values(array_intersect(['total_paid_base', 'total_paid', 'amount'], $columns));
                $amountExpression = $amountColumns ? 'COALESCE('.implode(', ', array_map(fn ($column) => 'p.'.$column, $amountColumns)).', 0)' : '0';
                $summary = (clone $paymentsQuery)->selectRaw("COUNT(*) as count, COALESCE(SUM($amountExpression), 0) as amount")->first();
                $paymentSummary = ['count' => (int) $summary->count, 'amount' => (float) $summary->amount];
                $paymentsQuery->select('p.*');
                if ($hasLoans) {
                    $paymentsQuery->addSelect('l.loan_number', 'l.customer_id as loan_customer_id');
                }
                $dateColumn = in_array('paid_date', $columns, true) ? 'paid_date' : (in_array('paid_at', $columns, true) ? 'paid_at' : null);
                if ($dateColumn) {
                    $paymentsQuery->orderByDesc('p.'.$dateColumn);
                }
                $payments = $paymentsQuery->orderByDesc('p.id')->limit(20)->get();
            }
        }

        return compact('loans', 'payments', 'loanSummary', 'paymentSummary');
    }
}
