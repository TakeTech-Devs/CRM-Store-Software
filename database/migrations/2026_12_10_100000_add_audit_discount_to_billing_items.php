<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Audit discount" per bill line: a percentage recorded for internal audit. It never changes a price and
 * is never printed on the bill.
 */
return new class extends Migration
{
    private const TABLES = ['customer_product_billing', 'staff_product_billing'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'audit_discount')) {
                Schema::table($table, fn (Blueprint $t) => $t->decimal('audit_discount', 5, 2)->nullable()->after('discount'));
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'audit_discount')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('audit_discount'));
            }
        }
    }
};
