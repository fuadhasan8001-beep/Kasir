<?php

namespace App\Livewire\Orders;

use App\Models\Category;
use App\Models\CustomOrder;
use App\Models\CustomOrderItem;
use App\Models\CustomOrderPayment;
use App\Models\CustomOrderStatusHistory;
use App\Models\InventoryLevel;
use App\Models\Product;
use App\Models\ProductSpecification;
use App\Models\ProductUnitOption;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class ManageCustomOrders extends Component
{
    use WithPagination;

    public string $search = '';

    public string $productSearch = '';

    public string $productCategoryFilter = '';

    public string $statusFilter = '';

    public string $customerName = '';

    public string $customerPhone = '';

    public string $orderDate = '';

    public ?int $productId = null;

    public ?int $variantId = null;

    public ?int $unitOptionId = null;

    public string $specifications = '';

    /** @var array<string, string> */
    public array $specificationInputs = [];

    /** @var array<string, string> */
    public array $customSpecificationInputs = [];

    public string $sizePresetId = '';

    public string $diameterPresetId = '';

    public string $diameter = '';

    public string $shape = '';

    public string $quantity = '1';

    public string $estimatedWeight = '';

    public string $priceBasis = 'unit';

    public string $agreedPrice = '';

    public string $estimatedCompletionDate = '';

    public string $notes = '';

    /** @var array<int, array<string, mixed>> */
    public array $orderItems = [];

    /** @var array<int, string> */
    public array $selectedOrderItemKeys = [];

    /** @var array<int, array{actual_weight: string, agreed_price: string}> */
    public array $itemChanges = [];

    public string $createToken = '';

    public string $paymentToken = '';

    public string $amountReceived = '';

    public string $cancellationReason = '';

    public ?int $expandedOrderId = null;

    public bool $showProductDetails = false;

    public ?int $paymentOrderId = null;

    public function mount(): void
    {
        $this->orderDate = now()->timezone('Asia/Jakarta')->toDateString();
        $this->createToken = (string) Str::uuid();
        $this->paymentToken = (string) Str::uuid();
    }

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->validateOnly('statusFilter', ['statusFilter' => ['nullable', Rule::in(['pending', 'producing', 'made', 'ready', 'delivered', 'canceled'])]]);
        $this->resetPage();
    }

    public function updatedSelectedOrderItemKeys(): void
    {
        $this->selectedOrderItemKeys = array_values(array_intersect(
            $this->selectedOrderItemKeys,
            array_column($this->orderItems, 'key'),
        ));
    }

    public function updatedProductId(): void
    {
        $this->reset(['specifications', 'diameter', 'shape', 'estimatedWeight', 'agreedPrice', 'sizePresetId', 'diameterPresetId', 'unitOptionId', 'variantId']);
        $this->specificationInputs = [];
        $this->customSpecificationInputs = [];
        $this->quantity = '1';
        $this->priceBasis = 'unit';

        if ($this->productId === null) {
            return;
        }

        $product = Product::query()->with(['category.specifications'])->find($this->productId);

        if ($product === null) {
            return;
        }

        $usesDiameterPrices = $this->hasConfiguredDiameterPrices($product->category);
        $this->priceBasis = $product->pricing_method === 'weight' || $usesDiameterPrices ? 'weight' : 'unit';
        $this->agreedPrice = (string) $product->selling_price;
    }

    public function selectProduct(int $productId): void
    {
        abort_unless(Product::query()->where('is_active', true)->whereKey($productId)->exists(), 404);

        $this->productId = $productId;
        $this->updatedProductId();
        $this->showProductDetails = true;
    }

    public function selectUnitOption(int $unitOptionId): void
    {
        $unitOption = ProductUnitOption::query()
            ->with('unit')
            ->where('product_id', $this->productId)
            ->where('product_variant_id', $this->variantId)
            ->whereNotNull('price')
            ->findOrFail($unitOptionId);

        $this->unitOptionId = $unitOption->id;
        $this->agreedPrice = (string) $unitOption->price;
        $product = Product::query()->select(['id', 'pricing_method'])->findOrFail($this->productId);
        $unitDescription = mb_strtolower($unitOption->unit->name.' '.$unitOption->unit->abbreviation);
        $this->priceBasis = $product->pricing_method === 'weight' || str_contains($unitDescription, 'kg') || str_contains($unitDescription, 'kilogram')
            ? 'weight'
            : 'unit';
        $this->quantity = '1';
        $this->estimatedWeight = '';
        $this->resetValidation();
    }

    public function selectOrderVariant(int $variantId): void
    {
        $variant = ProductVariant::query()
            ->with('product.category.specifications')
            ->where('product_id', $this->productId)
            ->where('is_active', true)
            ->findOrFail($variantId);

        $this->variantId = $variant->id;
        $this->unitOptionId = null;
        $this->specificationInputs = collect($variant->specifications ?? [])
            ->mapWithKeys(fn ($value, $key): array => [Str::snake($key) => (string) $value])
            ->all();
        $variantFields = [
            'panjang' => $variant->length,
            'lebar' => $variant->width,
            'tinggi' => $variant->height,
            'bentuk' => $variant->shape,
            'diameter_besi' => $variant->diameter,
            'tipe' => $variant->type,
        ];
        foreach ($variantFields as $key => $value) {
            if (filled($value)) {
                $this->specificationInputs[$key] = (string) $value;
            }
        }
        foreach ($variant->product->category->specifications as $specification) {
            $normalizedKey = Str::snake(Str::lower($specification->key));
            if (filled($this->specificationInputs[$normalizedKey] ?? null)) {
                $this->specificationInputs[$specification->key] = $this->specificationInputs[$normalizedKey];
            }
        }
        $this->quantity = '1';
        $this->estimatedWeight = '';
        $this->resetValidation();
    }

    public function closeProductDetails(): void
    {
        $this->showProductDetails = false;
        $this->reset([
            'productId', 'variantId', 'unitOptionId', 'specifications', 'diameter', 'shape', 'estimatedWeight', 'agreedPrice', 'notes',
            'sizePresetId', 'diameterPresetId',
        ]);
        $this->specificationInputs = [];
        $this->customSpecificationInputs = [];
        $this->quantity = '1';
        $this->priceBasis = 'unit';
        $this->resetValidation();
    }

    public function updatedSpecificationInputs(): void
    {
        $this->syncAgreedPriceFromSpecifications();
    }

    public function updatedCustomSpecificationInputs(): void
    {
        $this->syncAgreedPriceFromSpecifications();
    }

    public function selectSizePreset(string $sizePresetId): void
    {
        $selectedDiameter = $this->specificationInputs['diameter_besi'] ?? '';
        $this->sizePresetId = $sizePresetId;
        $this->resetValidation('sizePresetId');
        $this->specifications = '';
        $this->specificationInputs = [];
        $this->customSpecificationInputs = [];

        if ($this->productId === null || $sizePresetId === '') {
            return;
        }

        $product = Product::query()->with('category.specifications')->findOrFail($this->productId);

        if ($sizePresetId === '__custom__') {
            $this->specificationInputs = $product->category->specifications
                ->whereIn('key', ['bentuk', 'panjang', 'lebar', 'diameter_besi'])
                ->mapWithKeys(fn (ProductSpecification $specification): array => [$specification->key => '__custom__'])
                ->all();

            if ($selectedDiameter !== '') {
                $this->specificationInputs['diameter_besi'] = $selectedDiameter;
            }

            $this->syncAgreedPriceFromSpecifications();

            return;
        }

        if (! str_starts_with($sizePresetId, 'dimension:')) {
            $this->addError('sizePresetId', 'Pilihan ukuran tidak valid.');

            return;
        }

        $index = filter_var(substr($sizePresetId, strlen('dimension:')), FILTER_VALIDATE_INT);
        $dimensionSet = $index === false ? null : ($this->dimensionSetsForCategory($product->category)[$index] ?? null);

        if ($dimensionSet === null) {
            $this->sizePresetId = '';
            $this->addError('sizePresetId', 'Ukuran ini sudah tidak tersedia.');

            return;
        }

        $fieldByKey = ['bentuk' => 'shape', 'panjang' => 'length', 'lebar' => 'width'];
        $this->specificationInputs = $product->category->specifications
            ->mapWithKeys(fn (ProductSpecification $specification): array => [
                $specification->key => array_key_exists($specification->key, $fieldByKey)
                    ? (string) ($dimensionSet[$fieldByKey[$specification->key]] ?? '')
                    : '',
            ])
            ->all();

        if ($selectedDiameter !== '') {
            $this->specificationInputs['diameter_besi'] = $selectedDiameter;
        }

        $this->syncAgreedPriceFromSpecifications();
    }

    public function selectDiameterPreset(string $diameterPresetId): void
    {
        if ($this->productId === null || ! str_starts_with($diameterPresetId, 'diameter:')) {
            return;
        }

        $index = filter_var(substr($diameterPresetId, strlen('diameter:')), FILTER_VALIDATE_INT);
        $product = Product::query()->with('category.specifications')->findOrFail($this->productId);
        $dimensionSet = $index === false ? null : ($this->dimensionSetsForCategory($product->category)[$index] ?? null);

        if ($dimensionSet === null || blank($dimensionSet['diameter'] ?? null)) {
            $this->addError('diameterPresetId', 'Diameter ini sudah tidak tersedia.');

            return;
        }

        $this->diameterPresetId = $diameterPresetId;
        $this->specificationInputs['diameter_besi'] = (string) $dimensionSet['diameter'];
        unset($this->customSpecificationInputs['diameter_besi']);
        $this->priceBasis = 'weight';
        $this->agreedPrice = is_numeric($dimensionSet['price'] ?? null) ? (string) $dimensionSet['price'] : '';
        $this->resetValidation('diameterPresetId');
    }

    private function appendOrderItem(): void
    {
        $validated = $this->validate([
            'productId' => ['required', 'integer', 'exists:products,id'],
            'variantId' => ['nullable', 'integer', 'exists:product_variants,id'],
            'unitOptionId' => ['required', 'integer', 'exists:product_unit_options,id'],
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'estimatedWeight' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'priceBasis' => ['required', Rule::in(['weight', 'unit', 'fixed'])],
            'agreedPrice' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'specifications' => ['nullable', 'string', 'max:1000'],
            'specificationInputs' => ['array', 'max:30'],
            'specificationInputs.*' => ['string', 'max:500'],
            'customSpecificationInputs' => ['array', 'max:30'],
            'customSpecificationInputs.*' => ['string', 'max:500'],
            'sizePresetId' => ['nullable', 'string', 'max:40'],
            'diameterPresetId' => ['nullable', 'string', 'max:40'],
            'diameter' => ['nullable', 'string', 'max:80'],
            'shape' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $product = Product::query()->with(['unit', 'category.specifications', 'variants'])->where('is_active', true)->findOrFail($validated['productId']);
        if ($product->variants()->where('is_active', true)->exists() && $this->variantId === null) {
            throw ValidationException::withMessages(['variantId' => 'Pilih variasi barang terlebih dahulu.']);
        }
        $variant = $this->variantId !== null
            ? $product->variants()->where('is_active', true)->findOrFail($this->variantId)
            : null;
        $unitOption = ProductUnitOption::query()
            ->with('unit')
            ->where('product_id', $product->id)
            ->where('product_variant_id', $variant?->id)
            ->whereNotNull('price')
            ->findOrFail($validated['unitOptionId']);
        $specificationData = $this->normalizeOrderSpecifications($product->category->specifications);
        $dimensionSets = $this->dimensionSetsForCategory($product->category);
        $usesDiameterPrices = $variant === null && $this->hasConfiguredDiameterPrices($product->category);

        if ($variant === null && $this->hasConfiguredSizeOptions($product->category) && ! str_starts_with($this->sizePresetId, 'dimension:') && $this->sizePresetId !== '__custom__') {
            throw ValidationException::withMessages(['sizePresetId' => 'Pilih ukuran barang terlebih dahulu.']);
        }

        if (str_starts_with($this->sizePresetId, 'dimension:')) {
            $index = filter_var(substr($this->sizePresetId, strlen('dimension:')), FILTER_VALIDATE_INT);
            $dimensionSet = $index === false ? null : ($dimensionSets[$index] ?? null);

            if ($dimensionSet === null) {
                throw ValidationException::withMessages(['sizePresetId' => 'Pilih ukuran yang masih tersedia.']);
            }

            foreach (['bentuk' => 'shape', 'panjang' => 'length', 'lebar' => 'width'] as $key => $field) {
                if (trim($specificationData['values'][$key] ?? '') !== trim($dimensionSet[$field])) {
                    throw ValidationException::withMessages(['sizePresetId' => 'Pilihan ukuran berubah. Pilih ukuran dari daftar kembali.']);
                }
            }
        }

        if ($usesDiameterPrices && blank($specificationData['values']['diameter_besi'] ?? null)) {
            throw ValidationException::withMessages(['diameterPresetId' => 'Pilih diameter besi terlebih dahulu.']);
        }

        foreach ($product->category->specifications as $specification) {
            if (! $this->isHiddenOrderSpecification($specification)
                && $specification->is_required
                && ! in_array($specification->key, ['bentuk', 'panjang', 'lebar', 'diameter_besi'], true)
                && blank($specificationData['values'][$specification->key] ?? null)) {
                throw ValidationException::withMessages(['specificationInputs.'.$specification->key => 'Spesifikasi '.$specification->name.' wajib dipilih.']);
            }
        }

        $price = (float) $unitOption->price;
        $priceBasis = $product->pricing_method === 'weight' || $usesDiameterPrices ? 'weight' : $validated['priceBasis'];

        if ($usesDiameterPrices) {
            $dimensionSet = collect($dimensionSets)->first(fn (array $set): bool => mb_strtolower(trim((string) ($set['diameter'] ?? ''))) === mb_strtolower(trim($specificationData['values']['diameter_besi'] ?? '')));

            if (! is_numeric($dimensionSet['price'] ?? null) || (float) $dimensionSet['price'] <= 0) {
                throw ValidationException::withMessages(['diameterPresetId' => 'Harga untuk diameter ini belum tersedia. Lengkapi harga per kg di Atribut Kategori.']);
            }

            $price = (float) $dimensionSet['price'];
        }

        $weight = filled($validated['estimatedWeight']) ? (float) $validated['estimatedWeight'] : null;

        if ($priceBasis === 'weight' && $weight === null) {
            $this->addError('estimatedWeight', 'Masukkan berat estimasi untuk menghitung nilai pesanan per kilogram.');

            return;
        }

        $lineTotal = match ($priceBasis) {
            'weight' => round((float) $weight * $price, 2),
            'unit' => round((float) $validated['quantity'] * $price, 2),
            default => $price,
        };

        $labels = $variant !== null
            ? array_merge($specificationData['labels'], $this->orderVariantSnapshot($variant))
            : $specificationData['labels'];
        if (filled($validated['specifications'])) {
            $labels['Rincian'] = trim($validated['specifications']);
        }

        $diameter = $variant?->diameter ?: ($specificationData['values']['diameter_besi'] ?? null);
        $shape = $variant?->shape ?: ($specificationData['values']['bentuk'] ?? null);

        $this->orderItems[] = [
            'key' => (string) Str::uuid(),
            'added_at' => now('Asia/Jakarta')->toIso8601String(),
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => (float) $validated['quantity'],
            'stock_basis' => $product->pricing_method === 'weight' ? 'weight' : 'unit',
            'stock_unit' => $unitOption->unit->abbreviation,
            'estimated_weight' => $weight,
            'actual_weight' => null,
            'price_basis' => $priceBasis,
            'agreed_price' => $price,
            'total_price' => $lineTotal,
            'specifications' => $labels,
            'diameter' => $diameter,
            'shape' => $shape,
            'notes' => $validated['notes'] ?: null,
        ];
        $this->selectedOrderItemKeys[] = $this->orderItems[array_key_last($this->orderItems)]['key'];

        $this->reset(['productId', 'variantId', 'unitOptionId', 'specifications', 'diameter', 'shape', 'estimatedWeight', 'agreedPrice', 'notes', 'sizePresetId', 'diameterPresetId']);
        $this->specificationInputs = [];
        $this->customSpecificationInputs = [];
        $this->quantity = '1';
        $this->priceBasis = 'unit';
        $this->showProductDetails = false;
        $this->resetValidation();
    }

    public function addSelectedToOrderCart(): void
    {
        $product = $this->productId !== null
            ? Product::query()->where('is_active', true)->find($this->productId)
            : null;

        if ($product?->variants()->where('is_active', true)->exists() && $this->variantId === null) {
            $this->addError('variantId', 'Pilih variasi barang terlebih dahulu.');

            return;
        }

        if (count($this->orderItems) >= 50) {
            $this->addError('orderItems', 'Keranjang pesanan maksimal 50 jenis barang.');

            return;
        }

        $this->appendOrderItem();
    }

    public function updateOrderItemQuantity(string $key, mixed $quantity): void
    {
        $validated = Validator::make(['quantity' => $quantity], [
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
        ])->validate();

        foreach ($this->orderItems as &$item) {
            if ($item['key'] !== $key) {
                continue;
            }

            if ($item['price_basis'] === 'weight') {
                $item['estimated_weight'] = (float) $validated['quantity'];
                $item['total_price'] = round((float) $item['estimated_weight'] * (float) $item['agreed_price'], 2);
            } else {
                $item['quantity'] = (float) $validated['quantity'];
                $item['total_price'] = $item['price_basis'] === 'unit'
                    ? round((float) $item['quantity'] * (float) $item['agreed_price'], 2)
                    : (float) $item['agreed_price'];
            }

            break;
        }
        unset($item);
    }

    public function removeOrderItem(string $key): void
    {
        $this->orderItems = array_values(array_filter($this->orderItems, fn (array $item): bool => $item['key'] !== $key));
        $this->selectedOrderItemKeys = array_values(array_filter($this->selectedOrderItemKeys, fn (string $selectedKey): bool => $selectedKey !== $key));
    }

    public function toggleOrderDateSelection(string $date): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }

        $dateKeys = collect($this->orderItems)
            ->filter(fn (array $item): bool => Carbon::parse($item['added_at'] ?? now('Asia/Jakarta'))->timezone('Asia/Jakarta')->toDateString() === $date)
            ->pluck('key')
            ->all();
        $allSelected = $dateKeys !== [] && count(array_intersect($dateKeys, $this->selectedOrderItemKeys)) === count($dateKeys);

        $this->selectedOrderItemKeys = $allSelected
            ? array_values(array_diff($this->selectedOrderItemKeys, $dateKeys))
            : array_values(array_unique([...$this->selectedOrderItemKeys, ...$dateKeys]));
    }

    public function createOrder(): void
    {
        if ($this->orderItems === [] || $this->selectedOrderItemKeys === []) {
            $this->addError('orderItems', 'Pilih barang yang akan dimasukkan ke pesanan.');

            return;
        }

        $validated = $this->validate([
            'customerName' => ['required', 'string', 'max:160'],
            'customerPhone' => ['nullable', 'string', 'max:40'],
            'orderDate' => ['required', 'date', 'before_or_equal:today'],
            'estimatedCompletionDate' => ['nullable', 'date', 'after_or_equal:orderDate'],
            'orderItems' => ['required', 'array', 'min:1', 'max:50'],
            'orderItems.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'orderItems.*.key' => ['required', 'string', 'max:64'],
            'orderItems.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'orderItems.*.stock_basis' => ['required', Rule::in(['unit', 'weight'])],
            'orderItems.*.stock_unit' => ['required', 'string', 'max:32'],
            'orderItems.*.estimated_weight' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'orderItems.*.price_basis' => ['required', Rule::in(['weight', 'unit', 'fixed'])],
            'orderItems.*.agreed_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'orderItems.*.specifications' => ['array', 'max:10'],
            'orderItems.*.specifications.*' => ['string', 'max:1000'],
            'orderItems.*.diameter' => ['nullable', 'string', 'max:80'],
            'orderItems.*.shape' => ['nullable', 'string', 'max:100'],
            'orderItems.*.notes' => ['nullable', 'string', 'max:2000'],
            'createToken' => ['required', 'uuid'],
        ], [
            'customerName.required' => 'Nama pelanggan wajib diisi.',
            'orderDate.before_or_equal' => 'Tanggal pemesanan tidak boleh di masa depan.',
            'estimatedCompletionDate.after_or_equal' => 'Jadwal pengambilan tidak boleh sebelum tanggal pemesanan.',
        ]);
        $selectedOrderItemKeys = $this->selectedOrderItemKeys;
        $validated['orderItems'] = array_values(array_filter(
            $validated['orderItems'],
            fn (array $item): bool => in_array($item['key'], $selectedOrderItemKeys, true),
        ));

        $order = DB::transaction(function () use ($validated): CustomOrder {
            $existingOrder = CustomOrder::query()->where('request_key', $validated['createToken'])->first();

            if ($existingOrder !== null) {
                return $existingOrder;
            }

            $normalizedItems = [];
            $total = 0.0;

            foreach ($validated['orderItems'] as $item) {
                $product = Product::query()->with('unit')->where('is_active', true)->lockForUpdate()->findOrFail($item['product_id']);
                $weight = filled($item['estimated_weight']) ? (float) $item['estimated_weight'] : null;
                $price = filled($item['agreed_price']) ? (float) $item['agreed_price'] : null;
                $itemTotal = match ($item['price_basis']) {
                    'weight' => $weight !== null && $price !== null ? round($weight * $price, 2) : 0,
                    'unit' => $price !== null ? round((float) $item['quantity'] * $price, 2) : 0,
                    default => $price ?? 0,
                };

                $normalizedItems[] = [
                    'product' => $product,
                    'quantity' => (float) $item['quantity'],
                    'stock_basis' => $product->pricing_method === 'weight' ? 'weight' : 'unit',
                    'stock_unit' => $product->pricing_method === 'weight' ? 'kg' : $product->unit->abbreviation,
                    'estimated_weight' => $weight,
                    'price_basis' => $item['price_basis'],
                    'agreed_price' => $price,
                    'total_price' => $itemTotal,
                    'specifications' => $item['specifications'] ?: null,
                    'diameter' => $item['diameter'] ?: null,
                    'shape' => $item['shape'] ?: null,
                    'notes' => $item['notes'] ?: null,
                ];
                $total += $itemTotal;
            }

            $firstItem = $normalizedItems[0];
            $order = CustomOrder::create([
                'order_number' => 'ORD-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(5)),
                'request_key' => $validated['createToken'],
                'created_by' => auth()->id(),
                'product_id' => $firstItem['product']->id,
                'product_name' => $firstItem['product']->name,
                'customer_name' => trim($validated['customerName']),
                'customer_phone' => $validated['customerPhone'] ?: null,
                'order_date' => $validated['orderDate'],
                'specifications' => $firstItem['specifications'],
                'diameter' => $firstItem['diameter'],
                'shape' => $firstItem['shape'],
                'quantity' => $firstItem['quantity'],
                'stock_basis' => $firstItem['stock_basis'],
                'stock_unit' => $firstItem['stock_unit'],
                'estimated_weight' => $firstItem['estimated_weight'],
                'price_basis' => $firstItem['price_basis'],
                'agreed_price' => $firstItem['agreed_price'] ?? 0,
                'total_price' => round($total, 2),
                'estimated_completion_date' => $validated['estimatedCompletionDate'] ?: null,
                'notes' => $validated['orderItems'][0]['notes'] ?: null,
                'status' => 'pending',
            ]);

            foreach ($normalizedItems as $item) {
                $order->items()->create([
                    'product_id' => $item['product']->id,
                    'product_name' => $item['product']->name,
                    'quantity' => $item['quantity'],
                    'stock_basis' => $item['stock_basis'],
                    'stock_unit' => $item['stock_unit'],
                    'estimated_weight' => $item['estimated_weight'],
                    'price_basis' => $item['price_basis'],
                    'agreed_price' => $item['agreed_price'],
                    'total_price' => $item['total_price'],
                    'specifications' => $item['specifications'],
                    'diameter' => $item['diameter'],
                    'shape' => $item['shape'],
                    'notes' => $item['notes'],
                ]);
            }

            $this->recordStatus($order, null, 'pending');

            return $order;
        });

        $remainingOrderItems = array_values(array_filter(
            $this->orderItems,
            fn (array $item): bool => ! in_array($item['key'], $selectedOrderItemKeys, true),
        ));
        $this->resetForm();
        $this->orderItems = $remainingOrderItems;
        $this->selectedOrderItemKeys = [];
        session()->flash('status', 'Pesanan '.$order->order_number.' berhasil dicatat.');
    }

    public function saveActualWeight(int $orderId): void
    {
        $this->saveOrderItemDetails($orderId, 'made');
        session()->flash('status', 'Detail jumlah, berat, dan harga pesanan diperbarui.');
    }

    public function preparePayment(int $orderId): void
    {
        $order = CustomOrder::query()->with('items')->findOrFail($orderId);

        if (! in_array($order->status, ['pending', 'producing', 'made', 'ready'], true)) {
            throw ValidationException::withMessages(['orderStatus' => 'Pembayaran hanya dapat diproses untuk pesanan yang masih aktif.']);
        }

        $this->expandedOrderId = $order->id;
        $this->paymentOrderId = $order->id;
        $this->amountReceived = '';
        $this->paymentToken = (string) Str::uuid();
        $this->loadItemChanges($order);
        $this->resetValidation();
    }

    public function confirmPayment(): void
    {
        if ($this->paymentOrderId === null) {
            return;
        }

        $validated = $this->validate([
            'amountReceived' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'paymentToken' => ['required', 'uuid'],
            'itemChanges' => ['required', 'array', 'min:1', 'max:50'],
            'itemChanges.*.actual_weight' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'itemChanges.*.agreed_price' => ['nullable', 'numeric', 'gt:0', 'max:9999999999999.99'],
        ]);

        $result = DB::transaction(function () use ($validated): Sale {
            $existingSale = Sale::query()->where('request_key', $validated['paymentToken'])->first();

            if ($existingSale !== null) {
                return $existingSale->load('items');
            }

            $order = CustomOrder::query()->with('items')->lockForUpdate()->findOrFail($this->paymentOrderId);

            if (! in_array($order->status, ['pending', 'producing', 'made', 'ready'], true)) {
                throw ValidationException::withMessages(['orderStatus' => 'Pesanan ini sudah diproses atau tidak lagi aktif.']);
            }

            $total = 0.0;
            $saleItems = [];

            foreach ($order->items as $item) {
                $changes = $validated['itemChanges'][$item->id] ?? [];
                $actualWeight = filled($changes['actual_weight'] ?? null)
                    ? (float) $changes['actual_weight']
                    : ($item->actual_weight !== null ? (float) $item->actual_weight : ($item->estimated_weight !== null ? (float) $item->estimated_weight : null));
                $price = filled($changes['agreed_price'] ?? null)
                    ? (float) $changes['agreed_price']
                    : ($item->agreed_price !== null ? (float) $item->agreed_price : null);

                if ($item->stock_basis === 'weight' && ($actualWeight === null || $actualWeight <= 0)) {
                    throw ValidationException::withMessages(['itemChanges.'.$item->id.'.actual_weight' => 'Berat aktual barang wajib diisi.']);
                }

                if ($price === null || $price <= 0) {
                    throw ValidationException::withMessages(['itemChanges.'.$item->id.'.agreed_price' => 'Harga akhir barang wajib diisi.']);
                }

                $lineTotal = match ($item->price_basis) {
                    'weight' => round((float) $actualWeight * $price, 2),
                    'unit' => round((float) $item->quantity * $price, 2),
                    default => round($price, 2),
                };

                $previousActualWeight = $item->actual_weight !== null ? (float) $item->actual_weight : null;
                $item->actual_weight = $actualWeight;
                $item->agreed_price = $price;
                $item->total_price = $lineTotal;
                $item->save();

                $total += $lineTotal;
                $saleItems[] = [$item, $lineTotal, $previousActualWeight];
            }

            $total = round($total, 2);

            if ((float) $validated['amountReceived'] < $total) {
                throw ValidationException::withMessages(['amountReceived' => 'Uang tunai belum mencukupi total tagihan.']);
            }

            $sale = Sale::create([
                'invoice_number' => 'INV-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(5)),
                'request_key' => $validated['paymentToken'],
                'user_id' => auth()->id(),
                'customer_name' => $order->customer_name,
                'custom_order_id' => $order->id,
                'subtotal' => $total,
                'discount' => 0,
                'total' => $total,
                'payment_method' => 'cash',
                'amount_received' => $validated['amountReceived'],
                'change_amount' => round((float) $validated['amountReceived'] - $total, 2),
                'payment_status' => 'paid',
            ]);

            foreach ($saleItems as [$item, $lineTotal, $previousActualWeight]) {
                $product = $item->product_id ? Product::withTrashed()->lockForUpdate()->find($item->product_id) : null;

                if ($product === null) {
                    throw ValidationException::withMessages(['orderStatus' => 'Barang '.$item->product_name.' tidak ditemukan untuk diproses.']);
                }

                $stockQuantity = $item->stock_basis === 'weight'
                    ? (float) $item->actual_weight
                    : (float) $item->quantity;
                $stock = InventoryLevel::query()
                    ->where('product_id', $product->id)
                    ->where('inventory_type', 'finished')
                    ->lockForUpdate()
                    ->first();

                if ($stock === null) {
                    throw ValidationException::withMessages(['orderStatus' => 'Stok barang '.$item->product_name.' tidak ditemukan.']);
                }

                if ($item->stock_basis === 'weight') {
                    $previousReadyWeight = (float) ($previousActualWeight ?? 0);
                    $weightDifference = round($stockQuantity - $previousReadyWeight, 3);

                    if ($weightDifference !== 0.0) {
                        $adjustedBalance = (float) $stock->quantity + $weightDifference;

                        if ($adjustedBalance < 0) {
                            throw ValidationException::withMessages(['orderStatus' => 'Berat aktual '.$item->product_name.' melebihi stok yang tersedia.']);
                        }

                        $stock->update(['quantity' => $adjustedBalance]);
                        StockMovement::create([
                            'product_id' => $product->id,
                            'user_id' => auth()->id(),
                            'custom_order_id' => $order->id,
                            'custom_order_item_id' => $item->id,
                            'movement_type' => 'custom_order_weight_adjustment',
                            'quantity' => $weightDifference,
                            'balance_after' => $adjustedBalance,
                            'inventory_type' => 'finished',
                            'reference' => $order->order_number,
                        ]);
                        $stock->refresh();
                    }
                }

                if ((float) $stock->quantity < $stockQuantity) {
                    throw ValidationException::withMessages(['orderStatus' => 'Stok barang '.$item->product_name.' tidak mencukupi untuk penyerahan.']);
                }

                $stock->decrement('quantity', $stockQuantity);
                $balance = (float) $stock->fresh()->quantity;
                $sale->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $item->product_name,
                    'unit_name' => $item->price_basis === 'weight' ? 'kg' : $item->stock_unit,
                    'pricing_basis' => $item->price_basis === 'fixed' ? 'custom' : $item->price_basis,
                    'quantity' => $item->quantity,
                    'actual_weight' => $item->actual_weight,
                    'specifications' => array_filter(array_merge($item->specifications ?? [], [
                        'Diameter' => $item->diameter,
                        'Bentuk' => $item->shape,
                    ])),
                    'notes' => $item->notes,
                    'unit_price' => $item->agreed_price,
                    'unit_cost' => $product->purchase_price,
                    'line_total' => $lineTotal,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => auth()->id(),
                    'sale_id' => $sale->id,
                    'custom_order_id' => $order->id,
                    'custom_order_item_id' => $item->id,
                    'movement_type' => 'custom_order_delivery',
                    'quantity' => -1 * $stockQuantity,
                    'balance_after' => $balance,
                    'inventory_type' => 'finished',
                    'reference' => $sale->invoice_number,
                ]);
            }

            $firstItem = $order->items->first();
            $fromStatus = $order->status;
            $order->fill([
                'status' => 'delivered',
                'actual_weight' => $firstItem?->actual_weight,
                'agreed_price' => $firstItem?->agreed_price ?? 0,
                'total_price' => $total,
            ])->save();
            $this->recordStatus($order, $fromStatus, 'delivered', 'Pembayaran tunai diterima. Transaksi '.$sale->invoice_number.'.');

            CustomOrderPayment::create([
                'custom_order_id' => $order->id,
                'user_id' => auth()->id(),
                'request_key' => $validated['paymentToken'],
                'amount' => $total,
                'amount_received' => $validated['amountReceived'],
                'change_amount' => round((float) $validated['amountReceived'] - $total, 2),
                'balance_before' => $total,
                'balance_after' => 0,
                'payment_method' => 'cash',
                'paid_at' => now(),
            ]);

            return $sale->load('items');
        });

        $this->paymentOrderId = null;
        $this->amountReceived = '';
        $this->paymentToken = (string) Str::uuid();
        $this->itemChanges = [];
        session()->flash('status', 'Pesanan lunas. Transaksi '.$result->invoice_number.' tercatat di daftar Pesanan dan Transaksi.');
        $this->redirectRoute('orders.custom');
    }

    public function closePayment(): void
    {
        $this->paymentOrderId = null;
        $this->amountReceived = '';
        $this->itemChanges = [];
        $this->resetValidation();
    }

    public function transitionOrderStatus(int $orderId, string $toStatus): void
    {
        abort_unless(in_array($toStatus, ['producing', 'made', 'ready', 'canceled'], true), 422);

        DB::transaction(function () use ($orderId, $toStatus): void {
            $order = CustomOrder::query()->with('items')->lockForUpdate()->findOrFail($orderId);
            $allowedTransitions = [
                'pending' => ['producing', 'canceled'],
                'producing' => ['made', 'canceled'],
                'made' => ['ready', 'canceled'],
            ];

            if (! in_array($toStatus, $allowedTransitions[$order->status] ?? [], true)) {
                throw ValidationException::withMessages(['orderStatus' => 'Perubahan status pesanan ini tidak diizinkan.']);
            }

            if ($toStatus === 'canceled' && mb_strlen(trim($this->cancellationReason)) > 1000) {
                throw ValidationException::withMessages(['cancellationReason' => 'Alasan pembatalan maksimal 1.000 karakter.']);
            }

            if ($toStatus === 'made') {
                $this->saveItemChangesOnOrder($order);
            }

            if ($toStatus === 'ready') {
                $this->saveItemChangesOnOrder($order);
            }

            if ($toStatus === 'ready') {
                $this->applyStockMovement($order, 'ready');
            }

            $fromStatus = $order->status;
            $order->status = $toStatus;
            $order->save();
            $reason = $toStatus === 'canceled' && filled($this->cancellationReason) ? trim($this->cancellationReason) : null;
            $this->recordStatus($order, $fromStatus, $toStatus, $reason);
        });

        if ($toStatus === 'canceled') {
            $this->cancellationReason = '';
        }

        session()->flash('status', 'Status pesanan berhasil diperbarui.');
    }

    public function changeOrderStatus(int $orderId, string $toStatus): void
    {
        $order = CustomOrder::query()->with('items')->findOrFail($orderId);

        if ($order->status === $toStatus) {
            return;
        }

        if ($toStatus === 'delivered') {
            $this->preparePayment($orderId);

            return;
        }

        if (in_array($toStatus, ['made', 'ready'], true)) {
            $this->showDetails($orderId);
        }

        $this->transitionOrderStatus($orderId, $toStatus);
    }

    public function toggleDetails(int $orderId): void
    {
        $this->expandedOrderId = $this->expandedOrderId === $orderId ? null : $orderId;
        $this->paymentOrderId = null;
        $this->reset('cancellationReason');
        $this->resetValidation();
    }

    public function showDetails(int $orderId): void
    {
        $this->expandedOrderId = $orderId;
        $order = CustomOrder::query()->with('items')->findOrFail($orderId);
        $this->loadItemChanges($order);
        $this->paymentOrderId = null;
        $this->reset('cancellationReason');
        $this->resetValidation();
    }

    public function render(): View
    {
        $selectedProduct = $this->productId
            ? Product::query()->with(['brand', 'unit', 'category.specifications', 'variants' => fn ($query) => $query->where('is_active', true)->with('unitOptions.unit', 'unitOptions.variant'), 'inventoryLevels', 'unitOptions.unit', 'unitOptions.variant'])->where('is_active', true)->find($this->productId)
            : null;
        $selectedVariant = $selectedProduct?->variants->firstWhere('id', $this->variantId);
        $selectedOrderOptions = $selectedProduct?->variants->isNotEmpty()
            ? ($selectedVariant?->unitOptions ?? collect())
            : ($selectedProduct?->unitOptions ?? collect());
        $orderCartGroups = collect($this->orderItems)->groupBy(
            fn (array $item): string => Carbon::parse($item['added_at'] ?? now('Asia/Jakarta'))->timezone('Asia/Jakarta')->toDateString(),
        );
        $selectedOrderItems = collect($this->orderItems)->whereIn('key', $this->selectedOrderItemKeys);
        $visibleOrderSpecifications = $selectedProduct?->category->specifications
            ->reject(fn (ProductSpecification $specification): bool => $this->isHiddenOrderSpecification($specification))
            ->values() ?? collect();

        return view('livewire.orders.manage-custom-orders', [
            'products' => Product::query()->with(['brand', 'category'])
                ->where('is_active', true)
                ->when($this->productCategoryFilter !== '', fn ($query) => $query->where('category_id', $this->productCategoryFilter))
                ->when($this->productSearch, fn ($query) => $query->where(fn ($query) => $query
                    ->where('name', 'like', '%'.$this->productSearch.'%')
                    ->orWhere('sku', 'like', '%'.$this->productSearch.'%')))
                ->orderBy('name')->limit(100)->get(),
            'productCategories' => Category::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedProduct' => $selectedProduct,
            'selectedVariant' => $selectedVariant,
            'selectedOrderOptions' => $selectedOrderOptions->whereNotNull('price'),
            'orderCartGroups' => $orderCartGroups,
            'selectedOrderItems' => $selectedOrderItems->values(),
            'orderCartSubtotal' => round((float) $selectedOrderItems->sum(fn (array $item): float => (float) $item['total_price']), 2),
            'visibleOrderSpecifications' => $visibleOrderSpecifications,
            'dimensionSets' => $selectedProduct ? $this->dimensionSetsForCategory($selectedProduct->category) : [],
            'orders' => CustomOrder::query()
                ->with(['creator', 'items.product.brand', 'items.product.category', 'statusHistories.user', 'stockMovements.user'])
                ->whereNotIn('status', ['delivered', 'canceled'])
                ->when($this->search, fn ($query) => $query->where(fn ($query) => $query
                    ->where('order_number', 'like', '%'.$this->search.'%')
                    ->orWhere('customer_name', 'like', '%'.$this->search.'%')
                    ->orWhere('customer_phone', 'like', '%'.$this->search.'%')))
                ->when($this->statusFilter, fn ($query) => $query->where('status', $this->statusFilter))
                ->latest('order_date')
                ->latest('id')
                ->paginate(12),
        ]);
    }

    /**
     * @param  Collection<int, ProductSpecification>  $specifications
     * @return array{values: array<string, string>, custom_keys: array<int, string>, labels: array<string, string>}
     */
    private function normalizeOrderSpecifications(Collection $specifications): array
    {
        $values = [];
        $customKeys = [];
        $labels = [];

        foreach ($specifications as $specification) {
            if ($this->isHiddenOrderSpecification($specification)) {
                continue;
            }

            $selected = $this->specificationInputs[$specification->key] ?? '';
            $isCustom = $selected === '__custom__';
            $value = trim($isCustom
                ? ($this->customSpecificationInputs[$specification->key] ?? '')
                : $selected);

            if ($isCustom) {
                $customKeys[] = $specification->key;
            }

            if ($value !== '') {
                $values[$specification->key] = $value;
                $labels[$specification->name] = $value;
            }
        }

        return ['values' => $values, 'custom_keys' => $customKeys, 'labels' => $labels];
    }

    /** @param \Illuminate\Database\Eloquent\Collection<int, ProductVariant> $variants
     * @param  array<string, string>  $specifications
     */
    private function findMatchingOrderVariant(Collection $variants, array $specifications): ?ProductVariant
    {
        return $variants->first(function (ProductVariant $variant) use ($specifications): bool {
            $variantSpecifications = collect($variant->specifications)->sortKeys()->all();

            return $variant->is_active
                && $variantSpecifications !== []
                && collect($specifications)->only(array_keys($variantSpecifications))->sortKeys()->all() === $variantSpecifications;
        });
    }

    /** @return array<string, string> */
    private function orderVariantSnapshot(ProductVariant $variant): array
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

    /** @return array<int, array{shape: string, length: string, width: string, diameter: string, price: float|null}> */
    private function dimensionSetsForCategory(Category $category): array
    {
        if (is_array($category->dimension_sets) && $category->dimension_sets !== []) {
            $dimensionSets = array_map(fn (array $set): array => [
                'shape' => (string) ($set['shape'] ?? ''),
                'length' => (string) ($set['length'] ?? ''),
                'width' => (string) ($set['width'] ?? ''),
                'diameter' => (string) ($set['diameter'] ?? ''),
                'price' => ($set['type'] ?? null) === 'size' || ! is_numeric($set['price'] ?? null) ? null : (float) $set['price'],
                'price_unit' => (string) ($set['price_unit'] ?? 'kg'),
            ], $category->dimension_sets);

            return $this->removeBarLengthOptions($category, $dimensionSets);
        }

        $fieldByKey = ['shape' => 'bentuk', 'length' => 'panjang', 'width' => 'lebar', 'diameter' => 'diameter_besi'];
        $specifications = $category->specifications->keyBy('key');
        $rowCount = max([0, ...array_map(
            fn (string $key): int => count($specifications->get($key)?->options ?? []),
            array_values($fieldByKey),
        )]);
        $dimensionSets = [];

        for ($index = 0; $index < $rowCount; $index++) {
            $dimensionSet = [];

            foreach ($fieldByKey as $field => $key) {
                $dimensionSet[$field] = (string) ($specifications->get($key)?->options[$index] ?? '');
            }

            if (collect($dimensionSet)->contains(fn (string $value): bool => filled($value))) {
                $dimensionSet['price'] = null;
                $dimensionSets[] = $dimensionSet;
            }
        }

        return $this->removeBarLengthOptions($category, $dimensionSets);
    }

    /**
     * @param  array<int, array{shape: string, length: string, width: string, diameter: string, price: float|null}>  $dimensionSets
     * @return array<int, array{shape: string, length: string, width: string, diameter: string, price: float|null}>
     */
    private function removeBarLengthOptions(Category $category, array $dimensionSets): array
    {
        if (! $category->specifications->contains(fn (ProductSpecification $specification): bool => $this->isHiddenOrderSpecification($specification, 'panjang_batang'))) {
            return $dimensionSets;
        }

        return array_map(fn (array $set): array => [...$set, 'length' => ''], $dimensionSets);
    }

    private function isHiddenOrderSpecification(ProductSpecification $specification, ?string $field = null): bool
    {
        $normalizedSpecification = Str::snake(Str::lower($specification->key.' '.$specification->name));

        if ($field !== null) {
            return str_contains($normalizedSpecification, $field);
        }

        return str_contains($normalizedSpecification, 'panjang_batang')
            || str_contains($normalizedSpecification, 'berat_per_batang');
    }

    private function hasConfiguredDiameterPrices(Category $category): bool
    {
        return collect($this->dimensionSetsForCategory($category))->contains(fn (array $set): bool => filled($set['diameter']));
    }

    private function hasConfiguredSizeOptions(Category $category): bool
    {
        return collect($this->dimensionSetsForCategory($category))->contains(fn (array $set): bool => filled($set['shape']) || filled($set['length']) || filled($set['width']));
    }

    private function syncAgreedPriceFromSpecifications(): void
    {
        if ($this->productId === null) {
            return;
        }

        $product = Product::query()->with(['category.specifications', 'variants'])->find($this->productId);

        if ($product === null) {
            return;
        }

        $specificationData = $this->normalizeOrderSpecifications($product->category->specifications);

        if ($this->hasConfiguredDiameterPrices($product->category)) {
            $diameter = $specificationData['values']['diameter_besi'] ?? '';
            $dimensionSet = collect($this->dimensionSetsForCategory($product->category))->first(fn (array $set): bool => $diameter !== ''
                && mb_strtolower(trim($set['diameter'])) === mb_strtolower(trim($diameter)));

            $this->priceBasis = 'weight';
            $this->agreedPrice = is_numeric($dimensionSet['price'] ?? null) ? (string) $dimensionSet['price'] : '';

            return;
        }

        $variant = $this->findMatchingOrderVariant($product->variants, $specificationData['values']);
        $this->agreedPrice = (string) ($variant?->selling_price ?? $product->selling_price);
    }

    private function saveOrderItemDetails(int $orderId, string $requiredStatus): void
    {
        $validated = $this->validate([
            'itemChanges' => ['required', 'array', 'min:1', 'max:50'],
            'itemChanges.*.actual_weight' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'itemChanges.*.agreed_price' => ['nullable', 'numeric', 'gt:0', 'max:9999999999999.99'],
        ]);

        DB::transaction(function () use ($orderId, $requiredStatus, $validated): void {
            $order = CustomOrder::query()->with('items')->lockForUpdate()->findOrFail($orderId);

            if ($order->status !== $requiredStatus) {
                throw ValidationException::withMessages(['orderStatus' => 'Detail hanya dapat diperbarui pada tahap '.$requiredStatus.'.']);
            }

            $this->saveItemChangesOnOrder($order, $validated['itemChanges']);
            $this->recordStatus($order, $requiredStatus, $requiredStatus, 'Berat aktual dan harga pesanan diperbarui.');
        });
    }

    /** @param array<int, array{actual_weight?: string|null, agreed_price?: string|null}>|null $changes */
    private function saveItemChangesOnOrder(CustomOrder $order, ?array $changes = null): void
    {
        $changes ??= $this->itemChanges;
        $total = 0.0;

        foreach ($order->items as $item) {
            $values = $changes[$item->id] ?? [];
            $weight = filled($values['actual_weight'] ?? null)
                ? (float) $values['actual_weight']
                : ($item->actual_weight !== null ? (float) $item->actual_weight : null);
            $price = filled($values['agreed_price'] ?? null)
                ? (float) $values['agreed_price']
                : ($item->agreed_price !== null && (float) $item->agreed_price > 0 ? (float) $item->agreed_price : null);

            if ($item->stock_basis === 'weight' && ($weight === null || $weight <= 0)) {
                throw ValidationException::withMessages(['itemChanges.'.$item->id.'.actual_weight' => 'Berat aktual barang wajib diisi sebelum produksi selesai.']);
            }

            if ($item->price_basis === 'weight' && $price !== null && $weight === null) {
                throw ValidationException::withMessages(['itemChanges.'.$item->id.'.actual_weight' => 'Berat aktual diperlukan untuk menghitung harga per kilogram.']);
            }

            $itemTotal = match ($item->price_basis) {
                'weight' => $weight !== null && $price !== null ? round($weight * $price, 2) : 0,
                'unit' => $price !== null ? round((float) $item->quantity * $price, 2) : 0,
                default => $price ?? 0,
            };

            $item->actual_weight = $weight;
            $item->agreed_price = $price;
            $item->total_price = $itemTotal;
            $item->save();
            $total += $itemTotal;
        }

        $firstItem = $order->items->first();
        $order->fill([
            'actual_weight' => $firstItem?->actual_weight,
            'agreed_price' => $firstItem?->agreed_price ?? 0,
            'total_price' => round($total, 2),
        ])->save();
    }

    private function loadItemChanges(CustomOrder $order): void
    {
        $this->itemChanges = $order->items->mapWithKeys(fn (CustomOrderItem $item): array => [
            $item->id => [
                'actual_weight' => $item->actual_weight !== null ? (string) $item->actual_weight : '',
                'agreed_price' => $item->agreed_price !== null && (float) $item->agreed_price > 0 ? (string) $item->agreed_price : '',
            ],
        ])->all();
    }

    private function hasItemChanges(): bool
    {
        return $this->itemChanges !== [];
    }

    private function applyStockMovement(CustomOrder $order, string $toStatus): void
    {
        foreach ($order->items as $item) {
            $product = $item->product_id ? Product::withTrashed()->lockForUpdate()->find($item->product_id) : null;

            if ($product === null) {
                throw ValidationException::withMessages(['orderStatus' => 'Produk '.$item->product_name.' tidak lagi tersedia di katalog.']);
            }

            $movementType = $toStatus === 'ready' ? 'custom_order_ready' : 'custom_order_delivery';
            $stockDelta = $toStatus === 'ready' ? 1 : -1;
            $stockQuantity = $item->stock_basis === 'weight'
                ? (float) ($item->actual_weight ?? 0)
                : (float) $item->quantity;

            if ($toStatus === 'ready' && $item->stock_basis === 'weight' && $stockQuantity <= 0) {
                throw ValidationException::withMessages(['itemChanges.'.$item->id.'.actual_weight' => 'Berat aktual diperlukan sebelum barang ditandai siap diambil.']);
            }

            $stock = InventoryLevel::query()
                ->where('product_id', $product->id)
                ->where('inventory_type', 'finished')
                ->lockForUpdate()
                ->first();

            if ($stock === null) {
                $stock = InventoryLevel::create([
                    'product_id' => $product->id,
                    'inventory_type' => 'finished',
                    'quantity' => 0,
                ]);
            }

            $newBalance = (float) $stock->quantity + ($stockDelta * $stockQuantity);

            if ($newBalance < 0) {
                throw ValidationException::withMessages(['orderStatus' => 'Stok barang '.$item->product_name.' tidak mencukupi.']);
            }

            $stock->update(['quantity' => $newBalance]);
            StockMovement::create([
                'product_id' => $product->id,
                'user_id' => auth()->id(),
                'custom_order_id' => $order->id,
                'custom_order_item_id' => $item->id,
                'movement_type' => $movementType,
                'quantity' => $stockDelta * $stockQuantity,
                'balance_after' => $newBalance,
                'inventory_type' => 'finished',
                'reference' => $order->order_number,
            ]);
        }
    }

    private function recordStatus(CustomOrder $order, ?string $fromStatus, string $toStatus, ?string $reason = null): void
    {
        CustomOrderStatusHistory::create([
            'custom_order_id' => $order->id,
            'user_id' => auth()->id(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'reason' => $reason,
        ]);
    }

    private function resetForm(): void
    {
        $this->reset([
            'customerName', 'customerPhone', 'productId', 'variantId', 'unitOptionId', 'showProductDetails', 'specifications', 'diameter', 'shape',
            'estimatedWeight', 'agreedPrice', 'estimatedCompletionDate', 'notes', 'orderItems', 'sizePresetId', 'diameterPresetId',
            'selectedOrderItemKeys',
        ]);
        $this->specificationInputs = [];
        $this->customSpecificationInputs = [];
        $this->quantity = '1';
        $this->priceBasis = 'unit';
        $this->orderDate = now()->timezone('Asia/Jakarta')->toDateString();
        $this->createToken = (string) Str::uuid();
        $this->resetValidation();
    }
}
