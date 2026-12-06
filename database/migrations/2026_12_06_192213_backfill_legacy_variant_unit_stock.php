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
        DB::table('products')->select(['id', 'category_id', 'unit_id', 'dimension_sets', 'dimension_stocks'])->orderBy('id')->chunkById(300, function ($products): void {
            foreach ($products as $product) {
                $stockByDimension = json_decode((string) $product->dimension_stocks, true) ?: [];
                if ($stockByDimension === []) {
                    continue;
                }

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

                        $hasSize = collect(['shape', 'length', 'width', 'height'])->contains(fn (string $field): bool => filled($set[$field] ?? null));
                        if (! $hasSize) {
                            return false;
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

                        return true;
                    }));

                    foreach ($matchingSets as $set) {
                        $dimensionKey = filled($set['diameter'] ?? null)
                            ? sha1(json_encode(['dimension_set_id' => (string) $set['id']], JSON_THROW_ON_ERROR))
                            : sha1(json_encode(collect(['shape', 'length', 'width', 'height'])
                                ->mapWithKeys(fn (string $field): array => [$field => mb_strtolower(trim((string) ($set[$field] ?? '')))])
                                ->all(), JSON_THROW_ON_ERROR));
                        if (! is_numeric($stockByDimension[$dimensionKey] ?? null)) {
                            continue;
                        }

                        DB::table('product_unit_options')
                            ->where('product_id', $product->id)
                            ->where('product_variant_id', $variant->id)
                            ->where('unit_id', $product->unit_id)
                            ->update(['stock' => max(0, (float) $stockByDimension[$dimensionKey]), 'updated_at' => now()]);
                        break;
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
        // Backfilled balances remain editable and cannot be safely distinguished from later stock changes.
    }
};
