<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the columns the store panel filters, joins and sorts on, so screens stay fast
 * as billing history and stock grow (tens of thousands of products / batches, years of bills).
 *
 * (Bill lines are joined by cb_id, which already has an index. `productId` is stored as text, so an index on it
 * would not be used by the numeric joins the reports do, and is deliberately left out.)
 *
 * Safe to run on every store, any number of times:
 *  - an index is only created if its table + columns exist and an index with that name does not;
 *  - one index failing never stops the others (or the rest of the update).
 */
return new class extends Migration
{
    /** [table => [index name => columns]] */
    private function indexes(): array
    {
        return [
            // Bills: every report, list and the dashboard filter by date; lists search by invoice / phone / doctor.
            'customer_billing' => [
                'idx_cb_billing_date'    => ['billing_date'],
                'idx_cb_store_date'      => ['store_id', 'billing_date'],
                'idx_cb_invoice'         => ['invoiceNo'],
                'idx_cb_doctor'          => ['doctor_name'],
                'idx_cb_phone'           => ['customer_phone'],
            ],
            'staff_billing' => [
                'idx_sb_billing_date'    => ['billing_date'],
                'idx_sb_store_date'      => ['store_id', 'billing_date'],
                'idx_sb_invoice'         => ['invoiceNo'],
                'idx_sb_doctor'          => ['doctor_name'],
                'idx_sb_phone'           => ['staff_phone'],
            ],
            // Stock: billing pickers, Stock / Expired reports, zero-stock count, Sync In matching.
            'purchase_request' => [
                'idx_pr_product_qty_exp' => ['product_id', 'qty', 'exp_date'],
                'idx_pr_qty_exp'         => ['qty', 'exp_date'],
                'idx_pr_sync_match'      => ['store_assign_id', 'product_id', 'pack_id', 'price_id', 'exp_date'],
            ],
            'product' => [
                'idx_product_brand_name' => ['brand_id', 'product_name'],
                'idx_product_name'       => ['product_name'],
            ],
            // Returns: shown against their bill, counted by day, searched by number.
            'credit_note_customer' => [
                'idx_cnc_source_bill'    => ['source_bill_id'],
                'idx_cnc_store_date'     => ['store_id', 'return_date'],
                'idx_cnc_phone_status'   => ['customer_phone', 'status'],
            ],
            'credit_note_staff' => [
                'idx_cns_source_bill'    => ['source_bill_id'],
                'idx_cns_store_date'     => ['store_id', 'return_date'],
                'idx_cns_phone_status'   => ['staff_phone', 'status'],
            ],
            'stock_transfer' => [
                'idx_st_date'            => ['transfer_date'],
            ],
            'stock_writeoff' => [
                'idx_sw_date'            => ['writeoff_date'],
            ],
            // Sync In reads the newest updated_at of each table.
            'brand'        => ['idx_brand_updated'    => ['updated_at']],
            'category'     => ['idx_category_updated' => ['updated_at']],
            'sub_category' => ['idx_subcat_updated'   => ['updated_at']],
            'pack'         => ['idx_pack_updated'     => ['updated_at']],
            'price'        => ['idx_price_updated'    => ['updated_at']],
            'supplier'     => ['idx_supplier_updated' => ['updated_at']],
        ];
    }

    public function up(): void
    {
        foreach ($this->indexes() as $table => $definitions) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($definitions as $name => $columns) {
                try {
                    if (!Schema::hasColumns($table, $columns) || Schema::hasIndex($table, $name)) {
                        continue;
                    }

                    Schema::table($table, function (Blueprint $t) use ($columns, $name) {
                        $t->index($columns, $name);
                    });
                } catch (\Throwable $e) {
                    // Never block an update because one index could not be built.
                    report($e);
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes() as $table => $definitions) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach (array_keys($definitions) as $name) {
                try {
                    if (Schema::hasIndex($table, $name)) {
                        Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
    }
};
