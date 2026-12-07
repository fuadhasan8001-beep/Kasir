<?php

namespace Tests\Feature;

use App\Livewire\Sales\TransactionHistory;
use App\Models\CustomOrder;
use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class TransactionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_uses_database_values_and_invoice_search_updates_the_results(): void
    {
        $user = User::factory()->create();
        $this->createSale($user, 'INV-HISTORY-PAID', 25000, 'paid');
        $this->createSale($user, 'INV-HISTORY-UNPAID', 20000, 'unpaid');
        Livewire::actingAs($user);

        Livewire::test(TransactionHistory::class)
            ->assertSee('1')
            ->assertSee('Rp 25.000')
            ->set('search', 'INV-HISTORY-PAID')
            ->assertSee('INV-HISTORY-PAID')
            ->assertDontSee('INV-HISTORY-UNPAID')
            ->assertSee('Rp 25.000');
    }

    public function test_date_and_status_filters_show_only_matching_transactions(): void
    {
        $user = User::factory()->create();
        $this->createSale($user, 'INV-HISTORY-DATE-PAID', 10000, 'paid', '2026-01-15 10:00:00');
        $this->createSale($user, 'INV-HISTORY-DATE-UNPAID', 20000, 'unpaid', '2026-01-15 11:00:00');
        $this->createSale($user, 'INV-HISTORY-OTHER-DATE', 30000, 'paid', '2026-01-16 10:00:00');
        Livewire::actingAs($user);

        Livewire::test(TransactionHistory::class)
            ->assertSee('INV-HISTORY-DATE-PAID')
            ->set('transactionDate', '2026-01-15')
            ->assertSet('transactionDate', '2026-01-15')
            ->assertHasNoErrors()
            ->assertSee('INV-HISTORY-DATE-PAID')
            ->assertDontSee('INV-HISTORY-DATE-UNPAID')
            ->set('status', 'paid')
            ->assertSee('INV-HISTORY-DATE-PAID')
            ->assertDontSee('INV-HISTORY-DATE-UNPAID')
            ->assertDontSee('INV-HISTORY-OTHER-DATE')
            ->assertSee('Rp 10.000');
    }

    public function test_transaction_details_show_the_receipt_and_print_action(): void
    {
        $user = User::factory()->create(['name' => 'Admin GJS']);
        $sale = $this->createSale($user, 'INV-HISTORY-DETAIL', 30000, 'paid');
        $sale->items()->create([
            'product_name' => 'Besi Beton',
            'unit_name' => 'Batang',
            'quantity' => 2,
            'specifications' => ['Merek' => 'Baja Prima', 'SKU' => 'BB-08', 'Panjang' => '6 m', 'Diameter' => '8 mm'],
            'unit_price' => 15000,
            'unit_cost' => 0,
            'line_total' => 30000,
        ]);
        Livewire::actingAs($user);

        Livewire::test(TransactionHistory::class)
            ->call('toggleDetails', $sale->id)
            ->assertSee('BUKTI TRANSAKSI')
            ->assertSee('INV-HISTORY-DETAIL')
            ->assertSee('Admin GJS')
            ->assertSee('Besi Beton')
            ->assertSee('Merek: Baja Prima')
            ->assertSee('SKU: BB-08')
            ->assertSee('Panjang: 6 m')
            ->assertSee('Diameter: 8 mm')
            ->assertSee('Cetak struk');
    }

    public function test_orders_view_lists_paid_custom_order_sales(): void
    {
        $user = User::factory()->create();
        $customOrder = CustomOrder::factory()->create();
        $this->createSale($user, 'INV-HISTORY-CASHIER-SALE', 30000, 'paid');
        $this->createSale($user, 'INV-HISTORY-CUSTOM-ORDER-PAID', 20000, 'paid', null, $customOrder->id);
        Livewire::actingAs($user);

        Livewire::test(TransactionHistory::class)
            ->set('ordersView', true)
            ->assertSee('Sudah lunas')
            ->assertSee('INV-HISTORY-CUSTOM-ORDER-PAID')
            ->assertDontSee('INV-HISTORY-CASHIER-SALE');
    }

    public function test_unpaid_transaction_can_be_paid_with_cash_and_opens_its_receipt(): void
    {
        $user = User::factory()->create();
        $sale = $this->createSale($user, 'INV-HISTORY-PAYMENT', 30000, 'unpaid');
        Livewire::actingAs($user);

        Livewire::test(TransactionHistory::class)
            ->set('ordersView', true)
            ->call('startPayment', $sale->id)
            ->assertSee('Bayar transaksi')
            ->set('paymentAmountReceived', '35000')
            ->call('completePayment')
            ->assertHasNoErrors()
            ->assertRedirect(route('riwayat'));

        Livewire::test(TransactionHistory::class)
            ->assertSee('Sudah lunas')
            ->assertSee('Detail')
            ->assertDontSee('Cetak struk')
            ->call('toggleDetails', $sale->id)
            ->assertSee('BUKTI TRANSAKSI')
            ->assertSee('Cetak struk');

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'payment_status' => 'paid',
            'amount_received' => 35000,
            'change_amount' => 5000,
        ]);
    }

    public function test_unpaid_transaction_rejects_insufficient_cash_without_changing_its_status(): void
    {
        $user = User::factory()->create();
        $sale = $this->createSale($user, 'INV-HISTORY-UNDERPAID', 30000, 'unpaid');
        Livewire::actingAs($user);

        Livewire::test(TransactionHistory::class)
            ->set('ordersView', true)
            ->call('startPayment', $sale->id)
            ->set('paymentAmountReceived', '29999')
            ->call('completePayment')
            ->assertHasErrors('paymentAmountReceived');

        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'payment_status' => 'unpaid', 'amount_received' => 0]);
    }

    public function test_unpaid_transaction_item_quantity_can_be_edited_and_updates_total_and_stock(): void
    {
        $user = User::factory()->create();
        $sale = $this->createSale($user, 'INV-HISTORY-QUANTITY', 30000, 'unpaid');
        $product = Product::factory()->create();
        $unit = Unit::factory()->create();
        $option = ProductUnitOption::factory()->create([
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'stock' => 8,
        ]);
        $item = $sale->items()->create([
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'product_name' => 'Besi Beton',
            'unit_name' => $unit->name,
            'quantity' => 2,
            'unit_price' => 15000,
            'unit_cost' => 0,
            'line_total' => 30000,
        ]);
        Livewire::actingAs($user);

        Livewire::test(TransactionHistory::class)
            ->set('ordersView', true)
            ->call('startPayment', $sale->id)
            ->assertSee('Besi Beton')
            ->assertSeeHtml('wire:model="paymentItemQuantities.'.$item->id.'"')
            ->set('paymentItemQuantities.'.$item->id, '3')
            ->call('updatePaymentItemQuantity', $item->id)
            ->assertHasNoErrors()
            ->assertSee('Rp 45.000');

        $this->assertDatabaseHas('sale_items', ['id' => $item->id, 'quantity' => 3, 'line_total' => 45000]);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'subtotal' => 45000, 'total' => 45000]);
        $this->assertDatabaseHas('product_unit_options', ['id' => $option->id, 'stock' => 7]);
        $this->assertDatabaseHas('stock_movements', ['sale_id' => $sale->id, 'movement_type' => 'sale_adjustment', 'quantity' => -1]);
    }

    public function test_cashier_sales_only_appear_in_transactions_while_paid_custom_orders_appear_in_both_lists(): void
    {
        $user = User::factory()->create();
        $customOrder = CustomOrder::factory()->create();
        $this->createSale($user, 'INV-HISTORY-CASHIER-PAID', 20000, 'paid');
        $this->createSale($user, 'INV-HISTORY-CASHIER-UNPAID', 10000, 'unpaid');
        $this->createSale($user, 'INV-HISTORY-ORDER-PAID', 15000, 'paid', null, $customOrder->id);
        Livewire::actingAs($user);

        Livewire::test(TransactionHistory::class)
            ->assertSee('INV-HISTORY-CASHIER-PAID')
            ->assertSee('INV-HISTORY-ORDER-PAID')
            ->assertDontSee('INV-HISTORY-CASHIER-UNPAID');

        Livewire::test(TransactionHistory::class)
            ->set('ordersView', true)
            ->assertSee('INV-HISTORY-ORDER-PAID')
            ->assertDontSee('INV-HISTORY-CASHIER-PAID')
            ->assertDontSee('INV-HISTORY-CASHIER-UNPAID');
    }

    public function test_orders_menu_only_shows_the_cashier_order_list(): void
    {
        $user = User::factory()->create();
        $pendingOrder = CustomOrder::factory()->create(['order_number' => 'ORD-PROCESSING-ONLY', 'status' => 'pending']);
        $paidOrder = CustomOrder::factory()->create(['order_number' => 'ORD-PAID-MOVED', 'status' => 'delivered']);
        $this->createSale($user, 'INV-PAID-ORDER-ONLY', 25000, 'paid', null, $paidOrder->id);
        $this->createSale($user, 'INV-CASHIER-ONLY-TRANSACTION', 15000, 'paid');

        $this->actingAs($user)
            ->get(route('orders.custom'))
            ->assertOk()
            ->assertSee('Pesanan dalam proses')
            ->assertSee('Pesanan lunas')
            ->assertSee('Waktu pesanan')
            ->assertSee('Pelanggan')
            ->assertSee('Admin')
            ->assertSee('Produk')
            ->assertSee('Total')
            ->assertSee('Status')
            ->assertSee('Aksi')
            ->assertSee('Buat pesanan')
            ->assertSee($pendingOrder->order_number)
            ->assertSee('INV-PAID-ORDER-ONLY')
            ->assertDontSee($paidOrder->order_number)
            ->assertDontSee('INV-CASHIER-ONLY-TRANSACTION')
            ->assertDontSee('Total transaksi')
            ->assertDontSee('Pilih tanggal');
    }

    private function createSale(User $user, string $invoice, int $total, string $paymentStatus, ?string $createdAt = null, ?int $customOrderId = null): Sale
    {
        $sale = Sale::query()->create([
            'invoice_number' => $invoice,
            'request_key' => (string) Str::uuid(),
            'user_id' => $user->id,
            'custom_order_id' => $customOrderId,
            'subtotal' => $total,
            'discount' => 0,
            'total' => $total,
            'payment_method' => 'cash',
            'amount_received' => $paymentStatus === 'paid' ? $total : 0,
            'change_amount' => 0,
            'payment_status' => $paymentStatus,
        ]);

        if ($createdAt !== null) {
            $sale->forceFill(['created_at' => $createdAt])->save();
        }

        return $sale;
    }
}
