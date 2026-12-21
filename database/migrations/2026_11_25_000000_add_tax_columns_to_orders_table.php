<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('subtotal')->default(0)->after('notes');
            $table->unsignedBigInteger('tax_amount')->default(0)->after('subtotal');
        });

        // Existing orders were priced without tax.
        DB::table('orders')->update(['subtotal' => DB::raw('total_amount')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['subtotal', 'tax_amount']);
        });
    }
};
