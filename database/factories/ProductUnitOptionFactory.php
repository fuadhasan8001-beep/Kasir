<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductUnitOption>
 */
class ProductUnitOptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'product_variant_id' => null,
            'variant_scope' => 'product',
            'unit_id' => Unit::factory(),
            'price' => fake()->numberBetween(1000, 100000),
            'stock' => fake()->numberBetween(0, 100),
        ];
    }
}
