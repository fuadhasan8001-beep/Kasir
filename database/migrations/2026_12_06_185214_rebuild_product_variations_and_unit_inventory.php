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
        Schema::table('products', function (Blueprint $table): void {
            $table->string('length', 80)->nullable();
            $table->string('height', 80)->nullable();
            $table->string('width', 80)->nullable();
            $table->string('shape', 100)->nullable();
            $table->string('type', 100)->nullable();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropForeign(['category_id']);
            $table->unsignedBigInteger('category_id')->nullable()->change();
            $table->foreign('category_id')->references('id')->on('categories')->nullOnDelete();
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->string('name', 180)->nullable();
            $table->string('diameter', 80)->nullable();
            $table->string('length', 80)->nullable();
            $table->string('height', 80)->nullable();
            $table->string('width', 80)->nullable();
            $table->string('shape', 100)->nullable();
            $table->string('type', 100)->nullable();
        });

        Schema::create('product_unit_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->string('variant_scope', 32)->default('product');
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('price', 15, 2)->nullable();
            $table->decimal('stock', 15, 3)->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'variant_scope', 'unit_id'], 'product_unit_options_unique');
            $table->index(['product_variant_id', 'unit_id']);
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->after('product_variant_id')->constrained('units')->nullOnDelete();
        });

        DB::table('products')->orderBy('id')->chunkById(500, function ($products): void {
            foreach ($products as $product) {
                $stock = DB::table('inventory_levels')->where('product_id', $product->id)->where('inventory_type', 'finished')->value('quantity') ?? 0;
                DB::table('product_unit_options')->insertOrIgnore([
                    'product_id' => $product->id,
                    'product_variant_id' => null,
                    'variant_scope' => 'product',
                    'unit_id' => $product->unit_id,
                    'price' => $product->selling_price,
                    'stock' => $stock,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach (DB::table('product_variants')->where('product_id', $product->id)->orderBy('id')->get() as $variant) {
                    DB::table('product_unit_options')->insertOrIgnore([
                        'product_id' => $product->id,
                        'product_variant_id' => $variant->id,
                        'variant_scope' => 'v:'.$variant->id,
                        'unit_id' => $product->unit_id,
                        'price' => $variant->selling_price,
                        'stock' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropConstrainedForeignId('product_variant_id');
        });

        Schema::dropIfExists('product_unit_options');

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn(['name', 'diameter', 'length', 'height', 'width', 'shape', 'type']);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropForeign(['category_id']);
            $table->unsignedBigInteger('category_id')->nullable(false)->change();
            $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
            $table->dropColumn(['length', 'height', 'width', 'shape', 'type']);
        });
    }
};
