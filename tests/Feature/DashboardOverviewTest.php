<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\Overview;
use App\Models\Category;
use App\Models\InventoryLevel;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_counts_active_products_transactions_and_paid_sales_from_database(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create();
        $unit = Unit::factory()->create();
        Product::factory()->for($category)->for($unit)->create(['name' => 'Barang aktif']);
        Product::factory()->for($category)->for($unit)->create(['name' => 'Barang nonaktif', 'is_active' => false]);
        Product::factory()->for($category)->for($unit)->create(['name' => 'Barang diarsipkan', 'deleted_at' => now()]);

        $this->createSale($user, 'INV-DASH-PAID', 175000, 'paid');
        $this->createSale($user, 'INV-DASH-UNPAID', 50000, 'unpaid');

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Total Barang')
            ->assertSee('Total Transaksi')
            ->assertSee('Semua transaksi tercatat')
            ->assertSee('Total Penjualan')
            ->assertSee('2')
            ->assertSee('Rp 175.000')
            ->assertDontSee('Rp 225.000');
    }

    public function test_dashboard_low_stock_matches_inventory_minimum_and_excludes_archived_products(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create();
        $unit = Unit::factory()->create();
        $lowStockProduct = Product::factory()->for($category)->for($unit)->create(['name' => 'Stok minimum', 'minimum_stock' => 5]);
        $archivedProduct = Product::factory()->for($category)->for($unit)->create(['name' => 'Produk arsip', 'minimum_stock' => 10, 'deleted_at' => now()]);

        InventoryLevel::query()->create(['product_id' => $lowStockProduct->id, 'inventory_type' => 'finished', 'quantity' => 5]);
        InventoryLevel::query()->create(['product_id' => $archivedProduct->id, 'inventory_type' => 'finished', 'quantity' => 1]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Stok Menipis')
            ->assertSee('Stok minimum')
            ->assertDontSee('Produk arsip')
            ->assertSee('5 / 5');
    }

    public function test_dashboard_sales_chart_uses_paid_sales_and_updates_for_each_period(): void
    {
        $user = User::factory()->create();
        $paidSale = $this->createSale($user, 'INV-DASH-CHART', 25000, 'paid', now('Asia/Jakarta')->subDays(6));
        $this->createSale($user, 'INV-DASH-CHART-UNPAID', 90000, 'unpaid', now('Asia/Jakarta')->subDays(2));

        Livewire::actingAs($user);

        Livewire::test(Overview::class)
            ->assertSet('salesPeriod', '7')
            ->assertSee('Grafik Penjualan')
            ->assertSee('Rp 25.000')
            ->set('salesPeriod', '30')
            ->assertSet('salesPeriod', '30')
            ->assertSee('Grafik penjualan 30 hari terakhir')
            ->set('salesPeriod', '365')
            ->assertSet('salesPeriod', '365')
            ->assertSee('Grafik penjualan 365 hari terakhir');

        $this->assertSame('paid', $paidSale->fresh()->payment_status);
    }

    public function test_dashboard_handles_empty_database_and_requires_authentication(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Belum ada produk')
            ->assertSee('Belum ada transaksi')
            ->assertSee('Rp 0')
            ->assertSee('Belum ada aktivitas.');
    }

    private function createSale(User $user, string $invoice, float $total, string $paymentStatus, mixed $createdAt = null): Sale
    {
        return Sale::query()->create([
            'invoice_number' => $invoice,
            'request_key' => (string) Str::uuid(),
            'user_id' => $user->id,
            'subtotal' => $total,
            'discount' => 0,
            'total' => $total,
            'payment_method' => 'cash',
            'amount_received' => $total,
            'change_amount' => 0,
            'payment_status' => $paymentStatus,
            'created_at' => $createdAt ?? now('Asia/Jakarta'),
        ]);
    }
}
