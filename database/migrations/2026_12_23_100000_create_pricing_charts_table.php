<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A read-only copy of Admin's inhouse pricing charts, replaced on every Sync In.
// The billing pages need the whole chart to price any sub-category and pack.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pricing_charts')) return;

        Schema::create('pricing_charts', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('sub_category_id')->nullable();
            $table->unsignedBigInteger('pack_id')->nullable();
            $table->string('product_name_pattern')->nullable();
            $table->decimal('price', 10, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_charts');
    }
};
