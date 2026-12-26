<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Store;
use App\Models\SubCategory;
use App\Models\Supplier;
use App\Models\Pack;
use App\Models\Price;
use App\Models\Doctor;
use App\Services\SyncOut;
use Illuminate\Http\Request;
use DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;


class DataFetchController extends Controller
{
    public function dataFetch(Request $request, $storeId)
    {
        return $this->syncInFromAdmin($request, $storeId);

        DB::beginTransaction();
        try {
            // Get the current highest IDs for each table
            $currentBrandId = DB::table('brand')->max('id');
            $currentCategoryId = DB::table('category')->max('id');
            $currentSubCategoryId = DB::table('sub_category')->max('id');
            $currentProductId = DB::table('product')->max('id');
            $currentSupplierId = DB::table('supplier')->max('id');
            $currentPackId = DB::table('pack')->max('id');
            $currentPriceId = DB::table('price')->max('id');
            $currentStoreAssignId = DB::table('store_assign')->max('id');
            $currentPurchaseRequestId = DB::table('purchase_request')->max('id');
            $currentCustomerId = DB::table('customer')->max('id');
            $currentDoctorId = DB::table('doctor')->max('id');
            $currentStoreId = DB::table('store')->max('id');


            // Fetch remote data and update or insert into the local database
            $remoteDatabrand = DB::connection('remote_mysql')->table('brand')->get();
            foreach ($remoteDatabrand as $value) {

                if(Brand::where('id', $value->id)->doesntExist()){
                    DB::table('brand')->insert([
                        'id' => $value->id,
                        'brand_name' => $value->brand_name,
                        'status' => $value->status
                    ]);
                }
            }

            $remoteDatacategory = DB::connection('remote_mysql')->table('category')->get();
            foreach ($remoteDatacategory as $value) {

                if(Category::where('id', $value->id)->doesntExist()){
                    DB::table('category')->insert([
                        'id' => $value->id,
                        'category_name' => $value->category_name,
                        'status' => $value->status
                    ]);
                }
            }

            $remoteDatasub_category = DB::connection('remote_mysql')->table('sub_category')->get();
            foreach ($remoteDatasub_category as $value) {

                if(SubCategory::where('id', $value->id)->doesntExist()){
                    DB::table('sub_category')->insert([
                        'id' => $value->id,
                        'category_id' => $value->category_id,
                        'sub_category_name' => $value->sub_category_name,
                        'status' => $value->status
                    ]);
                }
            }

            $remoteDataproduct = DB::connection('remote_mysql')->table('product')->get();
            foreach ($remoteDataproduct as $value) {
                if(!Product::where('id', $value->id)->exists()){
                    DB::table('product')->insert([
                        'id' => $value->id,
                        'product_name' => $value->product_name,
                        'brand_id' => $value->brand_id,
                        'category_id' => $value->category_id,
                        'sub_category_id' => $value->sub_category_id,
                        'hsn_code' => $value->hsn_code,
                        'gst' => $value->gst,
                        'status' => $value->status,
                    ]);
                }
            }

            $remoteDatasupplier = DB::connection('remote_mysql')->table('supplier')->get();
            foreach ($remoteDatasupplier as $value) {

                if(Supplier::where('id', $value->id)->doesntExist()){
                    DB::table('supplier')->insert([
                        'id' => $value->id,
                        'supplier_name' => $value->supplier_name,
                        'status' => $value->status
                    ]);
                }

                // $getSupplier = DB::table('supplier')->where(['supplier_name' => $value->supplier_name])->first();
                // if ($getSupplier) {
                //     DB::table('supplier')->where('id', $getSupplier->id)->update([
                //         'supplier_name' => $value->supplier_name,
                //         'status' => $value->status
                //     ]);
                // } else {
                //     DB::table('supplier')->insert([
                //         'id' => ++$currentSupplierId,
                //         'supplier_name' => $value->supplier_name,
                //         'status' => $value->status
                //     ]);
                // }
            }

            $remoteDatapack = DB::connection('remote_mysql')->table('pack')->get();
            foreach ($remoteDatapack as $value) {
                if(!Pack::where('id', $value->id)->exists()){
                    DB::table('pack')->insert([
                        'id' => $value->id,
                        'pack_name' => $value->pack_name,
                        'status' => $value->status
                    ]);
                }
                // $getPack = DB::table('pack')->where(['pack_name' => $value->pack_name])->first();
                // if ($getPack) {
                //     DB::table('pack')->where('id', $getPack->id)->update([
                //         'pack_name' => $value->pack_name,
                //         'status' => $value->status
                //     ]);
                // } else {
                //     DB::table('pack')->insert([
                //         'id' => ++$currentPackId,
                //         'pack_name' => $value->pack_name,
                //         'status' => $value->status
                //     ]);
                // }
            }

            $remoteDataprice = DB::connection('remote_mysql')->table('price')->get();
            foreach ($remoteDataprice as $value) {

                if(!Price::where('id', $value->id)->exists()){
                    DB::table('price')->insert([
                        'id' => $value->id,
                        'price_name' => $value->price_name
                    ]);
                }
                // $getPrice = DB::table('price')->where(['price_name' => $value->price_name])->first();
                // if ($getPrice) {
                //     DB::table('price')->where('id', $getPrice->id)->update([
                //         'price_name' => $value->price_name
                //     ]);
                // } else {
                //     DB::table('price')->insert([
                //         'id' => ++$currentPriceId,
                //         'price_name' => $value->price_name
                //     ]);
                // }
            }

            // // Fetch store data
            $store_meta_id = session('storeId');
            $remoteDataStore = DB::connection('remote_mysql')->table('store')->where('store_meta_id', $store_meta_id)->first();

            $remoteDatastore_assign = DB::connection('remote_mysql')->table('store_assign')->where('store_id', $remoteDataStore->id)->get();
            // return $remoteDatastore_assign;
            foreach ($remoteDatastore_assign as $value) {
                $getStoreAssign = DB::table('store_assign')->where(['assign_bill_number' => $value->assign_bill_number])->first();
                // dd($value)
                if ($value->purchase_stock_id) {
                    $remoteData_purchase_stock = DB::connection('remote_mysql')->table('purchase_stock')->where('id', $value->purchase_stock_id)->get();
                    // dd($remoteData_purchase_stock);


                    foreach ($remoteData_purchase_stock as $purchase_stock_value) {
                        $get_purchase_stock_value = DB::table('purchase_stock')
                            ->where('id', $purchase_stock_value->id)
                            ->first();

                        // Determine the local purchase_stock id to use for purchase_stock_entry
                        if ($get_purchase_stock_value) {
                            // Record already exists locally â€” capture its local id
                            $localPurchaseStockId = $get_purchase_stock_value->id;
                            DB::table('purchase_stock')->where('id', $localPurchaseStockId)->update([
                                'sku_date'             => $purchase_stock_value->sku_date,
                                'sku_id'               => $purchase_stock_value->sku_id,
                                'supplier_id'          => $purchase_stock_value->supplier_id,
                                'purchase_bill_number' => $purchase_stock_value->purchase_bill_number,
                                'total'                => $purchase_stock_value->total,
                            ]);
                        } else {
                            // New record â€” insert and capture the new local id
                            $localPurchaseStockId = DB::connection('mysql')->table('purchase_stock')->insertGetId([
                                'sku_date'             => $purchase_stock_value->sku_date,
                                'sku_id'               => $purchase_stock_value->sku_id,
                                'supplier_id'          => $purchase_stock_value->supplier_id,
                                'purchase_bill_number' => $purchase_stock_value->purchase_bill_number,
                                'total'                => $purchase_stock_value->total,
                            ]);
                        }

                        // Sync purchase_stock_entry for this purchase_stock
                        $remoteData_purchase_stock_entry = DB::connection('remote_mysql')
                            ->table('purchase_stock_entry')
                            ->where('purchase_stock_id', $value->purchase_stock_id)
                            ->get();

                        foreach ($remoteData_purchase_stock_entry as $purchase_stock_entry_value) {
                            $get_purchase_stock_entry = DB::table('purchase_stock_entry')
                                ->where('id', $purchase_stock_entry_value->id)
                                ->first();

                            if ($get_purchase_stock_entry) {
                                DB::table('purchase_stock_entry')->where('id', $get_purchase_stock_entry->id)->update([
                                    'purchase_stock_id' => $purchase_stock_entry_value->purchase_stock_id,
                                    'brand_id'          => $purchase_stock_entry_value->brand_id,
                                    'category_id'       => $purchase_stock_entry_value->category_id,
                                    'sub_category_id'   => $purchase_stock_entry_value->sub_category_id,
                                    'product_id'        => $purchase_stock_entry_value->product_id,
                                    'pack_id'           => $purchase_stock_entry_value->pack_id,
                                    'price_id'          => $purchase_stock_entry_value->price_id,
                                    'qty'               => $purchase_stock_entry_value->qty,
                                    'exp_date'          => $purchase_stock_entry_value->exp_date,
                                ]);
                            } else {
                                // Use the local purchase_stock id (not undefined $fff)
                                DB::table('purchase_stock_entry')->insert([
                                    'purchase_stock_id' => $localPurchaseStockId,
                                    'brand_id'          => $purchase_stock_entry_value->brand_id,
                                    'category_id'       => $purchase_stock_entry_value->category_id,
                                    'sub_category_id'   => $purchase_stock_entry_value->sub_category_id,
                                    'product_id'        => $purchase_stock_entry_value->product_id,
                                    'pack_id'           => $purchase_stock_entry_value->pack_id,
                                    'price_id'          => $purchase_stock_entry_value->price_id,
                                    'qty'               => $purchase_stock_entry_value->qty,
                                    'exp_date'          => $purchase_stock_entry_value->exp_date,
                                ]);
                            }
                        }

                    }
                }
                if ($getStoreAssign) {
                    DB::table('store_assign')->where('id', $getStoreAssign->id)->update([
                        // 'store_id' => $value->store_id,
                        'assign_bill_number' => $value->assign_bill_number,
                        'total' => $value->total
                    ]);
                } else {
                    DB::table('store_assign')->insert([
                        'id' => ++$currentStoreAssignId,
                        'store_id' => $value->store_id,
                        'assign_bill_number' => $value->assign_bill_number,
                        'total' => $value->total
                    ]);
                }

                $localStoreAssignId = $getStoreAssign ? $getStoreAssign->id : $currentStoreAssignId;

                $remoteDatapurchase_request = DB::connection('remote_mysql')->table('purchase_request')->where('store_assign_id', $value->id)->get();
                foreach ($remoteDatapurchase_request as $reqValue) {
                    $getPurchaseRequest = DB::table('purchase_request')->where([
                        'store_assign_id' => $localStoreAssignId,
                        'brand_id' => $reqValue->brand_id,
                        'product_id' => $reqValue->product_id,
                        'pack_id' => $reqValue->pack_id,
                    ])->first();

                    if ($getPurchaseRequest) {
                        DB::table('purchase_request')->where('id', $getPurchaseRequest->id)->update([
                            'brand_id' => $reqValue->brand_id,
                            'product_id' => $reqValue->product_id,
                            'pack_id' => $reqValue->pack_id,
                            'price_id' => $reqValue->price_id,
                            'qty' => $reqValue->qty,
                            'qty_left' => $reqValue->qty_left,
                            'exp_date' => $reqValue->exp_date,
                        ]);
                    } else {
                        DB::table('purchase_request')->insert([
                            'id' => ++$currentPurchaseRequestId,
                            'store_assign_id' => $localStoreAssignId,
                            'brand_id' => $reqValue->brand_id,
                            'product_id' => $reqValue->product_id,
                            'pack_id' => $reqValue->pack_id,
                            'price_id' => $reqValue->price_id,
                            'qty' => $reqValue->qty,
                            'qty_left' => $reqValue->qty_left,
                            'exp_date' => $reqValue->exp_date,
                        ]);
                    }
                }


            }




            $remoteDataCustomer = DB::connection('remote_mysql')->table('customer')->get();
            foreach ($remoteDataCustomer as $value) {

                if(Customer::where('id', $value->id)->doesntExist()){
                    DB::table('customer')->insert([
                        'id' => $value->id,
                        'name' => $value->name,
                        'mail' => $value->mail,
                        'phone' => $value->phone,
                        'status' => $value->status
                    ]);
                }

            }

            $remoteDataDoctor = DB::connection('remote_mysql')->table('doctor')->get();
            foreach ($remoteDataDoctor as $value) {

                if(Doctor::where('id', $value->id)->doesntExist()){
                    DB::table('doctor')->insert([
                        'id' => $value->id,
                        'name' => $value->name,
                        'mail' => $value->mail,
                        'phone' => $value->phone,
                        'degree' => $value->degree,
                        'status' => $value->status
                    ]);
                }
            }

            // $remoteDataStore = DB::connection('remote_mysql')->table('store')->get();
            // foreach ($remoteDataStore as $value) {
            //     $getStore = DB::table('store')->where([
            //         'name' => $value->name,
            //     ])->first();
            //     if ($getStore) {
            //         if ($value->store_meta_id == $storeId) {
            //             DB::table('store')->where('store_meta_id', $value->store_meta_id)->update([
            //                 // 'id' => ++$currentDoctorId,
            //                 'name' => $value->name,
            //                 'store_address' => $value->store_address,
            //                 'dl_number' => $value->dl_number,
            //                 'helpline_number' => $value->helpline_number,
            //                 'store_mail' => $value->store_mail,
            //                 'store_start_date' => $value->store_start_date,
            //                 'store_meta_id' => $value->store_meta_id,
            //                 'store_pass_key' => $value->store_pass_key,
            //                 'store_status' => $value->store_status,
            //                 'store_verify_status' => 0
            //             ]);
            //         } else {

            //             DB::table('store')->where('id', $getStore->id)->update([
            //                 'name' => $value->name,
            //                 'store_address' => '',
            //                 'dl_number' => '',
            //                 'helpline_number' => '',
            //                 'store_mail' => '',
            //                 'store_start_date' => '',
            //                 'store_meta_id' => '',
            //                 'store_pass_key' => '',
            //                 'store_status' => '',
            //                 'store_verify_status' => 0
            //             ]);
            //         }
            //     } else {
            //         if ($value->store_meta_id == $storeId) {
            //             DB::table('store')->where('store_meta_id', $value->store_meta_id)->update([
            //                 // 'id' => ++$currentStoreId,
            //                 'name' => $value->name,
            //                 'store_address' => $value->store_address,
            //                 'dl_number' => $value->dl_number,
            //                 'helpline_number' => $value->helpline_number,
            //                 'store_mail' => $value->store_mail,
            //                 'store_start_date' => $value->store_start_date,
            //                 'store_meta_id' => $value->store_meta_id,
            //                 'store_pass_key' => $value->store_pass_key,
            //                 'store_status' => $value->store_status,
            //                 'store_verify_status' => $value->store_verify_status
            //             ]);
            //         } else {

            //             DB::table('store')->insert([
            //                 'id' => ++$currentStoreId,
            //                 'name' => $value->name,
            //                 'store_address' => '',
            //                 'dl_number' => '',
            //                 'helpline_number' => '',
            //                 'store_mail' => '',
            //                 'store_start_date' => '',
            //                 'store_meta_id' => '',
            //                 'store_pass_key' => '',
            //                 'store_status' => '',
            //                 'store_verify_status' => 0
            //             ]);
            //         }
            //     }
            // }

            DB::table('sync_history')->insert([
                'sync_date' => date('Y-m-d'),
                'sync_status' => 'Succeed'
            ]);

            DB::commit();
            return response()->json([
                'status' => 200,
                'resStatus' => true,
            ], 200);

        } catch (\Throwable $th) {
            DB::rollback();
            DB::table('sync_history')->insert([
                'sync_date' => date('Y-m-d'),
                'sync_status' => 'Failed'
            ]);
            throw $th;
        }
    }

