<?php

namespace App\Livewire\Sales;

use App\Models\CustomOrder;
use App\Models\ProductUnitOption;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class TransactionHistory extends Component
{
    use WithPagination;

    public string $search = '';

    public string $transactionDate = '';

    public string $status = '';

    public ?int $expandedSaleId = null;

    public ?int $expandedCanceledOrderId = null;

    public ?int $paymentSaleId = null;

    public string $paymentAmountReceived = '';

    public bool $ordersView = false;

    /** @var array<int, string> */
    public array $paymentItemQuantities = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedTransactionDate(): void
    {
        $this->validateOnly('transactionDate', ['transactionDate' => ['nullable', 'date']]);
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->validateOnly('status', ['status' => ['nullable', 'in:paid,unpaid']]);
        $this->resetPage();
    }

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function toggleDetails(int $saleId): void
    {
        if ($this->expandedSaleId === $saleId) {
            $this->expandedSaleId = null;

            return;
        }

        abort_unless(Sale::query()->whereKey($saleId)->where('payment_status', 'paid')->exists(), 404);
        $this->expandedSaleId = $saleId;
    }

    public function toggleCanceledOrderDetails(int $orderId): void
    {
        abort_unless($this->ordersView, 404);

        if ($this->expandedCanceledOrderId === $orderId) {
            $this->expandedCanceledOrderId = null;

            return;
        }

        abort_unless(CustomOrder::query()->whereKey($orderId)->where('status', 'canceled')->exists(), 404);
        $this->expandedCanceledOrderId = $orderId;
    }

    public function startPayment(int $saleId): void
    {
        abort_unless(Sale::query()->whereKey($saleId)->where('payment_status', 'unpaid')->exists(), 404);
        $this->paymentSaleId = $saleId;
        $this->paymentAmountReceived = '';
        $this->paymentItemQuantities = SaleItem::query()->where('sale_id', $saleId)->pluck('quantity', 'id')->map(fn ($quantity): string => (string) $quantity)->all();
        $this->resetValidation();
    }

    public function updatePaymentItemQuantity(int $itemId): void
    {
        $validated = Validator::make([
            'quantity' => $this->paymentItemQuantities[$itemId] ?? null,
        ], [
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
        ])->validate();

        DB::transaction(function () use ($itemId, $validated): void {
            $sale = Sale::query()->lockForUpdate()->findOrFail($this->paymentSaleId);
            if ($sale->payment_status !== 'unpaid') {
                throw ValidationException::withMessages(['paymentSaleId' => 'Transaksi ini sudah dibayar.']);
            }

            $item = SaleItem::query()->where('sale_id', $sale->id)->lockForUpdate()->findOrFail($itemId);
            if (! $item->product_id || ! $item->unit_id) {
                throw ValidationException::withMessages(['paymentItemQuantities.'.$itemId => 'Stok barang ini tidak dapat diperbarui.']);
            }

            $optionQuery = ProductUnitOption::query()
                ->where('product_id', $item->product_id)
                ->where('unit_id', $item->unit_id);
            $item->product_variant_id
                ? $optionQuery->where('product_variant_id', $item->product_variant_id)
                : $optionQuery->whereNull('product_variant_id');
            $option = $optionQuery->lockForUpdate()->first();
            if ($option === null) {
                throw ValidationException::withMessages(['paymentItemQuantities.'.$itemId => 'Pilihan satuan barang ini sudah tidak tersedia.']);
            }

            $previousQuantity = (float) $item->quantity;
            $updatedQuantity = (float) $validated['quantity'];
            $stockDelta = round($updatedQuantity - $previousQuantity, 3);
            $updatedStock = round((float) $option->stock - $stockDelta, 3);
            if ($updatedStock < 0) {
                throw ValidationException::withMessages(['paymentItemQuantities.'.$itemId => 'Stok tidak mencukupi untuk jumlah tersebut.']);
            }

            if ($stockDelta !== 0.0) {
                $option->update(['stock' => $updatedStock]);
                StockMovement::create([
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'unit_id' => $item->unit_id,
                    'user_id' => auth()->id(),
                    'sale_id' => $sale->id,
                    'movement_type' => 'sale_adjustment',
                    'quantity' => -1 * $stockDelta,
                    'balance_after' => $updatedStock,
                    'inventory_type' => 'finished',
                    'reference' => $sale->invoice_number,
                    'notes' => 'Penyesuaian jumlah sebelum pembayaran.',
                ]);
            }

            $item->update([
                'quantity' => $updatedQuantity,
                'line_total' => round($updatedQuantity * (float) $item->unit_price, 2),
            ]);

            $subtotal = round((float) $sale->items()->sum('line_total'), 2);
            $sale->update([
                'subtotal' => $subtotal,
                'total' => max(0, round($subtotal - (float) $sale->discount, 2)),
            ]);
        });

        $this->paymentItemQuantities[$itemId] = (string) $validated['quantity'];
        $this->paymentAmountReceived = '';
        $this->resetValidation('paymentItemQuantities.'.$itemId);
    }

    public function cancelPayment(): void
    {
        $this->paymentSaleId = null;
        $this->paymentAmountReceived = '';
        $this->paymentItemQuantities = [];
        $this->resetValidation();
    }

    public function completePayment(): void
    {
        $validated = Validator::make([
            'paymentSaleId' => $this->paymentSaleId,
            'paymentAmountReceived' => $this->paymentAmountReceived,
        ], [
            'paymentSaleId' => ['required', 'integer', 'exists:sales,id'],
            'paymentAmountReceived' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
        ])->validate();

        $sale = DB::transaction(function () use ($validated): Sale {
            $sale = Sale::query()->lockForUpdate()->findOrFail($validated['paymentSaleId']);
            if ($sale->payment_status !== 'unpaid') {
                throw ValidationException::withMessages(['paymentSaleId' => 'Transaksi ini sudah dibayar.']);
            }

            $amountReceived = (float) $validated['paymentAmountReceived'];
            if ($amountReceived < (float) $sale->total) {
                throw ValidationException::withMessages(['paymentAmountReceived' => 'Uang diterima belum mencukupi total transaksi.']);
            }

            $sale->update([
                'payment_method' => 'cash',
                'amount_received' => $amountReceived,
                'change_amount' => round($amountReceived - (float) $sale->total, 2),
                'payment_status' => 'paid',
            ]);

            return $sale;
        });

        $this->paymentSaleId = null;
        $this->paymentAmountReceived = '';
        $this->paymentItemQuantities = [];
        $this->expandedSaleId = null;
        $this->resetValidation();
        session()->flash('status', 'Pembayaran berhasil. Transaksi sudah lunas.');
        $this->redirectRoute('riwayat');
    }

    public function render(): View
    {
        $sales = $this->filteredSalesQuery()
            ->with(['user', 'items.product.brand', 'items.product.category', 'items.variant'])
            ->orderByRaw("CASE WHEN payment_status = 'unpaid' THEN 0 WHEN payment_status = 'paid' THEN 1 ELSE 2 END")
            ->latest()
            ->paginate(15);

        return view('livewire.sales.transaction-history', [
            'sales' => $sales,
            'canceledOrders' => $this->ordersView
                ? CustomOrder::query()->with(['creator', 'items', 'statusHistories'])
                    ->where('status', 'canceled')
                    ->latest('order_date')
                    ->latest('id')
                    ->paginate(10, ['*'], 'canceledPage')
                : null,
            'saleGroups' => $sales->getCollection()->groupBy(fn (Sale $sale): string => in_array($sale->payment_status, ['unpaid', 'paid'], true) ? $sale->payment_status : 'cancelled'),
            'paymentSale' => $this->paymentSaleId ? Sale::query()->with(['items.variant'])->where('payment_status', 'unpaid')->find($this->paymentSaleId) : null,
            'canViewProfit' => true,
            'transactionCount' => $this->filteredSalesQuery()->count(),
            'totalValue' => (float) $this->filteredSalesQuery()->sum('total'),
        ]);
    }

    private function filteredSalesQuery(): Builder
    {
        return Sale::query()
            ->when(! $this->ordersView, fn (Builder $query) => $query->where('payment_status', 'paid'))
            ->when($this->ordersView, fn (Builder $query) => $query->whereNotNull('custom_order_id')->where('payment_status', 'paid'))
            ->when($this->search, fn ($query) => $query->where('invoice_number', 'like', '%'.$this->search.'%'))
            ->when($this->transactionDate, fn ($query) => $query->whereDate('created_at', $this->transactionDate))
            ->when($this->status === 'paid', fn ($query) => $query->where('payment_status', 'paid'))
            ->when($this->status === 'unpaid', fn ($query) => $query->where('payment_status', 'unpaid'));
    }
}
