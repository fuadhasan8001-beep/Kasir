<?php

namespace Tests\Feature;

use App\Livewire\Sales\PointOfSale;
use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\ProductVariant;
use App\Models\SaleItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CashierCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_card_adds_a_regular_product_to_the_cart(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Besi Polos', 10000, 4);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)
            ->call('addProduct', $product->id)
            ->call('selectUnitOption', $option->id)
            ->set('quantity', '1')
            ->call('addItem')
            ->assertHasNoErrors()
            ->assertSet('showProductDetails', false)
            ->assertCount('cart', 1)
            ->assertSet('cart.0.product_id', $product->id)
            ->assertSet('cart.0.line_total', 10000.0)
            ->assertDispatched('purchase-added');
    }

    public function test_pesan_starts_checkout_while_the_cart_button_only_adds_the_item(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Besi Langsung', 15000, 5);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)
            ->call('addProduct', $product->id)
            ->call('selectUnitOption', $option->id)
            ->set('quantity', '2')
            ->call('orderNow')
            ->assertHasNoErrors()
            ->assertSet('showConfirmation', true)
            ->assertCount('cart', 1)
            ->assertDispatched('purchase-added');
    }

    public function test_cart_route_restores_the_products_selected_from_the_catalog(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Besi Ulir', 10000, 5);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)
            ->call('addProduct', $product->id)
            ->call('selectUnitOption', $option->id)
            ->set('quantity', '2')
            ->call('addItem')
            ->assertHasNoErrors();

        $this->get(route('kasir.cart'))->assertOk()->assertSee('Keranjang')->assertSee($product->name)->assertSee('20.000');
    }

    public function test_identical_products_remain_independent_cart_lines_that_can_be_changed(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Plat Besi', 10000, 8);
        Livewire::actingAs($user);

        $component = Livewire::test(PointOfSale::class)
            ->call('addProduct', $product->id)->call('selectUnitOption', $option->id)->set('quantity', '2')->call('addItem')
            ->call('addProduct', $product->id)->call('selectUnitOption', $option->id)->set('quantity', '3')->call('addItem')
            ->assertHasNoErrors()->assertCount('cart', 2);

        $key = $component->get('cart.0.key');
        $component->call('updateQuantity', $key, '1')->assertSet('cart.0.quantity', 1.0)->assertSet('cart.0.line_total', 10000.0)
            ->call('startCheckout')->set('amountReceived', '40000')->call('checkout')->assertHasNoErrors();
        $this->assertEquals(4, (float) $option->fresh()->stock);
    }

    public function test_products_with_different_variants_remain_separate_cart_items(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Besi Siku']);
        $unit = Unit::factory()->create(['name' => 'Pieces', 'abbreviation' => 'pcs']);
        $variants = collect(['20 × 20 mm', '30 × 30 mm'])->map(function (string $name) use ($product, $unit): array {
            $variant = ProductVariant::create(['product_id' => $product->id, 'name' => $name, 'specifications' => [], 'selling_price' => 9000, 'is_active' => true]);
            $option = ProductUnitOption::factory()->create(['product_id' => $product->id, 'product_variant_id' => $variant->id, 'variant_scope' => 'v:'.$variant->id, 'unit_id' => $unit->id, 'price' => 9000, 'stock' => 5]);

            return [$variant, $option];
        });
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)
            ->call('addProduct', $product->id)->call('selectVariant', $variants[0][0]->id)->call('selectUnitOption', $variants[0][1]->id)->call('addItem')
            ->call('addProduct', $product->id)->call('selectVariant', $variants[1][0]->id)->call('selectUnitOption', $variants[1][1]->id)->call('addItem')
            ->assertHasNoErrors()->assertCount('cart', 2)
            ->assertSet('cart.0.variant_name', '20 × 20 mm')
            ->assertSet('cart.1.variant_name', '30 × 30 mm');
    }

    public function test_catalog_hides_price_until_a_product_is_opened(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Kawat Bendrat', 12500, 5);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)->assertSee($product->name)->assertDontSee('12.500')
            ->call('addProduct', $product->id)->assertSee('12.500')
            ->call('selectUnitOption', $option->id)->assertSee('Pesan')->assertSee('Masukkan ke keranjang')->assertSee('purchase-success-toast')
            ->set('quantity', '1')->assertSee('12.500');
    }

    public function test_cashier_product_detail_shows_complete_specifications_in_length_width_height_order(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Besi Detail Kasir',
            'length' => '8 m',
            'width' => '2 m',
            'height' => '3 m',
            'shape' => 'Kotak',
            'diameter' => '8 mm',
            'type' => 'Besi',
        ]);
        Unit::factory()->create();
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)
            ->call('addProduct', $product->id)
            ->assertSeeInOrder(['Data barang', 'Panjang', '8 m', 'Lebar', '2 m', 'Tinggi', '3 m', 'Bentuk', 'Kotak', 'Diameter', '8 mm', 'Tipe', 'Besi']);
    }

    public function test_cashier_can_pick_an_admin_created_variant_without_category_options(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Begel']);
        $unit = Unit::factory()->create(['name' => 'Kilogram', 'abbreviation' => 'kg']);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => '10 × 15 cm', 'diameter' => '8 mm', 'specifications' => [], 'selling_price' => 15000, 'is_active' => true]);
        $option = ProductUnitOption::factory()->create(['product_id' => $product->id, 'product_variant_id' => $variant->id, 'variant_scope' => 'v:'.$variant->id, 'unit_id' => $unit->id, 'price' => 15000, 'stock' => 12]);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)->call('addProduct', $product->id)->assertSet('variantId', null)
            ->call('selectVariant', $variant->id)->call('selectUnitOption', $option->id)->set('quantity', '2')->call('addItem')
            ->assertHasNoErrors()->assertSet('cart.0.specifications', ['Ukuran' => '10 × 15 cm', 'Diameter' => '8 mm']);
    }

    public function test_product_with_variants_requires_a_variant_and_a_priced_unit_before_adding(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => '40 × 40 cm', 'specifications' => [], 'selling_price' => 1, 'is_active' => true]);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)->call('addProduct', $product->id)->set('quantity', '1')->call('addItem')->assertHasErrors('variantId')
            ->call('selectVariant', $variant->id)->call('addItem')->assertHasErrors('unitOptionId');
    }

    public function test_cashier_quantity_changes_update_the_cart_total(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Cakar Ayam', 25000, 10);
        Livewire::actingAs($user);

        $component = Livewire::test(PointOfSale::class)->call('addProduct', $product->id)->call('selectUnitOption', $option->id)
            ->set('quantity', '1')->call('addItem')->assertHasNoErrors();
        $component->call('updateQuantity', $component->get('cart.0.key'), '3')->assertSet('cart.0.line_total', 75000.0);
    }

    public function test_insufficient_cash_does_not_save_the_sale_or_reduce_stock(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Besi Beton', 10000, 5);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)->call('addProduct', $product->id)->call('selectUnitOption', $option->id)
            ->set('quantity', '1')->call('addItem')->call('startCheckout')->set('amountReceived', '9999')->call('checkout')->assertHasErrors('amountReceived');

        $this->assertDatabaseCount('sales', 0);
        $this->assertEquals(5, (float) $option->fresh()->stock);
    }

    public function test_cashier_records_sale_and_decrements_only_selected_unit_stock(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Besi Hollow', 10000, 5);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)->call('addProduct', $product->id)->call('selectUnitOption', $option->id)
            ->set('quantity', '2')->call('addItem')->call('startCheckout')->set('amountReceived', '25000')->call('checkout')
            ->assertHasNoErrors()->assertSet('completedReceipt.total', 20000.0)->assertSee('Cetak struk');

        $this->assertDatabaseHas('sales', ['user_id' => $user->id, 'total' => 20000, 'payment_method' => 'cash', 'amount_received' => 25000, 'change_amount' => 5000, 'payment_status' => 'paid']);
        $this->assertEquals(3, (float) $option->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'unit_id' => $option->unit_id, 'movement_type' => 'sale', 'quantity' => -2]);
        $this->assertDatabaseCount('sales', 1);
    }

    public function test_cashier_uses_price_current_at_checkout_and_keeps_the_price_snapshot(): void
    {
        $user = User::factory()->create();
        [$product, $option] = $this->productWithOption('Besi CNP', 10000, 10);
        Livewire::actingAs($user);

        $component = Livewire::test(PointOfSale::class)->call('addProduct', $product->id)->call('selectUnitOption', $option->id)
            ->set('quantity', '2')->call('addItem')->assertHasNoErrors();
        $option->update(['price' => 12000]);
        $component->call('startCheckout')->set('amountReceived', '24000')->call('checkout')->assertHasNoErrors()->assertSet('completedReceipt.total', 24000.0);

        $this->assertEquals(12000, (float) SaleItem::query()->firstOrFail()->unit_price);
    }

    public function test_cashier_uses_configured_price_for_the_selected_standard_variant(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Besi Siku']);
        $unit = Unit::factory()->create(['name' => 'Pieces', 'abbreviation' => 'pcs']);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => '30 × 30 mm', 'specifications' => [], 'selling_price' => 15000, 'is_active' => true]);
        $option = ProductUnitOption::factory()->create(['product_id' => $product->id, 'product_variant_id' => $variant->id, 'variant_scope' => 'v:'.$variant->id, 'unit_id' => $unit->id, 'price' => 15000, 'stock' => 5]);
        Livewire::actingAs($user);

        Livewire::test(PointOfSale::class)->call('addProduct', $product->id)->call('selectVariant', $variant->id)->call('selectUnitOption', $option->id)
            ->set('quantity', '2')->call('addItem')->assertHasNoErrors()->set('cart.0.unit_price', 1)->set('cart.0.line_total', 2)
            ->call('startCheckout')->set('amountReceived', '30000')->call('checkout')->assertHasNoErrors()->assertSet('completedReceipt.total', 30000.0);

        $this->assertDatabaseHas('sale_items', ['product_id' => $product->id, 'product_variant_id' => $variant->id, 'unit_price' => 15000, 'line_total' => 30000]);
    }

    /** @return array{Product, ProductUnitOption} */
    private function productWithOption(string $name, int $price, float $stock): array
    {
        $product = Product::factory()->create(['name' => $name]);
        $unit = Unit::factory()->create(['name' => 'Pieces '.$name, 'abbreviation' => substr(md5($name), 0, 6)]);
        $option = ProductUnitOption::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'price' => $price, 'stock' => $stock]);

        return [$product, $option];
    }
}