    private function syncInFromAdmin(Request $request, $storeId)
    {
        // A store's first Sync In pulls the whole catalogue and can run for minutes on a
        // slow disk or connection. A PHP time limit would kill it half-way (the work is
        // one transaction, so nothing would be saved), so lift it for the sync only.
        @set_time_limit(0);

        try {
            // created_at is part of a record's identity (see SyncOut); read it in Admin's UTC.
            DB::connection('remote_mysql')->statement("SET time_zone = '+00:00'");

            $storeMetaId = session('storeId') ?: $storeId;

            if (!$storeMetaId) {
                return response()->json([
                    'status' => 422,
                    'resStatus' => false,
                    'message' => 'Store session not found. Please login again.',
                ], 422);
            }

            $remoteStore = DB::connection('remote_mysql')
                ->table('store')
                ->where('store_meta_id', $storeMetaId)
                ->first();

            if (!$remoteStore) {
                $this->writeSyncHistory('Failed', 'Store not found in admin database', 'Sync In');

                return response()->json([
                    'status' => 404,
                    'resStatus' => false,
                    'message' => 'Store not found in admin database.',
                ], 404);
            }

            DB::beginTransaction();

            $summary = [
                'brand' => $this->syncRemoteTable('brand', ['id', 'brand_name', 'status', 'created_at', 'updated_at']),
                // Category, sub-category and pack are downloaded in full: the inhouse list points at
                // them by id, so a row missed here shows a wrong name on a medicine.
                'category' => $this->syncRemoteTable('category', ['id', 'category_name', 'status', 'created_at', 'updated_at'], fullPull: true),
                'sub_category' => $this->syncRemoteTable('sub_category', ['id', 'category_id', 'sub_category_name', 'status', 'created_at', 'updated_at'], fullPull: true),
                'supplier' => $this->syncRemoteTable('supplier', ['id', 'supplier_name', 'status', 'created_at', 'updated_at']),
                'pack' => $this->syncRemoteTable('pack', ['id', 'pack_name', 'status', 'created_at', 'updated_at'], fullPull: true),
                'price' => $this->syncRemoteTable('price', ['id', 'price_name', 'created_at', 'updated_at']),
                // The HSN list: `product.hsn_code` holds the id of an entry here, and reports show its code.
                'tax_tables' => $this->syncRemoteTable('tax_tables', ['id', 'hsn', 'gst', 'created_at', 'updated_at']),
                'product' => $this->syncRemoteTable('product', ['id', 'product_name', 'brand_id', 'category_id', 'sub_category_id', 'hsn_code', 'gst', 'status', 'created_at', 'updated_at']),
                'customer' => $this->syncCustomerTable(),
                'staff'  => $this->syncStaffTable(),
                'doctor' => $this->syncDoctorTable(),
                'inhouse_product' => $this->syncInhouseProducts(),
                'pricing_charts' => $this->syncPricingCharts(),
                'inhouse_hsn' => $this->syncInhouseHsn(),
            ];

            $summary['store_assign'] = $this->syncStoreAssignments($remoteStore, $storeMetaId);

            $localStore = DB::table('store')->where('store_meta_id', $storeMetaId)->first();
            $summary['incoming_transfers'] = $this->applyIncomingTransfers($localStore);
            $this->syncOutgoingTransferStatuses($localStore);
            $summary['writeoff_decisions'] = $this->syncWriteoffDecisions($localStore);

            $this->writeSyncHistory('Succeed', null, 'Sync In');
            DB::commit();

            try {
                $this->markReceivedOnAdmin($localStore);
            } catch (\Throwable $e) {
                \Log::warning('Sync in: transfers not yet marked received on admin: ' . $e->getMessage());
            }

            return response()->json([
                'status' => 200,
                'resStatus' => true,
                'message' => 'Sync in completed successfully.',
                'summary' => $summary,
            ], 200);
        } catch (\Throwable $th) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            $this->writeSyncHistory('Failed', $th->getMessage(), 'Sync In');

            return response()->json([
                'status' => 500,
                'resStatus' => false,
                'message' => 'Sync in failed.',
                'error' => $th->getMessage(),
            ], 500);
        }
    }

    private function syncRemoteTable(string $table, array $columns, bool $fullPull = false): int
    {
        $query = DB::connection('remote_mysql')->table($table)->select($columns);
        $localLatestUpdate = $fullPull ? null : DB::table($table)->max('updated_at');

        if ($localLatestUpdate) {
            $query->where(function ($subQuery) use ($localLatestUpdate) {
                $subQuery->where('updated_at', '>', $localLatestUpdate)
                    ->orWhereNull('updated_at');
            });
        }

        $rows = $query->get();
        $this->upsertById($table, $rows);

        return $rows->count();
    }

    // Inhouse medicines are downloaded in full on every Sync In (a few hundred rows). "Changed
    // since last time" can't be trusted for them: the price comes from Admin's pricing chart,
    // and Admin can move a medicine to another pack or category without changing its date.
    private function syncInhouseProducts(): int
    {
        $rows = DB::connection('remote_mysql')
            ->table('inhouse_product_with_price')
            ->select(['id', 'product_name', 'price', 'category_id', 'sub_category_id', 'pack_id', 'status', 'created_at', 'updated_at'])
            ->get();

        // An empty answer is far more likely a broken view than an emptied catalogue.
        if ($rows->isEmpty()) return 0;

        foreach ($rows as $row) {
            // No pricing chart entry on Admin: keep the row, but don't let it be billed.
            if ($row->price === null) {
                $row->price = 0;
                $row->status = 0;
            }
        }

        $this->upsertById('inhouse_product', $rows);

        // Deleted on Admin: switched off rather than deleted, because old bills refer to it.
        // Compared in PHP, as MariaDB 10.4 mishandles lists of 1000 or more bound values.
        $onAdmin = $rows->pluck('id')->flip();
        DB::table('inhouse_product')->where('status', 1)->pluck('id')
            ->reject(fn ($id) => $onAdmin->has($id))
            ->chunk(500)
            ->each(fn ($ids) => DB::table('inhouse_product')->whereIn('id', $ids->values()->all())->update(['status' => 0]));

        return $rows->count();
    }

    // The inhouse price charts are a small read-only copy of Admin's, so they are replaced
    // whole (inside the sync's transaction): a price Admin removed disappears here too.
    private function syncPricingCharts(): int
    {
        if (!Schema::hasTable('pricing_charts')) return 0;

        $rows = DB::connection('remote_mysql')
            ->table('pricing_charts')
            ->select(['id', 'category_id', 'sub_category_id', 'pack_id', 'product_name_pattern', 'price', 'created_at', 'updated_at'])
            ->get();

        if ($rows->isEmpty()) return 0;

        DB::table('pricing_charts')->delete();
        foreach ($rows->chunk(500) as $chunk) {
            DB::table('pricing_charts')->insert($chunk->map(fn ($row) => (array) $row)->values()->all());
        }

        return $rows->count();
    }

    // Which HSN code inhouse medicines use, and since when. Replaced whole. Admin may not have
    // the table yet; the store then keeps using its built-in default.
    private function syncInhouseHsn(): int
    {
        $remote = DB::connection('remote_mysql');
        if (!Schema::hasTable('inhouse_hsn') || !$remote->getSchemaBuilder()->hasTable('inhouse_hsn')) return 0;

        $rows = $remote->table('inhouse_hsn')->get(['id', 'tax_id', 'applies_from', 'created_at', 'updated_at']);
        if ($rows->isEmpty()) return 0;

        DB::table('inhouse_hsn')->delete();
        DB::table('inhouse_hsn')->insert($rows->map(fn ($row) => (array) $row)->all());

        return $rows->count();
    }

    // Written in batches of 500 (one INSERT ... ON DUPLICATE KEY UPDATE per batch) instead of
    // two queries per row, so the first Sync In of a big catalogue takes seconds, not minutes.
    private function upsertById(string $table, $rows): void
    {
        foreach ($rows->chunk(500) as $chunk) {
            $payload = $chunk->map(fn ($row) => $this->onlyExistingColumns($table, (array) $row))->values()->all();
            $updateColumns = array_values(array_diff(array_keys($payload[0]), ['id']));
            DB::table($table)->upsert($payload, ['id'], $updateColumns);
        }
    }

    private function syncOutgoingTransferStatuses(?object $localStore): void
    {
        if (!$localStore) return;

        // Find transfers this store sent that are still pending locally
        $pendingLocal = DB::table('stock_transfer')
            ->where('from_store_id', $localStore->id)
            ->where('status', 'pending')
            ->get(['id', 'transfer_no', 'created_at'])
            ->keyBy('transfer_no');

        if ($pendingLocal->isEmpty()) return;

        // Check which ones are now received on admin
        $receivedOnAdmin = DB::connection('remote_mysql')
            ->table('stock_transfer')
            ->whereIn('transfer_no', $pendingLocal->keys()->all())
            ->where('status', 'received')
            ->get(['transfer_no', 'created_at', 'received_at']);

        foreach ($receivedOnAdmin as $adminTransfer) {
            // A number alone can belong to another transfer, sent before this PC was reset.
            $local = $pendingLocal->get($adminTransfer->transfer_no);
            if (!$local || (string) $local->created_at !== (string) $adminTransfer->created_at) continue;

            DB::table('stock_transfer')
                ->where('id', $local->id)
                ->update([
                    'status'      => 'received',
                    'received_at' => $adminTransfer->received_at,
                    'updated_at'  => now(),
                ]);
        }
    }

    // Pull admin's decision on this store's pending write-offs. Approved just records
    // the decision; Rejected also puts the deducted stock back.
    private function syncWriteoffDecisions(?object $localStore): int
    {
        if (!$localStore || !Schema::hasColumn('stock_writeoff', 'status')) return 0;

        $pendingNos = DB::table('stock_writeoff')
            ->where('store_id', $localStore->id)
            ->where('status', 'pending')
            ->pluck('writeoff_no');

        if ($pendingNos->isEmpty()) return 0;

        $remote = DB::connection('remote_mysql');
        if (!$remote->getSchemaBuilder()->hasColumn('stock_writeoff', 'status')) return 0;

        $decided = $remote->table('stock_writeoff')
            ->where('store_id', $localStore->id)
            ->whereIn('writeoff_no', $pendingNos)
            ->whereIn('status', ['approved', 'rejected'])
            ->get();

        $applied = 0;

        foreach ($decided as $adminRow) {
            $local = DB::table('stock_writeoff')->where('writeoff_no', $adminRow->writeoff_no)->first();
            if (!$local || $local->status !== 'pending') continue;
            if ((string) $local->created_at !== (string) $adminRow->created_at) continue;

            $decidedAt = $adminRow->decided_at ?? now();

            if ($adminRow->status === 'approved') {
                DB::table('stock_writeoff')->where('id', $local->id)->where('status', 'pending')->update([
                    'status'     => 'approved',
                    'decided_at' => $decidedAt,
                    'updated_at' => now(),
                ]);
            } else {
                $this->restoreRejectedWriteoff($local, $adminRow->reject_reason ?? null, $decidedAt);
            }

            $applied++;
        }

        return $applied;
    }

    // The status flip is guarded on status='pending', and the stock is only added back
    // if that flip actually happened, so running Sync In repeatedly can't restore twice.
    private function restoreRejectedWriteoff(object $writeoff, ?string $reason, $decidedAt): void
    {
        DB::transaction(function () use ($writeoff, $reason, $decidedAt) {
            $flipped = DB::table('stock_writeoff')
                ->where('id', $writeoff->id)
                ->where('status', 'pending')
                ->update([
                    'status'            => 'rejected',
                    'reject_reason'     => $reason,
                    'decided_at'        => $decidedAt,
                    'stock_restored_at' => now(),
                    'updated_at'        => now(),
                ]);

            if (!$flipped) return;

            $items = DB::table('stock_writeoff_items')->where('writeoff_id', $writeoff->id)->get();

            foreach ($items as $item) {
                // Each item row carries the exact batch it was deducted from.
                $pr = $item->purchase_request_id
                    ? DB::table('purchase_request')->where('id', $item->purchase_request_id)->first()
                    : null;

                // Fallback if that batch row is gone: any batch of the same product/pack/price.
                if (!$pr) {
                    $pr = DB::table('purchase_request')
                        ->where('product_id', $item->product_id)
                        ->where('pack_id', $item->pack_id)
                        ->where('price_id', $item->price_id)
                        ->orderBy('id')
                        ->first();
                }

                if ($pr) {
                    DB::table('purchase_request')->where('id', $pr->id)->update([
                        'qty'        => (string) ((float) $pr->qty + (float) $item->qty),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('purchase_request')->insert($this->onlyExistingColumns('purchase_request', [
                        'store_assign_id' => null,
                        'brand_id'        => $item->brand_id ?? 1,
                        'product_id'      => $item->product_id,
                        'pack_id'         => $item->pack_id,
                        'price_id'        => $item->price_id,
                        'qty'             => $item->qty,
                        'qty_left'        => $item->qty,
                        'exp_date'        => date('Y-m-d', strtotime('+1 year')),
                        'created_at'      => now(),
                        'updated_at'      => now(),
                    ]));
                }
            }
        });
    }

    private function syncStaffTable(): int
    {
        $remoteRows = DB::connection('remote_mysql')
            ->table('staff')
            ->select(['stf_id', 'store_id', 'name', 'mail', 'phone', 'status', 'created_at', 'updated_at'])
            ->whereNotNull('stf_id')
            ->get();

        foreach ($remoteRows as $row) {
            DB::table('staff')->updateOrInsert(
                ['store_id' => $row->store_id, 'phone' => $row->phone],
                $this->onlyExistingColumns('staff', [
                    'stf_id'     => $row->stf_id,
                    'store_id'   => $row->store_id,
                    'name'       => $row->name,
                    'mail'       => $row->mail,
                    'phone'      => $row->phone,
                    'status'     => $row->status,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ])
            );
        }

        return $remoteRows->count();
    }

    private function syncCustomerTable(): int
    {
        $remoteRows = DB::connection('remote_mysql')
            ->table('customer')
            ->select(['cus_id', 'store_id', 'name', 'mail', 'phone', 'status', 'created_at', 'updated_at'])
            ->whereNotNull('cus_id')
            ->get();

        foreach ($remoteRows as $row) {
            DB::table('customer')->updateOrInsert(
                ['store_id' => $row->store_id, 'phone' => $row->phone],
                $this->onlyExistingColumns('customer', [
                    'cus_id'     => $row->cus_id,
                    'store_id'   => $row->store_id,
                    'name'       => $row->name,
                    'mail'       => $row->mail,
                    'phone'      => $row->phone,
                    'status'     => $row->status,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ])
            );
        }

        return $remoteRows->count();
    }

    // Doctor is a hybrid: some rows are admin-authoritative global reference data
    // (store_id null), others originate at a store via the Add Doctor modal. Pulled
    // in keyed on (store_id, phone) rather than raw id — same reasoning as
    // syncCustomerTable — so a locally store-created doctor's auto-increment id can
    // never collide with an unrelated admin doctor's id and get silently overwritten.
    private function syncDoctorTable(): int
    {
        $remoteRows = DB::connection('remote_mysql')
            ->table('doctor')
            ->select(['store_id', 'name', 'mail', 'phone', 'degree', 'status', 'created_at', 'updated_at'])
            ->get();

        foreach ($remoteRows as $row) {
            DB::table('doctor')->updateOrInsert(
                ['store_id' => $row->store_id, 'phone' => $row->phone],
                $this->onlyExistingColumns('doctor', [
                    'store_id'   => $row->store_id,
                    'name'       => $row->name,
                    'mail'       => $row->mail,
                    'phone'      => $row->phone,
                    'degree'     => $row->degree,
                    'status'     => $row->status,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ])
            );
        }

        return $remoteRows->count();
    }

    private function syncStoreAssignments(object $remoteStore, string $storeMetaId): array
    {
        $localStore = DB::table('store')->where('store_meta_id', $storeMetaId)->first();

        if (!$localStore) {
            DB::table('store')->insert($this->onlyExistingColumns('store', [
                'id' => $remoteStore->id,
                'name' => $remoteStore->name,
                'store_address' => $remoteStore->store_address,
                'dl_number' => $remoteStore->dl_number ?? null,
                'helpline_number' => $remoteStore->helpline_number ?? null,
                'store_mail' => $remoteStore->store_mail,
                'store_start_date' => $remoteStore->store_start_date,
                'store_meta_id' => $remoteStore->store_meta_id,
                'store_pass_key' => $remoteStore->store_pass_key,
                'store_status' => $remoteStore->store_status,
                'store_verify_status' => 1,
                'created_at' => $remoteStore->created_at ?? now(),
                'updated_at' => $remoteStore->updated_at ?? now(),
            ]));

            $localStore = DB::table('store')->where('store_meta_id', $storeMetaId)->first();
        } else {
            DB::table('store')->where('id', $localStore->id)->update($this->onlyExistingColumns('store', [
                'name' => $remoteStore->name,
                'store_address' => $remoteStore->store_address,
                'dl_number' => $remoteStore->dl_number ?? null,
                'helpline_number' => $remoteStore->helpline_number ?? null,
                'store_mail' => $remoteStore->store_mail,
                'store_start_date' => $remoteStore->store_start_date,
                'store_status' => $remoteStore->store_status,
                'store_verify_status' => 1,
                'updated_at' => $remoteStore->updated_at ?? now(),
            ]));
        }

        $remoteAssignments = DB::connection('remote_mysql')
            ->table('store_assign')
            ->where('store_id', $remoteStore->id)
            ->get();

        $summary = [
            'assignments' => 0,
            'purchase_stock' => 0,
            'purchase_stock_entry' => 0,
            'purchase_request_inserted' => 0,
            'purchase_request_updated' => 0,
        ];

        foreach ($remoteAssignments as $assignment) {
            $localAssignment = DB::table('store_assign')
                ->where('assign_bill_number', $assignment->assign_bill_number)
                ->where('store_id', $localStore->id)
                ->first();

            if ($localAssignment) {
                DB::table('store_assign')->where('id', $localAssignment->id)->update($this->onlyExistingColumns('store_assign', [
                    'store_id' => $localStore->id,
                    'assign_bill_number' => $assignment->assign_bill_number,
                    'total' => $assignment->total,
                    'updated_at' => $assignment->updated_at ?? now(),
                ]));
                $localStoreAssignId = $localAssignment->id;
            } else {
                $localStoreAssignId = DB::table('store_assign')->insertGetId($this->onlyExistingColumns('store_assign', [
                    'store_id' => $localStore->id,
                    'assign_bill_number' => $assignment->assign_bill_number,
                    'total' => $assignment->total,
                    'created_at' => $assignment->created_at ?? now(),
                    'updated_at' => $assignment->updated_at ?? now(),
                ]));
            }

            $summary['assignments']++;

            if ($assignment->purchase_stock_id) {
                $summary['purchase_stock'] += $this->syncAssignedPurchaseStock($assignment->purchase_stock_id);
                $summary['purchase_stock_entry'] += $this->syncAssignedPurchaseStockEntries($assignment->purchase_stock_id);
            }

            $remoteRequests = DB::connection('remote_mysql')
                ->table('purchase_request')
                ->where('store_assign_id', $assignment->id)
                ->get();

            foreach ($remoteRequests as $remoteRequest) {
                $localRequest = DB::table('purchase_request')
                    ->where('store_assign_id', $localStoreAssignId)
                    ->where('brand_id', $remoteRequest->brand_id)
                    ->where('product_id', $remoteRequest->product_id)
                    ->where('pack_id', $remoteRequest->pack_id)
                    ->where('price_id', $remoteRequest->price_id)
                    ->where('exp_date', $remoteRequest->exp_date)
                    ->first();

                if ($localRequest) {
                    DB::table('purchase_request')->where('id', $localRequest->id)->update($this->onlyExistingColumns('purchase_request', [
                        'qty_left' => $remoteRequest->qty_left,
                        'updated_at' => $remoteRequest->updated_at ?? now(),
                    ]));
                    $summary['purchase_request_updated']++;
                    continue;
                }

                DB::table('purchase_request')->insert($this->onlyExistingColumns('purchase_request', [
                    'store_assign_id' => $localStoreAssignId,
                    'brand_id' => $remoteRequest->brand_id,
                    'product_id' => $remoteRequest->product_id,
                    'pack_id' => $remoteRequest->pack_id,
                    'price_id' => $remoteRequest->price_id,
                    'qty' => $remoteRequest->qty,
                    'qty_left' => $remoteRequest->qty_left,
                    'exp_date' => $remoteRequest->exp_date,
                    'created_at' => $remoteRequest->created_at ?? now(),
                    'updated_at' => $remoteRequest->updated_at ?? now(),
                ]));
                $summary['purchase_request_inserted']++;
            }
        }

        return $summary;
    }

    private function syncAssignedPurchaseStock(int $purchaseStockId): int
    {
        $purchaseStock = DB::connection('remote_mysql')
            ->table('purchase_stock')
            ->where('id', $purchaseStockId)
            ->first();

        if (!$purchaseStock) {
            return 0;
        }

        DB::table('purchase_stock')->updateOrInsert(
            ['id' => $purchaseStock->id],
            $this->onlyExistingColumns('purchase_stock', [
                'id' => $purchaseStock->id,
                'sku_date' => $purchaseStock->sku_date,
                'sku_id' => $purchaseStock->sku_id,
                'supplier_id' => $purchaseStock->supplier_id,
                'purchase_bill_number' => $purchaseStock->purchase_bill_number,
                'total' => $purchaseStock->total,
                'created_at' => $purchaseStock->created_at ?? now(),
                'updated_at' => $purchaseStock->updated_at ?? now(),
            ])
        );

        return 1;
    }

    private function syncAssignedPurchaseStockEntries(int $purchaseStockId): int
    {
        $entries = DB::connection('remote_mysql')
            ->table('purchase_stock_entry')
            ->where('purchase_stock_id', $purchaseStockId)
            ->get();

        foreach ($entries as $entry) {
            $localEntry = DB::table('purchase_stock_entry')->where('id', $entry->id)->first();

            $payload = [
                'id' => $entry->id,
                'purchase_stock_id' => $entry->purchase_stock_id,
                'brand_id' => $entry->brand_id,
                'category_id' => $entry->category_id,
                'sub_category_id' => $entry->sub_category_id,
                'product_id' => $entry->product_id,
                'pack_id' => $entry->pack_id,
                'price_id' => $entry->price_id,
                'exp_date' => $entry->exp_date,
                'created_at' => $entry->created_at ?? now(),
                'updated_at' => $entry->updated_at ?? now(),
            ];

            if (!$localEntry) {
                $payload['qty'] = $entry->qty;
            }

            DB::table('purchase_stock_entry')->updateOrInsert(
                ['id' => $entry->id],
                $this->onlyExistingColumns('purchase_stock_entry', $payload)
            );
        }

        return $entries->count();
    }

    private function applyIncomingTransfers(?object $localStore): int
    {
        if (!$localStore) return 0;

        // Get this store's ID on the remote DB
        $remoteStore = DB::connection('remote_mysql')
            ->table('store')
            ->where('store_meta_id', $localStore->store_meta_id)
            ->first();

        if (!$remoteStore) return 0;

        // Query pending transfers destined for this store using correct remote schema
        $pendingTransfers = DB::connection('remote_mysql')
            ->table('stock_transfer')
            ->where('to_store_id', $remoteStore->id)
            ->where('status', 'pending')
            ->get();

        if ($pendingTransfers->isEmpty()) return 0;

        $applied = 0;

        foreach ($pendingTransfers as $transfer) {
            // Skip if already imported by transfer_no
            if (DB::table('stock_transfer')->where('transfer_no', $transfer->transfer_no)->exists()) continue;

            $items = DB::connection('remote_mysql')
                ->table('stock_transfer_items')
                ->where('transfer_id', $transfer->id)
                ->get();

            // Insert local transfer header
            DB::table('stock_transfer')->insert($this->onlyExistingColumns('stock_transfer', [
                'transfer_no'   => $transfer->transfer_no,
                'from_store_id' => $transfer->from_store_id,
                'to_store_id'   => $localStore->id,
                'transfer_date' => $transfer->transfer_date,
                'status'        => 'received',
                'received_at'   => now(),
                'notes'         => $transfer->notes,
                'created_at'    => $transfer->created_at ?? now(),
                'updated_at'    => now(),
            ]));

            $localTransfer = DB::table('stock_transfer')->where('transfer_no', $transfer->transfer_no)->first();

            foreach ($items as $item) {
                DB::table('stock_transfer_items')->insert($this->onlyExistingColumns('stock_transfer_items', [
                    'transfer_id'         => $localTransfer->id,
                    'purchase_request_id' => $item->purchase_request_id ?? null,
                    'product_id'          => $item->product_id,
                    'product_name'        => $item->product_name,
                    'pack_id'             => $item->pack_id,
                    'pack_name'           => $item->pack_name,
                    'price_id'            => $item->price_id,
                    'brand_id'            => $item->brand_id ?? null,
                    'unit_value'          => $item->unit_value,
                    'qty'                 => $item->qty,
                    'created_at'          => $item->created_at ?? now(),
                    'updated_at'          => now(),
                ]));

                // Update local stock
                $existingPR = DB::table('purchase_request')
                    ->where('product_id', $item->product_id)
                    ->where('pack_id', $item->pack_id)
                    ->where('price_id', $item->price_id)
                    ->first();

                if ($existingPR) {
                    DB::table('purchase_request')->where('id', $existingPR->id)->update([
                        'qty'        => (string)((float)$existingPR->qty + (float)$item->qty),
                        'qty_left'   => (string)((float)($existingPR->qty_left ?? $existingPR->qty) + (float)$item->qty),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('purchase_request')->insert($this->onlyExistingColumns('purchase_request', [
                        'store_assign_id' => null,
                        'transfer_id'     => $localTransfer->id,
                        'brand_id'        => $item->brand_id ?? 1,
                        'product_id'      => $item->product_id,
                        'pack_id'         => $item->pack_id,
                        'price_id'        => $item->price_id,
                        'qty'             => $item->qty,
                        'qty_left'        => $item->qty,
                        'exp_date'        => date('Y-m-d', strtotime('+1 year')),
                        'created_at'      => now(),
                        'updated_at'      => now(),
                    ]));
                }
            }

            $applied++;
        }

        return $applied;
    }

    // Admin is told only once the stock is saved here: if Sync In fails and rolls back, the
    // transfer stays pending and comes again. A missed update is retried on the next Sync In.
    private function markReceivedOnAdmin(?object $localStore): void
    {
        if (!$localStore) return;

        $pending = DB::connection('remote_mysql')->table('stock_transfer')
            ->where('to_store_id', $localStore->id)
            ->where('status', 'pending')
            ->get(['id', 'transfer_no', 'created_at']);

        if ($pending->isEmpty()) return;

        $saved = DB::table('stock_transfer')
            ->where('to_store_id', $localStore->id)
            ->where('status', 'received')
            ->whereIn('transfer_no', $pending->pluck('transfer_no')->all())
            ->pluck('created_at', 'transfer_no');

        $arrived = $pending->filter(fn ($transfer) => (string) $saved->get($transfer->transfer_no) === (string) $transfer->created_at);

        if ($arrived->isEmpty()) return;

        DB::connection('remote_mysql')->table('stock_transfer')
            ->whereIn('id', $arrived->pluck('id')->all())
            ->update(['status' => 'received', 'received_at' => now(), 'updated_at' => now()]);
    }

    // A table's columns can't change while one sync request runs, but this is called
    // once per synced row — and Schema::getColumnListing() is a query against
    // information_schema (slow, especially on older MariaDB or a USB drive). Look
    // each table up once per request, otherwise a first sync of a few thousand rows
    // runs thousands of metadata queries and blows through PHP's execution time limit.
    private array $columnCache = [];

    private function onlyExistingColumns(string $table, array $payload): array
    {
        $columns = $this->columnCache[$table] ??= Schema::getColumnListing($table);

        return array_intersect_key($payload, array_flip($columns));
    }

    private function writeSyncHistory(string $status, ?string $message = null, string $type = ''): void
    {
        $payload = [
            'sync_date'   => date('Y-m-d'),
            'sync_type'   => $type,
            'sync_status' => $message ? "{$status}: " . substr($message, 0, 180) : $status,
            'created_at'  => now(),
            'updated_at'  => now(),
        ];

        DB::table('sync_history')->insert($this->onlyExistingColumns('sync_history', $payload));
    }

    public function syncAllTables()
    {
        $tables = $this->getAllTables();

        foreach ($tables as $table) {
            // Sync logic for each table
        }

        return response()->json(['message' => 'Database synced successfully']);
    }

    private function getAllTables()
    {
        $tables = DB::select('SHOW TABLES');
        $tableKey = 'Tables_in_' . env('DB_DATABASE');

        return collect($tables)->pluck($tableKey)->toArray();
    }

    private function pushStaffToAdmin($adminDB, SyncOut $syncOut): int
    {
        if (!$adminDB->getSchemaBuilder()->hasTable('staff')) return 0;

        $adminColumns = $adminDB->getSchemaBuilder()->getColumnListing('staff');
        $localStaff   = DB::table('staff')->whereNotNull('stf_id')->get();

        foreach ($localStaff as $staff) {
            $payload = array_intersect_key((array) $staff, array_flip($adminColumns));
            unset($payload['id']); // never overwrite admin's PK
            $syncOut->attempt("staff {$staff->stf_id}", fn () => $adminDB->table('staff')->updateOrInsert(
                ['store_id' => $staff->store_id, 'phone' => $staff->phone],
                $payload
            ));
        }

        return $localStaff->count();
    }

    private function pushCustomersToAdmin($adminDB, SyncOut $syncOut): int
    {
        if (!$adminDB->getSchemaBuilder()->hasTable('customer')) return 0;

        $adminColumns = $adminDB->getSchemaBuilder()->getColumnListing('customer');
        $localCustomers = DB::table('customer')->whereNotNull('cus_id')->get();

        foreach ($localCustomers as $customer) {
            $payload = array_intersect_key((array) $customer, array_flip($adminColumns));
            unset($payload['id']); // never overwrite admin's PK
            $syncOut->attempt("customer {$customer->cus_id}", fn () => $adminDB->table('customer')->updateOrInsert(
                ['store_id' => $customer->store_id, 'phone' => $customer->phone],
                $payload
            ));
        }

        return $localCustomers->count();
    }

    private function pushDoctorsToAdmin($adminDB, SyncOut $syncOut): int
    {
        if (!$adminDB->getSchemaBuilder()->hasTable('doctor')) return 0;

        $adminColumns = $adminDB->getSchemaBuilder()->getColumnListing('doctor');
        // Only this store's own doctors. Sync In also brings other stores' doctors down, and sending
        // those back would overwrite Admin's rows with this PC's copy.
        $storeIds     = DB::table('store')->pluck('id');
        $localDoctors = DB::table('doctor')->whereIn('store_id', $storeIds)->get();
        $onAdmin      = $adminDB->table('doctor')->whereIn('store_id', $storeIds)->get(['store_id', 'phone'])
            ->map(fn ($doctor) => $doctor->store_id . '|' . trim($doctor->phone))
            ->flip();

        $added = 0;
        foreach ($localDoctors as $doctor) {
            // Added once. The store panel can't edit a doctor, so from then on Admin's row wins.
            if ($onAdmin->has($doctor->store_id . '|' . trim($doctor->phone))) continue;

            $payload = array_intersect_key((array) $doctor, array_flip($adminColumns));
            unset($payload['id']); // never overwrite admin's PK
            if ($syncOut->attempt("doctor {$doctor->name}", fn () => $adminDB->table('doctor')->insert($payload))) {
                $added++;
            }
        }

        return $added;
    }

    public function sendDataToAdminDatabase(Request $request, $storeId)
    {
        // Same reason as Sync In: a large first push must not be cut off by PHP's time limit.
        @set_time_limit(0);

        DB::beginTransaction();
        try {
            $adminDB = DB::connection('remote_mysql');
            $adminDB->statement('SET FOREIGN_KEY_CHECKS=0');

            $syncOut = new SyncOut($adminDB);

            // Push customers, staff, and doctors first - billing references them on admin.
            $summary['customer'] = $this->pushCustomersToAdmin($adminDB, $syncOut);
            $summary['staff']    = $this->pushStaffToAdmin($adminDB, $syncOut);
            $summary['doctor']   = $this->pushDoctorsToAdmin($adminDB, $syncOut);

            // Bills, credit notes, transfers, write-offs and stock. Everything else is admin's source of truth.
            $summary += $syncOut->run($storeId);

            $problems = [];
            foreach (['number already used on admin' => $syncOut->conflicts, 'refused by admin' => $syncOut->failed] as $why => $records) {
                if ($records) {
                    $more = count($records) > 10 ? ' and ' . (count($records) - 10) . ' more' : '';
                    $problems[] = "{$why}: " . implode(', ', array_slice($records, 0, 10)) . $more;
                }
            }

            $message = 'Sync out completed successfully.';
            $note = null;
            if ($problems) {
                $note = 'NOT sent, ' . implode('; ', $problems);
                $message = "Some records were {$note}. Everything else was sent. Please tell head office.";
                \Log::warning('Sync out: ' . $note);
            }

            $adminDB->statement('SET FOREIGN_KEY_CHECKS=1');
            $this->writeSyncHistory($note ? 'Incomplete' : 'Succeed', $note, 'Sync Out');
            DB::commit();

            // Every screen, and Logout, shows the message only when success is false.
            return response()->json([
                'success' => !$problems,
                'message' => $message,
                'summary' => $summary,
            ]);
        } catch (\Exception $e) {
            try { DB::connection('remote_mysql')->statement('SET FOREIGN_KEY_CHECKS=1'); } catch (\Throwable $ignored) {}
            DB::rollBack();
            $this->writeSyncHistory('Failed', $e->getMessage(), 'Sync Out');
            \Log::error('Sync out failed: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Sync out failed: ' . $e->getMessage()]);
        }
    }



    public function insertStore(Request $request)
    {
        try {
            $payload = [
                "name" => $request->name,
                "store_address" => $request->store_address,
                "dl_number" => $request->dl_number,
                "helpline_number" => $request->helpline_number,
                "store_mail" => $request->store_mail,
                "store_start_date" => $request->store_start_date,
                "store_meta_id" => $request->store_meta_id,
                "store_pass_key" => $request->store_pass_key,
                "store_status" => $request->store_status,
                "store_verify_status" => 1
            ];

            $insertStore = DB::table('store')->insert($payload);
            if ($insertStore) {
                return response()->json([
                    'status' => 200,
                    'message' => "Store insert.",
                    'resStatus' => true,
                ], 200);
            }
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function checkStore()
    {
        try {
            $getStore = DB::table('store')->get();

            if (count($getStore) > 0) {
                return response()->json([
                    'status' => 200,
                    'resStatus' => true,
                    'data' => $getStore
                ], 200);
            } else {
                return response()->json([
                    'status' => 400,
                    'resStatus' => false,
                    // 'data'=> $checkStore
                ], 200);
            }


        } catch (\Throwable $th) {
            throw $th;
        }


    }

    public function getSyncHist(Request $request)
    {
        try {
            $startDate = $request->query('start_date');
            $endDate = $request->query('end_date');
            $search = $request->query('search');
            $page = $request->query('page');
            $limit = $request->query('limit');
            $query = DB::table('sync_history')->orderByDesc('id');
            if ($startDate) {
                $query->where('sync_date', '>=', $startDate);
            }
            if ($endDate) {
                $query->where('sync_date', '<=', $endDate);
            }
            if ($page && $limit) {
                $history = $query->paginate($limit, ['*'], 'page', $page ?? 1);
            } else {
                $history = $query->get();
            }

            if ($history->count() > 0) {
                return response()->json([
                    'status' => 200,
                    'data' => $history
                ], 200);
            } else {
                return response()->json([
                    'status' => 404,
                    'data' => 'No records found'
                ], 200);
            }
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function backupSQL()
    {
        try {
            $result = app(\App\Services\DatabaseBackup::class)->run('backup');
        } catch (\Throwable $e) {
            return response()->json(['status' => 'error', 'message' => 'Failed to create backup.', 'error' => $e->getMessage()], 500);
        }

        return response()->json(['status' => 'success', 'file' => $result['file'], 'file_url' => $result['url']]);
    }

    /**
     * Called quietly by every open page: starts the automatic (three-a-day) backup in the
     * background when one is due. Cheap when nothing is due — one small query.
     */
    public function autoBackupCheck()
    {
        $backup = app(\App\Services\DatabaseBackup::class);
        $started = $backup->autoBackupDue() && $backup->startAutoBackup();

        return response()->json(['status' => 'success', 'started' => $started]);
    }

    public function deleteBackup($id)
    {
        $backup = DB::table('backup')->where('id', $id)->first();

        if (!$backup) {
            return response()->json(['status' => 'error', 'message' => 'Backup not found.'], 404);
        }
        $relativeFilePath = "public/backup/{$backup->file_name}";
        if (Storage::exists($relativeFilePath)) {
            Storage::delete($relativeFilePath);
        } else {
            return response()->json(['status' => 'error', 'message' => 'File not found.'], 404);
        }
        DB::table('backup')->where('id', $id)->delete();

        return response()->json(['status' => 'success', 'message' => 'Backup File deleted successfully.']);
    }

    public function getBackup()
    {
        $backupFile = DB::table('backup')->get();
        return response()->json(['status' => 'success', 'data' => $backupFile]);

    }

    public function purchase_request_all(Request $request)
    {
        try {
            $productId = $request->query('product_id') ?: $request->query('id');
            $packId = $request->query('pack_id');

            $query = DB::table('purchase_request');

            if ($productId) {
                $query->where('product_id', $productId);
            }
            if ($packId) {
                $query->where('pack_id', $packId);
            }

            $purchase_request = $query->get();

            return response()->json(['status' => 'success', 'purchase_request' => $purchase_request]);

        } catch (\Throwable $th) {
            return response()->json(['status' => 'error', 'message' => $th->getMessage()], 500);
        }
    }

    public function updateProductQty(Request $request)
    {
        $product = Product::find($request->product_id);
        if ($product) {
            $product->quantity = $product->quantity - $request->assigned_qty;
            $product->save();
            return response()->json(['success' => true, 'message' => 'Product quantity updated successfully']);
        } else {
            return response()->json(['success' => false, 'message' => 'Product not found']);
        }
    }
    public function verifyStore(Request $request){
        try {
            $store_meta_id = $request->get('storeId');
            $store_passkey = $request->get('storePassKey');
            $store_mail    = $request->get('storeMail');

            $remoteDataStore = DB::connection('remote_mysql')->table('store')->where('store_meta_id', $store_meta_id)->first();

            if (!$remoteDataStore) {
                return response()->json(['success' => false, 'message' => 'Store not found.'], 404);
            }

            if ($store_passkey !== $remoteDataStore->store_pass_key || $store_mail !== $remoteDataStore->store_mail) {
                return response()->json(['success' => false, 'message' => 'Invalid Store ID, Pass Key or Email.'], 401);
            }

            // Check if already set up
            $existing = DB::table('store')->where('store_meta_id', $store_meta_id)->exists();
            if ($existing) {
                return response()->json(['success' => false, 'message' => 'Store is already verified and set up.'], 409);
            }

            Store::create([
                "id"                 => $remoteDataStore->id,
                "name"               => $remoteDataStore->name,
                "store_address"      => $remoteDataStore->store_address,
                "dl_number"          => $remoteDataStore->dl_number,
                "helpline_number"    => $remoteDataStore->helpline_number,
                "store_mail"         => $remoteDataStore->store_mail,
                "store_start_date"   => $remoteDataStore->store_start_date,
                "store_meta_id"      => $remoteDataStore->store_meta_id,
                "store_pass_key"     => $remoteDataStore->store_pass_key,
                "store_status"       => $remoteDataStore->store_status,
                "store_verify_status"=> 1,
            ]);

            return response()->json(['success' => true, 'message' => 'Store verified successfully.'], 200);
        } catch (\Throwable $th) {
            return response()->json(['success' => false, 'message' => 'Verification failed: ' . $th->getMessage()], 500);
        }
    }

}

