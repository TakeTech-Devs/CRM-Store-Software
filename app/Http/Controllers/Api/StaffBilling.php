<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Staff;
use DB;

class StaffBilling extends Controller
{
    public function createBilling(Request $request){
        try {
            $storeMetaId = session('storeId');

            if (!$storeMetaId) {
                return response()->json([
                    'status' => 403,
                    'message' => 'Store not logged in.'
                ], 403);
            }

            $store = DB::table('store')->where('store_meta_id', $storeMetaId)->first();
            $storeId = $store?->id;

            // The same form submitted twice (double click / Enter held) must not create a
            // second bill: the browser sends one token per form, and a token that already
            // produced a bill just gets that bill back.
            $requestToken = $request->input('request_token');
            if ($requestToken && ($existingBillId = $this->rememberedBill('staff', $requestToken))) {
                return response()->json([
                    'status' => 200,
                    'data' => 'Success',
                    'bill_id' => $existingBillId
                ], 200);
            }

            $invoiceNo = $this->generateInvoiceNumber($storeId);

            $staff_phone = $request->staff_phone;
            $doctor_name = $request->doctor_name;
            $paymentType = $request->paymentType;
            $product_billing = $request->product_billings;
            $billing_date = $request->billing_date;
            $staff_name = $request->staff_name;
            $billingType = $request->billingType;
            $total_amt = $request->total_amt;
            $gstAmount = $request->gstAmount;
            $cgst = $request->cgst;
            $sgst = $request->sgst;
            $creditNoteNo = $request->credit_note_no ?: null;

            DB::beginTransaction();

            // If a credit note is being redeemed on this bill, validate and lock it now
            // (lockForUpdate here, unlike the rest of this codebase, since a double-redeem
            // is a real money leak, not a cosmetic duplicate invoice number).
            $creditNoteRecord = null;
            $creditNoteTable = null;
            $creditAppliedAmt = null;
            if ($creditNoteNo) {
                $creditNoteRecord = DB::table('credit_note_customer')->where('credit_note_no', $creditNoteNo)->lockForUpdate()->first();
                $creditNoteTable = 'credit_note_customer';
                if (!$creditNoteRecord) {
                    $creditNoteRecord = DB::table('credit_note_staff')->where('credit_note_no', $creditNoteNo)->lockForUpdate()->first();
                    $creditNoteTable = 'credit_note_staff';
                }

                if (!$creditNoteRecord || $creditNoteRecord->status !== 'active') {
                    DB::rollBack();
                    return response()->json(['status' => 400, 'message' => 'Invalid or already-redeemed credit note.'], 400);
                }

                $creditNotePhone = $creditNoteRecord->customer_phone ?? $creditNoteRecord->staff_phone;
                if ($creditNotePhone !== $staff_phone) {
                    DB::rollBack();
                    return response()->json(['status' => 400, 'message' => 'This credit note does not belong to this phone number.'], 400);
                }

                if ((float) $total_amt < (float) $creditNoteRecord->total_credit_amt) {
                    DB::rollBack();
                    return response()->json(['status' => 400, 'message' => 'Bill total must be at least the credit note value.'], 400);
                }

                $creditAppliedAmt = $creditNoteRecord->total_credit_amt;
            }

            foreach ($product_billing as $key => $value) {
                if (filter_var($value['is_inhouse'] ?? false, FILTER_VALIDATE_BOOLEAN)) continue;

                $prIds = $value['purchase_request_ids'] ?? [];
                if (empty($prIds)) {
                    DB::rollBack();
                    return response()->json(['status' => 400, 'message' => 'No stock batches found for product.'], 400);
                }

                $remaining = (int) $value['qty'];
                foreach ($prIds as $prId) {
                    if ($remaining <= 0) break;
                    $pr = DB::table('purchase_request')->where('id', $prId)->first();
                    if (!$pr || $pr->qty <= 0) continue;
                    $deduct = min($pr->qty, $remaining);
                    DB::table('purchase_request')->where('id', $prId)->update([
                        'qty' => $pr->qty - $deduct,
                        'updated_at' => now(),
                    ]);
                    $remaining -= $deduct;
                }

                if ($remaining > 0) {
                    DB::rollBack();
                    return response()->json(['status' => 400, 'message' => 'Insufficient stock for one or more products.'], 400);
                }
            }

            $insert_cb = DB::table('staff_billing')->insertGetId([
                'store_id' => $storeId,
                'staff_phone' => $staff_phone,
                'staff_name' => $staff_name,
                'doctor_name' => $doctor_name,
                'invoiceNo' => $invoiceNo,
                'paymentType' => $paymentType,
                'billing_date' => $billing_date,
                'billingType' => $billingType,
                'total_amt' => $total_amt,
                'credit_note_no' => $creditNoteNo,
                'credit_applied_amt' => $creditAppliedAmt,
                'gst' => $gstAmount,
                'cgst' => $cgst,
                'sgst' => $sgst,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($creditNoteRecord) {
                DB::table($creditNoteTable)->where('id', $creditNoteRecord->id)->update([
                    'status' => 'redeemed',
                    'redeemed_bill_type' => 'staff',
                    'redeemed_bill_id' => $insert_cb,
                    'redeemed_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($product_billing as $key => $value) {
                DB::table('staff_product_billing')->insert([
                    'category' => $value['category'],
                    'subCategory' => $value['subCategory'],
                    'discount' => $value['discount'],
                    // Audit only: stored with the line, never used in any price and never printed.
                    'audit_discount' => max(0, min(100, (float) ($value['audit_discount'] ?? 0))),
                    'pack' => $value['pack'],
                    'productId' => $value['productId'] ?? null,
                    'inhouse_product_id' => $value['inhouse_product_id'] ?? null,
                    'qty' => $value['qty'],
                    'totalAmount' => $value['totalAmount'],
                    'unitValue' => $value['unitValue'],
                    'cb_id' => $insert_cb,
                    'gstRate' => $value['gstRate'],
                    'gstAmount' => $value['gstAmount'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::commit();
            $this->rememberBill('staff', $requestToken, (int) $insert_cb);

            return response()->json([
                'status' => 200,
                'data' => 'Success',
                'bill_id' => $insert_cb
            ], 200);
        } catch (\Throwable $th) {
            DB::rollBack();
            throw $th;
        }
    }

    private function rememberedBill(string $kind, string $token)
    {
        try {
            return \Illuminate\Support\Facades\Cache::store('file')->get("bill_token:{$kind}:{$token}");
        } catch (\Throwable $e) {
            return null; // never let the cache stop a bill from being created
        }
    }

    private function rememberBill(string $kind, ?string $token, int $billId): void
    {
        if (!$token) return;
        try {
            \Illuminate\Support\Facades\Cache::store('file')->put("bill_token:{$kind}:{$token}", $billId, now()->addHours(6));
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function generateInvoiceNumber(int $storeId): string
    {
        $yy  = date('y');
        $mm  = date('m');
        $storeCode = 'S' . str_pad($storeId, 3, '0', STR_PAD_LEFT);

        $count = DB::table('staff_billing')
            ->where('store_id', $storeId)
            ->where('billing_date', '>=', now()->startOfMonth()->toDateString())
            ->where('billing_date', '<', now()->startOfMonth()->addMonth()->toDateString())
            ->count();

        $sequence = str_pad($count + 1, 3, '0', STR_PAD_LEFT);

        return '#INV' . $storeCode . $yy . $mm . $sequence;
    }
    
    
    public function listBilling(Request $request){
        try {
            $startDate = $request->query('start_date');
            $endDate = $request->query('end_date');
            $search = $request->query('search');
            $page = $request->query('page') ;
            $limit = $request->query('limit');
            $billingType = $request->billingType;
            $query = DB::table('staff_billing')->select(
                'staff_billing.*',
                DB::raw('EXISTS(SELECT 1 FROM credit_note_staff WHERE credit_note_staff.source_bill_id = staff_billing.id) as has_return')
            );

            if ($billingType) {
                $query->where('billingType', '=', $billingType);
            }
            
            if ($startDate) {
                $query->where('billing_date', '>=', $startDate);
            }
            if ($endDate) {
                $query->where('billing_date', '<=', $endDate);
            }
            // paged=1: the bills screen asks for one page at a time (newest first) plus the
            // total and grand total, instead of downloading every bill ever made.
            if ($request->query('paged')) {
                if ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('invoiceNo', 'like', '%' . $search . '%')
                          ->orWhere('staff_phone', 'like', '%' . $search . '%')
                          ->orWhere('staff_name', 'like', '%' . $search . '%');
                    });
                }
                $perPage    = max(1, min(100, (int) ($limit ?: 10)));
                $grandTotal = (float) (clone $query)->sum('total_amt');
                $paginator  = $query->orderByDesc('id')->paginate($perPage, ['*'], 'page', max(1, (int) $page));

                return response()->json([
                    'status' => 200,
                    'data'   => $paginator->items(),
                    'meta'   => [
                        'total'       => $paginator->total(),
                        'page'        => $paginator->currentPage(),
                        'pages'       => $paginator->lastPage(),
                        'grand_total' => round($grandTotal, 2),
                    ],
                ], 200);
            }

            if ($search) {
                $query->where('invoiceNo', 'like', '%' . $search . '%');
            }
            if ($page && $limit ) { 
                $billing_details = $query->paginate($limit, ['*'], 'page', $page ?? 1);
                
            }else{

                $billing_details = $query->get();
            }

            if ($billing_details->count() > 0) {
                return response()->json([
                    'status' => 200,
                    'data' => $billing_details
                ], 200);
            } else {
                return response()->json([
                    'status' => 404,
                    'data' => 'No records found'
                ], 404);
            }
        } catch (\Throwable $th) {
            throw $th;
        }
    }


    public function create_staff(Request $request){
        try {
            if (empty($request->stf_id)) {
                return response()->json(['status' => 422, 'data' => 'Company Staff ID is required.'], 422);
            }

            $store    = DB::table('store')->first();
            $storeKey = $store->id ?? 0;

            $payload = [
                'stf_id'     => $request->stf_id,
                'store_id'   => $storeKey,
                'name'       => $request->name,
                'mail'       => $request->mail,
                'phone'      => $request->phone,
                'status'     => $request->status,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $staff = Staff::insert($payload);
            if ($staff) {
                return response()->json(['status' => 200, 'data' => $request->stf_id], 200);
            }

            return response()->json(['status' => 404, 'data' => 'Failed to create staff'], 404);
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function list_staff(){
        try {
            $search_param = request()->search ?? null;
            $page = request()->page ;
    
            if ($search_param ||  $page) {
                $category = Staff::where('name', 'like', '%' . $search_param . '%')->paginate(5, ['*'], 'page', $page ?? 1);
            }else{
                $staffs = Staff::get();
            }
            
            if ($staffs->count() > 0) {
                return response()->json([
                    'status'=>200,
                    'data'=>$staffs
                ],200);
            }
            else{
                return response()->json([
                    'status'=>404,
                    'data'=>'No records found'
                ],404);
            }
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function show_staff($id){
      try {
        $staffs = Staff::where('id', $id)->first();
        if ($staffs) {
            return response()->json([
                'status'=>200,
                'data'=>$staffs
            ],200);
        }
        else{
            return response()->json([
                'status'=>404,
                'data'=>'No records found'
            ],404);
        }
      } catch (\Throwable $th) {
        throw $th;
      }  
    }
    
    public function update_staff(Request $request, $id){
        try {
            $payload = [
                'name'=>$request->name,
                'mail'=>$request->mail,
                'phone'=>$request->phone,
                'status'=>$request->status,
            ];

            $staff = Staff::where('id', $id)->update($payload);
            if ($staff) {
                return response()->json([
                    'status'=>200,
                    'data'=>"staff Updated Sucessfully"
                ],200);
            }
            else{
                return response()->json([
                    'status'=>404,
                    'data'=>'No records found'
                ],404);
            }
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function disable_staff($id)
    {
        try {
            $staff = Staff::where('id', $id)->update([
                'status' => 0
            ]);


            return response()->json([
                'status' => 200,
                'message' => "Staff Deactivated Successfully"
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function enable_staff($id)
    {
        try {
            $staff = Staff::where('id', $id)->update([
                'status' => 1
            ]);


            return response()->json([
                'status' => 200,
                'message' => "Staff Activated Successfully"
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function datefilter(Request $request)
    {
        $request->validate([
            'start_date_input' => 'required|date',
            'end_date_input' => 'required|date|after_or_equal:start_date_input',
        ]);

        $startDate = $request->input('start_date_input');
        $endDate = $request->input('end_date_input');

        $filteredEntries = DB::table('staff_billing')
                        ->whereDate('staff_billing.created_at', '>=', $startDate)
                        ->whereDate('staff_billing.created_at', '<=', $endDate)
                        ->get();

        return response()->json([
            'status' => 200,
            'data' => $filteredEntries,
        ]);
    }

    // Same-day, decrease-only correction — not a general bill editor. Sealed
    // (non-inhouse) line items only; quantity can only go down or be removed,
    // and only on the calendar day the bill was created. Restores stock to the
    // exact price-matched batch it was deducted from, same as ReturnController.
    public function editSameDayBilling(Request $request, $billId)
    {
        try {
            $storeMetaId = session('storeId');
            if (!$storeMetaId) {
                return response()->json(['status' => 403, 'message' => 'Store not logged in.'], 403);
            }
            $store = DB::table('store')->where('store_meta_id', $storeMetaId)->first();
            $storeId = $store?->id;

            $bill = DB::table('staff_billing')->where('id', $billId)->where('store_id', $storeId)->first();
            if (!$bill) {
                return response()->json(['status' => 404, 'message' => 'Bill not found.'], 404);
            }
            if ($bill->billing_date !== now()->format('Y-m-d')) {
                return response()->json(['status' => 400, 'message' => 'This bill can only be edited on the day it was created.'], 400);
            }
            $alreadyReturned = DB::table('credit_note_staff')->where('source_bill_id', $billId)->exists();
            if ($alreadyReturned) {
                return response()->json(['status' => 400, 'message' => 'This bill has already been returned and cannot be edited.'], 400);
            }

            $items = $request->items ?? [];
            if (empty($items)) {
                return response()->json(['status' => 400, 'message' => 'No items to update.'], 400);
            }

            DB::beginTransaction();

            foreach ($items as $entry) {
                $original = DB::table('staff_product_billing')
                    ->where('id', $entry['item_id'] ?? null)
                    ->where('cb_id', $billId)
                    ->first();
                if (!$original) {
                    DB::rollBack();
                    return response()->json(['status' => 400, 'message' => 'One of the items was not found on this bill.'], 400);
                }
                if (empty($original->productId)) {
                    DB::rollBack();
                    return response()->json(['status' => 400, 'message' => "Inhouse products ({$original->pack}) cannot be edited."], 400);
                }

                $newQty = (float) ($entry['new_qty'] ?? -1);
                $originalQty = (float) $original->qty;
                if ($newQty < 0 || $newQty > $originalQty) {
                    DB::rollBack();
                    return response()->json(['status' => 400, 'message' => "Quantity can only be decreased for {$original->pack}."], 400);
                }

                $delta = $originalQty - $newQty;
                if ($delta > 0) {
                    $pack = DB::table('pack')->where('pack_name', $original->pack)->first();
                    if ($pack) {
                        $prQuery = DB::table('purchase_request')
                            ->where('product_id', $original->productId)
                            ->where('pack_id', $pack->id);

                        $priceRow = DB::table('price')->where('price_name', $original->unitValue)->first();
                        if ($priceRow) {
                            $prQuery->where('price_id', $priceRow->id);
                        }

                        $pr = $prQuery->orderBy('id')->first();
                        if ($pr) {
                            DB::table('purchase_request')->where('id', $pr->id)->increment('qty', $delta);
                        }
                    }
                }

                if ($newQty == 0) {
                    DB::table('staff_product_billing')->where('id', $original->id)->delete();
                } else {
                    $ratio = $newQty / $originalQty;
                    DB::table('staff_product_billing')->where('id', $original->id)->update([
                        'qty' => $newQty,
                        'totalAmount' => round((float) $original->totalAmount * $ratio, 2),
                        'gstAmount' => $original->gstAmount !== null ? round((float) $original->gstAmount * $ratio, 2) : null,
                        'updated_at' => now(),
                    ]);
                }
            }

            $remaining = DB::table('staff_product_billing')->where('cb_id', $billId)->get();
            $totalAmt = $remaining->sum(fn ($r) => (float) $r->totalAmount);
            $gst = $remaining->sum(fn ($r) => (float) ($r->gstAmount ?? 0));

            DB::table('staff_billing')->where('id', $billId)->update([
                'total_amt' => round($totalAmt, 2),
                'gst' => round($gst, 2),
                'cgst' => round($gst / 2, 2),
                'sgst' => round($gst / 2, 2),
                'edited_at' => now(),
                'updated_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'status' => 200,
                'message' => 'Bill updated successfully.',
                'total_amt' => round($totalAmt, 2),
                'gst' => round($gst, 2),
            ], 200);
        } catch (\Throwable $th) {
            DB::rollBack();
            return response()->json(['status' => 500, 'message' => $th->getMessage()], 500);
        }
    }

    public function getBillDetails($billId)
    {
        try {
            $bill = DB::table('staff_billing')
                ->where('id', '=', $billId)
                ->first();

            if (!$bill) {
                return response()->json([
                    'status' => 404,
                    'message' => 'Bill not found'
                ], 404);
            }

            $store = DB::table('store')
                ->where('id', '=', $bill->store_id)
                ->first();

            $billItems = DB::table('staff_product_billing')
                ->leftJoin('product', 'staff_product_billing.productId', '=', 'product.id')
                ->leftJoin('inhouse_product', 'staff_product_billing.inhouse_product_id', '=', 'inhouse_product.id')
                ->leftJoin('brand', 'product.brand_id', '=', 'brand.id')
                ->where('staff_product_billing.cb_id', '=', $billId)
                ->select(
                    'staff_product_billing.*',
                    DB::raw('COALESCE(product.product_name, inhouse_product.product_name) as product_name'),
                    DB::raw('COALESCE(brand.brand_name, "Inhouse") as brand_name')
                )
                ->get();
            $billItems = \App\Support\MtMix::nameLines($billItems);

            $doctor = DB::table('doctor')->where('id', '=', $bill->doctor_name)->first();

            return response()->json([
                'status' => 200,
                'data' => [
                    'bill' => $bill,
                    'items' => $billItems,
                    'store' => $store,
                    'doctor_name' => $doctor?->name ?? 'N/A',
                ]
            ], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'status' => 500,
                'message' => 'An error occurred while fetching the bill details',
                'error' => $th->getMessage()
            ], 500);
        }
    }

    public function getStoreInfo(Request $request) {
        try {
            $storeId = session('storeId');
            
            if (!$storeId) {
                return response()->json([
                    'status' => 403,
                    'message' => 'Store not logged in.'
                ], 403);
            }

            $store = DB::table('store')
                ->where('store_meta_id', $storeId)
                ->first();

            if (!$store) {
                return response()->json([
                    'status' => 404,
                    'message' => 'Store not found.'
                ], 404);
            }

            return response()->json([
                'status' => 200,
                'data' => [
                    'store_name' => $store->name,
                    'store_address' => $store->store_address,
                    'dl_number' => $store->dl_number ?? 'HL-1046-S', // Default fallback
                    'helpline_number' => $store->helpline_number ?? '8100968101', // Default fallback
                    'store_email' => $store->store_mail
                ]
            ], 200);
        } catch (\Throwable $th) {
            return response()->json([
                'status' => 500,
                'message' => 'An error occurred while fetching store information.',
                'error' => $th->getMessage()
            ], 500);
        }
    }
}

