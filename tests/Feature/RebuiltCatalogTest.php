<?php

namespace Tests\Feature;

use App\Livewire\Products\ManageProducts;
use App\Livewire\Sales\PointOfSale;
use App\Livewire\Units\ManageUnits;
use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\ProductVariant;
use App\Models\SaleItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RebuiltCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_a_product_with_diameter_and_independent_stock_units(): void
    {
        $user = User::factory()->create();
        $kilogram = Unit::factory()->create(['name' => 'Kilogram', 'abbreviation' => 'kg']);
        $pieces = Unit::factory()->create(['name' => 'Pieces', 'abbreviation' => 'pcs']);
        Livewire::actingAs($user);

        Livewire::test(ManageProducts::class)
            ->call('create')
            ->set('name', 'Begel')
            ->set('brandName', 'Baja Jaya')
            ->set('shape', 'Persegi')
            ->set('diameter', '8 mm')
            ->call('addProductOption')
            ->set('productOptions.0.unit_id', $kilogram->id)
            ->set('productOptions.0.price', '15000')
            ->set('productOptions.0.stock', '100')
            ->call('addProductOption')
            ->set('productOptions.1.unit_id', $pieces->id)
            ->set('productOptions.1.price', '2500')
            ->set('productOptions.1.stock', '500')
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::query()->where('name', 'Begel')->firstOrFail();

        $this->assertSame('barang-tanpa-kategori', $product->category->slug);
        $this->assertSame('Persegi', $product->shape);
        $this->assertSame('8 mm', $product->diameter);
        $this->assertDatabaseHas('product_unit_options', ['product_id' => $product->id, 'product_variant_id' => null, 'unit_id' => $kilogram->id, 'price' => 15000, 'stock' => 100]);
        $this->assertDatabaseHas('product_unit_options', ['product_id' => $product->id, 'product_variant_id' => null, 'unit_id' => $pieces->id, 'price' => 2500, 'stock' => 500]);
    }

    public function test_cashier_checkout_uses_latest_price_and_reduces_only_the_selected_unit_stock(): void
    {
        $cashier = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Begel']);
        $unit = Unit::factory()->create(['name' => 'Pieces', 'abbreviation' => 'pcs']);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '10 × 15 cm',
            'diameter' => '8 mm',
            'specifications' => ['diameter' => '8 mm'],
            'selling_price' => 1000,
            'is_active' => true,
        ]);
        $option = ProductUnitOption::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'variant_scope' => 'v:'.$variant->id,
            'unit_id' => $unit->id,
            'price' => 2000,
            'stock' => 10,
        ]);
        Livewire::actingAs($cashier);

        $component = Livewire::test(PointOfSale::class)
            ->call('addProduct', $product->id)
            ->call('selectVariant', $variant->id)
            ->call('selectUnitOption', $option->id)
            ->set('quantity', '2')
            ->call('addItem')
            ->assertHasNoErrors();
        $option->update(['price' => 2500]);

        $component->call('startCheckout')
            ->set('paymentAmountReceived', '5000')
            ->call('checkout')
            ->assertHasNoErrors();

        $this->assertEquals(8, (float) $option->fresh()->stock);
        $saleItem = SaleItem::query()->firstOrFail();
        $this->assertSame($variant->id, $saleItem->product_variant_id);
        $this->assertSame($unit->id, $saleItem->unit_id);
        $this->assertSame('Begel', $saleItem->product_name);
        $this->assertEquals(2500, (float) $saleItem->unit_price);
        $this->assertEquals(5000, (float) $saleItem->line_total);
    }

    public function test_unit_cannot_be_deleted_while_a_product_price_or_stock_uses_it(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        ProductUnitOption::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);
        Livewire::actingAs($user);

        Livewire::test(ManageUnits::class)
            ->call('delete', $unit)
            ->assertSee('Satuan tidak dapat dihapus karena masih terhubung dengan data barang.');

        $this->assertDatabaseHas('units', ['id' => $unit->id]);
    }

    public function test_product_detail_shows_price_and_stock_read_only_per_unit(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create(['name' => 'Kilogram', 'abbreviation' => 'kg']);
        ProductUnitOption::factory()->create([
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'price' => 1000,
            'stock' => 10,
        ]);
        $pieces = Unit::factory()->create(['name' => 'Pieces', 'abbreviation' => 'pcs']);
        ProductUnitOption::factory()->create(['product_id' => $product->id, 'unit_id' => $pieces->id, 'price' => 2500, 'stock' => 70]);
        Livewire::actingAs($user);

        Livewire::test(ManageProducts::class)
            ->call('viewDetails', $product)
            ->assertSee('Satuan')->assertSee('Harga')->assertSee('Stok')
            ->assertSee('Rp 1.000')->assertSee('10 Kilogram')
            ->assertSee('Rp 2.500')->assertSee('70 Pieces')
            ->assertDontSee('saveUnitOption')->assertDontSee('Tambah stok');
    }

    public function test_canceling_or_saving_product_edit_returns_to_the_same_detail(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Besi Detail']);
        $unit = Unit::factory()->create(['name' => 'Kilogram', 'abbreviation' => 'kg']);
        $option = ProductUnitOption::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'price' => 1000, 'stock' => 10]);
        Livewire::actingAs($user);

        $component = Livewire::test(ManageProducts::class)
            ->call('viewDetails', $product)
            ->call('edit', $product)
            ->assertSet('showForm', true)
            ->call('cancel')
            ->assertSet('showForm', false)
            ->assertSee('DETAIL BARANG')
            ->assertSee('Besi Detail')
            ->call('edit', $product)
            ->set('name', 'Besi Detail Baru')
            ->set('productOptions.0.price', '4500')
            ->set('productOptions.0.stock', '12.5')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('DETAIL BARANG')
            ->assertSee('Besi Detail Baru')
            ->assertSee('12,5 Kilogram');

        $this->assertSame($product->id, $component->get('detailsProductId'));
        $this->assertDatabaseHas('product_unit_options', ['id' => $option->id, 'price' => 4500, 'stock' => 12.5]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'unit_id' => $unit->id, 'quantity' => 2.5, 'balance_after' => 12.5]);
    }
}
