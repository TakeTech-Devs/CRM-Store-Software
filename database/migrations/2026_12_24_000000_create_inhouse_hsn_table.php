<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which HSN list entry inhouse medicines use, and from which billing date. Set on Admin and
     * replaced whole by Sync In; empty until then, when the built-in default applies.
     */
    public function up(): void
    {
        if (Schema::hasTable('inhouse_hsn')) return;

        Schema::create('inhouse_hsn', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary(); // Admin's id
            $table->unsignedBigInteger('tax_id');
            $table->date('applies_from');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inhouse_hsn');
    }
};
