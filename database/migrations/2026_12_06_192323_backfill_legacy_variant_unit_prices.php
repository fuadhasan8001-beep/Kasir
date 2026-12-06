<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('products')->select(['id', 'category_id', 'dimension_sets'])->orderBy('id')->chunkById(300, function ($products): void {
            foreach ($products as $product) {
                $productSets = json_decode((string) $product->dimension_sets, true);
                if (is_array($productSets)) {
                    $dimensionSets = array_map(fn (array $set, int $index): array => [
                        ...$set,
                        'id' => (string) ($set['id'] ?? 'product-'.$product->id.'-'.$index),
                    ], $productSets, array_keys($productSets));
                } else {
                    $categorySetsJson = DB::table('categories')->where('id', $product->category_id)->value('dimension_sets');
                    $categorySets = json_decode((string) $categorySetsJson, true) ?: [];
                    $dimensionSets = array_map(fn (array $set, int $index): array => [
                        ...$set,
                        'id' => (string) ($set['id'] ?? 'legacy-'.$index),
                    ], $categorySets, array_keys($categorySets));
                }

                foreach (DB::table('product_variants')->where('product_id', $product->id)->orderBy('id')->get() as $variant) {
                    $specifications = json_decode((string) $variant->specifications, true) ?: [];
                    $diameter = trim((string) ($specifications['diameter_besi'] ?? $specifications['diameter'] ?? ''));
                    $matchingSets = array_values(array_filter($dimensionSets, function (array $set) use ($diameter, $specifications): bool {
                        $setDiameter = trim((string) ($set['diameter'] ?? ''));
                        if ($setDiameter !== '') {
                            return $diameter !== '' && mb_strtolower($diameter) === mb_strtolower($setDiameter);
                        }

                        foreach (['shape' => ['bentuk', 'shape'], 'length' => ['panjang', 'length'], 'width' => ['lebar', 'width'], 'height' => ['tinggi', 'height']] as $field => $keys) {
                            $value = '';
                            foreach ($keys as $key) {
                                if (filled($specifications[$key] ?? null)) {
                                    $value = trim((string) $specifications[$key]);
                                    break;
                                }
                            }
                            if (mb_strtolower(trim((string) ($set[$field] ?? ''))) !== mb_strtolower($value)) {
                                return false;
                            }
                        }

                        return collect(['shape', 'length', 'width', 'height'])->contains(fn (string $field): bool => filled($set[$field] ?? null));
                    }));

                    foreach ($matchingSets as $set) {
                        $prices = collect($set['prices'] ?? [])->filter(fn (mixed $price): bool => is_numeric($price) && (float) $price > 0)->all();
                        if ($prices === [] && is_numeric($set['price'] ?? null) && (float) $set['price'] > 0) {
                            $prices[(string) ($set['price_unit'] ?? 'kg')] = $set['price'];
                        }

                        foreach ($prices as $abbreviation => $price) {
                            $unit = DB::table('units')->whereRaw('LOWER(abbreviation) = ?', [mb_strtolower((string) $abbreviation)])->first();
                            if ($unit === null) {
                                continue;
                            }

                            $optionQuery = DB::table('product_unit_options')
                                ->where('product_id', $product->id)
                                ->where('variant_scope', 'v:'.$variant->id)
                                ->where('unit_id', $unit->id);
                            $attributes = ['product_variant_id' => $variant->id, 'price' => $price, 'updated_at' => now()];

                            if ($optionQuery->exists()) {
                                $optionQuery->update($attributes);
                            } else {
                                DB::table('product_unit_options')->insert([
                                    'product_id' => $product->id,
                                    'product_variant_id' => $variant->id,
                                    'variant_scope' => 'v:'.$variant->id,
                                    'unit_id' => $unit->id,
                                    'price' => $price,
                                    'stock' => 0,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }
                        }
                    }
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Imported prices remain editable and cannot be distinguished from prices changed after migration.
    }
};
