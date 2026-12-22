<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\PurchaseLine;
use App\Services\StockTransferStockService;
use App\Transaction;
use App\TransactionSellLinesPurchaseLines;
use App\User;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Datatables;
use DB;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Activitylog\Models\Activity;
use App\Events\StockTransferCreatedOrModified;
use App\Variation;


class StockTransferController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $productUtil;

    protected $transactionUtil;

    protected $moduleUtil;
    protected $stockTransferStock;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ProductUtil $productUtil, TransactionUtil $transactionUtil, ModuleUtil $moduleUtil, StockTransferStockService $stockTransferStock)
    {
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
        $this->moduleUtil = $moduleUtil;
        $this->stockTransferStock = $stockTransferStock;
        $this->status_colors = [
            'in_transit' => 'bg-yellow',
            'completed' => 'bg-green',
            'pending' => 'bg-red',
        ];
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.view') && ! auth()->user()->can('stock_transfer.create') && ! auth()->user()->can('stock_transfer.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $statuses = $this->stockTransferStatuses();

        if (request()->ajax()) {
            $edit_days = request()->session()->get('business.transaction_edit_days');

            $stock_transfers = Transaction::join(
                'business_locations AS l1',
                'transactions.location_id',
                '=',
                'l1.id'
            )
                    ->join('transactions as t2', 't2.transfer_parent_id', '=', 'transactions.id')
                    ->join(
                        'business_locations AS l2',
                        't2.location_id',
                        '=',
                        'l2.id'
                    )
                    ->leftJoin('transaction_sell_lines as tsl_sum', 'tsl_sum.transaction_id', '=', 'transactions.id')
                    ->where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'sell_transfer');

                    if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.view') && auth()->user()->can('stock_transfer.view_own')) {
                        $stock_transfers->where('t2.created_by', request()->session()->get('user.id'));
                    }

                    $product_id = request()->get('product_id', null);
                    if (! empty($product_id)) {
                        $stock_transfers->whereExists(function ($query) use ($product_id) {
                            $query->select(DB::raw(1))
                                ->from('transaction_sell_lines as tsl')
                                ->whereColumn('tsl.transaction_id', 'transactions.id')
                                ->where('tsl.product_id', $product_id);
                        });
                    }

                    $location_from_id = request()->get('location_from_id', null);
                    if (! empty($location_from_id)) {
                        $stock_transfers->where('transactions.location_id', $location_from_id);
                    }

                    $location_to_id = request()->get('location_to_id', null);
                    if (! empty($location_to_id)) {
                        $stock_transfers->where('t2.location_id', $location_to_id);
                    }

                    $created_by = request()->get('created_by', null);
                    if (! empty($created_by)) {
                        $stock_transfers->where('t2.created_by', $created_by);
                    }

                    $status = request()->get('status', null);
                    if (! empty($status)) {
                        if ($status == 'completed') {
                            // Completed is stored as final in transactions.status
                            $stock_transfers->whereIn('transactions.status', ['final', 'completed']);
                        } else {
                            $stock_transfers->where('transactions.status', $status);
                        }
                    }

                    $start_date = request()->get('start_date', null);
                    $end_date = request()->get('end_date', null);
                    if (! empty($start_date) && ! empty($end_date)) {
                        $stock_transfers->whereDate('transactions.transaction_date', '>=', $start_date)
                            ->whereDate('transactions.transaction_date', '<=', $end_date);
                    }

                    $stock_transfers->select(
                        'transactions.id',
                        'transactions.transaction_date',
                        'transactions.ref_no',
                        'l1.name as location_from',
                        'l2.name as location_to',
                        'transactions.location_id as location_from_id',
                        't2.location_id as location_to_id',
                        't2.created_by as created_by',
                        DB::raw('COALESCE(SUM(tsl_sum.quantity), 0) as total_qty'),
                        'transactions.final_total',
                        'transactions.shipping_charges',
                        'transactions.additional_notes',
                        'transactions.id as DT_RowId',
                        'transactions.status'
                    );
                    $stock_transfers->groupBy(
                        'transactions.id',
                        'transactions.transaction_date',
                        'transactions.ref_no',
                        'l1.name',
                        'l2.name',
                        'transactions.location_id',
                        't2.location_id',
                        't2.created_by',
                        'transactions.final_total',
                        'transactions.shipping_charges',
                        'transactions.additional_notes',
                        'transactions.status'
                    );



            return Datatables::of($stock_transfers)
                ->addColumn('action', function ($row) use ($edit_days) {
                    $html = '';
                    $is_env_administrator = $this->isEnvAdministrator();
                    if ($is_env_administrator || auth()->user()->can('stock_transfer.view') || auth()->user()->can('stock_transfer.view_own')) {
                        $html .= '<button type="button" title="'.__('stock_adjustment.view_details').'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-accent btn-modal" data-container=".view_modal" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'show'], [$row->id]).'"><i class="fa fa-eye" aria-hidden="true"></i> '.__('messages.view').'</button>';
                    }

                    $html .= ' <a href="#" class="print-invoice tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'printInvoice'], [$row->id]).'"><i class="fa fa-print" aria-hidden="true"></i> '.__('messages.print').'</a>';

                    // Retransfer allowed only for completed (final) transfers
                    if (in_array($row->status, ['final', 'completed']) && ($is_env_administrator || auth()->user()->can('stock_transfer.create'))) {
                        $html .= ' <a href="'.action([\App\Http\Controllers\StockTransferController::class, 'retransfer'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-secondary"><i class="fa fa-random" aria-hidden="true"></i> Retransfer</a>';
                    }

                    $date = \Carbon::parse($row->transaction_date)
                        ->addDays($edit_days);
                    $today = today();

                    if ($is_env_administrator || ($date->gte($today) && auth()->user()->can('stock_transfer.delete'))) {
                        $html .= '&nbsp;
                        <button type="button" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'destroy'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-error delete_stock_transfer"><i class="fa fa-trash" aria-hidden="true"></i> '.__('messages.delete').'</button>';
                    }

                    if (($row->status != 'final' || $is_env_administrator) && ($is_env_administrator || auth()->user()->can('stock_transfer.update'))) {
                        $html .= '&nbsp;
                        <a href="'.action([\App\Http\Controllers\StockTransferController::class, 'edit'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary"><i class="fa fa-edit" aria-hidden="true"></i> '.__('messages.edit').'</a>';
                    }

                    return $html;
                })
                ->editColumn(
                    'final_total',
                    function($row) {
                        if (auth()->user()->can('view_purchase_price')) {
                            return '<span class="display_currency" data-currency_symbol="true">' . $row->final_total . '</span>';
                        } else {
                            return '<span>-</span>';
                        }
                    }
                )
                ->editColumn(
                    'shipping_charges',
                    '<span class="display_currency" data-currency_symbol="true">{{$shipping_charges}}</span>'
                )
                ->editColumn('total_qty', function ($row) {
                    return $this->productUtil->num_f($row->total_qty, false, null, true);
                })
                ->editColumn('status', function ($row) use ($statuses) {
                    $row->status = $row->status == 'final' ? 'completed' : $row->status;
                    $status = $statuses[$row->status];
                    $status_color = ! empty($this->status_colors[$row->status]) ? $this->status_colors[$row->status] : 'bg-gray';
                    $can_update_status = $this->isEnvAdministrator() || auth()->user()->can('stock_transfer.update');
                    $status = ($row->status != 'completed' || $this->isEnvAdministrator()) && $can_update_status ? '<a href="#" class="stock_transfer_status" data-status="'.$row->status.'" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'updateStatus'], [$row->id]).'"><span class="label '.$status_color.'">'.$statuses[$row->status].'</span></a>' : '<span class="label '.$status_color.'">'.$statuses[$row->status].'</span>';

                    return $status;
                })
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->rawColumns(['final_total', 'action', 'shipping_charges', 'status'])
                ->setRowAttr([
                    'data-href' => function ($row) {
                        return  action([\App\Http\Controllers\StockTransferController::class, 'show'], [$row->id]);
                    }, ])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id);
        $users = User::forDropdown($business_id, false, false, true);

        return view('stock_transfer.index')->with(compact('statuses', 'business_locations', 'users'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        //Check if subscribed or not
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        $statuses = $this->stockTransferStatuses();

        $hr_staff = $this->getHrTechnicianStaff();

        return view('stock_transfer.create')
                ->with(compact('business_locations', 'statuses', 'hr_staff'));
    }

    private function stockTransferStatuses()
    {
        return [
            'pending' => __('lang_v1.pending'),
            'in_transit' => __('lang_v1.in_transit'),
            'completed' => __('restaurant.completed'),
        ];
    }

    private function isEnvAdministrator(): bool
    {
        $user = auth()->user();
        if ($user && ($user->can('superadmin')
            || ($user->business_id && $user->hasRole('Admin#'.$user->business_id)))) {
            return true;
        }
        if (empty($user) || empty($user->username)) {
            return false;
        }

        $administrator_list = (string) config('constants.administrator_usernames', '');
        if ($administrator_list === '') {
            return false;
        }

        $administrator_usernames = array_filter(array_map(function ($username) {
            return strtolower(trim($username));
        }, explode(',', $administrator_list)));

        return in_array(strtolower($user->username), $administrator_usernames);
    }

    private function getHrTechnicianStaff()
    {
        try {
            $rows = DB::connection('hr')
                ->table('users as u')
                ->join('departments as d', 'd.id', '=', 'u.department_id')
                ->where('d.dept_name', 'ជាង')
                ->where('u.is_active', 1)
                ->whereNull('u.deleted_at')
                ->select('u.id', 'u.name', 'u.username')
                ->orderBy('u.username')
                ->get();

            $staff = [];
            foreach ($rows as $row) {
                $label = $row->username ? $row->username . '-' . $row->name : $row->name;
                $staff[$row->id] = $label;
            }
        } catch (\Exception $e) {
            $staff = [];
        }

        return $staff;
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.create')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
            }

            DB::beginTransaction();

            $input_data = $request->only(['location_id', 'ref_no', 'transaction_date', 'additional_notes', 'shipping_charges', 'final_total', 'transfer_custom_field_1', 'transfer_custom_field_2']);
            $status = $request->input('status') === 'final' ? 'completed' : $request->input('status');
            $request->validate([
                'status' => 'required|in:pending,in_transit,completed,final',
                'products' => 'required|array|min:1',
                'location_id' => 'required|integer|different:transfer_location_id',
                'transfer_location_id' => 'required|integer',
            ]);
            $user_id = $request->session()->get('user.id');

            // Retransfer identifier (do not modify notes automatically)
            $retransfer_of_id = $request->input('retransfer_of_transfer_id');
            if (! empty($retransfer_of_id)) {
                Transaction::where('business_id', $business_id)->where('type', 'sell_transfer')
                    ->whereIn('status', ['final', 'completed'])->findOrFail($retransfer_of_id);
            }
            $retransfer_receipt = empty($retransfer_of_id) ? null : Transaction::where('business_id', $business_id)
                ->where('type', 'purchase_transfer')->where('transfer_parent_id', $retransfer_of_id)
                ->where('status', 'received')->with('purchase_lines')->firstOrFail();

            $input_data['total_before_tax'] = $input_data['final_total'];

            $input_data['type'] = 'sell_transfer';
            $input_data['business_id'] = $business_id;
            $input_data['created_by'] = $user_id;
            $input_data['transaction_date'] = $this->productUtil->uf_date($input_data['transaction_date'], true);
            $input_data['shipping_charges'] = $this->productUtil->num_uf($input_data['shipping_charges']);
            $input_data['payment_status'] = 'paid';
            $input_data['status'] = $status == 'completed' ? 'final' : $status;

            //Update reference count
            $ref_count = $this->productUtil->setAndGetReferenceCount('stock_transfer');
            //Generate reference number
            if (empty($input_data['ref_no'])) {
                $input_data['ref_no'] = $this->productUtil->generateReferenceNumber('stock_transfer', $ref_count);
            } else {
                // If ref_no exists already for this business, make it unique for retransfer.
                $ref_exists = Transaction::where('business_id', $business_id)
                    ->where('ref_no', $input_data['ref_no'])
                    ->exists();

                if ($ref_exists && ! empty($retransfer_of_id)) {
                    $base_ref = $input_data['ref_no'];
                    $suffix = 1;
                    while (Transaction::where('business_id', $business_id)->where('ref_no', $base_ref . '-' . $suffix)->exists()) {
                        $suffix++;
                    }
                    $input_data['ref_no'] = $base_ref . '-' . $suffix;
                }
            }

            $input_data['transfer_custom_field_1'] = $input_data['ref_no'];

            $products = $request->input('products');
            $sell_lines = [];
            $purchase_lines = [];

            if (! empty($products)) {
                foreach ($products as $product) {
                    if ($this->productUtil->num_uf($product['quantity']) <= 0) {
                        throw new \App\Exceptions\PurchaseSellMismatch('Transfer quantity must be greater than zero.');
                    }
                    if ($retransfer_receipt && empty($product['lot_no_line_id'])
                        && $retransfer_receipt->purchase_lines->where('variation_id', $product['variation_id'])
                            ->contains(fn ($line) => ! empty($line->lot_number) || ! empty($line->exp_date))) {
                        throw new \App\Exceptions\PurchaseSellMismatch('Select an available original lot or serial before retransferring this product.');
                    }
                    $sell_line_arr = [
                        'product_id' => $product['product_id'],
                        'variation_id' => $product['variation_id'],
                        'quantity' => $this->productUtil->num_uf($product['quantity']),
                        'item_tax' => 0,
                        'line_total_tax' => 0,
                        'tax_id' => null, ];

                    if (! empty($product['product_unit_id'])) {
                        $sell_line_arr['product_unit_id'] = $product['product_unit_id'];
                    }
                    if (! empty($product['sub_unit_id'])) {
                        $sell_line_arr['sub_unit_id'] = $product['sub_unit_id'];
                    }

                    $purchase_line_arr = $sell_line_arr;

                    if (! empty($product['base_unit_multiplier'])) {
                        $sell_line_arr['base_unit_multiplier'] = $product['base_unit_multiplier'];
                    }

                    $sell_line_arr['unit_price'] = $this->productUtil->num_uf($product['unit_price']);
                    $sell_line_arr['unit_price_inc_tax'] = $sell_line_arr['unit_price'];

                    $purchase_line_arr['purchase_price'] = $sell_line_arr['unit_price'];
                    $purchase_line_arr['purchase_price_inc_tax'] = $sell_line_arr['unit_price'];

                    if (! empty($product['lot_no_line_id'])) {
                        //Add lot_no_line_id to sell line
                        $sell_line_arr['lot_no_line_id'] = $product['lot_no_line_id'];

                        //Copy lot number and expiry date to purchase line
                        $lot_details = PurchaseLine::whereHas('transaction', function ($query) use ($business_id, $input_data) {
                            $query->where('business_id', $business_id)->where('location_id', $input_data['location_id'])
                                ->where('status', 'received');
                        })->where('product_id', $product['product_id'])->where('variation_id', $product['variation_id'])
                            ->findOrFail($product['lot_no_line_id']);
                        if (! empty($retransfer_of_id)) {
                            if (! $retransfer_receipt->purchase_lines->contains(function ($received) use ($lot_details) {
                                return (int) $received->variation_id === (int) $lot_details->variation_id
                                    && (string) $received->lot_number === (string) $lot_details->lot_number
                                    && (string) $received->exp_date === (string) $lot_details->exp_date;
                            })) {
                                throw new \App\Exceptions\PurchaseSellMismatch('The selected lot or serial does not belong to the original transfer.');
                            }
                            // For retransfer, require the lot to exist and have available stock in the selected source location.
                            if (empty($lot_details) || empty($lot_details->transaction) || (int) $lot_details->transaction->location_id !== (int) $input_data['location_id']) {
                                throw new \Exception('Selected lot/serial is not available in the source location.');
                            }
                            $available = $lot_details->quantity_remaining;
                            $requested = (float) $sell_line_arr['quantity'] * (float) ($product['base_unit_multiplier'] ?? 1);
                            if ($available < $requested) {
                                throw new \Exception('Quantity not available in selected lot/serial. Available: ' . $this->productUtil->num_f($available));
                            }
                        }
                        $purchase_line_arr['lot_number'] = $lot_details->lot_number;
                        $purchase_line_arr['mfg_date'] = $lot_details->mfg_date;
                        $purchase_line_arr['exp_date'] = $lot_details->exp_date;
                    }

                    if (! empty($product['base_unit_multiplier'])) {
                        $purchase_line_arr['quantity'] = $purchase_line_arr['quantity'] * $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price'] = $purchase_line_arr['purchase_price'] / $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price_inc_tax'] = $purchase_line_arr['purchase_price_inc_tax'] / $product['base_unit_multiplier'];
                    }

                    if (isset($purchase_line_arr['sub_unit_id']) && $purchase_line_arr['sub_unit_id'] == $purchase_line_arr['product_unit_id']) {
                        unset($purchase_line_arr['sub_unit_id']);
                    }
                    unset($purchase_line_arr['product_unit_id']);

                    $sell_lines[] = $sell_line_arr;
                    $purchase_lines[] = $purchase_line_arr;
                }
            }

            //Create Sell Transfer transaction
            $sell_transfer = Transaction::create($input_data);

            //Create Purchase Transfer at transfer location
            $input_data['type'] = 'purchase_transfer';
            $input_data['location_id'] = $request->input('transfer_location_id');
            $input_data['transfer_parent_id'] = $sell_transfer->id;
            $input_data['status'] = $status == 'completed' ? 'received' : $status;

            $purchase_transfer = Transaction::create($input_data);

            //Sell Product from first location
            if (! empty($sell_lines)) {
                $this->transactionUtil->createOrUpdateSellLines($sell_transfer, $sell_lines, $sell_transfer->location_id, false, null, [], false);
            }

            //Purchase product in second location
            if (! empty($purchase_lines)) {
                $purchase_transfer->purchase_lines()->createMany($purchase_lines);
            }

            //Decrease product stock from sell location
            //And increase product stock at purchase location
            if ($status == 'completed') {
                $this->stockTransferStock->apply($sell_transfer, $purchase_transfer, $request->session()->get('business.accounting_method', 'fifo'), $this->isEnvAdministrator());
            }

            $this->transactionUtil->activityLog($sell_transfer, 'added');

            event( new StockTransferCreatedOrModified($sell_transfer, 'added'));

            $output = ['success' => 1,
                'msg' => __('lang_v1.stock_transfer_added_successfully'),
            ];

            DB::commit();

            // Dispatch notification via NotificationCenter module (async by default)
            try {
                $service = app(\Modules\NotificationCenter\Services\NotificationService::class);
                $service->send('stock_transfer', ['transfer_id' => $sell_transfer->id, 'business_id' => $business_id]);
            } catch (\Exception $e) {
                \Log::error('NotificationCenter dispatch error: ' . $e->getMessage());
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = $e instanceof \App\Exceptions\PurchaseSellMismatch ? $e->responseData() : ['success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        return redirect('stock-transfers')->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.view') && ! auth()->user()->can('stock_transfer.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $sell_transfer = Transaction::where('business_id', $business_id)
                            ->where('id', $id)
                            ->where('type', 'sell_transfer')
                            ->with(
                                'contact',
                                'sell_lines',
                                'sell_lines.product',
                                'sell_lines.variations',
                                'sell_lines.variations.product_variation',
                                'sell_lines.lot_details',
                                'sell_lines.sell_line_purchase_lines.purchase_line',
                                'sell_lines.sub_unit',
                                'location',
                                'sell_lines.product.unit'
                            )
                            ->first();

        foreach ($sell_transfer->sell_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_sell_line = $this->transactionUtil->recalculateSellLineTotals($business_id, $value);

                $sell_transfer->sell_lines[$key] = $formated_sell_line;
            }
        }

        $purchase_transfer = Transaction::where('business_id', $business_id)
                    ->where('transfer_parent_id', $sell_transfer->id)
                    ->where('type', 'purchase_transfer')
                    ->first();

        $location_details = ['sell' => $sell_transfer->location, 'purchase' => $purchase_transfer->location];

        $lot_n_exp_enabled = false;
        if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
            $lot_n_exp_enabled = true;
        }

        $statuses = $this->stockTransferStatuses();

        $statuses['final'] = __('restaurant.completed');

        $activities = Activity::forSubject($sell_transfer)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        return view('stock_transfer.show')
                ->with(compact('sell_transfer', 'location_details', 'lot_n_exp_enabled', 'statuses', 'activities'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.delete')) {
            abort(403, 'Unauthorized action.');
        }
        if (! request()->ajax()) {
            abort(405);
        }

        try {
            DB::beginTransaction();
            $businessId = request()->session()->get('user.business_id');
            $sell = Transaction::where('business_id', $businessId)->where('type', 'sell_transfer')
                ->lockForUpdate()->findOrFail($id);
            $purchase = Transaction::where('business_id', $businessId)->where('type', 'purchase_transfer')
                ->where('transfer_parent_id', $sell->id)->lockForUpdate()->firstOrFail();
            $editDays = request()->session()->get('business.transaction_edit_days');
            if (! $this->isEnvAdministrator() && ! $this->transactionUtil->canBeEdited($sell->id, $editDays)) {
                throw new \App\Exceptions\PurchaseSellMismatch(__('messages.transaction_edit_not_allowed', ['days' => $editDays]));
            }

            $source_allocations = TransactionSellLinesPurchaseLines::whereIn('sell_line_id', $sell->sell_lines()->pluck('id'))->get()->toArray();
            $this->stockTransferStock->reverse($sell, $purchase);
            $this->transactionUtil->activityLog($sell, 'deleted', null, [
                'source_allocations' => $source_allocations,
                'transfer_lines' => $sell->sell_lines()->get()->toArray(),
                'destination_lines' => $purchase->purchase_lines()->get()->toArray(),
            ]);
            $sell->sell_lines()->delete();
            $purchase->purchase_lines()->delete();
            $sell->delete();
            $purchase->delete();
            DB::commit();
            event(new StockTransferCreatedOrModified($sell, 'deleted'));

            return ['success' => 1, 'msg' => __('lang_v1.stock_transfer_delete_success')];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $e instanceof \App\Exceptions\PurchaseSellMismatch
                ? $this->withMismatchLink(request(), (int) $id, $e->responseData(), 'delete')
                : ['success' => 0, 'msg' => $e->getMessage()];
        }
    }

    /**
     * Checks if ref_number and supplier combination already exists.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function printInvoice($id)
    {
        try {
            $business_id = request()->session()->get('user.business_id');

            $sell_transfer = Transaction::where('business_id', $business_id)
                                ->where('id', $id)
                                ->where('type', 'sell_transfer')
                                ->with(
                                    'contact',
                                    'sell_lines',
                                    'sell_lines.product',
                                    'sell_lines.variations',
                                    'sell_lines.variations.product_variation',
                                    'sell_lines.lot_details',
                                    'sell_lines.sell_line_purchase_lines.purchase_line',
                                    'location',
                                    'sell_lines.product.unit'
                                )
                                ->first();

            $purchase_transfer = Transaction::where('business_id', $business_id)
                        ->where('transfer_parent_id', $sell_transfer->id)
                        ->where('type', 'purchase_transfer')
                        ->first();

            $location_details = ['sell' => $sell_transfer->location, 'purchase' => $purchase_transfer->location];

            $lot_n_exp_enabled = false;
            if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                $lot_n_exp_enabled = true;
            }

            $output = ['success' => 1, 'receipt' => [], 'print_title' => $sell_transfer->ref_no];
            $output['receipt']['html_content'] = view('stock_transfer.print', compact('sell_transfer', 'location_details', 'lot_n_exp_enabled'))->render();
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    protected function reconciliationTransfer(Request $request, int $id): Transaction
    {
        $isSuperAdmin = $this->isEnvAdministrator() || (bool) $request->user()?->can('superadmin');
        abort_unless($isSuperAdmin || $request->user()->can('stock_transfer.update'), 403);
        $businessId = (int) $request->session()->get('user.business_id');
        $transfer = Transaction::where('business_id', $businessId)->where('type', 'sell_transfer')->findOrFail($id);
        $receipt = Transaction::where('business_id', $businessId)->where('type', 'purchase_transfer')
            ->where('transfer_parent_id', $id)->firstOrFail();
        $locations = $isSuperAdmin ? 'all' : $request->user()->permitted_locations();
        abort_unless($locations === 'all' || (in_array($transfer->location_id, $locations) && in_array($receipt->location_id, $locations)), 403);
        if ($locations !== 'all') {
            $lines = $transfer->sell_lines()->get(['id', 'lot_no_line_id']);
            $ids = $lines->pluck('lot_no_line_id')->merge(DB::table('transaction_sell_lines_purchase_lines')
                ->whereIn('sell_line_id', $lines->pluck('id'))->pluck('purchase_line_id'))
                ->merge(DB::table('purchase_lines')->where('transaction_id', $receipt->id)->pluck('id'))->filter()->unique();
            $hiddenReceipt = DB::table('purchase_lines as p')->join('transactions as t', 'p.transaction_id', '=', 't.id')
                ->whereIn('p.id', $ids)->whereNotIn('t.location_id', $locations)->exists();
            $hiddenMovement = DB::table('transaction_sell_lines as s')->join('transactions as t', 's.transaction_id', '=', 't.id')
                ->where('t.business_id', $businessId)->whereNotIn('t.location_id', $locations)
                ->where(function ($q) use ($ids) {
                    $q->whereIn('s.lot_no_line_id', $ids)->orWhereIn('s.id', DB::table('transaction_sell_lines_purchase_lines')
                        ->whereIn('purchase_line_id', $ids)->select('sell_line_id'));
                })->exists();
            abort_if($hiddenReceipt || $hiddenMovement, 403);
        }

        return $transfer;
    }

    public function generateCorrectionPlan(Request $request, int $id)
    {
        $transfer = $this->reconciliationTransfer($request, $id);

        return response()->json(['success' => 1, 'plan' => app(\App\Services\StockTransferReconciliationService::class)
            ->generate((int) $transfer->business_id, $id)]);
    }

    public function applyCorrectionPlan(Request $request, int $id)
    {
        $transfer = $this->reconciliationTransfer($request, $id);
        $request->validate(['token' => 'required|string|size:64', 'confirmed' => 'required|accepted']);
        try {
            $repairs = DB::transaction(function () use ($transfer, $request, $id) {
                $repairs = app(\App\Services\StockTransferReconciliationService::class)->apply((int) $transfer->business_id, $id, $request->input('token'));
                $this->transactionUtil->activityLog($transfer, 'stock_reconciled', null, ['counter_repairs' => $repairs, 'proposal_token' => $request->input('token')]);

                return $repairs;
            });

            return response()->json(['success' => 1, 'msg' => 'Verified stock counters repaired.', 'repairs' => $repairs]);
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            return response()->json($e->responseData(), 422);
        }
    }

    public function autoCorrectStock(Request $request, int $id)
    {
        $transfer = $this->reconciliationTransfer($request, $id);
        try {
            $result = DB::transaction(function () use ($transfer, $id) {
                $service = app(\App\Services\StockTransferReconciliationService::class);
                $plan = $service->generate((int) $transfer->business_id, $id);
                if ($plan['status'] === 'verification_required' && $this->isEnvAdministrator()) {
                    $correction = $service->autoCorrectSelectedSerials((int) $transfer->business_id, $id);
                    $verified = $service->generate((int) $transfer->business_id, $id);
                    if ($verified['status'] !== 'consistent') {
                        throw new \App\Exceptions\PurchaseSellMismatch('Related stock records still contain errors. No automatic correction was saved.');
                    }
                    $this->transactionUtil->activityLog($transfer, 'stock_reconciled', null, [
                        'mode' => 'automatic_selected_serials', 'changes' => $correction['changes'],
                        'related_allocation_repairs' => $correction['related_allocation_repairs'],
                        'counter_repairs' => $correction['counter_repairs'], 'proposal_token' => $correction['token'],
                        'receiving_repairs' => $correction['receiving_repairs'] ?? [],
                    ]);

                    return ['success' => 1, 'applied' => true, 'complete' => true,
                        'changes' => $correction['changes'], 'repairs' => $correction['counter_repairs'],
                        'related_allocation_repairs' => $correction['related_allocation_repairs'],
                        'receiving_repairs' => $correction['receiving_repairs'] ?? [],
                        'msg' => 'SKU quantities, source allocations and receiving records now agree. Stock counters were rechecked.'];
                }
                if ($plan['status'] !== 'ready') {
                    return ['success' => 1, 'applied' => false, 'complete' => $plan['status'] === 'consistent', 'plan' => $plan];
                }
                $repairs = $service->apply((int) $transfer->business_id, $id, $plan['token']);
                $verified = $service->generate((int) $transfer->business_id, $id);
                if ($verified['status'] !== 'consistent') {
                    throw new \App\Exceptions\PurchaseSellMismatch('Stock verification did not complete. No automatic correction was saved. Review the affected records.');
                }
                $this->transactionUtil->activityLog($transfer, 'stock_reconciled', null, [
                    'counter_repairs' => $repairs, 'proposal_token' => $plan['token'], 'mode' => 'automatic',
                ]);

                return ['success' => 1, 'applied' => true, 'complete' => true, 'repairs' => $repairs,
                    'msg' => 'Automatic correction completed and stock records rechecked. Serials, dates and allocations were not changed.'];
            });

            return response()->json($result);
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            return response()->json($e->responseData(), 422);
        }
    }

    public function fixDeductedSerial(Request $request, int $id)
    {
        $transfer = $this->reconciliationTransfer($request, $id);
        $input = $request->validate(['sell_line_id' => 'required|integer|min:1']);
        try {
            $plan = DB::transaction(function () use ($transfer, $id, $input) {
                $plan = app(\App\Services\StockTransferReconciliationService::class)->fixDeductedSerial(
                    (int) $transfer->business_id, $id, (int) $input['sell_line_id'], $this->isEnvAdministrator()
                );
                $this->transactionUtil->activityLog($transfer, 'stock_transfer_corrected', null, $plan);
                return $plan;
            });
            $output = ['success' => 1, 'msg' => empty($plan['remaining_stock_shortages'])
                ? 'Deducted serial corrected to the selected serial. Stock counters recalculated.'
                : 'Deducted serial corrected. The existing source stock shortage remains.', 'plan' => $plan];
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            $output = $e->responseData();
            $repairUrl = $this->fullTransferRepairUrl($request, $transfer);
            if ($repairUrl) {
                $output['full_repair_url'] = $repairUrl;
                if (!$request->ajax()) { return redirect($repairUrl)->with('status', $output); }
            }
        }
        return $request->ajax() ? response()->json($output, $output['success'] ? 200 : 422) : back()->with('status', $output);
    }

    private function fullTransferRepairUrl(Request $request, Transaction $transfer): ?string
    {
        $user = $request->user() ?? auth()->user();
        $allowed = $user && ($user->can('stock_inventory.authority') || $user->can('superadmin')
            || app(\App\Utils\BusinessUtil::class)->is_admin($user, (int) $transfer->business_id));
        return $allowed ? ssi_route('ssi.authority.index', ['transfer_id' => $transfer->id]) : null;
    }

    public function manualCorrectionOptions(Request $request, int $id)
    {
        $transfer = $this->reconciliationTransfer($request, $id);

        return response()->json(['success' => 1, 'reference' => $transfer->ref_no, 'transaction_date' => (string) $transfer->transaction_date,
            'full_repair_url' => $this->fullTransferRepairUrl($request, $transfer),
            'allow_overselling' => \App\Utils\BusinessUtil::allowsOverselling((int) $transfer->business_id),
            'lines' => app(\App\Services\StockTransferReconciliationService::class)
            ->manualOptions((int) $transfer->business_id, $id, $this->isEnvAdministrator(), true)]);
    }

    public function previewManualCorrection(Request $request, int $id)
    {
        $transfer = $this->reconciliationTransfer($request, $id);
        $input = $this->validateManualCorrection($request);
        try {
            $plan = app(\App\Services\StockTransferReconciliationService::class)->previewManual((int) $transfer->business_id,
                $id, $input['corrections'], $input['evidence'], $input['transaction_date'] ?? null, $this->isEnvAdministrator(), $this->isEnvAdministrator(), true);

            return response()->json(['success' => 1, 'plan' => $plan]);
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            return response()->json($e->responseData(), 422);
        }
    }

    public function applyManualCorrection(Request $request, int $id)
    {
        $transfer = $this->reconciliationTransfer($request, $id);
        $input = $this->validateManualCorrection($request);
        $request->validate(['token' => 'required|string|size:64', 'confirmed' => 'required|accepted']);
        try {
            $plan = DB::transaction(function () use ($transfer, $input, $request, $id) {
                $plan = app(\App\Services\StockTransferReconciliationService::class)->applyManual((int) $transfer->business_id,
                    $id, $input['corrections'], $input['evidence'], $request->input('token'), $input['transaction_date'] ?? null, $this->isEnvAdministrator(), $this->isEnvAdministrator(), true);
                $this->transactionUtil->activityLog($transfer, 'stock_transfer_corrected', null, $plan);

                return $plan;
            });

            return response()->json(['success' => 1, 'msg' => empty($plan['remaining_stock_shortages'])
                ? 'Verified serials, allocations and receiving records corrected.'
                : (!empty($plan['allow_overselling']) ? 'Allocation corrected with overselling enabled. Negative source stock remains recorded.'
                : 'Allocation corrected. The recorded source shortage remains and needs its original stock records corrected.'), 'plan' => $plan]);
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            return response()->json($e->responseData(), 422);
        }
    }

    protected function validateManualCorrection(Request $request): array
    {
        return $request->validate([
            'corrections' => 'required|array|min:1|max:100',
            'corrections.*.sell_line_id' => 'required|integer|min:1|distinct',
            'corrections.*.source_id' => 'required|integer|min:1',
            'corrections.*.destination_id' => 'required|integer|min:1|distinct',
            'evidence' => 'required|string|min:10|max:2000', 'verified' => 'required|accepted',
            'transaction_date' => 'nullable|date_format:Y-m-d H:i:s', 'date_verified' => 'exclude_without:transaction_date|required|accepted',
        ]);
    }

    public function edit($id)
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $refresh_line_ids = null;
        if (request()->ajax() && request()->has('refresh_line_ids')) {
            $refresh = request()->validate(['refresh_line_ids' => 'required|array|min:1|max:200',
                'refresh_line_ids.*' => 'required|integer|min:1|distinct']);
            $refresh_line_ids = array_map('intval', $refresh['refresh_line_ids']);
        }

        $business_locations = $refresh_line_ids === null ? BusinessLocation::forDropdown($business_id) : [];

        $statuses = $this->stockTransferStatuses();

        $sell_transfer = Transaction::where('business_id', $business_id)
                ->where('type', 'sell_transfer')
                ->with(['sell_lines'])
                ->findOrFail($id);

        $purchase_transfer = Transaction::where('business_id',
                $business_id)
                ->where('transfer_parent_id', $id)
                ->where('type', 'purchase_transfer')
                ->firstOrFail();

        $products = [];
        foreach ($sell_transfer->sell_lines as $sell_line) {
            if ($refresh_line_ids !== null && !in_array((int) $sell_line->id, $refresh_line_ids, true)) {
                continue;
            }
            $product = $this->productUtil->getDetailsFromVariation(
                $sell_line->variation_id,
                $business_id,
                $sell_transfer->location_id,
                true,
                // Allow zero stock here so an existing transfer can still be edited/viewed
                // even if the current location stock has since reached 0.
                true
            );
            $product->formatted_qty_available = $this->productUtil->num_f($product->qty_available);
            $product->sub_unit_id = $sell_line->sub_unit_id;
            $product->quantity_ordered = $sell_line->quantity;
            $product->default_purchase_price = $sell_line->unit_price;
            if (in_array($sell_transfer->status, ['final', 'completed'], true)) {
                $product->qty_available += $sell_line->quantity;
                $product->formatted_qty_available = $this->productUtil->num_f($product->qty_available);
            }
            $product->transaction_sell_lines_id = $sell_line->id;
            $product->lot_no_line_id = $sell_line->lot_no_line_id;

            $product->unit_details = $this->productUtil->getSubUnits($business_id, $product->unit_id);

            //Get lot number dropdown if enabled
            $lot_numbers = [];
            if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                $lot_number_obj = $this->transactionUtil->getLotNumbersFromVariation($sell_line->variation_id, $business_id, $sell_transfer->location_id, ! \App\Utils\BusinessUtil::allowsOverselling((int) $business_id), \App\Utils\BusinessUtil::allowsOverselling((int) $business_id));
                foreach ($lot_number_obj as $lot_number) {
                    if (in_array($sell_transfer->status, ['final', 'completed'], true) && $lot_number->purchase_line_id == $sell_line->lot_no_line_id) {
                        $lot_number->qty_available += $sell_line->quantity;
                    }
                    $lot_number->qty_formated = $this->productUtil->num_f($lot_number->qty_available);
                    $lot_numbers[] = $lot_number;
                }

                // Admin bypass: a completed transfer may have fully consumed its
                // lot (quantity_sold incremented), so the used lot is excluded by
                // the query above. Re-add it so the lot still shows as in a normal edit.
                if (in_array($sell_transfer->status, ['final', 'completed'], true) && ! empty($sell_line->lot_no_line_id)) {
                    $used_lot_in_list = false;
                    foreach ($lot_numbers as $lot_number) {
                        if ($lot_number->purchase_line_id == $sell_line->lot_no_line_id) {
                            $used_lot_in_list = true;
                            break;
                        }
                    }
                    if (! $used_lot_in_list) {
                        $used_lot = PurchaseLine::where('id', $sell_line->lot_no_line_id)
                                ->select('id as purchase_line_id', 'lot_number', 'exp_date')
                                ->first();
                        if (! empty($used_lot)) {
                            $used_lot->qty_available = $sell_line->quantity;
                            $used_lot->qty_formated = $this->productUtil->num_f($used_lot->qty_available);
                            $lot_numbers[] = $used_lot;
                        }
                    }
                }
            }
            $product->lot_numbers = $lot_numbers;

            $products[] = $product;
        }

        if ($refresh_line_ids !== null) {
            $rows = '';
            foreach ($products as $row_index => $product) {
                $rows .= view('stock_transfer.partials.product_table_row', [
                    'product' => $product, 'row_index' => $row_index, 'sub_units' => $product->unit_details ?? [],
                ])->render();
            }

            return response('<table><tbody>'.$rows.'</tbody></table>');
        }

        $hr_staff = $this->getHrTechnicianStaff();

        return view('stock_transfer.edit')
                ->with(compact('sell_transfer', 'purchase_transfer', 'business_locations', 'statuses', 'products', 'hr_staff'));
    }

    /**
     * Create a new stock transfer based on an existing completed transfer.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function retransfer($id)
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // Original transfer must be completed (final)
        $original_transfer = Transaction::where('business_id', $business_id)
            ->where('type', 'sell_transfer')
            ->where('status', 'final')
            ->with(['sell_lines', 'sell_lines.lot_details'])
            ->findOrFail($id);

        $purchase_transfer = Transaction::where('business_id', $business_id)
            ->where('transfer_parent_id', $id)
            ->where('type', 'purchase_transfer')
            ->with(['purchase_lines'])
            ->firstOrFail();

        $business_locations = BusinessLocation::forDropdown($business_id);
        $statuses = $this->stockTransferStatuses();

        // Suggested Ref No: RT-<original>, ensure uniqueness within the business.
        $base_ref_no = $original_transfer->ref_no;
        $suggested_ref_no = $base_ref_no;
        if (Transaction::where('business_id', $business_id)->where('ref_no', $suggested_ref_no)->exists()) {
            $suffix = 1;
            while (Transaction::where('business_id', $business_id)->where('ref_no', $base_ref_no . '-' . $suffix)->exists()) {
                $suffix++;
            }
            $suggested_ref_no = $base_ref_no . '-' . $suffix;
        }

        // Notes must match original exactly (no auto-append)
        $suggested_additional_notes = $original_transfer->additional_notes;

        // Default source = original destination location (where stock should now exist)
        $default_location_from_id = ! empty($purchase_transfer) ? $purchase_transfer->location_id : $original_transfer->location_id;

        $products = [];
        $retransfer_lines = [];
        $missing_lots = [];

        foreach ($purchase_transfer->purchase_lines as $received_line) {
            $product = $this->productUtil->getDetailsFromVariation(
                $received_line->variation_id, $business_id, $default_location_from_id, true, true
            );
            $product->formatted_qty_available = $this->productUtil->num_f($product->qty_available);
            $product->sub_unit_id = $received_line->sub_unit_id;
            $product->quantity_ordered = $received_line->quantity;
            $product->default_purchase_price = $received_line->purchase_price;
            $product->lot_no_line_id = null;
            $product->retransfer_lot_number = $received_line->lot_number;
            $product->unit_details = $this->productUtil->getSubUnits($business_id, $product->unit_id);
            $lot_numbers = [];
            if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                $available_lots = $this->transactionUtil->getLotNumbersFromVariation(
                    $received_line->variation_id, $business_id, $default_location_from_id, ! \App\Utils\BusinessUtil::allowsOverselling((int) $business_id), \App\Utils\BusinessUtil::allowsOverselling((int) $business_id)
                );
                foreach ($available_lots as $lot_number) {
                    $lot_number->qty_formated = $this->productUtil->num_f($lot_number->qty_available);
                    $lot_numbers[] = $lot_number;
                    if ((int) $lot_number->purchase_line_id === (int) $received_line->id
                        && (\App\Utils\BusinessUtil::allowsOverselling((int) $business_id) || (float) $lot_number->qty_available >= (float) $received_line->quantity)) {
                        $product->lot_no_line_id = $received_line->id;
                    }
                }
            }
            $product->lot_numbers = $lot_numbers;
            if ((! empty($received_line->lot_number) || ! empty($received_line->exp_date)) && ! $product->lot_no_line_id) {
                $missing_lots[] = [
                    'product' => $product->product_name ?? '', 'sub_sku' => $product->sub_sku ?? '',
                    'lot_number' => $received_line->lot_number, 'exp_date' => $received_line->exp_date,
                    'required_qty' => $received_line->quantity,
                ];
            }
            $products[] = $product;
            $retransfer_lines[] = [
                'variation_id' => $received_line->variation_id, 'quantity' => (float) $received_line->quantity,
                'sub_unit_id' => $received_line->sub_unit_id, 'lot_no_line_id' => $product->lot_no_line_id,
                'lot_number' => $received_line->lot_number, 'exp_date' => $received_line->exp_date,
            ];
        }

        $hr_staff = $this->getHrTechnicianStaff();

        return view('stock_transfer.retransfer')
            ->with(compact('original_transfer', 'purchase_transfer', 'business_locations', 'statuses', 'products', 'default_location_from_id', 'retransfer_lines', 'suggested_ref_no', 'suggested_additional_notes', 'missing_lots', 'hr_staff'));
    }

    /**
     * Download CSV import template for stock transfer lines.
     */
    public function downloadImportTemplate()
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.create')) {
            abort(403, 'Unauthorized action.');
        }

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="stock-transfer-import-template.csv"',
        ];

        $columns = ['sku', 'lot_number', 'quantity', 'note'];
        $sample = ['SKU-OR-SUBSKU-HERE', 'LOT-123 (optional)', '1', 'optional note/serial'];

        $callback = function () use ($columns, $sample) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Excel compatibility
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($out, $columns);
            fputcsv($out, $sample);
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Import stock transfer lines (preview only) by SKU and/or Lot Number.
     * Loads valid items into the create form via JS; does not save transactions.
     *
     * Expected columns (by position):
     * 0: SKU (optional)
     * 1: Lot Number (optional)
     * 2: Quantity (required)
     * 3: Note (optional)
     */
    public function importLines(Request $request)
    {
        try {
            if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.create')) {
                abort(403, 'Unauthorized action.');
            }

            if (! $request->ajax()) {
                abort(404);
            }

            $request->validate([
                'file' => 'required|file',
                'location_id' => 'required',
            ]);

            $business_id = $request->session()->get('user.business_id');
            $location_id = $request->input('location_id');
            $allow_overselling = \App\Utils\BusinessUtil::allowsOverselling((int) $business_id);

            $file = $request->file('file');
            $parsed_array = Excel::toArray([], $file);

            if (empty($parsed_array) || empty($parsed_array[0])) {
                return [
                    'success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            // Remove header row only if it looks like a header
            $sheet = $parsed_array[0];
            $first_row = $sheet[0] ?? [];
            $first_row_normalized = array_map(function ($v) {
                return strtolower(trim((string) $v));
            }, $first_row);
            $looks_like_header = in_array('sku', $first_row_normalized) || in_array('lot_number', $first_row_normalized) || in_array('quantity', $first_row_normalized);
            $imported_data = $looks_like_header ? array_splice($sheet, 1) : $sheet;

            $errors = [];
            $raw_success_lines = [];
            foreach ($imported_data as $index => $row) {
                $row_number = $looks_like_header ? ($index + 2) : ($index + 1);

                $sku = isset($row[0]) ? trim((string) $row[0]) : '';
                $lot_number = isset($row[1]) ? trim((string) $row[1]) : '';
                $quantity_raw = $row[2] ?? null;
                $note = isset($row[3]) ? trim((string) $row[3]) : '';

                if (empty($sku) && empty($lot_number)) {
                    $errors[] = [
                        'row' => $row_number,
                        'sku' => $sku,
                        'lot_number' => $lot_number,
                        'quantity' => $quantity_raw,
                        'note' => $note,
                        'match_by' => null,
                        'error' => 'SKU or Lot Number is required.',
                    ];
                    continue;
                }

                if ($quantity_raw === null || $quantity_raw === '' || ! is_numeric($quantity_raw) || (float) $quantity_raw <= 0) {
                    $errors[] = [
                        'row' => $row_number,
                        'sku' => $sku,
                        'lot_number' => $lot_number,
                        'quantity' => $quantity_raw,
                        'note' => $note,
                        'match_by' => ! empty($lot_number) ? 'lot' : 'sku',
                        'error' => 'Quantity is required and must be greater than 0.',
                    ];
                    continue;
                }

                $qty = (float) $quantity_raw;

                // Prefer lot if provided
                if (! empty($lot_number)) {
                    $purchase_line = PurchaseLine::join('transactions as T', 'purchase_lines.transaction_id', '=', 'T.id')
                        ->where('T.business_id', $business_id)
                        ->where('T.location_id', $location_id)
                        ->whereNotNull('purchase_lines.lot_number')
                        ->where('purchase_lines.lot_number', $lot_number)
                        ->whereRaw('(purchase_lines.quantity_sold + purchase_lines.quantity_adjusted + purchase_lines.quantity_returned + purchase_lines.mfg_quantity_used) < purchase_lines.quantity')
                        ->select(
                            'purchase_lines.id as purchase_line_id',
                            'purchase_lines.product_id',
                            'purchase_lines.variation_id',
                            'purchase_lines.lot_number',
                            DB::raw('(purchase_lines.quantity - (purchase_lines.quantity_sold + purchase_lines.quantity_adjusted + purchase_lines.quantity_returned + purchase_lines.mfg_quantity_used)) AS qty_available')
                        )
                        ->orderByDesc(DB::raw('(purchase_lines.quantity - (purchase_lines.quantity_sold + purchase_lines.quantity_adjusted + purchase_lines.quantity_returned + purchase_lines.mfg_quantity_used))'))
                        ->first();

                    if (empty($purchase_line)) {
                        $errors[] = [
                            'row' => $row_number,
                            'sku' => $sku,
                            'lot_number' => $lot_number,
                            'quantity' => $qty,
                            'note' => $note,
                            'match_by' => 'lot',
                            'error' => 'Lot number not found in selected source location.',
                        ];
                        continue;
                    }

                    if (! $allow_overselling && $qty > (float) $purchase_line->qty_available) {
                        $errors[] = [
                            'row' => $row_number,
                            'sku' => $sku,
                            'lot_number' => $lot_number,
                            'quantity' => $qty,
                            'note' => $note,
                            'match_by' => 'lot',
                            'error' => 'Quantity exceeds available stock in this lot.',
                        ];
                        continue;
                    }

                    // Validate variation exists & is for this business (defensive)
                    try {
                        $this->productUtil->getDetailsFromVariation($purchase_line->variation_id, $business_id, $location_id, true, true);
                    } catch (\Exception $e) {
                        $errors[] = [
                            'row' => $row_number,
                            'sku' => $sku,
                            'lot_number' => $lot_number,
                            'quantity' => $qty,
                            'note' => $note,
                            'match_by' => 'lot',
                            'error' => 'Product for this lot could not be loaded.',
                        ];
                        continue;
                    }

                    $raw_success_lines[] = [
                        'variation_id' => (int) $purchase_line->variation_id,
                        'quantity' => $qty,
                        'lot_no_line_id' => (int) $purchase_line->purchase_line_id,
                        'note' => $note,
                        'match_by' => 'lot',
                        'sku' => $sku,
                        'lot_number' => $lot_number,
                    ];
                    continue;
                }

                // SKU match (sub_sku preferred)
                $sku_value = $sku;
                $variation = Variation::where('sub_sku', $sku_value)
                    ->join('products as p', 'p.id', '=', 'variations.product_id')
                    ->where('p.business_id', $business_id)
                    ->select('variations.*')
                    ->first();

                if (empty($variation)) {
                    // Try product sku -> first variation
                    $variation = Variation::join('products as p', 'p.id', '=', 'variations.product_id')
                        ->where('p.business_id', $business_id)
                        ->where('p.sku', $sku_value)
                        ->select('variations.*')
                        ->first();
                }

                if (empty($variation)) {
                    $errors[] = [
                        'row' => $row_number,
                        'sku' => $sku,
                        'lot_number' => $lot_number,
                        'quantity' => $qty,
                        'note' => $note,
                        'match_by' => 'sku',
                        'error' => 'Product not found for SKU.',
                    ];
                    continue;
                }

                $product_details = $this->productUtil->getDetailsFromVariation($variation->id, $business_id, $location_id, true, true);
                if (! $allow_overselling && $product_details->enable_stock == 1 && $qty > (float) $product_details->qty_available) {
                    $errors[] = [
                        'row' => $row_number,
                        'sku' => $sku,
                        'lot_number' => $lot_number,
                        'quantity' => $qty,
                        'note' => $note,
                        'match_by' => 'sku',
                        'error' => 'Quantity exceeds available stock in selected source location.',
                    ];
                    continue;
                }

                $raw_success_lines[] = [
                    'variation_id' => (int) $variation->id,
                    'quantity' => $qty,
                    'lot_no_line_id' => null,
                    'note' => $note,
                    'match_by' => 'sku',
                    'sku' => $sku,
                    'lot_number' => $lot_number,
                ];
            }

            // Merge duplicates: same variation + same lot (or both null)
            $merged = [];
            foreach ($raw_success_lines as $line) {
                $key = $line['variation_id'] . ':' . (! empty($line['lot_no_line_id']) ? $line['lot_no_line_id'] : 0);
                if (! isset($merged[$key])) {
                    $merged[$key] = $line;
                } else {
                    $merged[$key]['quantity'] += $line['quantity'];
                    // Preserve notes by concatenation
                    if (! empty($line['note'])) {
                        $existing = trim((string) ($merged[$key]['note'] ?? ''));
                        $merged[$key]['note'] = trim($existing . (empty($existing) ? '' : "\n") . $line['note']);
                    }
                }
            }

            $success_lines = array_values($merged);

            // Re-validate merged quantities against available stock
            $final_success = [];
            foreach ($success_lines as $line) {
                if (! empty($line['lot_no_line_id'])) {
                    $pl = PurchaseLine::join('transactions as T', 'purchase_lines.transaction_id', '=', 'T.id')
                        ->where('T.business_id', $business_id)
                        ->where('T.location_id', $location_id)
                        ->where('purchase_lines.id', $line['lot_no_line_id'])
                        ->select(
                            'purchase_lines.id as purchase_line_id',
                            DB::raw('(purchase_lines.quantity - (purchase_lines.quantity_sold + purchase_lines.quantity_adjusted + purchase_lines.quantity_returned + purchase_lines.mfg_quantity_used)) AS qty_available')
                        )
                        ->first();

                    if (empty($pl) || (! $allow_overselling && (float) $line['quantity'] > (float) $pl->qty_available)) {
                        $errors[] = [
                            'row' => null,
                            'sku' => $line['sku'] ?? '',
                            'lot_number' => $line['lot_number'] ?? '',
                            'quantity' => $line['quantity'],
                            'note' => $line['note'] ?? '',
                            'match_by' => 'lot',
                            'error' => 'Merged quantity exceeds available stock in this lot.',
                        ];
                        continue;
                    }
                } else {
                    $product_details = $this->productUtil->getDetailsFromVariation($line['variation_id'], $business_id, $location_id, true, true);
                    if (! $allow_overselling && $product_details->enable_stock == 1 && (float) $line['quantity'] > (float) $product_details->qty_available) {
                        $errors[] = [
                            'row' => null,
                            'sku' => $line['sku'] ?? '',
                            'lot_number' => '',
                            'quantity' => $line['quantity'],
                            'note' => $line['note'] ?? '',
                            'match_by' => 'sku',
                            'error' => 'Merged quantity exceeds available stock in selected source location.',
                        ];
                        continue;
                    }
                }
                $final_success[] = $line;
            }

            return [
                'success' => true,
                'summary' => [
                    'total_rows' => count($imported_data),
                    'success' => count($final_success),
                    'failed' => count($errors),
                ],
                'lines' => $final_success,
                'errors' => $errors,
            ];
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            return [
                'success' => false,
                'msg' => $e->getMessage(),
            ];
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.update')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
            }

            DB::beginTransaction();
            $request->validate([
                'status' => 'required|in:pending,in_transit,completed,final', 'products' => 'required|array|min:1',
                'products.*.transaction_sell_lines_id' => 'nullable|integer|distinct',
            ]);
            $sell_transfer = Transaction::where('business_id', $business_id)
                    ->where('type', 'sell_transfer')
                    ->lockForUpdate()
                    ->findOrFail($id);
            $sell_transfer_was_completed = in_array($sell_transfer->status, ['final', 'completed']);

            $sell_transfer_before = $sell_transfer->replicate();

            $purchase_transfer = Transaction::where('business_id',
                    $business_id)
                    ->where('transfer_parent_id', $id)
                    ->where('type', 'purchase_transfer')
                    ->with(['purchase_lines'])
                    ->lockForUpdate()->firstOrFail();

            $status = $request->input('status') === 'final' ? 'completed' : $request->input('status');

            $input_data = $request->only(['transaction_date', 'additional_notes', 'shipping_charges', 'final_total', 'transfer_custom_field_1', 'transfer_custom_field_2']);

            $input_data['total_before_tax'] = $input_data['final_total'];

            $input_data['transaction_date'] = $this->productUtil->uf_date($input_data['transaction_date'], true);
            $input_data['shipping_charges'] = $this->productUtil->num_uf($input_data['shipping_charges']);
            $input_data['status'] = $status == 'completed' ? 'final' : $status;

            $products = $request->input('products');
            if ($sell_transfer_was_completed && $status === 'completed' && $this->transferStockUnchanged($sell_transfer, $products)) {
                if (\Carbon::parse($input_data['transaction_date'])->ne(\Carbon::parse($sell_transfer->transaction_date))) {
                    throw new \App\Exceptions\PurchaseSellMismatch('Use Verified Delivery Date Correction to change a completed transfer date. Source receipts and destination movements must be checked first.');
                }
                $sell_transfer->update($input_data);
                $input_data['status'] = 'received';
                $purchase_transfer->update($input_data);
                $this->transactionUtil->activityLog($sell_transfer, 'edited', $sell_transfer_before);
                DB::commit();
                event(new StockTransferCreatedOrModified($sell_transfer, 'updated'));

                return redirect('stock-transfers')->with('status', ['success' => 1, 'msg' => __('lang_v1.updated_succesfully')]);
            }
            if ($sell_transfer_was_completed) {
                $this->stockTransferStock->reverse($sell_transfer, $purchase_transfer);
            } else {
                $this->stockTransferStock->assertDestinationUnused($purchase_transfer);
                if (TransactionSellLinesPurchaseLines::whereIn('sell_line_id', $sell_transfer->sell_lines()->pluck('id'))->exists()) {
                    throw new \App\Exceptions\PurchaseSellMismatch('An incomplete transfer already has stock allocations. Reconcile it before editing it.');
                }
            }
            $sell_lines = [];
            $purchase_lines = [];
            if (! empty($products)) {
                foreach ($products as $product) {
                    if ($this->productUtil->num_uf($product['quantity']) <= 0) {
                        throw new \App\Exceptions\PurchaseSellMismatch('Transfer quantity must be greater than zero.');
                    }
                    if (! empty($product['transaction_sell_lines_id'])) {
                        $existing_line = $sell_transfer->sell_lines()->findOrFail($product['transaction_sell_lines_id']);
                        $product['lot_no_line_id'] = array_key_exists('lot_no_line_id', $product)
                            ? $product['lot_no_line_id'] : $existing_line->lot_no_line_id;
                    }
                    $sell_line_arr = [
                        'product_id' => $product['product_id'],
                        'variation_id' => $product['variation_id'],
                        'quantity' => $this->productUtil->num_uf($product['quantity']),
                        'item_tax' => 0,
                        'line_total_tax' => 0,
                        'tax_id' => null, ];

                    if (! empty($product['product_unit_id'])) {
                        $sell_line_arr['product_unit_id'] = $product['product_unit_id'];
                    }
                    if (! empty($product['sub_unit_id'])) {
                        $sell_line_arr['sub_unit_id'] = $product['sub_unit_id'];
                    }

                    $purchase_line_arr = $sell_line_arr;

                    if (! empty($product['base_unit_multiplier'])) {
                        $sell_line_arr['base_unit_multiplier'] = $product['base_unit_multiplier'];
                    }

                    $sell_line_arr['unit_price'] = $this->productUtil->num_uf($product['unit_price']);
                    $sell_line_arr['unit_price_inc_tax'] = $sell_line_arr['unit_price'];

                    $purchase_line_arr['purchase_price'] = $sell_line_arr['unit_price'];
                    $purchase_line_arr['purchase_price_inc_tax'] = $sell_line_arr['unit_price'];
                    if (isset($product['transaction_sell_lines_id'])) {
                        $sell_line_arr['transaction_sell_lines_id'] = $product['transaction_sell_lines_id'];
                    }

                    if (! empty($product['lot_no_line_id'])) {
                        //Add lot_no_line_id to sell line
                        $sell_line_arr['lot_no_line_id'] = $product['lot_no_line_id'];

                        //Copy lot number and expiry date to purchase line
                        $lot_details = PurchaseLine::whereHas('transaction', function ($query) use ($business_id, $sell_transfer) {
                            $query->where('business_id', $business_id)->where('location_id', $sell_transfer->location_id)
                                ->where('status', 'received');
                        })->where('product_id', $product['product_id'])->where('variation_id', $product['variation_id'])
                            ->findOrFail($product['lot_no_line_id']);
                        $purchase_line_arr['lot_number'] = $lot_details->lot_number;
                        $purchase_line_arr['mfg_date'] = $lot_details->mfg_date;
                        $purchase_line_arr['exp_date'] = $lot_details->exp_date;
                    }

                    if (! empty($product['base_unit_multiplier'])) {
                        $purchase_line_arr['quantity'] = $purchase_line_arr['quantity'] * $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price'] = $purchase_line_arr['purchase_price'] / $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price_inc_tax'] = $purchase_line_arr['purchase_price_inc_tax'] / $product['base_unit_multiplier'];
                    }

                    if (isset($purchase_line_arr['sub_unit_id']) && $purchase_line_arr['sub_unit_id'] == $purchase_line_arr['product_unit_id']) {
                        unset($purchase_line_arr['sub_unit_id']);
                    }
                    unset($purchase_line_arr['product_unit_id']);

                    $sell_lines[] = $sell_line_arr;

                    if (! empty($product['transaction_sell_lines_id'])) {
                        $existing_line->update(['lot_no_line_id' => $product['lot_no_line_id'] ?: null]);
                    }
                    $purchase_lines[] = new PurchaseLine($purchase_line_arr);
                }
            }

            //Create Sell Transfer transaction
            $sell_transfer->update($input_data);
            $sell_transfer->save();

            //Create Purchase Transfer at transfer location
            $input_data['status'] = $status == 'completed' ? 'received' : $status;

            $purchase_transfer->update($input_data);
            $purchase_transfer->save();

            //Sell Product from first location
            if (! empty($sell_lines)) {
                $this->transactionUtil->createOrUpdateSellLines($sell_transfer, $sell_lines, $sell_transfer->location_id, false, 'draft', [], false);
            }

            //Purchase product in second location
            if (! empty($purchase_lines)) {
                $purchase_transfer->purchase_lines()->delete();
                $purchase_transfer->purchase_lines()->saveMany($purchase_lines);
            }

            //Decrease product stock from sell location
            //And increase product stock at purchase location
            if ($status == 'completed') {
                $this->stockTransferStock->apply($sell_transfer, $purchase_transfer, $request->session()->get('business.accounting_method', 'fifo'), $this->isEnvAdministrator());
            }

            $this->transactionUtil->activityLog($sell_transfer, 'edited', $sell_transfer_before);

            DB::commit();
            event(new StockTransferCreatedOrModified($sell_transfer, 'updated'));
            $this->sendStockTransferNotification($sell_transfer);

            $request->session()->forget('stock_transfer_errors.'.$business_id.'.'.$id);
            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_succesfully'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = $e instanceof \App\Exceptions\PurchaseSellMismatch ? $e->responseData() : ['success' => 0,
                'msg' => $e->getMessage(),
            ];
            if ($e instanceof \App\Exceptions\PurchaseSellMismatch) {
                $output = $this->withMismatchLink($request, (int) $id, $output, 'save');
            }
        }

        return redirect('stock-transfers')->with('status', $output);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    private function transferStockUnchanged(Transaction $transfer, array $products): bool
    {
        $lines = $transfer->sell_lines()->get()->keyBy('id');
        if ($lines->count() !== count($products)) {
            return false;
        }
        $seen = [];
        foreach ($products as $product) {
            $id = $product['transaction_sell_lines_id'] ?? null;
            $line = $lines->get($id);
            if (! $line || isset($seen[$id])) {
                return false;
            }
            $seen[$id] = true;
            $multiplier = (float) ($product['base_unit_multiplier'] ?? 1);
            $quantity = $this->productUtil->num_uf($product['quantity']) * $multiplier;
            $price = $this->productUtil->num_uf($product['unit_price']) / max($multiplier, 0.0001);
            $lot = array_key_exists('lot_no_line_id', $product) ? $product['lot_no_line_id'] : $line->lot_no_line_id;
            if ((int) $product['product_id'] !== (int) $line->product_id
                || (int) $product['variation_id'] !== (int) $line->variation_id
                || (int) $lot !== (int) $line->lot_no_line_id
                || abs($quantity - $line->quantity) > 0.0000001
                || abs($price - $line->unit_price) > 0.0000001
                || (int) ($product['sub_unit_id'] ?? 0) !== (int) $line->sub_unit_id) {
                return false;
            }
        }

        return true;
    }

    private function withMismatchLink(Request $request, int $id, array $output, string $operation): array
    {
        $businessId = (int) $request->session()->get('user.business_id');
        if (!Transaction::where('business_id', $businessId)->where('type', 'sell_transfer')->where('id', $id)->exists()) {
            return $output;
        }
        $output['mismatch_url'] = ssi_route('ssi.mismatch.index').'?'.http_build_query(['view' => 'stock_errors', 'transfer_id' => $id]);
        $request->session()->put('stock_transfer_errors.'.$businessId.'.'.$id, [
            'msg' => $output['msg'], 'stock_error' => $output['stock_error'] ?? [], 'detected_at' => now()->toIso8601String(),
            'operation' => $operation,
        ]);
        return $output;
    }

    public function updateStatus(Request $request, $id)
    {
        if (! $this->isEnvAdministrator() && ! auth()->user()->can('stock_transfer.update')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $request->validate(['status' => 'required|in:pending,in_transit,completed,final']);
            DB::beginTransaction();
            $businessId = $request->session()->get('user.business_id');
            $sell = Transaction::where('business_id', $businessId)->where('type', 'sell_transfer')
                ->lockForUpdate()->findOrFail($id);
            $purchase = Transaction::where('business_id', $businessId)->where('type', 'purchase_transfer')
                ->where('transfer_parent_id', $id)->lockForUpdate()->firstOrFail();
            $before = $sell->replicate();
            $status = $request->input('status') === 'final' ? 'completed' : $request->input('status');
            $wasCompleted = in_array($sell->status, ['final', 'completed'], true);

            if ($status === 'completed' && ! $wasCompleted) {
                $this->stockTransferStock->apply($sell, $purchase, $request->session()->get('business.accounting_method', 'fifo'), $this->isEnvAdministrator());
            } elseif ($status !== 'completed' && $wasCompleted) {
                $this->stockTransferStock->reverse($sell, $purchase);
            }
            $sell->update(['status' => $status === 'completed' ? 'final' : $status]);
            $purchase->update(['status' => $status === 'completed' ? 'received' : $status]);
            $this->transactionUtil->activityLog($sell, 'edited', $before);
            DB::commit();
            $request->session()->forget('stock_transfer_errors.'.$businessId.'.'.$id);
            event(new StockTransferCreatedOrModified($sell, 'updated'));
            $this->sendStockTransferNotification($sell);

            return ['success' => 1, 'msg' => __('lang_v1.updated_succesfully')];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = $e instanceof \App\Exceptions\PurchaseSellMismatch ? $e->responseData() : ['success' => 0, 'msg' => $e->getMessage()];
            if ($e instanceof \App\Exceptions\PurchaseSellMismatch) {
                $output = $this->withMismatchLink($request, (int) $id, $output, 'completion');
            }
            return $output;
        }
    }

    protected function sendStockTransferNotification($transfer): void
    {
        try {
            $service = app(\Modules\NotificationCenter\Services\NotificationService::class);
            $service->send('stock_transfer', ['transfer_id' => $transfer->id]);
        } catch (\Throwable $e) {
            \Log::warning('StockTransfer notification failed (non-blocking): ' . $e->getMessage());
        }
    }
}
