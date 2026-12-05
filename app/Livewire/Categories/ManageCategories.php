<?php

namespace App\Livewire\Categories;

use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryLevel;
use App\Models\Product;
use App\Models\ProductSpecification;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class ManageCategories extends Component
{
    public string $search = '';

    public ?int $activeCategoryId = null;

    /** @var array<int, array<string, string>> */
    public array $dimensionStocks = [];

    public string $name = '';

    /** @var array<int, string> */
    public array $priceUnits = ['kg', 'pcs', 'batang', 'buah', 'meter', 'lembar', 'roll', 'ton', 'set', 'unit'];

    public ?int $editingCategoryId = null;

    public bool $showCategoryForm = false;

    public ?int $deletingCategoryId = null;

    public string $deletingCategoryName = '';

    public ?int $specificationCategoryId = null;

    public ?int $brandEditingProductId = null;

    public ?int $brandTemplateProductId = null;

    public bool $brandFormOpen = false;

    public string $brandName = '';

    public ?int $editingDimensionSetIndex = null;

    public ?string $editingDimensionType = null;

    public int $dimensionFormKey = 0;

    /** @var array<int, array{shape: string, length: string, width: string, height: string, diameter: string}> */
    public array $storedDimensionSets = [];

    public string $specificationName = '';

    public string $specificationKey = '';

    public string $specificationType = 'text';

    public string $measurementUnit = '';

    public string $specificationOptions = '';

    /** @var array{shape: array<int, string>, length: array<int, string>, width: array<int, string>, height: array<int, string>, diameter: array<int, string>, price: array<int, string>, price_unit: array<int, string>, prices: array<int, array<string, string>>} */
    public array $dimensionOptions = [
        'shape' => [''],
        'length' => [''],
        'width' => [''],
        'height' => [''],
        'diameter' => [''],
        'price' => [''],
        'price_unit' => ['kg'],
        'prices' => [[]],
    ];

    public bool $specificationAllowCustom = false;

    public bool $specificationRequired = false;

    public ?int $editingSpecificationId = null;

    public function mount(): void
    {
        $this->priceUnits = $this->configuredPriceUnits();
    }

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function selectCategory(int $categoryId): void
    {
        abort_unless(Category::query()->whereKey($categoryId)->exists(), 404);

        $this->activeCategoryId = $categoryId;
    }

    public function saveProductDimensionStocks(int $productId): void
    {
        abort_if($this->activeCategoryId === null, 404);

        $product = Product::query()
            ->with('category.specifications')
            ->where('category_id', $this->activeCategoryId)
            ->findOrFail($productId);
        $dimensionSets = collect(is_array($product->dimension_sets)
            ? $this->normalizeDimensionSets($product->dimension_sets)
            : $this->dimensionSetsForCategory($product->category));
        $hasDiameterOptions = $dimensionSets->contains(fn (array $set): bool => filled($set['diameter'] ?? null));
        $stockableDimensionSets = $dimensionSets
            ->filter(fn (array $set): bool => $hasDiameterOptions
                ? filled($set['diameter'] ?? null)
                : collect(['shape', 'length', 'width', 'height'])->contains(fn (string $field): bool => filled($set[$field] ?? null)))
            ->values();

        if ($stockableDimensionSets->isEmpty()) {
            $this->addError('dimensionStocks.'.$productId, 'Tambahkan ukuran terlebih dahulu sebelum mengatur stok per ukuran.');

            return;
        }

        $submittedStocks = $this->dimensionStocks[$productId] ?? [];
        $stocks = [];

        foreach ($stockableDimensionSets as $set) {
            $stockKey = $this->dimensionStockKey($set);
            $stockValue = $submittedStocks[$stockKey] ?? $product->dimension_stocks[$stockKey] ?? null;

            if (! is_numeric($stockValue) || (float) $stockValue < 0 || (float) $stockValue > 999999999999.999) {
                $this->addError('dimensionStocks.'.$productId.'.'.$stockKey, 'Isi stok varian dengan angka nol atau lebih.');

                return;
            }

            $stocks[$stockKey] = round((float) $stockValue, 3);
        }

        DB::transaction(function () use ($product, $stocks): void {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $stock = InventoryLevel::query()
                ->where('product_id', $lockedProduct->id)
                ->where('inventory_type', 'finished')
                ->lockForUpdate()
                ->firstOrCreate(['product_id' => $lockedProduct->id, 'inventory_type' => 'finished'], ['quantity' => 0]);
            $newBalance = round(array_sum($stocks), 3);
            $stockDelta = round($newBalance - (float) $stock->quantity, 3);

            $lockedProduct->dimension_stocks = [...($lockedProduct->dimension_stocks ?? []), ...$stocks];
            $lockedProduct->save();
            $stock->update(['quantity' => $newBalance]);

            if ($stockDelta !== 0.0) {
                StockMovement::create([
                    'product_id' => $lockedProduct->id,
                    'user_id' => auth()->id(),
                    'movement_type' => 'adjustment',
                    'quantity' => $stockDelta,
                    'balance_after' => $newBalance,
                    'inventory_type' => 'finished',
                    'notes' => 'Penyesuaian stok per ukuran melalui Spesifikasi',
                ]);
            }
        });

        $this->dimensionStocks[$productId] = collect($stocks)->map(fn (float $stock): string => (string) $stock)->all();
        $this->resetValidation('dimensionStocks.'.$productId);
        session()->flash('status', 'Stok per ukuran berhasil disimpan.');
    }

    public function addPriceUnit(): void
    {
        if (count($this->priceUnits) >= 20) {
            $this->addError('priceUnits', 'Maksimal 20 satuan harga.');

            return;
        }

        $this->priceUnits[] = '';
        $this->resetValidation('priceUnits');
    }

    public function removePriceUnit(int $index): void
    {
        abort_unless(array_key_exists($index, $this->priceUnits), 404);
        abort_unless(! in_array($this->priceUnits[$index], ['kg', 'pcs'], true), 404);

        if ($this->priceUnitIsInUse($this->priceUnits[$index])) {
            $this->addError('priceUnits', 'Satuan ini masih dipakai pada harga spesifikasi dan belum bisa dihapus.');

            return;
        }

        unset($this->priceUnits[$index]);
        $this->priceUnits = array_values($this->priceUnits);
        $this->resetValidation('priceUnits');
        $this->savePriceUnits();
    }

    public function savePriceUnits(): void
    {
        $validated = $this->validate([
            'priceUnits' => ['required', 'array', 'min:1', 'max:20'],
            'priceUnits.*' => ['required', 'string', 'max:24'],
        ], [
            'priceUnits.*.required' => 'Isi nama satuan atau hapus baris kosong.',
        ]);

        $priceUnits = collect($validated['priceUnits'])
            ->map(fn (string $unit): string => trim($unit))
            ->unique(fn (string $unit): string => mb_strtolower($unit))
            ->values();

        if ($priceUnits->contains(fn (string $unit): bool => $unit === '') || ! $priceUnits->contains('kg') || ! $priceUnits->contains('pcs')) {
            $this->addError('priceUnits', 'Satuan kg dan pcs wajib tersedia dan setiap satuan harus terisi.');

            return;
        }

        $removedPriceUnits = collect($this->configuredPriceUnits())->diff($priceUnits);

        if ($removedPriceUnits->contains(fn (string $unit): bool => $this->priceUnitIsInUse($unit))) {
            $this->addError('priceUnits', 'Satuan yang masih dipakai pada harga spesifikasi tidak bisa dihapus.');

            return;
        }

        DB::table('application_settings')->updateOrInsert(
            ['key' => 'category_price_units'],
            ['value' => json_encode($priceUnits->all()), 'updated_at' => now(), 'created_at' => now()],
        );

        $this->priceUnits = $priceUnits->all();
        session()->flash('status', 'Daftar satuan harga berhasil disimpan.');
    }

    public function editCategory(Category $category): void
    {
        $this->editingCategoryId = $category->id;
        $this->name = $category->name;
        $this->showCategoryForm = true;
    }

    public function createCategory(): void
    {
        $this->resetCategoryForm();
        $this->showCategoryForm = true;
    }

    public function saveCategory(): void
    {

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('categories', 'name')->ignore($this->editingCategoryId)],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Nama kategori sudah digunakan.',
        ]);

        $slug = Str::slug($validated['name']);

        if (Category::query()->where('slug', $slug)->when($this->editingCategoryId, fn ($query) => $query->where('id', '!=', $this->editingCategoryId))->exists()) {
            $slug .= '-'.Str::lower(Str::random(5));
        }

        Category::updateOrCreate(
            ['id' => $this->editingCategoryId],
            [
                'name' => $validated['name'],
                'slug' => $slug,
                'is_active' => true,
            ],
        );

        $this->resetCategoryForm();
        session()->flash('status', 'Kategori berhasil disimpan.');
    }

    public function prepareCategoryDeletion(int $categoryId): void
    {
        $category = Category::query()->findOrFail($categoryId);
        $this->deletingCategoryId = $category->id;
        $this->deletingCategoryName = $category->name;
    }

    public function deleteCategory(): void
    {
        if ($this->deletingCategoryId === null) {
            return;
        }

        $category = Category::query()->findOrFail($this->deletingCategoryId);

        if (Product::withTrashed()->where('category_id', $category->id)->exists()) {
            $this->cancelCategoryDeletion();
            session()->flash('status', 'Kategori tidak bisa dihapus karena masih dipakai produk. Pindahkan atau hapus permanen produknya terlebih dahulu.');

            return;
        }

        $category->delete();
        $this->cancelCategoryDeletion();
        session()->flash('status', 'Kategori berhasil dihapus.');
    }

    public function cancelCategoryDeletion(): void
    {
        $this->reset('deletingCategoryId', 'deletingCategoryName');
    }

    public function openSpecifications(Category $category, ?int $productId = null, ?int $dimensionIndex = null): void
    {
        $this->specificationCategoryId = $category->id;
        $product = $productId === null
            ? null
            : Product::query()->with('brand')->where('category_id', $category->id)->findOrFail($productId);
        $this->brandEditingProductId = $product?->id;
        $this->brandTemplateProductId = null;
        $this->brandFormOpen = $product !== null;
        $this->brandName = $product?->brand?->name ?? '';
        $this->resetValidation('brandName');
        $this->editingDimensionSetIndex = null;
        $this->editingDimensionType = null;
        $this->storedDimensionSets = $product !== null && is_array($product->dimension_sets)
            ? $this->normalizeDimensionSets($product->dimension_sets)
            : $this->dimensionSetsForCategory($category);
        $this->resetDimensionOptions();
        $this->dimensionFormKey++;
        $this->resetSpecificationForm();

        if ($dimensionIndex !== null) {
            $dimensionSet = $this->dimensionSetsForCategory($category)[$dimensionIndex] ?? null;
            abort_if($dimensionSet === null, 404);

            if (filled($dimensionSet['diameter'] ?? null)) {
                $this->editDiameterOption($dimensionIndex);
            } else {
                $this->editDimensionSet($dimensionIndex);
            }
        }
    }

    public function addBrandProduct(Category $category, Product $product): void
    {
        abort_unless($product->category_id === $category->id, 404);

        $this->openSpecifications($category);
        $this->brandEditingProductId = null;
        $this->brandTemplateProductId = $product->id;
        $this->brandFormOpen = true;
        $this->brandName = '';
        $this->storedDimensionSets = [];
        $this->resetDimensionOptions();
        $this->dimensionFormKey++;
    }

    public function saveProductBrand(): void
    {
        abort_if($this->specificationCategoryId === null || ! $this->brandFormOpen || $this->brandTemplateProductId !== null || $this->brandEditingProductId === null, 404);

        $validated = $this->validate([
            'brandName' => ['nullable', 'string', 'max:120'],
        ]);
        $brandName = trim((string) ($validated['brandName'] ?? ''));

        DB::transaction(function () use ($brandName): void {
            $brand = $brandName === ''
                ? null
                : Brand::query()->firstOrCreate(['name' => $brandName], ['is_active' => true]);
            $product = Product::query()
                ->where('category_id', $this->specificationCategoryId)
                ->findOrFail($this->brandEditingProductId);
            $product->update(['brand_id' => $brand?->id]);
        });

        session()->flash('status', 'Merek barang berhasil diperbarui.');
        $this->openSpecifications(Category::query()->findOrFail($this->specificationCategoryId));
        $this->resetValidation('brandName');
    }

    private function generateProductSku(): string
    {
        $lastSequence = Product::withTrashed()
            ->where('sku', 'like', 'BRG-%')
            ->pluck('sku')
            ->map(fn (string $sku): int => preg_match('/^BRG-(\d+)$/', $sku, $matches) === 1 ? (int) $matches[1] : 0)
            ->max() ?? 0;

        return 'BRG-'.str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT);
    }

    public function addDimensionRow(): void
    {
        if ($this->editingDimensionSetIndex !== null) {
            $this->editingDimensionSetIndex = null;
            $this->resetDimensionOptions();
            $this->dimensionFormKey++;

            return;
        }

        if (max(array_map('count', collect($this->dimensionOptions)->only(['shape', 'length', 'width', 'height'])->all())) >= 100) {
            $this->addError('dimensionOptions', 'Maksimal 100 ukuran.');

            return;
        }

        foreach (['shape', 'length', 'width', 'height'] as $field) {
            $this->dimensionOptions[$field][] = '';
        }

        $this->resetValidation('dimensionOptions');
    }

    public function editDimensionSet(int $index): void
    {
        abort_if($this->specificationCategoryId === null, 404);

        $category = Category::query()->with('specifications')->findOrFail($this->specificationCategoryId);
        $product = $this->brandEditingProductId === null
            ? null
            : Product::query()->where('category_id', $category->id)->findOrFail($this->brandEditingProductId);
        $this->storedDimensionSets = $product !== null && is_array($product->dimension_sets)
            ? $this->normalizeDimensionSets($product->dimension_sets)
            : $this->dimensionSetsForCategory($category);
        abort_unless($index >= 0 && array_key_exists($index, $this->storedDimensionSets), 404);

        $this->editingDimensionSetIndex = $index;
        $this->editingDimensionType = 'size';
        foreach (array_keys($this->dimensionOptions) as $field) {
            $this->dimensionOptions[$field] = in_array($field, ['shape', 'length', 'width', 'height'], true)
                ? [$this->storedDimensionSets[$index][$field] ?? '']
                : [''];
        }
        $this->dimensionOptions['price_unit'] = ['kg'];
        $this->dimensionOptions['prices'] = [[]];
        $this->dimensionFormKey++;
        $this->resetValidation();
    }

    public function editDiameterOption(int $index): void
    {
        abort_if($this->specificationCategoryId === null, 404);

        $category = Category::query()->with('specifications')->findOrFail($this->specificationCategoryId);
        $product = $this->brandEditingProductId === null
            ? null
            : Product::query()->where('category_id', $category->id)->findOrFail($this->brandEditingProductId);
        $this->storedDimensionSets = $product !== null && is_array($product->dimension_sets)
            ? $this->normalizeDimensionSets($product->dimension_sets)
            : $this->dimensionSetsForCategory($category);
        abort_unless($index >= 0 && array_key_exists($index, $this->storedDimensionSets), 404);
        abort_unless(filled($this->storedDimensionSets[$index]['diameter'] ?? null), 404);

        $this->editingDimensionSetIndex = $index;
        $this->editingDimensionType = 'diameter';
        foreach (['shape', 'length', 'width', 'height'] as $field) {
            $this->dimensionOptions[$field] = [''];
        }
        $this->dimensionOptions['diameter'] = [$this->storedDimensionSets[$index]['diameter']];
        $this->dimensionOptions['price'] = [(string) ($this->storedDimensionSets[$index]['price'] ?? 0)];
        $this->dimensionOptions['price_unit'] = [$this->storedDimensionSets[$index]['price_unit'] ?? 'kg'];
        $storedPrices = $this->storedDimensionSets[$index]['prices'] ?? [
            $this->storedDimensionSets[$index]['price_unit'] ?? 'kg' => (string) ($this->storedDimensionSets[$index]['price'] ?? 0),
        ];
        $this->dimensionOptions['prices'] = [collect($this->priceUnits)
            ->mapWithKeys(fn (string $unit, int $unitIndex): array => array_key_exists($unit, $storedPrices) ? [$unitIndex => (string) $storedPrices[$unit]] : [])
            ->all()];
        $this->dimensionFormKey++;
        $this->resetValidation();
    }

    public function deleteStoredDimensionSet(int $index, string $type): void
    {
        abort_unless(in_array($type, ['size', 'diameter'], true), 404);
        abort_if($this->specificationCategoryId === null, 404);

        $category = Category::query()->with('specifications')->findOrFail($this->specificationCategoryId);
        $product = $this->brandEditingProductId === null
            ? null
            : Product::query()->where('category_id', $category->id)->findOrFail($this->brandEditingProductId);
        $dimensionSets = collect($product !== null && is_array($product->dimension_sets)
            ? $this->normalizeDimensionSets($product->dimension_sets)
            : $this->dimensionSetsForCategory($category));
        abort_unless($index >= 0 && $dimensionSets->has($index), 404);

        $dimensionSet = $dimensionSets->get($index);
        $isDiameterOption = filled($dimensionSet['diameter'] ?? null);
        abort_unless(($type === 'diameter') === $isDiameterOption, 404);

        $fields = $type === 'diameter'
            ? ['diameter' => 'diameter_besi']
            : ['shape' => 'bentuk', 'length' => 'panjang', 'width' => 'lebar', 'height' => 'tinggi'];

        if ($product === null) {
            foreach ($fields as $field => $key) {
                $value = trim((string) ($dimensionSet[$field] ?? ''));

                if ($value !== '' && $this->dimensionOptionIsInUse($category, $key, $value)) {
                    session()->flash('status', 'Pilihan tidak bisa dihapus karena masih dipakai produk atau variasi.');

                    return;
                }
            }
        }

        $dimensionSets->forget($index);
        $dimensionSets = $dimensionSets->values();

        if ($product !== null) {
            $product->dimension_sets = $dimensionSets->all();
            $product->save();
            $this->storedDimensionSets = $dimensionSets->all();
            $this->editingDimensionSetIndex = null;
            $this->editingDimensionType = null;
            $this->resetDimensionOptions();
            $this->dimensionFormKey++;
            session()->flash('status', $type === 'diameter' ? 'Diameter berhasil dihapus.' : 'Ukuran berhasil dihapus.');

            return;
        }

        DB::transaction(function () use ($category, $dimensionSets): void {
            foreach ([
                'shape' => ['name' => 'Bentuk', 'key' => 'bentuk'],
                'length' => ['name' => 'Panjang', 'key' => 'panjang'],
                'width' => ['name' => 'Lebar', 'key' => 'lebar'],
                'height' => ['name' => 'Tinggi', 'key' => 'tinggi'],
                'diameter' => ['name' => 'Diameter besi', 'key' => 'diameter_besi'],
            ] as $field => $definition) {
                $options = $dimensionSets
                    ->map(fn (array $set): string => (string) ($set[$field] ?? ''))
                    ->filter()
                    ->unique()
                    ->values();
                $specification = $category->specifications->firstWhere('key', $definition['key']);

                if ($options->isEmpty()) {
                    if ($specification !== null && ! $specification->values()->exists()) {
                        $hasVariantReference = ProductVariant::query()
                            ->whereHas('product', fn ($query) => $query->where('category_id', $category->id))
                            ->get()
                            ->contains(fn (ProductVariant $variant): bool => array_key_exists($definition['key'], $variant->specifications ?? []));

                        if (! $hasVariantReference) {
                            $specification->delete();
                        } else {
                            $specification->update(['options' => []]);
                        }
                    } elseif ($specification !== null) {
                        $specification->update(['options' => []]);
                    }

                    continue;
                }

                ProductSpecification::query()->updateOrCreate(
                    ['category_id' => $category->id, 'key' => $definition['key']],
                    [
                        'name' => $definition['name'],
                        'data_type' => 'text',
                        'measurement_unit' => null,
                        'options' => $options->all(),
                        'allow_custom' => false,
                        'is_required' => false,
                        'sort_order' => array_search($definition['key'], ['bentuk', 'panjang', 'lebar', 'tinggi', 'diameter_besi'], true),
                    ],
                );
            }

            $category->dimension_sets = $dimensionSets->all();
            $category->save();
        });

        $this->storedDimensionSets = $dimensionSets->all();
        $this->editingDimensionSetIndex = null;
        $this->editingDimensionType = null;
        $this->resetDimensionOptions();
        $this->dimensionFormKey++;
        session()->flash('status', $type === 'diameter' ? 'Diameter berhasil dihapus.' : 'Ukuran berhasil dihapus.');
    }

    public function cancelDimensionSetEdit(): void
    {
        $this->editingDimensionSetIndex = null;
        $this->editingDimensionType = null;
        $this->resetDimensionOptions();
        $this->dimensionFormKey++;
        $this->resetValidation();
    }

    public function removeDimensionRow(int $index): void
    {
        foreach (['shape', 'length', 'width', 'height'] as $field) {
            if (array_key_exists($index, $this->dimensionOptions[$field])) {
                unset($this->dimensionOptions[$field][$index]);
                $this->dimensionOptions[$field] = array_values($this->dimensionOptions[$field]);
            }

            if ($this->dimensionOptions[$field] === []) {
                $this->dimensionOptions[$field] = [''];
            }
        }

        $this->resetValidation();
    }

    public function addDiameterOption(): void
    {
        if ($this->editingDimensionSetIndex !== null) {
            $this->editingDimensionSetIndex = null;
            $this->editingDimensionType = null;
            $this->resetDimensionOptions();
            $this->dimensionFormKey++;
        }

        if (count($this->dimensionOptions['diameter']) >= 100) {
            $this->addError('dimensionOptions.diameter', 'Maksimal 100 pilihan diameter.');

            return;
        }
        $this->dimensionOptions['diameter'][] = '';
        $this->dimensionOptions['price'][] = '';
        $this->dimensionOptions['price_unit'][] = 'kg';
        $this->dimensionOptions['prices'][] = [];
        $this->resetValidation(['dimensionOptions.diameter', 'dimensionOptions.price', 'dimensionOptions.price_unit', 'dimensionOptions.prices']);
    }

    public function removeDiameterOption(int $index): void
    {
        foreach (['diameter', 'price', 'price_unit', 'prices'] as $field) {
            if (array_key_exists($index, $this->dimensionOptions[$field])) {
                unset($this->dimensionOptions[$field][$index]);
                $this->dimensionOptions[$field] = array_values($this->dimensionOptions[$field]);
            }
            if ($this->dimensionOptions[$field] === []) {
                $this->dimensionOptions[$field] = $field === 'prices' ? [[]] : [''];
            }
        }
        $this->resetValidation(['dimensionOptions.diameter', 'dimensionOptions.price', 'dimensionOptions.price_unit', 'dimensionOptions.prices']);
    }

    public function saveDimensionOptions(string $type = 'all'): void
    {
        abort_unless(in_array($type, ['all', 'size', 'diameter'], true), 404);
        $validated = $this->validate([
            'priceUnits' => ['required', 'array', 'min:1', 'max:20'],
            'priceUnits.*' => ['nullable', 'string', 'max:24'],
            'specificationCategoryId' => ['required', 'integer', 'exists:categories,id'],
            'brandName' => [$this->brandTemplateProductId !== null ? 'required' : 'nullable', 'string', 'max:120'],
            'dimensionOptions' => ['required', 'array'],
            'dimensionOptions.shape' => ['required', 'array', 'max:100'],
            'dimensionOptions.shape.*' => ['nullable', 'string', 'max:120'],
            'dimensionOptions.length' => ['required', 'array', 'max:100'],
            'dimensionOptions.length.*' => ['nullable', 'string', 'max:120'],
            'dimensionOptions.width' => ['required', 'array', 'max:100'],
            'dimensionOptions.width.*' => ['nullable', 'string', 'max:120'],
            'dimensionOptions.height' => ['required', 'array', 'max:100'],
            'dimensionOptions.height.*' => ['nullable', 'string', 'max:120'],
            'dimensionOptions.diameter' => ['required', 'array', 'max:100'],
            'dimensionOptions.diameter.*' => ['nullable', 'string', 'max:120'],
            'dimensionOptions.prices' => ['required', 'array', 'max:100'],
            'dimensionOptions.prices.*' => ['nullable', 'array'],
            'dimensionOptions.prices.*.*' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ]);
        $formPriceUnits = collect($validated['priceUnits'])
            ->map(fn (?string $unit): string => trim($unit ?? ''))
            ->filter(fn (string $unit): bool => $unit !== '')
            ->unique(fn (string $unit): string => mb_strtolower($unit));

        if (! $formPriceUnits->contains('kg') || ! $formPriceUnits->contains('pcs')) {
            throw ValidationException::withMessages(['priceUnits' => 'Satuan kg dan pcs wajib tersedia.']);
        }

        $definitions = [
            'shape' => ['name' => 'Bentuk', 'key' => 'bentuk'],
            'length' => ['name' => 'Panjang', 'key' => 'panjang'],
            'width' => ['name' => 'Lebar', 'key' => 'lebar'],
            'height' => ['name' => 'Tinggi', 'key' => 'tinggi'],
            'diameter' => ['name' => 'Diameter besi', 'key' => 'diameter_besi'],
        ];
        $sizeFields = ['shape', 'length', 'width', 'height'];
        $sizeRowCount = max(array_map(fn (string $field): int => count($validated['dimensionOptions'][$field]), $sizeFields));
        $submittedDimensionSets = $type === 'diameter' ? collect() : collect(range(0, $sizeRowCount - 1))
            ->map(fn (int $index): array => ['type' => 'size', ...collect($sizeFields)
                ->mapWithKeys(fn (string $field): array => [$field => trim($validated['dimensionOptions'][$field][$index] ?? '')])
                ->put('diameter', '')
                ->put('price', '')
                ->all()])
            ->filter(fn (array $set): bool => collect($set)->except('type')->contains(fn (string $value): bool => $value !== ''))
            ->values();

        foreach ($type === 'size' ? [] : $validated['dimensionOptions']['diameter'] as $index => $diameter) {
            $prices = collect($validated['dimensionOptions']['prices'][$index] ?? [])
                ->filter(fn (mixed $price): bool => filled($price));

            if (filled($diameter) && $prices->isEmpty()) {
                throw ValidationException::withMessages(['dimensionOptions.prices.'.$index => 'Isi minimal satu harga untuk diameter ini.']);
            }

            if ($prices->keys()->contains(fn (int|string $priceUnitIndex): bool => ! array_key_exists((int) $priceUnitIndex, $formPriceUnits->all()))) {
                throw ValidationException::withMessages(['dimensionOptions.prices.'.$index => 'Pilih satuan harga dari daftar di halaman spesifikasi.']);
            }
        }

        $submittedDimensionSets = $submittedDimensionSets->concat($type === 'size' ? collect() : collect($validated['dimensionOptions']['diameter'])
            ->map(function (string $diameter, int $index) use ($validated, $formPriceUnits): array {
                $priceInputs = collect($validated['dimensionOptions']['prices'][$index] ?? [])
                    ->filter(fn (mixed $price): bool => filled($price))
                    ->all();
                $prices = collect($priceInputs)
                    ->mapWithKeys(fn (string $price, int|string $unitIndex): array => [$formPriceUnits[(int) $unitIndex] => (float) $price])
                    ->all();
                $priceUnit = array_key_first($prices) ?? 'kg';

                return [
                    'type' => 'diameter',
                    'shape' => '',
                    'length' => '',
                    'width' => '',
                    'height' => '',
                    'diameter' => trim($diameter),
                    'price' => $prices[$priceUnit] ?? 0,
                    'price_unit' => $priceUnit,
                    'prices' => $prices,
                ];
            })
            ->filter(fn (array $set): bool => $set['diameter'] !== ''))
            ->values();

        if ($submittedDimensionSets->isEmpty()) {
            $this->addError('dimensionOptions', 'Isi ukuran terlebih dahulu sebelum menyimpan.');

            return;
        }

        $category = Category::query()->with('specifications')->findOrFail($validated['specificationCategoryId']);
        $productBeingEdited = $this->brandEditingProductId === null
            ? null
            : Product::query()->where('category_id', $category->id)->findOrFail($this->brandEditingProductId);
        $dimensionSets = $this->brandTemplateProductId !== null
            ? collect()
            : collect($productBeingEdited !== null && is_array($productBeingEdited->dimension_sets)
                ? $this->normalizeDimensionSets($productBeingEdited->dimension_sets)
                : $this->dimensionSetsForCategory($category));

        if ($this->editingDimensionSetIndex !== null) {
            if ($this->editingDimensionType !== $type) {
                throw ValidationException::withMessages(['dimensionOptions' => 'Jenis atribut yang diedit tidak sesuai.']);
            }
            if (! $dimensionSets->has($this->editingDimensionSetIndex)) {
                throw ValidationException::withMessages(['dimensionOptions' => 'Ukuran yang dipilih sudah tidak tersedia. Buka ulang daftar ukuran.']);
            }

            $existingDimensionSet = $dimensionSets->get($this->editingDimensionSetIndex);
            $dimensionSets->put($this->editingDimensionSetIndex, [
                ...$submittedDimensionSets->first(),
                'id' => (string) ($existingDimensionSet['id'] ?? 'legacy-'.$this->editingDimensionSetIndex),
            ]);
            $dimensionSets = $dimensionSets->values();
        } else {
            $submittedDimensionSets = $submittedDimensionSets->map(fn (array $set): array => [
                ...$set,
                'id' => (string) Str::uuid(),
            ]);
            $dimensionSets = $dimensionSets->concat($submittedDimensionSets)->values();
        }

        if ($dimensionSets->count() > 100) {
            $this->addError('dimensionOptions', 'Maksimal 100 ukuran.');

            return;
        }

        $normalizedOptions = [];

        foreach ($definitions as $field => $definition) {
            $options = $dimensionSets
                ->map(fn (array $set): string => $set[$field])
                ->filter()
                ->unique()
                ->values();

            if ($options->count() > 100 || $options->contains(fn (string $option): bool => mb_strlen($option) > 120)) {
                throw ValidationException::withMessages([
                    'dimensionOptions.'.$field => 'Gunakan maksimal 100 pilihan dan batasi setiap pilihan hingga 120 karakter.',
                ]);
            }

            $normalizedOptions[$field] = [$definition, $options];
        }

        $createdProduct = DB::transaction(function () use ($validated, $normalizedOptions, $dimensionSets, $category): ?Product {
            if ($this->brandTemplateProductId !== null) {
                $templateProduct = Product::query()
                    ->where('category_id', $category->id)
                    ->findOrFail($this->brandTemplateProductId);

                foreach ($normalizedOptions as $field => [$definition, $options]) {
                    $existingOptions = ProductSpecification::query()
                        ->where('category_id', $category->id)
                        ->where('key', $definition['key'])
                        ->value('options') ?? [];
                    $combinedOptions = collect($existingOptions)
                        ->concat($options)
                        ->unique()
                        ->values()
                        ->all();

                    if ($combinedOptions === []) {
                        continue;
                    }

                    ProductSpecification::query()->updateOrCreate(
                        ['category_id' => $category->id, 'key' => $definition['key']],
                        [
                            'name' => $definition['name'],
                            'data_type' => 'text',
                            'measurement_unit' => null,
                            'options' => $combinedOptions,
                            'allow_custom' => false,
                            'is_required' => false,
                            'sort_order' => array_search($definition['key'], ['bentuk', 'panjang', 'lebar', 'tinggi', 'diameter_besi'], true),
                        ],
                    );
                }

                $brand = Brand::query()->firstOrCreate(
                    ['name' => trim($validated['brandName'])],
                    ['is_active' => true],
                );
                $product = new Product;
                $product->sku = $this->generateProductSku();
                $product->fill([
                    'name' => $templateProduct->name,
                    'category_id' => $templateProduct->category_id,
                    'brand_id' => $brand->id,
                    'unit_id' => $templateProduct->unit_id,
                    'pricing_method' => $templateProduct->pricing_method,
                    'minimum_stock' => $templateProduct->minimum_stock,
                    'is_active' => $templateProduct->is_active,
                    'dimension_sets' => $dimensionSets->all(),
                ])->save();

                $product->units()->sync([$product->unit_id => ['conversion_factor' => '1.000000', 'is_base' => true]]);
                InventoryLevel::query()->firstOrCreate(
                    ['product_id' => $product->id, 'inventory_type' => 'finished'],
                    ['quantity' => 0],
                );

                return $product;
            }

            if ($productBeingEdited !== null) {
                foreach ($normalizedOptions as $field => [$definition, $options]) {
                    $existingOptions = ProductSpecification::query()
                        ->where('category_id', $category->id)
                        ->where('key', $definition['key'])
                        ->value('options') ?? [];
                    $combinedOptions = collect($existingOptions)
                        ->concat($options)
                        ->unique()
                        ->values()
                        ->all();

                    if ($combinedOptions === []) {
                        continue;
                    }

                    ProductSpecification::query()->updateOrCreate(
                        ['category_id' => $category->id, 'key' => $definition['key']],
                        [
                            'name' => $definition['name'],
                            'data_type' => 'text',
                            'measurement_unit' => null,
                            'options' => $combinedOptions,
                            'allow_custom' => false,
                            'is_required' => false,
                            'sort_order' => array_search($definition['key'], ['bentuk', 'panjang', 'lebar', 'tinggi', 'diameter_besi'], true),
                        ],
                    );
                }

                $productBeingEdited->dimension_sets = $dimensionSets->all();
                $productBeingEdited->save();

                return null;
            }

            foreach ($normalizedOptions as $field => [$definition, $options]) {
                $specification = ProductSpecification::query()
                    ->where('category_id', $validated['specificationCategoryId'])
                    ->where('key', $definition['key'])
                    ->first();

                if ($options->isEmpty()) {
                    if ($specification === null) {
                        continue;
                    }

                    $hasVariantReference = ProductVariant::query()
                        ->whereHas('product', fn ($query) => $query->where('category_id', $validated['specificationCategoryId']))
                        ->get()
                        ->contains(fn (ProductVariant $variant): bool => array_key_exists($definition['key'], $variant->specifications ?? []));

                    if ($specification->values()->exists() || $hasVariantReference) {
                        throw ValidationException::withMessages([
                            'dimensionOptions.'.$field => 'Pilihan ini masih dipakai produk atau variasi. Ubah daftar pilihannya, jangan kosongkan.',
                        ]);
                    }

                    $specification->delete();

                    continue;
                }

                ProductSpecification::query()->updateOrCreate(
                    [
                        'category_id' => $validated['specificationCategoryId'],
                        'key' => $definition['key'],
                    ],
                    [
                        'name' => $definition['name'],
                        'data_type' => 'text',
                        'measurement_unit' => null,
                        'options' => $options->all(),
                        'allow_custom' => false,
                        'is_required' => false,
                        'sort_order' => array_search($definition['key'], ['bentuk', 'panjang', 'lebar', 'tinggi', 'diameter_besi'], true),
                    ],
                );
            }

            $category = Category::query()->findOrFail($validated['specificationCategoryId']);
            $category->dimension_sets = $dimensionSets->all();
            $category->save();

            return null;
        });

        if ($createdProduct !== null) {
            $this->specificationCategoryId = null;
            $this->brandEditingProductId = null;
            $this->brandTemplateProductId = null;
            $this->brandFormOpen = false;
            $this->brandName = '';
            $this->resetValidation();
            session()->flash('status', 'Barang dan spesifikasi merek baru berhasil disimpan.');

            return;
        }

        $this->storedDimensionSets = $dimensionSets->all();
        $this->resetDimensionOptions();

        $this->editingDimensionSetIndex = null;
        $this->editingDimensionType = null;
        $this->dimensionFormKey++;

        session()->flash('status', $type === 'diameter'
            ? 'Daftar diameter dan harga per satuan berhasil disimpan untuk menu Kasir.'
            : 'Daftar bentuk dan ukuran berhasil disimpan untuk menu Kasir.');
    }

    private function resetDimensionOptions(): void
    {
        $this->dimensionOptions = [
            'shape' => [''],
            'length' => [''],
            'width' => [''],
            'height' => [''],
            'diameter' => [''],
            'price' => [''],
            'price_unit' => ['kg'],
            'prices' => [[]],
        ];
    }

    private function dimensionOptionIsInUse(Category $category, string $key, string $value): bool
    {
        $specification = $category->specifications->firstWhere('key', $key);

        if ($specification?->values()->where('value', $value)->exists()) {
            return true;
        }

        return ProductVariant::query()
            ->whereHas('product', fn ($query) => $query->where('category_id', $category->id))
            ->get()
            ->contains(fn (ProductVariant $variant): bool => ($variant->specifications[$key] ?? null) === $value);
    }

    private function priceUnitIsInUse(string $priceUnit): bool
    {
        $categoryUsesUnit = Category::query()->get(['dimension_sets'])->pluck('dimension_sets')
            ->filter(fn (mixed $dimensionSets): bool => is_array($dimensionSets))
            ->contains(fn (array $dimensionSets): bool => collect($dimensionSets)->contains(fn (array $set): bool => array_key_exists($priceUnit, $set['prices'] ?? []) || ($set['price_unit'] ?? null) === $priceUnit));

        return $categoryUsesUnit || Product::query()->get(['dimension_sets'])->pluck('dimension_sets')
            ->filter(fn (mixed $dimensionSets): bool => is_array($dimensionSets))
            ->contains(fn (array $dimensionSets): bool => collect($dimensionSets)->contains(fn (array $set): bool => array_key_exists($priceUnit, $set['prices'] ?? []) || ($set['price_unit'] ?? null) === $priceUnit));
    }

    /** @param array<string, mixed> $dimensionSet */
    private function dimensionStockKey(array $dimensionSet): string
    {
        if (filled($dimensionSet['diameter'] ?? null)) {
            return sha1(json_encode([
                'dimension_set_id' => (string) ($dimensionSet['id'] ?? 'legacy-'.mb_strtolower(trim((string) $dimensionSet['diameter']))),
            ], JSON_THROW_ON_ERROR));
        }

        return sha1(json_encode(collect(['shape', 'length', 'width', 'height'])
            ->mapWithKeys(fn (string $field): array => [$field => mb_strtolower(trim((string) ($dimensionSet[$field] ?? '')))])
            ->all(), JSON_THROW_ON_ERROR));
    }

    /** @return array<int, string> */
    private function configuredPriceUnits(): array
    {
        $storedPriceUnits = DB::table('application_settings')
            ->where('key', 'category_price_units')
            ->value('value');
        $priceUnits = is_string($storedPriceUnits) ? json_decode($storedPriceUnits, true) : $storedPriceUnits;

        if (! is_array($priceUnits)) {
            return ['kg', 'pcs', 'batang', 'buah', 'meter', 'lembar', 'roll', 'ton', 'set', 'unit'];
        }

        $priceUnits = collect($priceUnits)
            ->filter(fn (mixed $unit): bool => is_string($unit) && filled($unit))
            ->map(fn (string $unit): string => trim($unit))
            ->unique(fn (string $unit): string => mb_strtolower($unit))
            ->values();

        $savedDimensionSetUnits = Category::query()->get(['dimension_sets'])->pluck('dimension_sets')
            ->filter(fn (mixed $dimensionSets): bool => is_array($dimensionSets))
            ->flatMap(fn (array $dimensionSets): array => collect($dimensionSets)->flatMap(fn (array $set): array => [
                $set['price_unit'] ?? '',
                ...array_keys($set['prices'] ?? []),
            ])->all());
        $savedProductDimensionSetUnits = Product::query()->get(['dimension_sets'])->pluck('dimension_sets')
            ->filter(fn (mixed $dimensionSets): bool => is_array($dimensionSets))
            ->flatMap(fn (array $dimensionSets): array => collect($dimensionSets)->flatMap(fn (array $set): array => [
                $set['price_unit'] ?? '',
                ...array_keys($set['prices'] ?? []),
            ])->all());

        return $priceUnits->merge($savedDimensionSetUnits)->merge($savedProductDimensionSetUnits)
            ->push('kg')
            ->push('pcs')
            ->unique(fn (string $unit): string => mb_strtolower($unit))
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{shape: string, length: string, width: string, height: string, diameter: string, price?: float}>
     */
    private function dimensionSetsForCategory(Category $category): array
    {
        if (is_array($category->dimension_sets) && $category->dimension_sets !== []) {
            return $this->normalizeDimensionSets($category->dimension_sets);
        }

        $fieldByKey = [
            'shape' => 'bentuk',
            'length' => 'panjang',
            'width' => 'lebar',
            'height' => 'tinggi',
            'diameter' => 'diameter_besi',
        ];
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

            $dimensionSet['id'] = 'legacy-'.$index;
            $dimensionSet['price'] = 0.0;
            $dimensionSet['price_unit'] = 'kg';

            if (collect($dimensionSet)->contains(fn (string $value): bool => filled($value))) {
                $dimensionSets[] = $dimensionSet;
            }
        }

        return $dimensionSets;
    }

    /**
     * @param  array<int, array<string, mixed>>  $dimensionSets
     * @return array<int, array<string, mixed>>
     */
    private function normalizeDimensionSets(array $dimensionSets): array
    {
        return array_map(function (array $set, int $index): array {
            $prices = collect($set['prices'] ?? [])
                ->filter(fn (mixed $price): bool => is_numeric($price) && (float) $price > 0)
                ->map(fn (mixed $price): float => (float) $price)
                ->all();

            if ($prices === [] && is_numeric($set['price'] ?? null) && (float) $set['price'] > 0) {
                $prices = [(string) ($set['price_unit'] ?? 'kg') => (float) $set['price']];
            }

            return [
                ...$set,
                'id' => (string) ($set['id'] ?? 'legacy-'.$index),
                'price' => ($set['type'] ?? null) === 'size' ? '' : (float) ($set['price'] ?? 0),
                'price_unit' => $set['price_unit'] ?? array_key_first($prices) ?? 'kg',
                'prices' => $prices,
            ];
        }, $dimensionSets, array_keys($dimensionSets));
    }

    public function editSpecification(ProductSpecification $specification): void
    {
        $this->specificationCategoryId = $specification->category_id;
        $this->editingSpecificationId = $specification->id;
        $this->specificationName = $specification->name;
        $this->specificationKey = $specification->key;
        $this->specificationType = $specification->data_type;
        $this->measurementUnit = $specification->measurement_unit ?? '';
        $this->specificationOptions = implode("\n", $specification->options ?? []);
        $this->specificationAllowCustom = $specification->allow_custom;
        $this->specificationRequired = $specification->is_required;
    }

    public function saveSpecification(): void
    {
        $this->specificationKey = Str::snake($this->specificationKey ?: $this->specificationName);

        $validated = $this->validate([
            'specificationCategoryId' => ['required', 'integer', 'exists:categories,id'],
            'specificationName' => ['required', 'string', 'max:120'],
            'specificationKey' => ['required', 'alpha_dash:ascii', 'max:80'],
            'specificationType' => ['required', Rule::in(['text', 'number', 'integer', 'boolean'])],
            'measurementUnit' => ['nullable', 'string', 'max:32'],
            'specificationOptions' => ['nullable', 'string', 'max:5000'],
            'specificationAllowCustom' => ['boolean'],
            'specificationRequired' => ['boolean'],
        ], [
            'specificationName.required' => 'Nama spesifikasi wajib diisi.',
            'specificationKey.required' => 'Kode spesifikasi wajib diisi.',
        ]);

        $duplicate = ProductSpecification::query()
            ->where('category_id', $validated['specificationCategoryId'])
            ->where('key', $validated['specificationKey'])
            ->when($this->editingSpecificationId, fn ($query) => $query->where('id', '!=', $this->editingSpecificationId))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['specificationKey' => 'Kode spesifikasi sudah digunakan pada kategori ini.']);
        }

        $options = collect(preg_split('/\r\n|\r|\n/', $validated['specificationOptions'] ?? '') ?: [])
            ->map(fn (string $option): string => trim($option))
            ->filter()
            ->unique()
            ->values();

        if ($options->count() > 100 || $options->contains(fn (string $option): bool => mb_strlen($option) > 120)) {
            throw ValidationException::withMessages(['specificationOptions' => 'Gunakan maksimal 100 pilihan dan batasi setiap pilihan hingga 120 karakter.']);
        }

        DB::transaction(function () use ($validated, $options): void {
            $specification = $this->editingSpecificationId
                ? ProductSpecification::query()->lockForUpdate()->findOrFail($this->editingSpecificationId)
                : new ProductSpecification;
            $previousKey = $specification->exists ? $specification->key : null;

            $specification->fill([
                'category_id' => $validated['specificationCategoryId'],
                'name' => $validated['specificationName'],
                'key' => $validated['specificationKey'],
                'data_type' => $validated['specificationType'],
                'measurement_unit' => $validated['measurementUnit'] ?: null,
                'options' => $options->isNotEmpty() ? $options->all() : null,
                'allow_custom' => $validated['specificationAllowCustom'],
                'is_required' => $validated['specificationRequired'],
            ])->save();

            if ($previousKey !== null && $previousKey !== $specification->key) {
                ProductVariant::query()
                    ->whereHas('product', fn ($query) => $query->where('category_id', $specification->category_id))
                    ->get()
                    ->each(function (ProductVariant $variant) use ($previousKey, $specification): void {
                        $variantSpecifications = $variant->specifications ?? [];

                        if (array_key_exists($previousKey, $variantSpecifications)) {
                            $variantSpecifications[$specification->key] = $variantSpecifications[$previousKey];
                            unset($variantSpecifications[$previousKey]);
                            $variant->update(['specifications' => $variantSpecifications]);
                        }
                    });
            }
        });

        $this->resetSpecificationForm();
        session()->flash('status', 'Spesifikasi berhasil disimpan.');
    }

    public function deleteSpecification(ProductSpecification $specification): void
    {

        $hasProductVariants = ProductVariant::query()
            ->whereHas('product', fn ($query) => $query->where('category_id', $specification->category_id))
            ->exists();

        if ($specification->values()->exists() || $hasProductVariants) {
            throw ValidationException::withMessages(['specification' => 'Spesifikasi yang sudah dipakai produk atau harga variasi tidak dapat dihapus.']);
        }

        $specification->delete();
        session()->flash('status', 'Spesifikasi berhasil dihapus.');
    }

    public function cancelCategoryEdit(): void
    {
        $this->resetCategoryForm();
    }

    public function cancelSpecificationEdit(): void
    {
        $this->resetSpecificationForm();
    }

    private function resetCategoryForm(): void
    {
        $this->reset('name', 'editingCategoryId');
        $this->showCategoryForm = false;
        $this->resetValidation();
    }

    private function resetSpecificationForm(): void
    {
        $this->reset('specificationName', 'specificationKey', 'specificationType', 'measurementUnit', 'specificationOptions', 'specificationAllowCustom', 'specificationRequired');
        $this->specificationType = 'text';
        $this->editingSpecificationId = null;
        $this->resetValidation();
    }

    public function render()
    {
        $selectedCategory = $this->specificationCategoryId
            ? Category::query()->find($this->specificationCategoryId)
            : null;
        $categories = Category::query()
            ->withCount('products')
            ->when($this->search, fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->orderBy('name')
            ->get();
        $activeCategory = $categories->firstWhere('id', $this->activeCategoryId) ?? $categories->first();
        $categoryDimensionSets = $activeCategory ? $this->dimensionSetsForCategory($activeCategory) : [];
        $categoryProducts = $activeCategory
            ? $activeCategory->products()->with(['brand', 'unit', 'inventoryLevels', 'specificationValues.specification', 'variants'])->orderBy('name')->get()
            : collect();

        return view('livewire.categories.manage-categories', [
            'categories' => $categories,
            'activeCategory' => $activeCategory,
            'categoryDimensionSets' => $categoryDimensionSets,
            'categoryProducts' => $categoryProducts,
            'selectedCategory' => $selectedCategory,
        ]);
    }
}
