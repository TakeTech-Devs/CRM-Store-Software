<?php

namespace App\Http\Controllers\Api;

use App\Support\InhouseTax;
use App\Support\MtMix;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function storeWiseMonthlySales(Request $request){
        $month = $request->input('month');
        $storeId = $request->input('store_name');
        \Log::info('Month: ' . $month);
        \Log::info('Store ID: ' . $storeId);

        $salesData = StoreAssign::select(
                'created_at as billing_date',
                'assign_bill_number as invoice_no',
                'store_id',
                DB::raw('DATE_FORMAT(created_at, "%Y-%m") as month'),
                'total as amount'
            )
            ->where('store_id', $storeId)
            ->whereRaw('DATE_FORMAT(created_at, "%Y-%m") = ?', [$month])
            ->get();

        if ($salesData->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No assignment found for the selected store and month.',
                'data' => []
            ]);
        }

        return response()->json([
            'status' => 'success',
            'data' => $salesData,
        ]);
    }

    public function getDoctors(){
        $doctors = DB::table('doctor')->select('id', 'name')->get();

        if ($doctors->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No doctors found.',
                'data' => []
            ]);
        }

        return response()->json([
            'status' => 'success',
            'data' => $doctors
        ], 200);
    }

    public function doctorWiseReport(Request $request){
        $doctorId = $request->input('doctor_name');
        // Date range for the bills listed and the summary cards (default: the current month).
        $rangeFrom  = $request->input('start_date') ?: now()->startOfMonth()->toDateString();
        $rangeTo    = $request->input('end_date') ?: now()->toDateString();
        $rangeUntil = \Carbon\Carbon::parse($rangeTo)->addDay()->toDateString(); // exclusive upper bound

        $doctorDetails = DB::table('doctor')
            ->where('id', $doctorId) 
            ->select('name as doctor_name', 'phone as doctor_mobile') 
            ->first();
    
        $doctorBillingData = [];
    
        // First product line of each bill and the matching phone numbers are looked up for all
        // of the doctor's bills in a few queries (a query per bill would fire thousands).
        // Lists are sent 500 ids at a time: MariaDB 10.4 returns NO rows for a bound IN (...) list of
        // 1000 or more values.
        $inhouseHsn = InhouseTax::hsnByDate();
        $firstProducts = function (string $itemTable, $billIds) {
            $found = collect();
            foreach ($billIds->values()->chunk(500) as $chunk) {
                $found = $found->concat(
                    DB::table($itemTable)
                        ->leftJoin('product', $itemTable . '.productId', '=', 'product.id')
                        ->leftJoin('inhouse_product', $itemTable . '.inhouse_product_id', '=', 'inhouse_product.id')
                        ->leftJoin('tax_tables as tax', 'product.hsn_code', '=', 'tax.id')
                        ->whereIn($itemTable . '.cb_id', $chunk->all())
                        ->orderBy($itemTable . '.id')
                        ->select(
                            $itemTable . '.cb_id', $itemTable . '.productId', $itemTable . '.inhouse_product_id', $itemTable . '.gstRate',
                            DB::raw('COALESCE(product.product_name, inhouse_product.product_name) as product_name'),
                            DB::raw('COALESCE(tax.hsn, product.hsn_code) as hsn_code')
                        )
                        ->get()
                );
            }
            return $found->unique('cb_id')->keyBy('cb_id');
        };

        // MT-MIX has no medicine row to take a name from, and inhouse lines carry their HSN code
        // only from the time GST applied to them (before that the rate saved on them is 0).
        $describe = function ($product, string $date) use ($inhouseHsn) {
            if (!$product) return [null, null];
            $name = MtMix::isLine($product) ? 'MT-MIX' : $product->product_name;
            $hsn  = empty($product->productId) && (float) $product->gstRate > 0 ? $inhouseHsn($date) : $product->hsn_code;

            return [$name, $hsn];
        };

        // id => phone for a set of ids, fetched 500 at a time.
        $phonesById = function (string $table, $ids) {
            $out = collect();
            foreach (collect($ids)->filter()->unique()->values()->chunk(500) as $chunk) {
                $out = $out->union(DB::table($table)->whereIn('id', $chunk->all())->pluck('phone', 'id'));
            }
            return $out;
        };

        $staffBilling = DB::table('staff_billing')
            ->where('doctor_name', $doctorId)
            ->where('billing_date', '>=', $rangeFrom)->where('billing_date', '<', $rangeUntil)
            ->where('total_amt', '>', 0)
            ->get();

        $staffProducts = $firstProducts('staff_product_billing', $staffBilling->pluck('id'));
        $staffPhones   = $phonesById('staff', $staffBilling->pluck('staff_phone'));

        foreach ($staffBilling as $billing) {
            [$productName, $hsnCode] = $describe($staffProducts->get($billing->id), $billing->billing_date);

            $doctorBillingData[] = [
                'doctor_name' => $doctorDetails->doctor_name,
                'doctor_mobile' => $doctorDetails->doctor_mobile,
                'billing_date' => $billing->billing_date,
                'invoiceNo' => $billing->invoiceNo,
                'staff_name' => $billing->staff_name,
                // the bill already holds the phone number; the id lookup only matters for very old bills
                'staff_phone' => $staffPhones->get($billing->staff_phone) ?? $billing->staff_phone,
                'paymentType' => $billing->paymentType,
                'total_amt' => $billing->total_amt,
                'product_name' => $productName,
                'hsn_code' => $hsnCode,
            ];
        }

        $customerBilling = DB::table('customer_billing')
            ->where('doctor_name', $doctorId)
            ->where('billing_date', '>=', $rangeFrom)->where('billing_date', '<', $rangeUntil)
            ->where('total_amt', '>', 0)
            ->get();

        $customerProducts = $firstProducts('customer_product_billing', $customerBilling->pluck('id'));
        $customerPhones   = $phonesById('customer', $customerBilling->pluck('customer_phone'));

        foreach ($customerBilling as $billing) {
            [$productName, $hsnCode] = $describe($customerProducts->get($billing->id), $billing->billing_date);

            $doctorBillingData[] = [
                'doctor_name' => $doctorDetails->doctor_name,
                'doctor_mobile' => $doctorDetails->doctor_mobile,
                'billing_date' => $billing->billing_date,
                'invoiceNo' => $billing->invoiceNo,
                'customer_name' => $billing->customer_name,
                'customer_phone' => $customerPhones->get($billing->customer_phone) ?? $billing->customer_phone,
                'paymentType' => $billing->paymentType,
                'total_amt' => $billing->total_amt,
                'product_name' => $productName,
                'hsn_code' => $hsnCode,
            ];
        }

        // Summary + monthly trend for the cards/chart — computed straight from the
        // billing header tables (not the line-item loops above), since a bill with
        // several product lines would otherwise get its total_amt counted once per
        // line item instead of once per bill.
        $storeMetaId = session('storeId');
        $store = DB::table('store')->where('store_meta_id', $storeMetaId)->first();
        $storeId = $store?->id;

        $billStats = function ($from = null, $to = null) use ($doctorId, $storeId) {
            $customerQuery = DB::table('customer_billing')->where('doctor_name', $doctorId)->where('total_amt', '>', 0);
            $staffQuery = DB::table('staff_billing')->where('doctor_name', $doctorId)->where('total_amt', '>', 0);
            if ($storeId) {
                $customerQuery->where('store_id', $storeId);
                $staffQuery->where('store_id', $storeId);
            }
            if ($from && $to) {
                $customerQuery->whereBetween('billing_date', [$from, $to]);
                $staffQuery->whereBetween('billing_date', [$from, $to]);
            }
            $customerRows = $customerQuery->get(['customer_phone', 'total_amt']);
            $staffRows = $staffQuery->get(['staff_phone', 'total_amt']);

            $patientCount = $customerRows->pluck('customer_phone')
                ->merge($staffRows->pluck('staff_phone'))
                ->filter()
                ->unique()
                ->count();

            return [
                'patient_count' => $patientCount,
                'bill_amount' => round($customerRows->sum('total_amt') + $staffRows->sum('total_amt'), 2),
            ];
        };

        // Summary cards follow the chosen range; the trend chart below is always the last 6 months.
        $summary = $billStats($rangeFrom, $rangeTo);

        $monthlyTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $label = $m->format('M Y');
            $mStart = $m->startOfMonth()->toDateString();
            $mEnd   = $m->endOfMonth()->toDateString();
            $stats = $billStats($mStart, $mEnd);
            $monthlyTrend[] = [
                'month' => $label,
                'patient_count' => $stats['patient_count'],
                'bill_amount' => $stats['bill_amount'],
            ];
        }

        if (empty($doctorBillingData)) {
            return response()->json([
                'status' => 'error',
                'message' => 'No billing data found for the selected doctor.',
                'data' => [],
                'summary' => $summary,
                'trend' => $monthlyTrend,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'data' => $doctorBillingData,
            'summary' => $summary,
            'trend' => $monthlyTrend,
        ]);
    }

    /**
     * Value of credit notes issued (i.e. goods returned) between two dates, customer + staff.
     * Returns reduce sales on the day the return is made, not on the original bill's date.
     */
    private function returnsBetween(?string $from, ?string $to, ?int $storeId = null): float
    {
        $total = 0.0;
        foreach (['credit_note_customer', 'credit_note_staff'] as $table) {
            $q = DB::table($table);
            if ($storeId) $q->where('store_id', $storeId);
            if ($from)    $q->where('return_date', '>=', $from);
            if ($to)      $q->where('return_date', '<=', $to);
            $total += (float) $q->sum('total_credit_amt');
        }
        return round($total, 2);
    }

    public function getCumulativeSalesReport(Request $request){
        $startDate = $request->query('start_date');
        $endDate   = $request->query('end_date');
        // ?limit=N → only the N most recent bills (the dashboard's "Recent bills" box), no returns or totals.
        $recentLimit = (int) $request->query('limit');
        // No dates given → the current month, rather than every bill ever made.
        if (!$startDate && !$endDate && !$recentLimit) {
            $startDate = now()->startOfMonth()->toDateString();
            $endDate   = now()->toDateString();
        }

        $cumulativeReport = [
            'total_sales_amount' => 0,   // gross: sum of bill totals
            'total_returns'      => 0,   // credit notes issued in the period
            'net_sales_amount'   => 0,   // gross - returns
            'sales_gst'          => 0,   // GST as billed
            'returns_gst'        => 0,   // GST on the returned items
            'net_gst'            => 0,
            'cash_payments'      => 0,   // money actually collected (credit-note part excluded)
            'card_payments'      => 0,
            'online_payments'    => 0,
            'transactions'       => []
        ];

        // A bill fully reduced to nothing via a same-day edit still exists as a
        // record (rewrite-in-place, not deleted) but represents no real sale —
        // exclude it from reporting, same as every other report below.
        $staffQuery = DB::table('staff_billing')->where('total_amt', '>', 0);
        if ($startDate) $staffQuery->where('billing_date', '>=', $startDate);
        if ($endDate)   $staffQuery->where('billing_date', '<=', $endDate);
        if ($recentLimit) $staffQuery->orderByDesc('billing_date')->orderByDesc('id')->limit($recentLimit);
        $staffBillingData = $staffQuery->get();

        $customerQuery = DB::table('customer_billing')->where('total_amt', '>', 0);
        if ($startDate) $customerQuery->where('billing_date', '>=', $startDate);
        if ($endDate)   $customerQuery->where('billing_date', '<=', $endDate);
        if ($recentLimit) $customerQuery->orderByDesc('billing_date')->orderByDesc('id')->limit($recentLimit);
        $customerBillingData = $customerQuery->get();

        // The bill's own GST figures, i.e. what was printed on it: taxable value = amount - GST.
        $gstOf = function (float $amount, float $gst, ?float $cgst = null, ?float $sgst = null): array {
            return [
                'taxable_amt' => round($amount - $gst, 2),
                'cgst'        => round($cgst ?? $gst / 2, 2),
                'sgst'        => round($sgst ?? $gst / 2, 2),
                'gst'         => round($gst, 2),
            ];
        };

        // Credit notes (returns) issued in the period, indexed by the bill they came from,
        // so each one can be shown on its own bill.
        $creditNotesByBill = ['Customer' => [], 'Staff' => []];
        $allCreditNotes    = [];
        foreach ([
            ['Customer', 'credit_note_customer', 'customer_name', 'customer_phone'],
            ['Staff',    'credit_note_staff',    'staff_name',    'staff_phone'],
        ] as [$type, $table, $nameCol, $phoneCol]) {
            if ($recentLimit) break; // recent-bills mode skips returns
            $q = DB::table($table);
            if ($startDate) $q->where('return_date', '>=', $startDate);
            if ($endDate)   $q->where('return_date', '<=', $endDate);
            $notes = $q->orderBy('return_date')->orderBy('id')->get();

            // GST of the returned items, one total per credit note (500 ids at a time: MariaDB 10.4).
            $noteGst = collect();
            foreach ($notes->pluck('id')->chunk(500) as $chunk) {
                $noteGst = $noteGst->union(DB::table($table . '_items')
                    ->whereIn('credit_note_id', $chunk->values()->all())
                    ->groupBy('credit_note_id')
                    ->selectRaw('credit_note_id, SUM(gstAmount) as gst')
                    ->pluck('gst', 'credit_note_id'));
            }

            foreach ($notes as $cn) {
                $entry = [
                    'credit_note_no' => $cn->credit_note_no,
                    'amount'         => (float) $cn->total_credit_amt,
                    'date'           => $cn->return_date,
                    'gst'            => round((float) ($noteGst[$cn->id] ?? 0), 2),
                ];
                $creditNotesByBill[$type][$cn->source_bill_id][] = $entry;
                $allCreditNotes[] = [
                    'type'        => $type,
                    'bill_id'     => $cn->source_bill_id,
                    'invoice_no'  => $cn->source_invoice_no,
                    'name'        => $cn->{$nameCol},
                    'phone'       => $cn->{$phoneCol},
                    'entry'       => $entry,
                ];
                $cumulativeReport['total_returns'] += $entry['amount'];
                $cumulativeReport['returns_gst']   += $entry['gst'];
            }
        }

        $billIdsListed = ['Customer' => [], 'Staff' => []];

        foreach ([['Staff', $staffBillingData, 'staff_name', 'staff_phone'], ['Customer', $customerBillingData, 'customer_name', 'customer_phone']] as [$type, $bills, $nameCol, $phoneCol]) {
            foreach ($bills as $billing) {
                $paymentType   = strtolower($billing->paymentType);
                $amt           = (float) $billing->total_amt;
                $creditApplied = (float) ($billing->credit_applied_amt ?? 0);
                $collected     = max(0, $amt - $creditApplied);
                $issued        = $creditNotesByBill[$type][$billing->id] ?? [];
                $returned      = round(array_sum(array_column($issued, 'amount')), 2);
                $billIdsListed[$type][$billing->id] = true;

                $cumulativeReport['total_sales_amount'] += $amt;

                $tax = $gstOf(
                    $amt,
                    (float) ($billing->gst ?? 0),
                    is_numeric($billing->cgst ?? null) ? (float) $billing->cgst : null,
                    is_numeric($billing->sgst ?? null) ? (float) $billing->sgst : null
                );
                $cumulativeReport['sales_gst'] += $tax['gst'];

                if ($paymentType === 'cash') {
                    $cumulativeReport['cash_payments'] += $collected;
                } elseif ($paymentType === 'card') {
                    $cumulativeReport['card_payments'] += $collected;
                } elseif ($paymentType === 'online') {
                    $cumulativeReport['online_payments'] += $collected;
                }

                $cumulativeReport['transactions'][] = [
                    'type'                => $type,
                    'date'                => $billing->billing_date,
                    'invoiceNo'           => $billing->invoiceNo,
                    'name'                => $billing->{$nameCol},
                    'phone'               => $billing->{$phoneCol},
                    'sales_amount'        => $amt,
                    'payment_type'        => $billing->paymentType,
                    'credit_notes'        => $issued,                       // returns made against this bill
                    'returned_amt'        => $returned,
                    'net_amt'             => round($amt - $returned, 2),
                    'credit_note_applied' => $billing->credit_note_no,       // credit note used to pay this bill
                    'credit_applied_amt'  => $creditApplied,
                    'returned_gst'        => round(array_sum(array_column($issued, 'gst')), 2),
                ] + $tax;
            }
        }

        // Returns whose original bill is outside the chosen dates still belong to this
        // period's figures, so they get a row of their own pointing at that bill.
        foreach ($allCreditNotes as $cn) {
            if (isset($billIdsListed[$cn['type']][$cn['bill_id']])) continue;
            $cumulativeReport['transactions'][] = [
                'type'                => 'Return',
                'date'                => $cn['entry']['date'],
                'invoiceNo'           => $cn['entry']['credit_note_no'],
                'name'                => $cn['name'],
                'phone'               => $cn['phone'],
                'sales_amount'        => 0,
                'payment_type'        => '-',
                'credit_notes'        => [$cn['entry']],
                'against_invoice'     => $cn['invoice_no'],
                'returned_amt'        => $cn['entry']['amount'],
                'net_amt'             => -$cn['entry']['amount'],
                'credit_note_applied' => null,
                'credit_applied_amt'  => 0,
                'returned_gst'        => $cn['entry']['gst'],
            ] + $gstOf(0, 0);
        }

        $cumulativeReport['total_returns']    = round($cumulativeReport['total_returns'], 2);
        $cumulativeReport['net_sales_amount'] = round($cumulativeReport['total_sales_amount'] - $cumulativeReport['total_returns'], 2);
        $cumulativeReport['sales_gst']        = round($cumulativeReport['sales_gst'], 2);
        $cumulativeReport['returns_gst']      = round($cumulativeReport['returns_gst'], 2);
        $cumulativeReport['net_gst']          = round($cumulativeReport['sales_gst'] - $cumulativeReport['returns_gst'], 2);

        // Sort all transactions by date descending
        usort($cumulativeReport['transactions'], fn($a, $b) => strcmp($b['date'], $a['date']));
        if ($recentLimit) {
            $cumulativeReport['transactions'] = array_slice($cumulativeReport['transactions'], 0, $recentLimit);
        }

        return response()->json([
            'status' => 'success',
            'data'   => $cumulativeReport
        ]);
    }


    /**
     * Expiry report.
     *   ?summary=1                      → just the counts for the dashboard (expired / expiring within 30 days)
     *   ?paged=1&page=&per_page=&search=&filter=   → one page of batches (per_page=0 = everything, for printing)
     *   (nothing)                       → every batch, as before
     */
    public function expiryReport(Request $request){
        try {
            $today = now()->toDateString();

            if ($request->query('summary')) {
                $live = fn () => DB::table('purchase_request')->where('qty', '>', 0);
                return response()->json([
                    'status'  => 200,
                    'data'    => [],
                    'summary' => [
                        'expired'  => $live()->where('exp_date', '<', $today)->count(),
                        'expiring' => $live()->where('exp_date', '>=', $today)->where('exp_date', '<=', now()->addDays(30)->toDateString())->count(),
                    ],
                ], 200);
            }

            $query = DB::table('purchase_request')
                ->join('product', 'purchase_request.product_id', '=', 'product.id')
                // A batch that is sold out has nothing left to expire.
                ->where('purchase_request.qty', '>', 0);

            if (!$request->query('paged')) {
                return response()->json([
                    'status' => 200,
                    'data' => $query->select('purchase_request.*', 'product.product_name as product_name')->get()
                ], 200);
            }

            $search = trim((string) $request->query('search', ''));
            if ($search !== '') {
                $query->where('product.product_name', 'like', '%' . $search . '%');
            }

            // Same groups the screen has always used, worked out in SQL: whole calendar months until expiry.
            $monthsLeft = '((YEAR(purchase_request.exp_date) * 12 + MONTH(purchase_request.exp_date)) - ' . ((int) now()->year * 12 + (int) now()->month) . ')';
            switch ($request->query('filter')) {
                case 'expired': $query->whereRaw("($monthsLeft < 0 OR ($monthsLeft = 0 AND purchase_request.exp_date <= ?))", [$today]); break;
                case 'soon':    $query->whereRaw("(($monthsLeft = 0 AND purchase_request.exp_date > ?) OR $monthsLeft BETWEEN 1 AND 3)", [$today]); break;
                case 'later':   $query->whereRaw("$monthsLeft BETWEEN 4 AND 6"); break;
                case 'ok':      $query->whereRaw("$monthsLeft > 6"); break;
            }

            $total   = (clone $query)->count();
            $perPage = (int) $request->query('per_page', 25);
            $query->select('purchase_request.id', 'product.product_name', 'purchase_request.qty', 'purchase_request.exp_date')
                  ->orderBy('purchase_request.exp_date')->orderBy('purchase_request.id'); // soonest expiry first
            if ($perPage > 0) {
                $query->forPage(max(1, (int) $request->query('page', 1)), min($perPage, 200));
            }

            return response()->json(['status' => 200, 'data' => $query->get(), 'meta' => ['total' => $total]], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'status' => 500,
                'message' => 'An error occurred while fetching the data.',
                'error' => $th->getMessage()
            ], 500);
        }
    }


    public function gstReport(Request $request) {
        // A date range, defaulting to the current month — GST is filed per period, and totalling every
        // bill ever made gets slower every year. Bills are stored as 'YYYY-MM-DD', so plain range tests work.
        $from  = $request->query('start_date') ?: now()->startOfMonth()->toDateString();
        $to    = $request->query('end_date') ?: now()->toDateString();
        $until = \Carbon\Carbon::parse($to)->addDay()->toDateString(); // exclusive upper bound

        // Fetch the billing data from customer_product_billing
        $customerBills = DB::table('customer_product_billing as cpb')
            ->join('customer_billing as cb', 'cpb.cb_id', '=', 'cb.id')
            ->join('product as p', 'cpb.productId', '=', 'p.id')
            ->leftJoin('tax_tables as tax', 'p.hsn_code', '=', 'tax.id')
            ->where('cb.total_amt', '>', 0)
            ->where('cb.billing_date', '>=', $from)->where('cb.billing_date', '<', $until)
            ->select(
                'cb.billing_date', DB::raw('COALESCE(tax.hsn, p.hsn_code) as hsn_code'), 'p.gst',
                // Sum the LINE amounts. Summing the bill's total_amt here would add the
                // whole bill once for every line on it (a 3-line bill counted 3x).
                DB::raw('SUM(cpb.totalAmount) as total_amount'),
                DB::raw('SUM(COALESCE(cpb.gstAmount, cpb.totalAmount * p.gst / (100 + p.gst))) as gst_amount')
            )
            ->groupBy('cb.billing_date', DB::raw('COALESCE(tax.hsn, p.hsn_code)'), 'p.gst');

        // Fetch the billing data from staff_product_billing
        $staffBills = DB::table('staff_product_billing as cpb')
            ->join('staff_billing as cb', 'cpb.cb_id', '=', 'cb.id')
            ->join('product as p', 'cpb.productId', '=', 'p.id')
            ->leftJoin('tax_tables as tax', 'p.hsn_code', '=', 'tax.id')
            ->where('cb.total_amt', '>', 0)
            ->where('cb.billing_date', '>=', $from)->where('cb.billing_date', '<', $until)
            ->select(
                'cb.billing_date', DB::raw('COALESCE(tax.hsn, p.hsn_code) as hsn_code'), 'p.gst',
                DB::raw('SUM(cpb.totalAmount) as total_amount'),
                DB::raw('SUM(COALESCE(cpb.gstAmount, cpb.totalAmount * p.gst / (100 + p.gst))) as gst_amount')
            )
            ->groupBy('cb.billing_date', DB::raw('COALESCE(tax.hsn, p.hsn_code)'), 'p.gst');

        // Combine both queries using union, then merge customer + staff rows that
        // share the same date / HSN / rate into one line of the report.
        $bills = $customerBills->union($staffBills)->get();

        // Inhouse and MT-MIX lines: GST rate as billed, HSN code as it applied on that date.
        $inhouseHsn = InhouseTax::hsnByDate();
        foreach (['customer', 'staff'] as $type) {
            $lines = DB::table("{$type}_product_billing as cpb")
                ->join("{$type}_billing as cb", 'cpb.cb_id', '=', 'cb.id')
                ->whereNull('cpb.productId')
                ->where('cpb.gstRate', '>', 0)
                ->where('cb.total_amt', '>', 0)
                ->where('cb.billing_date', '>=', $from)->where('cb.billing_date', '<', $until)
                ->select('cb.billing_date', 'cpb.gstRate as gst', DB::raw('SUM(cpb.totalAmount) as total_amount'), DB::raw('SUM(cpb.gstAmount) as gst_amount'))
                ->groupBy('cb.billing_date', 'cpb.gstRate')
                ->get();

            foreach ($lines as $line) {
                $line->hsn_code = $inhouseHsn($line->billing_date);
                $line->gst = (string) (float) $line->gst;
                $bills->push($line);
            }
        }

        $merged = [];
        foreach ($bills as $bill) {
            $key = $bill->billing_date . '|' . $bill->hsn_code . '|' . (float) $bill->gst;
            $merged[$key] ??= [
                'billing_date' => $bill->billing_date,
                'hsn_code'     => $bill->hsn_code,
                'gst'          => $bill->gst,
                'amount'       => 0.0,
                'gst_amount'   => 0.0,
            ];
            $merged[$key]['amount']     += (float) $bill->total_amount;
            $merged[$key]['gst_amount'] += (float) $bill->gst_amount;
        }

        $gstReport = collect($merged)
            ->sortBy([['billing_date', 'desc'], ['hsn_code', 'asc']])
            ->values()
            ->map(function ($row) {
                $rate = (float) ($row['gst'] ?? 0);
                return [
                    'billing_date' => $row['billing_date'],
                    'hsn_code'     => $row['hsn_code'],
                    'gst'          => $row['gst'],
                    'cgst'         => number_format($rate / 2, 2),
                    'sgst'         => number_format($rate / 2, 2),
                    'total_gst'    => number_format($row['gst_amount'], 2),
                    'total_amount' => number_format($row['amount'], 2),
                ];
            });
    
        return response()->json([
            'status' => 'success',
            'data' => $gstReport,
        ]);
    }

    /**
     * Stock report, one row per product / brand / pack / price / expiry batch group.
     * ?paged=1&page=&per_page=&search=  → one page (per_page=0 = everything, for printing); otherwise everything.
     * Grouping is done on the id columns (fast) and the names are attached to the grouped rows.
     */
    public function stockReport(Request $request){
        try {
            $query = DB::table('purchase_request as pse')
                ->join('product as p', 'pse.product_id', '=', 'p.id')
                ->join('brand as b', 'pse.brand_id', '=', 'b.id')
                ->join('category as c', 'p.category_id', '=', 'c.id')
                ->join('sub_category as sc', 'p.sub_category_id', '=', 'sc.id')
                ->join('pack as pk', 'pse.pack_id', '=', 'pk.id')
                ->join('price as pr', 'pse.price_id', '=', 'pr.id')
                ->leftJoin('tax_tables as tax', 'p.hsn_code', '=', 'tax.id');

            $groupBy = ['pse.product_id', 'pse.brand_id', 'pse.pack_id', 'pse.price_id', 'pse.exp_date'];
            $columns = [
                DB::raw('MAX(p.product_name) as product_name'),
                DB::raw('MAX(b.brand_name) as brand_name'),
                DB::raw('MAX(c.category_name) as category_name'),
                DB::raw('MAX(sc.sub_category_name) as sub_category_name'),
                DB::raw('MAX(pk.pack_name) as pack_name'),
                DB::raw('MAX(pr.price_name) as price_name'),
                DB::raw('SUM(pse.qty) as qty'),
                'pse.exp_date',
                DB::raw('MAX(COALESCE(tax.hsn, p.hsn_code)) as hsn_code'),
                DB::raw('MAX(p.gst) as gst'),
                DB::raw('MIN(pse.created_at) as created_at'),
            ];

            $paged = (bool) $request->query('paged');
            $search = trim((string) $request->query('search', ''));
            if ($paged && $search !== '') {
                $like = '%' . $search . '%';
                $query->where(function ($w) use ($like) {
                    $w->where('p.product_name', 'like', $like)
                      ->orWhere('b.brand_name', 'like', $like)
                      ->orWhere('c.category_name', 'like', $like)
                      ->orWhere('sc.sub_category_name', 'like', $like)
                      ->orWhere('tax.hsn', 'like', $like);
                });
            }

            $query->groupBy($groupBy)->orderBy('product_name', 'asc')->orderBy('pse.exp_date', 'asc');

            if (!$paged || (int) $request->query('per_page', 25) <= 0) {
                // Everything (the unpaged report, and printing): one grouped query with the names joined in.
                return response()->json(['status' => 200, 'data' => $query->select($columns)->get()], 200);
            }

            // One page: count and order on the light version of the query, then attach the names to just
            // the rows on screen (25 lookups) instead of joining six tables for every batch in the store.
            $perPage = min((int) $request->query('per_page', 25), 200);
            $pageNo  = max(1, (int) $request->query('page', 1));

            if ($search === '') {
                $total = DB::query()->fromSub(
                    DB::table('purchase_request')->selectRaw('1 as x')->groupBy('product_id', 'brand_id', 'pack_id', 'price_id', 'exp_date'),
                    't'
                )->count();

                $keys = DB::table('purchase_request as pse')
                    ->join('product as p', 'pse.product_id', '=', 'p.id')
                    ->groupBy($groupBy)
                    ->orderByRaw('MAX(p.product_name)')->orderBy('pse.exp_date')
                    ->select('pse.product_id', 'pse.brand_id', 'pse.pack_id', 'pse.price_id', 'pse.exp_date',
                        DB::raw('SUM(pse.qty) as qty'), DB::raw('MIN(pse.created_at) as created_at'))
                    ->forPage($pageNo, $perPage)->get();
            } else {
                // A search can match brand / category / HSN, so those joins are needed to find the rows.
                $total = DB::query()->fromSub((clone $query)->reorder()->select(DB::raw('1 as x')), 't')->count();
                $keys  = (clone $query)->select('pse.product_id', 'pse.brand_id', 'pse.pack_id', 'pse.price_id', 'pse.exp_date',
                        DB::raw('MAX(p.product_name) as product_name'), DB::raw('SUM(pse.qty) as qty'), DB::raw('MIN(pse.created_at) as created_at'))
                    ->forPage($pageNo, $perPage)->get();
            }

            $products = DB::table('product as p')
                ->join('category as c', 'p.category_id', '=', 'c.id')
                ->join('sub_category as sc', 'p.sub_category_id', '=', 'sc.id')
                ->whereIn('p.id', $keys->pluck('product_id')->unique()->all())
                ->leftJoin('tax_tables as tax', 'p.hsn_code', '=', 'tax.id')
                ->select('p.id', 'p.product_name', DB::raw('COALESCE(tax.hsn, p.hsn_code) as hsn_code'), 'p.gst', 'c.category_name', 'sc.sub_category_name')
                ->get()->keyBy('id');
            $brands = DB::table('brand')->whereIn('id', $keys->pluck('brand_id')->unique()->all())->pluck('brand_name', 'id');
            $packs  = DB::table('pack')->whereIn('id', $keys->pluck('pack_id')->unique()->all())->pluck('pack_name', 'id');
            $prices = DB::table('price')->whereIn('id', $keys->pluck('price_id')->unique()->all())->pluck('price_name', 'id');

            $rows = $keys->map(function ($k) use ($products, $brands, $packs, $prices) {
                $p = $products->get($k->product_id);
                return [
                    'product_name'      => $p->product_name ?? null,
                    'brand_name'        => $brands->get($k->brand_id),
                    'category_name'     => $p->category_name ?? null,
                    'sub_category_name' => $p->sub_category_name ?? null,
                    'pack_name'         => $packs->get($k->pack_id),
                    'price_name'        => $prices->get($k->price_id),
                    'qty'               => $k->qty,
                    'exp_date'          => $k->exp_date,
                    'hsn_code'          => $p->hsn_code ?? null,
                    'gst'               => $p->gst ?? null,
                    'created_at'        => $k->created_at,
                ];
            })->values();

            return response()->json(['status' => 200, 'data' => $rows, 'meta' => ['total' => $total]], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'status' => 500,
                'message' => 'An error occurred while fetching the stock data.',
                'error' => $th->getMessage()
            ], 500);
        }
    }


    public function yesterdaySale()
    {
        $yesterday = now()->subDay()->toDateString();

        $customerSales = DB::table('customer_billing')
            ->where('billing_date', '>=', $yesterday)
            ->where('billing_date', '<', \Carbon\Carbon::parse($yesterday)->addDay()->toDateString())
            ->sum('total_amt');

        $staffSales = DB::table('staff_billing')
            ->where('billing_date', '>=', $yesterday)
            ->where('billing_date', '<', \Carbon\Carbon::parse($yesterday)->addDay()->toDateString())
            ->sum('total_amt');

        // Net of returns made yesterday (credit notes reduce sales on the day of the return).
        $totalSales = $customerSales + $staffSales - $this->returnsBetween($yesterday, $yesterday);

        return response()->json([
            'status' => 'success',
            'data' => $totalSales
        ]);
    }

    public function todaySale()
    {
        $today = now()->toDateString();

        $customerSales = DB::table('customer_billing')
            ->where('billing_date', '>=', $today)
            ->where('billing_date', '<', \Carbon\Carbon::parse($today)->addDay()->toDateString())
            ->sum('total_amt');

        $staffSales = DB::table('staff_billing')
            ->where('billing_date', '>=', $today)
            ->where('billing_date', '<', \Carbon\Carbon::parse($today)->addDay()->toDateString())
            ->sum('total_amt');

        // Net of returns made today (credit notes reduce sales on the day of the return).
        $totalSales = $customerSales + $staffSales - $this->returnsBetween($today, $today);

        return response()->json([
            'status' => 'success',
            'data' => $totalSales
        ]);
    }

    public function zeroStockMedicine()
    {
        // Products whose batches are all sold out, with their names, in a single query.
        $productNames = DB::table('purchase_request')
            ->join('product', 'purchase_request.product_id', '=', 'product.id')
            ->groupBy('purchase_request.product_id', 'product.product_name')
            ->havingRaw('SUM(purchase_request.qty) = 0')
            ->pluck('product.product_name')
            ->filter()
            ->values()
            ->all();

        return response()->json([
            'status' => 'success',
            'data' => [
                'count' => count($productNames),
                'products' => $productNames
            ]
        ]);
    }

    public function monthlyEarnings(Request $request)
    {
        $storeMetaId = session('storeId');
        $store = DB::table('store')->where('store_meta_id', $storeMetaId)->first();
        $storeId = $store?->id;

        $query = function ($table) use ($storeId) {
            $q = DB::table($table)
                ->where('billing_date', '>=', now()->startOfMonth()->toDateString())
                ->where('billing_date', '<', now()->startOfMonth()->addMonth()->toDateString());
            if ($storeId) $q->where('store_id', $storeId);
            return $q->sum('total_amt');
        };

        // Net of returns made this month.
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd   = now()->endOfMonth()->toDateString();
        $totalEarnings = $query('customer_billing') + $query('staff_billing')
            - $this->returnsBetween($monthStart, $monthEnd, $storeId);

        return response()->json([
            'status' => 'success',
            'data' => $totalEarnings
        ]);
    }

    public function analyticsData(Request $request)
    {
        $storeMetaId = session('storeId');
        $store = DB::table('store')->where('store_meta_id', $storeMetaId)->first();
        $storeId = $store?->id;

        $today = now()->toDateString();
        $weekStart = now()->startOfWeek()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();

        // Sales overview — customer + staff combined
        $salesQuery = function ($from, $to) use ($storeId) {
            $c = DB::table('customer_billing')
                ->where('store_id', $storeId)
                ->whereBetween('billing_date', [$from, $to])
                ->sum('total_amt');
            $s = DB::table('staff_billing')
                ->where('store_id', $storeId)
                ->whereBetween('billing_date', [$from, $to])
                ->sum('total_amt');
            // Net of returns made in the same period.
            return round($c + $s - $this->returnsBetween($from, $to, $storeId), 2);
        };

        // Month total as a plain date range (index-friendly, same timezone as the rest of the app)
        $monthCustomer = DB::table('customer_billing')
            ->where('store_id', $storeId)
            ->where('billing_date', '>=', now()->startOfMonth()->toDateString())
            ->where('billing_date', '<', now()->startOfMonth()->addMonth()->toDateString())
            ->sum('total_amt');
        $monthStaff = DB::table('staff_billing')
            ->where('store_id', $storeId)
            ->where('billing_date', '>=', now()->startOfMonth()->toDateString())
            ->where('billing_date', '<', now()->startOfMonth()->addMonth()->toDateString())
            ->sum('total_amt');

        $salesOverview = [
            'today'  => $salesQuery($today, $today),
            'week'   => $salesQuery($weekStart, $today),
            'month'  => round($monthCustomer + $monthStaff - $this->returnsBetween($monthStart, now()->endOfMonth()->toDateString(), $storeId), 2),
        ];

        // Monthly trend — last 6 months
        $monthlyTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $label = $m->format('M Y');
            $mStart = $m->startOfMonth()->toDateString();
            $mEnd   = $m->endOfMonth()->toDateString();
            $monthlyTrend[] = [
                'month' => $label,
                'amount' => $salesQuery($mStart, $mEnd),
            ];
        }

        // The cards below cover the same last 6 months as the trend chart. Totalling every bill ever
        // made gets slower every year; a rolling window stays fast and is what these cards are for.
        $windowStart = now()->subMonths(5)->startOfMonth()->toDateString();

        // Top 5 products by qty sold (regular)
        $topProducts = DB::table('customer_product_billing as cpb')
            ->join('product', 'cpb.productId', '=', 'product.id')
            ->join('customer_billing as cb', 'cpb.cb_id', '=', 'cb.id')
            ->where('cb.store_id', $storeId)
            ->where('cb.billing_date', '>=', $windowStart)
            ->selectRaw('product.product_name, SUM(cpb.qty) as total_qty')
            ->groupBy('product.product_name')
            ->orderByDesc('total_qty')
            ->limit(5)
            ->get();

        // Payment breakdown
        $paymentBreakdown = DB::table('customer_billing')
            ->where('store_id', $storeId)
            ->where('billing_date', '>=', $windowStart)
            ->where('total_amt', '>', 0)
            ->selectRaw('paymentType, COUNT(*) as count, SUM(total_amt) as total')
            ->groupBy('paymentType')
            ->get();

        // Doctor-wise sales (top 5)
        $doctorSales = DB::table('customer_billing as cb')
            ->join('doctor', 'cb.doctor_name', '=', 'doctor.id')
            ->where('cb.store_id', $storeId)
            ->where('cb.billing_date', '>=', $windowStart)
            ->where('cb.total_amt', '>', 0)
            ->whereNotNull('cb.doctor_name')
            ->selectRaw('doctor.name as doctor_name, COUNT(*) as bill_count, SUM(cb.total_amt) as total_amt')
            ->groupBy('doctor.name')
            ->orderByDesc('total_amt')
            ->limit(5)
            ->get();

        // Inhouse vs Regular (by qty sold) — both totals in one pass over the bill lines
        $qtySplit = DB::table('customer_product_billing as cpb')
            ->join('customer_billing as cb', 'cpb.cb_id', '=', 'cb.id')
            ->where('cb.store_id', $storeId)
            ->where('cb.billing_date', '>=', $windowStart)
            ->selectRaw('SUM(CASE WHEN cpb.productId IS NOT NULL THEN cpb.qty ELSE 0 END) as regular_qty, SUM(CASE WHEN cpb.productId IS NULL THEN cpb.qty ELSE 0 END) as inhouse_qty')
            ->first();
        $regularQty = $qtySplit->regular_qty ?? 0;
        $inhouseQty = $qtySplit->inhouse_qty ?? 0;

        // Expiry track — medicines expiring in next 90 days or already expired
        $expiryTrack = DB::table('purchase_request as pr')
            ->join('store_assign', 'pr.store_assign_id', '=', 'store_assign.id')
            ->join('product', 'pr.product_id', '=', 'product.id')
            ->join('pack', 'pr.pack_id', '=', 'pack.id')
            ->where('store_assign.store_id', $storeId)
            ->where('pr.qty', '>', 0)
            ->whereNotNull('pr.exp_date')
            ->where('pr.exp_date', '<=', now()->addDays(90)->toDateString())
            ->select('product.product_name', 'pack.pack_name', 'pr.qty', DB::raw('pr.exp_date as expiry_date'))
            ->orderBy('pr.exp_date')
            ->limit(20)
            ->get();

        return response()->json([
            'status' => 200,
            'data' => [
                'sales_overview'   => $salesOverview,
                'monthly_trend'    => $monthlyTrend,
                'top_products'     => $topProducts,
                'payment_breakdown'=> $paymentBreakdown,
                'doctor_sales'     => $doctorSales,
                'inhouse_vs_regular' => ['regular' => (int)$regularQty, 'inhouse' => (int)$inhouseQty],
                'expiry_track'     => $expiryTrack,
            ]
        ]);
    }
}
