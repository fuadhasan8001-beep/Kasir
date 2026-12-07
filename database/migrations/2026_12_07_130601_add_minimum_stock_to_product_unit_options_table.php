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
        Schema::table('product_unit_options', function (Blueprint $table) {
            $table->decimal('minimum_stock', 15, 3)->default(0)->after('stock');
        });

        DB::table('products')->select(['id', 'unit_id', 'minimum_stock'])->orderBy('id')->chunkById(500, function ($products): void {
            foreach ($products as $product) {
                DB::table('product_unit_options')
                    ->where('product_id', $product->id)
                    ->whereNull('product_variant_id')
                    ->where('unit_id', $product->unit_id)
                    ->update(['minimum_stock' => $product->minimum_stock]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_unit_options', function (Blueprint $table) {
            $table->dropColumn('minimum_stock');
        });
    }
};
