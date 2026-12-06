<?php

namespace Tests\Feature;

use App\Livewire\Products\ManageProducts;
use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ManageProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_upload_a_product_photo_from_the_product_form(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $photo = UploadedFile::fake()->image('steel-product.png');
        Unit::factory()->create();
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('create')->set('name', 'Besi Lonjoran')->set('photo', $photo)->call('save')->assertHasNoErrors();

        $product = Product::query()->where('name', 'Besi Lonjoran')->firstOrFail();
        $this->assertNotNull($product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
        $this->assertSame('barang-tanpa-kategori', $product->category->slug);
    }

    public function test_admin_can_remove_an_existing_product_photo(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $photoPath = UploadedFile::fake()->image('existing-product.png')->store('products', 'public');
        $product = Product::factory()->create(['image_path' => $photoPath]);
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('edit', $product)->call('removeCurrentPhoto')->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'image_path' => null]);
        Storage::disk('public')->assertMissing($photoPath);
    }

    public function test_admin_can_replace_an_existing_product_photo(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create();
        $oldPhotoPath = UploadedFile::fake()->image('old-product.png')->store('products', 'public');
        $product = Product::factory()->create(['image_path' => $oldPhotoPath]);
        $newPhoto = UploadedFile::fake()->image('new-product.png');
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('edit', $product)->set('photo', $newPhoto)->call('save')->assertHasNoErrors();

        $updatedProduct = $product->fresh();
        $this->assertNotSame($oldPhotoPath, $updatedProduct->image_path);
        Storage::disk('public')->assertMissing($oldPhotoPath);
        Storage::disk('public')->assertExists($updatedProduct->image_path);
    }

    public function test_admin_stock_edit_updates_the_unit_balance_and_records_adjustment(): void
    {
        $admin = User::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $option = ProductUnitOption::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'stock' => 10]);
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('edit', $product)->set('productOptions.0.stock', '7.5')->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('product_unit_options', ['id' => $option->id, 'stock' => 7.5]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'user_id' => $admin->id,
            'movement_type' => 'adjustment',
            'quantity' => -2.5,
            'balance_after' => 7.5,
        ]);
    }

    public function test_editing_other_product_fields_does_not_reset_a_newer_unit_stock_balance(): void
    {
        $admin = User::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $option = ProductUnitOption::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'stock' => 10]);
        Livewire::actingAs($admin);

        $component = Livewire::test(ManageProducts::class)->call('edit', $product)
            ->assertSet('initialStocks.'.$option->id, '10.000')
            ->assertSet('productOptions.0.id', $option->id);
        $option->update(['stock' => 8]);
        $this->assertDatabaseHas('product_unit_options', ['id' => $option->id, 'stock' => 8]);
        $component->set('name', 'Nama diperbarui')->assertSet('editedStockOptionIds', [])->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('product_unit_options', ['id' => $option->id, 'stock' => 8]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_product_details_show_current_stock_by_unit_without_variation_or_history_sections(): void
    {
        $admin = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Besi Detail']);
        $unit = Unit::factory()->create(['name' => 'Kilogram', 'abbreviation' => 'kg']);
        ProductUnitOption::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id, 'price' => 450000, 'stock' => 5]);
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)->call('viewDetails', $product)->assertSee('DETAIL BARANG')
            ->assertSee('Besi Detail')->assertSee('Stok')->assertSee('5 Kilogram')
            ->assertSee('Rp 450.000')->assertSee('Harga')->assertDontSee('Riwayat stok')->assertDontSee('Daftar variasi ukuran');
    }

    public function test_product_option_price_and_stock_use_compact_localized_values_in_the_edit_form(): void
    {
        $admin = User::factory()->create();
        $product = Product::factory()->create();
        $unit = Unit::factory()->create(['name' => 'Kilogram', 'abbreviation' => 'kg']);
        $option = ProductUnitOption::factory()->create([
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'price' => 20000,
            'stock' => 800,
        ]);
        Livewire::actingAs($admin);

        Livewire::test(ManageProducts::class)
            ->call('edit', $product)
            ->assertSet('productOptions.0.price', '20.000')
            ->assertSet('productOptions.0.stock', '800')
            ->set('productOptions.0.price', '20.000')
            ->set('productOptions.0.stock', '800')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('product_unit_options', [
            'id' => $option->id,
            'price' => 20000,
            'stock' => 800,
        ]);
    }
}
