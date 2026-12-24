<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use App\Support\InhouseTax;
use App\Support\MtMix;
use DB;

class DataController extends Controller
{
    public function customer_data(){
        try {
            $id = request()->id ?? null;
            $phone = request()->phone ?? null;
            $dataQuery =  DB::table('customer');
            if ($id) {
                $dataQuery->where('id', $id);
            }
            if ($phone) {
                $dataQuery->where('phone', $phone);
            }
            $data = $dataQuery->get();
            return response()->json([
                'status' => 200,
                'data' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
        
    }
    public function staff_data(){
        try {
            $id = request()->id ?? null;
            $phone = request()->phone ?? null;
            $dataQuery =  DB::table('staff');
            if ($id) {
                $dataQuery->where('id', $id);
            }
            if ($phone) {
                $dataQuery->where('phone', $phone);
            }
            $data = $dataQuery->get();
            return response()->json([
                'status' => 200,
                'data' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
        
    }
    public function doctor_data(){
        try {
            $id = request()->id ?? null;
            $dataQuery =  DB::table('doctor');
            if ($id) {
                $dataQuery->where('id', $id);
            }
            $data = $dataQuery->get();
            return response()->json([
                'status' => 200,
                'data' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
        
    }
    public function purchase_bill(){
        try {
            $productId = request()->product_id ?? null;
            $packId = request()->pack_id ?? null;

            $dataQuery =  DB::table('purchase_request');

            if ($productId) {
                $dataQuery->where('product_id', $productId);
            }
            if ($packId) {
                $dataQuery->where('pack_id', $packId);
            }

            $data = $dataQuery->get();

            return response()->json([
                'status' => 200,
                'purchase_request' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }

    }
    public function product_data(){
        try {
            $id = request()->id ?? null;
            $dataQuery =  DB::table('product');

            if ($id) {
                $dataQuery->where('product.id', $id);
            } else {
                // Only fetch products with available stock if no specific ID is requested
                $dataQuery->join('purchase_request', 'product.id', '=', 'purchase_request.product_id')
                          ->where('purchase_request.qty', '>', 0)
                          ->select('product.id', 'product.product_name')
                          ->distinct();
            }

            $data = $dataQuery->get();
            return response()->json([
                'status' => 200,
                'data' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
        
    }
    public function brand_data(){
        try {
            $id = request()->id ?? null;
            $dataQuery =  DB::table('brand');
            if ($id) {
                $dataQuery->where('id', $id);
            }
            $data = $dataQuery->get();
            return response()->json([
                'status' => 200,
                'data' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
        
    }
    public function category_data(){
        try {
            $id = request()->id ?? null;
            $dataQuery =  DB::table('category');
            if ($id) {
                $dataQuery->where('id', $id);
            }
            $data = $dataQuery->get();
            return response()->json([
                'status' => 200,
                'data' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
        
    }
    public function sub_category_data(){
        try {
            $id = request()->id ?? null;
            $dataQuery =  DB::table('sub_category');
            if ($id) {
                $dataQuery->where('id', $id);
            }
            $data = $dataQuery->get();
            return response()->json([
                'status' => 200,
                'data' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
        
    }
    public function pack_data(){
        try {
            $id = request()->id ?? null;
            $dataQuery =  DB::table('pack');
            if ($id) {
                $dataQuery->where('id', $id);
            }
            $data = $dataQuery->get();
            return response()->json([
                'status' => 200,
                'data' => $data
            ], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
        
    }
        public function price_data(){
            try {
                $id = request()->id ?? null;
                $dataQuery =  DB::table('price');
                if ($id) {
                    $dataQuery->where('id', $id);
                }
                $data = $dataQuery->get();
                return response()->json([
                    'status' => 200,
                    'data' => $data
                ], 200);
            } catch (\Throwable $th) {
                throw $th;
            }
            
        }
    
            public function packs_by_product($productId){
                try {
                    $packs = DB::table('purchase_request')
                        ->join('pack', 'purchase_request.pack_id', '=', 'pack.id')
                        ->where('purchase_request.product_id', $productId)
                        ->select('pack.id', 'pack.pack_name')
                        ->distinct()
                        ->get();

                    return response()->json([
                        'status' => 200,
                        'data' => $packs
                    ], 200);
                } catch (\Throwable $th) {
                    throw $th;
                }
            }

    public function billingBrands() {
        try {
            $brands = DB::table('brand')
                ->join('product', 'product.brand_id', '=', 'brand.id')
                ->join('purchase_request', 'purchase_request.product_id', '=', 'product.id')
                ->where('purchase_request.qty', '>', 0)
                ->where(function ($q) {
                    $q->whereNull('purchase_request.exp_date')
                      ->orWhere('purchase_request.exp_date', '>', now()->toDateString());
                })
                ->select('brand.id', 'brand.brand_name as name')
                ->distinct()
                ->orderBy('brand.brand_name')
                ->get()
                ->toArray();

            $inhouseBrands = [];
            if (DB::table('inhouse_product')->where('status', 1)->exists()) {
                $inhouseBrands[] = (object)['id' => 'inhouse', 'name' => 'Inhouse'];
            }
            if ($this->motherTinctureChart()->isNotEmpty()) {
                $inhouseBrands[] = (object)['id' => 'mtmix', 'name' => MtMix::BRAND];
            }
            array_unshift($brands, ...$inhouseBrands);

            return response()->json(['status' => 200, 'data' => $brands], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    // The Mother Tincture chart: price by sub-category and pack. A zero there means "no price set
    // yet", and entries pointing at a sub-category that no longer exists are left out.
    private function motherTinctureChart()
    {
        if (!Schema::hasTable('pricing_charts')) return collect();

        return DB::table('pricing_charts')
            ->join('category', 'pricing_charts.category_id', '=', 'category.id')
            ->join('sub_category', 'pricing_charts.sub_category_id', '=', 'sub_category.id')
            ->join('pack', 'pricing_charts.pack_id', '=', 'pack.id')
            ->where('category.category_name', MtMix::CATEGORY)
            ->where(function ($q) {
                $q->whereNull('pricing_charts.product_name_pattern')->orWhere('pricing_charts.product_name_pattern', '');
            })
            ->where('pricing_charts.price', '>', 0)
            ->orderBy('sub_category.id')
            ->orderBy('pricing_charts.id')
            ->get(['sub_category.sub_category_name', 'pack.pack_name', 'pricing_charts.price']);
    }

    public function billingProductOptions(Request $request) {
        try {
            // The billing / transfer / write-off pages ask for one brand at a time
            // (?brand_id=12, or ?brand_id=inhouse) so a store with thousands of stock rows
            // never ships the whole catalogue to the browser. No brand_id = everything (old behaviour).
            $brandId = $request->query('brand_id');
            $wantInhouse = $brandId === null || $brandId === '' || $brandId === 'inhouse';
            $wantRegular = $brandId === null || $brandId === '' || ($brandId !== 'inhouse' && ctype_digit((string) $brandId));

            // Regular store-assigned products
            $regular = !$wantRegular ? collect() : DB::table('purchase_request')
                ->join('product', 'purchase_request.product_id', '=', 'product.id')
                ->join('pack', 'purchase_request.pack_id', '=', 'pack.id')
                ->join('price', 'purchase_request.price_id', '=', 'price.id')
                ->join('category', 'product.category_id', '=', 'category.id')
                ->join('sub_category', 'product.sub_category_id', '=', 'sub_category.id')
                ->where('purchase_request.qty', '>', 0)
                ->where(function($q) {
                    $q->whereNull('purchase_request.exp_date')
                      ->orWhere('purchase_request.exp_date', '>', now()->toDateString());
                })
                ->when($brandId !== null && $brandId !== '', fn ($q) => $q->where('product.brand_id', (int) $brandId))
                ->select(
                    DB::raw("'regular' as type"),
                    'purchase_request.id as purchase_request_id',
                    'purchase_request.qty as avail_qty',
                    'product.id as product_id',
                    'product.product_name',
                    'product.gst',
                    'pack.id as pack_id',
                    'pack.pack_name',
                    'price.id as price_id',
                    'price.price_name',
                    'product.brand_id',
                    'category.category_name',
                    'sub_category.sub_category_name',
                    DB::raw('NULL as inhouse_product_id')
                )
                ->orderBy('product.product_name')
                ->orderBy('pack.pack_name')
                ->orderBy('price.price_name')
                ->get();

            // Inhouse products — no stock, flat price with the GST included in it
            $inhouseGst = InhouseTax::current()['gst'];
            $inhouse = !$wantInhouse ? collect() : DB::table('inhouse_product')
                ->join('category', 'inhouse_product.category_id', '=', 'category.id')
                ->join('sub_category', 'inhouse_product.sub_category_id', '=', 'sub_category.id')
                ->join('pack', 'inhouse_product.pack_id', '=', 'pack.id')
                ->where('inhouse_product.status', 1)
                ->select(
                    DB::raw("'inhouse' as type"),
                    DB::raw('NULL as purchase_request_id'),
                    DB::raw('NULL as avail_qty'),
                    DB::raw('NULL as product_id'),
                    'inhouse_product.product_name',
                    DB::raw((float) $inhouseGst . ' as gst'),
                    'pack.id as pack_id',
                    'pack.pack_name',
                    DB::raw('NULL as price_id'),
                    'inhouse_product.price as price_name',
                    DB::raw('NULL as brand_id'),
                    'category.id as category_id',
                    'category.category_name',
                    'sub_category.sub_category_name',
                    'inhouse_product.id as inhouse_product_id'
                )
                ->orderBy('inhouse_product.product_name')
                ->orderBy('inhouse_product.id')
                ->get();

            $data = $regular->concat($inhouse)->values();

            // MT-MIX is priced straight from Admin's Mother Tincture chart.
            $charts = $wantInhouse ? $this->motherTinctureChart() : collect();

            return response()->json(['status' => 200, 'data' => $data, 'charts' => $charts, 'inhouse_gst' => $inhouseGst], 200);
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function getStores(Request $request)
    {
        try {
            $storeMetaId = session('storeId');
            $localStore  = $storeMetaId ? DB::table('store')->where('store_meta_id', $storeMetaId)->first() : null;

            $query = DB::connection('remote_mysql')
                ->table('store')
                ->where('store_status', 1)
                ->select('id', 'name', 'store_address');

            if ($localStore) {
                $query->where('id', '!=', $localStore->id);
            }

            $stores = $query->orderBy('name')->get();

            return response()->json(['status' => 200, 'data' => $stores], 200);
        } catch (\Throwable $th) {
            return response()->json(['status' => 500, 'message' => $th->getMessage()], 500);
        }
    }
}
