<?php

namespace Tests\Feature;

use App\Livewire\Products\ManageProducts;
use App\Livewire\Units\ManageUnits;
use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_product_with_optional_details_and_multiple_unit_options(): void
    {
        $admin = User::factory()->create();
        $unit = Unit::factory()->create(['name' => 'Kilogram', 'abbreviation' => 'kg']);
        $pieces = Unit::factory()->create(['name' => 'Pieces', 'abbreviation' => 'pcs']);
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('create')->set('name', 'Cakar Ayam 80 cm')
            ->set('brandName', 'Baja Jaya')->set('length', '80 cm')->set('shape', 'Persegi')
            ->call('addProductOption')->set('productOptions.0.unit_id', $unit->id)->set('productOptions.0.price', '15000')->set('productOptions.0.stock', '100')
            ->call('addProductOption')->set('productOptions.1.unit_id', $pieces->id)->set('productOptions.1.price', '2500')->set('productOptions.1.stock', '500')
            ->call('save')->assertHasNoErrors();

        $product = Product::query()->where('name', 'Cakar Ayam 80 cm')->firstOrFail();
        $this->assertSame('80 cm', $product->length);
        $this->assertDatabaseHas('product_unit_options', ['product_id' => $product->id, 'unit_id' => $unit->id, 'price' => 15000, 'stock' => 100]);
        $this->assertDatabaseHas('product_unit_options', ['product_id' => $product->id, 'unit_id' => $pieces->id, 'price' => 2500, 'stock' => 500]);
    }

    public function test_product_without_variations_and_optional_specifications_can_be_saved(): void
    {
        $admin = User::factory()->create();
        Unit::factory()->create();
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('create')->set('name', 'Kawat Bendrat')->call('save')->assertHasNoErrors();

        $product = Product::query()->where('name', 'Kawat Bendrat')->firstOrFail();
        $this->assertSame(0, $product->variants()->count());
        $this->assertNull($product->length);
        $this->assertNull($product->image_path);
    }

    public function test_admin_can_save_a_product_with_diameter_without_size_variations(): void
    {
        $admin = User::factory()->create();
        Unit::factory()->create();
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('create')->set('name', 'Begel')
            ->set('shape', 'Persegi')->set('diameter', '8 mm')->assertDontSee('Variasi ukuran')
            ->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('products', ['name' => 'Begel', 'shape' => 'Persegi', 'diameter' => '8 mm']);
    }

    public function test_admin_can_configure_independent_prices_and_stock_for_a_product_variant(): void
    {
        $admin = User::factory()->create();
        $kilogram = Unit::factory()->create(['name' => 'Kilogram', 'abbreviation' => 'kg']);
        $pieces = Unit::factory()->create(['name' => 'Pieces', 'abbreviation' => 'pcs']);
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('create')->set('name', 'Begel')
            ->call('addVariant')->set('variants.0.name', '10 × 15 cm')
            ->call('addVariantOption', 0)->set('variants.0.options.0.unit_id', $kilogram->id)->set('variants.0.options.0.price', '15000')->set('variants.0.options.0.stock', '100')
            ->call('addVariantOption', 0)->set('variants.0.options.1.unit_id', $pieces->id)->set('variants.0.options.1.price', '2500')->set('variants.0.options.1.stock', '500')
            ->call('save')->assertHasNoErrors();

        $variant = ProductVariant::query()->where('name', '10 × 15 cm')->firstOrFail();
        $this->assertDatabaseHas('product_unit_options', ['product_variant_id' => $variant->id, 'unit_id' => $kilogram->id, 'price' => 15000, 'stock' => 100]);
        $this->assertDatabaseHas('product_unit_options', ['product_variant_id' => $variant->id, 'unit_id' => $pieces->id, 'price' => 2500, 'stock' => 500]);
    }

    public function test_admin_can_create_units_but_a_unit_in_use_cannot_be_deleted(): void
    {
        $admin = User::factory()->create();
        Livewire::actingAs($admin);

        Livewire::test(ManageUnits::class)->set('name', 'Kilogram')->call('save')->assertHasNoErrors();
        $unit = Unit::query()->where('name', 'Kilogram')->firstOrFail();
        $this->assertSame('kilogram', $unit->abbreviation);
        $this->assertSame(0, $unit->decimal_places);
        $product = Product::factory()->create();
        ProductUnitOption::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

        Livewire::test(ManageUnits::class)->call('delete', $unit)->assertSee('Satuan tidak dapat dihapus');
        $this->assertDatabaseHas('units', ['id' => $unit->id, 'is_active' => 1]);
    }

    public function test_catalog_routes_show_the_rebuilt_product_page_without_a_category_menu(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get(route('products.index'))->assertOk()->assertSee('Data Barang')->assertSee('Daftar satuan')
            ->assertDontSee('Singkatan')->assertDontSee('Jumlah angka desimal')->assertDontSee('Presisi');
        $this->get(route('categories.index'))->assertRedirect(route('products.index'));

        Livewire::actingAs($admin);
        Livewire::test(ManageProducts::class)->call('create')->assertSet('showForm', true);
    }
}
