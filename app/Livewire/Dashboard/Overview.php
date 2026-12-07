<?php

namespace App\Livewire\Dashboard;

use App\Models\Category;
use App\Models\CustomOrder;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Component;

class Overview extends Component
{
    public string $salesPeriod = '7';

    public function updatedSalesPeriod(): void
    {
        if (! in_array($this->salesPeriod, ['7', '30', '365'], true)) {
            $this->salesPeriod = '7';
        }
    }

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function render(): View
    {
        $salesPeriod = in_array($this->salesPeriod, ['7', '30', '365'], true) ? $this->salesPeriod : '7';
        $periodDays = (int) $salesPeriod;
        $periodEnd = now('Asia/Jakarta');
        $periodStart = $periodEnd->copy()->startOfDay()->subDays($periodDays - 1);
        $salesByDate = Sale::query()->where('payment_status', 'paid')->whereBetween('created_at', [$periodStart, $periodEnd])
            ->selectRaw('DATE(created_at) as sale_date, SUM(total) as revenue')->groupByRaw('DATE(created_at)')->pluck('revenue', 'sale_date');
        $salesChart = collect(range(0, $periodDays - 1))->map(function (int $day) use ($periodStart, $salesByDate): array {
            $date = $periodStart->copy()->addDays($day)->toDateString();

            return ['date' => $date, 'label' => $periodStart->copy()->addDays($day)->format('d/m'), 'value' => (float) $salesByDate->get($date, 0)];
        });

        return view('livewire.dashboard.overview', [
            'totalProducts' => Product::query()->where('is_active', true)->count(),
            'allTimeSalesCount' => Sale::query()->count(),
            'allTimeRevenue' => (float) Sale::query()->where('payment_status', 'paid')->sum('total'),
            'salesChart' => $salesChart,
            'salesPeriod' => $salesPeriod,
            'salesPeriodTotal' => (float) $salesChart->sum('value'),
            'lowStockCount' => ProductUnitOption::query()->where('stock', '>', 0)->whereColumn('minimum_stock', '>=', 'stock')
                ->whereHas('product', fn ($query) => $query->where('is_active', true))->count(),
            'outOfStockCount' => ProductUnitOption::query()->where('stock', '<=', 0)
                ->whereHas('product', fn ($query) => $query->where('is_active', true))->count(),
            'todayExpenses' => (float) Expense::query()->whereDate('expense_date', today())->sum('amount'),
            'recentSales' => Sale::query()
                ->where('payment_status', 'paid')
                ->with('user')
                ->latest()
                ->limit(6)
                ->get(),
            'lowStock' => ProductUnitOption::query()
                ->with(['product:id,name,sku,is_active', 'unit:id,name,abbreviation'])
                ->where('stock', '>', 0)
                ->whereColumn('minimum_stock', '>=', 'stock')
                ->whereHas('product', fn ($query) => $query->where('is_active', true))
                ->orderBy('stock')
                ->limit(6)
                ->get(),
            'recentMovements' => StockMovement::query()->with(['product.unit', 'user'])->latest()->limit(6)->get(),
            'recentOrders' => CustomOrder::query()->with('creator')->latest('order_date')->limit(5)->get(),
            'recentActivities' => $this->recentActivities(),
        ]);
    }

    /**
     * @return Collection<int, array{type: string, title: string, detail: string, occurred_at: Carbon}>
     */
    private function recentActivities(): Collection
    {
        $products = Product::query()->where('is_active', true)->latest('updated_at')->limit(5)->get()
            ->map(fn (Product $product): array => [
                'type' => 'Barang',
                'title' => ($product->updated_at->gt($product->created_at) ? 'Barang diperbarui · ' : 'Barang ditambahkan · ').$product->name,
                'detail' => $product->sku,
                'occurred_at' => $product->updated_at,
            ]);
        $categories = Category::query()->latest('updated_at')->limit(5)->get()
            ->map(fn (Category $category): array => [
                'type' => 'Kategori',
                'title' => ($category->updated_at->gt($category->created_at) ? 'Kategori diperbarui · ' : 'Kategori ditambahkan · ').$category->name,
                'detail' => $category->slug,
                'occurred_at' => $category->updated_at,
            ]);
        $sales = Sale::query()->where('payment_status', 'paid')->latest('created_at')->limit(5)->get()
            ->map(fn (Sale $sale): array => [
                'type' => 'Transaksi',
                'title' => 'Transaksi berhasil · '.$sale->invoice_number,
                'detail' => 'Total '.number_format((float) $sale->total, 0, ',', '.'),
                'occurred_at' => $sale->created_at,
            ]);
        $movements = StockMovement::query()->with('product:id,name')->latest('created_at')->limit(5)->get()
            ->map(fn (StockMovement $movement): array => [
                'type' => 'Stok',
                'title' => 'Stok berubah · '.$movement->product?->name,
                'detail' => ($movement->quantity > 0 ? '+' : '').rtrim(rtrim(number_format((float) $movement->quantity, 3, ',', '.'), '0'), ',').' · '.($movement->reference ?: $movement->notes ?: 'Pergerakan stok'),
                'occurred_at' => $movement->created_at,
            ]);

        return $products->concat($categories)->concat($sales)->concat($movements)
            ->sortByDesc('occurred_at')->take(8)->values();
    }
}
