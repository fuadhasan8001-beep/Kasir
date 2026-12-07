<?php

namespace App\Livewire\Sales;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class PointOfSale extends Component
{
    public string $search = '';

    public string $categoryFilter = '';

    public string $customerName = '';

    public string $paymentAmountReceived = '';

    public ?int $productId = null;

    public ?int $variantId = null;

    public ?int $unitOptionId = null;

    public string $quantity = '1';

    public bool $showProductDetails = false;

    public bool $showCart = false;

    public array $cart = [];

    /** @var array<int, string> */
    public array $selectedCartKeys = [];

    public string $checkoutToken = '';

    public bool $showConfirmation = false;

    public function mount(): void
    {
        $state = session()->get($this->cartSessionKey(), []);
        $this->cart = $state['items'] ?? [];
        foreach ($this->cart as &$item) {
            $item['added_at'] ??= now('Asia/Jakarta')->toIso8601String();
        }
        unset($item);
        $this->selectedCartKeys = array_values(array_intersect(
            $state['selectedCartKeys'] ?? array_column($this->cart, 'key'),
            array_column($this->cart, 'key'),
        ));
        $this->checkoutToken = $state['checkoutToken'] ?? (string) Str::uuid();
    }

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetValidation();
    }

    public function updatedSelectedCartKeys(): void
    {
        $this->selectedCartKeys = array_values(array_intersect(
            $this->selectedCartKeys,
            array_column($this->cart, 'key'),
        ));
        $this->persistCart();
    }

    public function addProduct(int $productId): void
    {
        $product = Product::query()->where('is_active', true)->findOrFail($productId);
        $this->productId = $product->id;
        $this->variantId = null;
        $this->unitOptionId = null;
        $this->quantity = '1';
        $this->showProductDetails = true;
        $this->resetValidation();
    }

    public function selectVariant(int $variantId): void
    {
        $product = Product::query()->whereKey($this->productId)->firstOrFail();
        abort_unless($product->variants()->where('is_active', true)->whereKey($variantId)->exists(), 404);
        $this->variantId = $variantId;
        $this->unitOptionId = null;
        $this->resetValidation();
    }

    public function selectUnitOption(int $optionId): void
    {
        $option = ProductUnitOption::query()->where('product_id', $this->productId)
            ->where('product_variant_id', $this->variantId)->whereNotNull('price')->findOrFail($optionId);
        $this->unitOptionId = $option->id;
        $this->resetValidation();
    }

    public function addItem(): void
    {
        $this->addSelectedItem(false);
    }

    public function orderNow(): void
    {
        $this->addSelectedItem(true);
    }

    private function addSelectedItem(bool $startCheckout): void
    {
        $selectedProduct = $this->productId ? Product::query()->find($this->productId) : null;
        if ($selectedProduct?->variants()->where('is_active', true)->exists() && $this->variantId === null) {
            throw ValidationException::withMessages(['variantId' => 'Pilih variasi barang terlebih dahulu.']);
        }

        $validated = $this->validate([
            'productId' => ['required', 'integer', 'exists:products,id'],
            'variantId' => ['nullable', 'integer', 'exists:product_variants,id'],
            'unitOptionId' => ['required', 'integer', 'exists:product_unit_options,id'],
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
        ], [
            'unitOptionId.required' => 'Pilih satuan dan harga terlebih dahulu.',
            'quantity.gt' => 'Jumlah pembelian harus lebih dari nol.',
        ]);

        $product = Product::query()->where('is_active', true)->findOrFail($validated['productId']);
        $variant = $validated['variantId'] ? $product->variants()->where('is_active', true)->findOrFail($validated['variantId']) : null;
        $option = ProductUnitOption::query()->with('unit')->where('product_id', $product->id)
            ->where('product_variant_id', $variant?->id)->whereNotNull('price')->findOrFail($validated['unitOptionId']);
        $requestedQuantity = (float) $validated['quantity'];
        $reservedQuantity = collect($this->cart)->where('unit_option_id', $option->id)->sum(fn (array $item): float => (float) $item['quantity']);

        if ($requestedQuantity + $reservedQuantity > (float) $option->stock) {
            $availableStock = rtrim(rtrim(number_format((float) $option->stock, 3, ',', '.'), '0'), ',');

            throw ValidationException::withMessages(['quantity' => 'Stok tersedia hanya '.$availableStock.' '.$option->unit->abbreviation.'.']);
        }

        $specifications = $variant ? $this->variantSnapshot($variant) : [];
        $label = $variant?->name ?: $product->name;
        $unitPrice = (float) $option->price;
        $cartKey = (string) Str::uuid();
        $this->cart[] = [
            'key' => $cartKey,
            'added_at' => now('Asia/Jakarta')->toIso8601String(),
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'unit_option_id' => $option->id,
            'product_name' => $product->name,
            'variant_name' => $variant?->name,
            'specifications' => $specifications,
            'unit_id' => $option->unit_id,
            'unit_name' => $option->unit->name,
            'quantity' => $requestedQuantity,
            'unit_price' => $unitPrice,
            'line_total' => round($requestedQuantity * $unitPrice, 2),
        ];
        $this->selectedCartKeys = $startCheckout ? [$cartKey] : [...$this->selectedCartKeys, $cartKey];

        $this->showProductDetails = false;
        $this->productId = null;
        $this->variantId = null;
        $this->unitOptionId = null;
        $this->quantity = '1';
        $this->resetValidation();
        $this->persistCart();
        $this->dispatch('purchase-added', message: $startCheckout ? $label.' siap untuk pembayaran.' : $label.' ditambahkan ke keranjang.');

        if ($startCheckout) {
            $this->startCheckout();
        }
    }

    public function updateQuantity(string $key, mixed $quantity): void
    {
        $validated = Validator::make(['quantity' => $quantity], [
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
        ])->validate();

        foreach ($this->cart as &$item) {
            if ($item['key'] !== $key) {
                continue;
            }

            $option = ProductUnitOption::query()->findOrFail($item['unit_option_id']);
            $requested = (float) $validated['quantity'];
            $otherReserved = collect($this->cart)->where('unit_option_id', $option->id)->where('key', '!=', $key)->sum(fn (array $cartItem): float => (float) $cartItem['quantity']);

            if ($requested + $otherReserved > (float) $option->stock) {
                unset($item);
                throw ValidationException::withMessages(['cart' => 'Jumlah melebihi stok yang tersedia.']);
            }

            $item['quantity'] = $requested;
            $item['line_total'] = round($requested * (float) $item['unit_price'], 2);
            break;
        }
        unset($item);
        $this->persistCart();
    }

    public function removeItem(string $key): void
    {
        $this->cart = array_values(array_filter($this->cart, fn (array $item): bool => $item['key'] !== $key));
        $this->selectedCartKeys = array_values(array_filter($this->selectedCartKeys, fn (string $selectedKey): bool => $selectedKey !== $key));
        $this->persistCart();
    }

    public function openCart(): void
    {
        $this->showCart = true;
        $this->resetValidation();
    }

    public function closeCart(): void
    {
        $this->showCart = false;
    }

    public function toggleDateSelection(string $date): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }

        $dateKeys = collect($this->cart)
            ->filter(fn (array $item): bool => $this->cartDateKey($item) === $date)
            ->pluck('key')
            ->all();
        $allSelected = $dateKeys !== [] && count(array_intersect($dateKeys, $this->selectedCartKeys)) === count($dateKeys);

        $this->selectedCartKeys = $allSelected
            ? array_values(array_diff($this->selectedCartKeys, $dateKeys))
            : array_values(array_unique([...$this->selectedCartKeys, ...$dateKeys]));

        $this->persistCart();
    }

    public function clearProductSelection(): void
    {
        $this->showProductDetails = false;
        $this->productId = null;
        $this->variantId = null;
        $this->unitOptionId = null;
        $this->resetValidation();
    }

    public function startCheckout(): void
    {
        $selectedCart = $this->selectedCartItems();
        if ($selectedCart === []) {
            $this->addError('cart', 'Keranjang masih kosong.');

            return;
        }

        $this->paymentAmountReceived = '';
        $this->showCart = false;
        $this->showConfirmation = true;
    }

    public function cancelCheckout(): void
    {
        $this->showConfirmation = false;
        $this->showCart = false;
        $this->paymentAmountReceived = '';
        $this->resetValidation();
    }

    public function checkout(): void
    {
        $validated = Validator::make([
            'customerName' => $this->customerName,
            'paymentAmountReceived' => filled($this->paymentAmountReceived) ? $this->paymentAmountReceived : null,
            'checkoutToken' => $this->checkoutToken,
            'cart' => $this->selectedCartItems(),
        ], [
            'customerName' => ['nullable', 'string', 'max:160'],
            'paymentAmountReceived' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'checkoutToken' => ['required', 'uuid'],
            'cart' => ['required', 'array', 'min:1', 'max:100'],
            'cart.*.key' => ['required', 'uuid'],
            'cart.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'cart.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'cart.*.unit_option_id' => ['required', 'integer', 'exists:product_unit_options,id'],
            'cart.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
        ])->validate();

        try {
            $sale = DB::transaction(function () use ($validated): Sale {
                $existingSale = Sale::query()->where('request_key', $validated['checkoutToken'])->first();
                if ($existingSale !== null) {
                    return $existingSale->load('items');
                }

                $normalizedItems = [];
                $optionDemand = [];
                foreach ($validated['cart'] as $item) {
                    $product = Product::query()->with(['brand', 'category'])->whereKey($item['product_id'])->where('is_active', true)->lockForUpdate()->first();
                    if ($product === null) {
                        throw ValidationException::withMessages(['cart' => 'Salah satu barang sudah tidak tersedia.']);
                    }

                    $variantId = $item['product_variant_id'] ?? null;
                    $variant = $variantId ? $product->variants()->where('is_active', true)->find($variantId) : null;
                    if ($variantId && $variant === null) {
                        throw ValidationException::withMessages(['cart' => 'Salah satu variasi sudah tidak tersedia.']);
                    }

                    $option = ProductUnitOption::query()->with('unit')->where('product_id', $product->id)
                        ->where('product_variant_id', $variant?->id)->whereNotNull('price')->lockForUpdate()->find($item['unit_option_id']);
                    if ($option === null) {
                        throw ValidationException::withMessages(['cart' => 'Harga satuan barang sudah berubah atau dihapus. Muat ulang barang tersebut.']);
                    }

                    $quantity = (float) $item['quantity'];
                    $optionDemand[$option->id] = ($optionDemand[$option->id] ?? 0) + $quantity;
                    if ($optionDemand[$option->id] > (float) $option->stock) {
                        throw ValidationException::withMessages(['cart' => 'Stok '.$product->name.' tidak mencukupi.']);
                    }

                    $normalizedItems[] = [
                        'product' => $product,
                        'variant' => $variant,
                        'option' => $option,
                        'quantity' => $quantity,
                        'unit_price' => (float) $option->price,
                        'line_total' => round($quantity * (float) $option->price, 2),
                        'specifications' => $this->productSnapshot($product, $variant),
                    ];
                }

                $total = round(array_sum(array_column($normalizedItems, 'line_total')), 2);
                $amountReceived = (float) $validated['paymentAmountReceived'];
                if ($amountReceived < $total) {
                    throw ValidationException::withMessages(['paymentAmountReceived' => 'Uang diterima belum mencukupi total pesanan.']);
                }

                $sale = Sale::create([
                    'invoice_number' => 'INV-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(5)),
                    'request_key' => $validated['checkoutToken'],
                    'user_id' => auth()->id(),
                    'customer_name' => filled($validated['customerName']) ? trim($validated['customerName']) : null,
                    'subtotal' => $total,
                    'discount' => 0,
                    'total' => $total,
                    'payment_method' => 'cash',
                    'amount_received' => $amountReceived,
                    'change_amount' => round($amountReceived - $total, 2),
                    'payment_status' => 'paid',
                ]);

                $remainingBalances = [];
                foreach ($normalizedItems as $item) {
                    $option = $item['option'];
                    $remainingBalances[$option->id] ??= (float) $option->stock;
                    $balance = round($remainingBalances[$option->id] - $item['quantity'], 3);
                    $remainingBalances[$option->id] = $balance;
                    $option->update(['stock' => $balance]);
                    $sale->items()->create([
                        'product_id' => $item['product']->id,
                        'product_variant_id' => $item['variant']?->id,
                        'unit_id' => $option->unit_id,
                        'product_name' => $item['product']->name,
                        'unit_name' => $option->unit->name,
                        'pricing_basis' => 'unit',
                        'quantity' => $item['quantity'],
                        'specifications' => $item['specifications'],
                        'unit_price' => $item['unit_price'],
                        'unit_cost' => 0,
                        'line_total' => $item['line_total'],
                    ]);
                    StockMovement::create([
                        'product_id' => $item['product']->id,
                        'product_variant_id' => $item['variant']?->id,
                        'unit_id' => $option->unit_id,
                        'user_id' => auth()->id(),
                        'sale_id' => $sale->id,
                        'movement_type' => 'sale',
                        'quantity' => -1 * $item['quantity'],
                        'balance_after' => $balance,
                        'inventory_type' => 'finished',
                        'reference' => $sale->invoice_number,
                    ]);
                }

                return $sale->load('items');
            });
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        $soldKeys = array_column($validated['cart'], 'key');
        $this->cart = array_values(array_filter($this->cart, fn (array $item): bool => ! in_array($item['key'], $soldKeys, true)));
        $this->selectedCartKeys = array_values(array_filter($this->selectedCartKeys, fn (string $key): bool => ! in_array($key, $soldKeys, true)));
        $this->customerName = '';
        $this->paymentAmountReceived = '';
        $this->checkoutToken = (string) Str::uuid();
        $this->persistCart();
        $this->showConfirmation = false;
        $this->showCart = false;
        $statusMessage = $sale->payment_status === 'paid'
            ? 'Pembayaran berhasil. Pesanan sudah lunas.'
            : 'Pesanan dibuat dan menunggu pembayaran.';
        session()->flash('status', $statusMessage);
        $this->dispatch('purchase-added', message: $statusMessage);
        $this->redirectRoute($sale->payment_status === 'paid' ? 'riwayat' : 'orders.custom');
    }

    public function render(): View
    {
        $products = Product::query()->with(['brand', 'category', 'variants', 'unitOptions.unit'])
            ->where('is_active', true)
            ->when($this->categoryFilter !== '', fn ($query) => $query->where('category_id', $this->categoryFilter))
            ->when($this->search, fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', '%'.$this->search.'%')->orWhere('sku', 'like', '%'.$this->search.'%')))
            ->orderBy('name')->limit(100)->get();
        $selectedProduct = $this->productId
            ? Product::query()->with(['brand', 'category', 'variants' => fn ($query) => $query->where('is_active', true)->with('unitOptions.unit'), 'unitOptions.unit'])->find($this->productId)
            : null;
        $selectedVariant = $selectedProduct?->variants->firstWhere('id', $this->variantId);
        $selectedOptions = $selectedVariant?->unitOptions ?? $selectedProduct?->unitOptions ?? collect();
        $selectedOption = $selectedOptions->firstWhere('id', $this->unitOptionId);
        $cartForDisplay = $this->cart;
        $currentOptions = ProductUnitOption::query()->with(['unit', 'product', 'variant'])
            ->whereIn('id', collect($this->cart)->pluck('unit_option_id')->filter()->unique()->all())
            ->get()->keyBy('id');
        foreach ($cartForDisplay as &$cartItem) {
            $currentOption = $currentOptions->get($cartItem['unit_option_id'] ?? null);
            if ($currentOption === null) {
                continue;
            }

            $cartItem['unit_name'] = $currentOption->unit->name;
            if ($currentOption->price !== null) {
                $cartItem['unit_price'] = (float) $currentOption->price;
                $cartItem['line_total'] = round((float) $cartItem['quantity'] * (float) $currentOption->price, 2);
            }
            $cartItem['product_name'] = $currentOption->product->name;
            $cartItem['variant_name'] = $currentOption->variant?->name;
            $cartItem['specifications'] = $currentOption->variant ? $this->variantSnapshot($currentOption->variant) : [];
        }
        unset($cartItem);

        $cartGroups = collect($cartForDisplay)->groupBy(fn (array $item): string => $this->cartDateKey($item));
        $selectedCartKeys = array_values(array_intersect($this->selectedCartKeys, array_column($cartForDisplay, 'key')));
        $selectedCartItems = collect($cartForDisplay)->whereIn('key', $selectedCartKeys);

        return view('livewire.sales.point-of-sale', [
            'products' => $products,
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedProduct' => $selectedProduct,
            'selectedVariant' => $selectedVariant,
            'selectedOptions' => $selectedOptions->whereNotNull('price'),
            'selectedOption' => $selectedOption,
            'cartForDisplay' => $cartForDisplay,
            'cartGroups' => $cartGroups,
            'selectedCartItems' => $selectedCartItems->values()->all(),
            'subtotal' => round((float) $selectedCartItems->sum(fn (array $item): float => (float) $item['line_total']), 2),
        ]);
    }

    /** @return array<string, string> */
    private function variantSnapshot(ProductVariant $variant): array
    {
        $legacySpecifications = $variant->specifications ?? [];

        return collect([
            'Ukuran' => $variant->name ?: collect($legacySpecifications)->values()->filter()->implode(' · '),
            'Panjang' => $variant->length ?: ($legacySpecifications['length'] ?? $legacySpecifications['panjang'] ?? null),
            'Lebar' => $variant->width ?: ($legacySpecifications['width'] ?? $legacySpecifications['lebar'] ?? null),
            'Tinggi' => $variant->height ?: ($legacySpecifications['height'] ?? $legacySpecifications['tinggi'] ?? null),
            'Diameter' => $variant->diameter ?: ($legacySpecifications['diameter'] ?? $legacySpecifications['diameter_besi'] ?? null),
            'Bentuk' => $variant->shape ?: ($legacySpecifications['shape'] ?? $legacySpecifications['bentuk'] ?? null),
            'Tipe' => $variant->type ?: ($legacySpecifications['type'] ?? $legacySpecifications['tipe'] ?? null),
        ])->filter()->all();
    }

    /** @return array<string, string> */
    private function productSnapshot(Product $product, ?ProductVariant $variant): array
    {
        $productSpecifications = collect([
            'Merek' => $product->brand?->name,
            'Kategori' => $product->category?->name,
            'SKU' => $product->sku,
            'Panjang' => $variant?->length ?: $product->length,
            'Lebar' => $variant?->width ?: $product->width,
            'Tinggi' => $variant?->height ?: $product->height,
            'Diameter' => $variant?->diameter ?: $product->diameter,
            'Bentuk' => $variant?->shape ?: $product->shape,
            'Tipe' => $variant?->type ?: $product->type,
        ])->filter(fn ($value): bool => filled($value));

        return $productSpecifications->merge($variant ? $this->variantSnapshot($variant) : [])->all();
    }

    private function persistCart(): void
    {
        session()->put($this->cartSessionKey(), [
            'items' => $this->cart,
            'selectedCartKeys' => $this->selectedCartKeys,
            'checkoutToken' => $this->checkoutToken,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function selectedCartItems(): array
    {
        return array_values(array_filter($this->cart, fn (array $item): bool => in_array($item['key'], $this->selectedCartKeys, true)));
    }

    /** @param array<string, mixed> $item */
    private function cartDateKey(array $item): string
    {
        return Carbon::parse($item['added_at'] ?? now('Asia/Jakarta'), 'Asia/Jakarta')
            ->timezone('Asia/Jakarta')
            ->format('Y-m-d');
    }

    private function cartSessionKey(): string
    {
        return 'cashier.cart.'.auth()->id();
    }
}
