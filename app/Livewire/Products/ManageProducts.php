<?php

namespace App\Livewire\Products;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnitOption;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class ManageProducts extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $search = '';

    public string $sku = '';

    public string $name = '';

    public ?int $categoryId = null;

    public string $brandName = '';

    public string $diameter = '';

    public string $length = '';

    public string $height = '';

    public string $width = '';

    public string $shape = '';

    public string $type = '';

    public mixed $photo = null;

    public string $currentImagePath = '';

    public bool $removeCurrentImage = false;

    public array $productOptions = [];

    public array $variants = [];

    /** @var array<int, string> */
    public array $initialStocks = [];

    /** @var array<int, bool> */
    public array $editedStockOptionIds = [];

    public ?int $editingProductId = null;

    public ?int $detailsProductId = null;

    public bool $showForm = false;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[On('product-categories-updated')]
    public function refreshProductCategories(): void {}

    public function updatedProductOptions(mixed $value, ?string $key): void
    {
        if ($key === null) {
            return;
        }

        $segments = explode('.', $key);
        if (($segments[1] ?? null) === 'stock') {
            $optionId = $this->productOptions[(int) $segments[0]]['id'] ?? null;
            if ($optionId !== null) {
                $this->editedStockOptionIds[(int) $optionId] = true;
            }
        }
    }

    public function updatedVariants(mixed $value, ?string $key): void
    {
        if ($key === null) {
            return;
        }

        $segments = explode('.', $key);
        if (($segments[1] ?? null) === 'options' && ($segments[3] ?? null) === 'stock') {
            $optionId = $this->variants[(int) $segments[0]]['options'][(int) $segments[2]]['id'] ?? null;
            if ($optionId !== null) {
                $this->editedStockOptionIds[(int) $optionId] = true;
            }
        }
    }

    public function create(): void
    {
        $this->resetForm();
        $this->sku = $this->generateSku();
        $this->categoryId = Category::query()->where('is_active', true)->orderBy('name')->value('id');

        if ($this->categoryId === null) {
            $defaultCategory = Category::query()->where('slug', 'barang-tanpa-kategori')->first()
                ?? Category::query()->where('name', 'Barang tanpa kategori')->first();
            $defaultCategory ??= Category::query()->create(['name' => 'Barang tanpa kategori', 'slug' => 'barang-tanpa-kategori', 'is_active' => true]);

            if (! $defaultCategory->is_active) {
                $defaultCategory->update(['is_active' => true]);
            }

            $this->categoryId = $defaultCategory->id;
            $this->dispatch('product-categories-updated');
        }

        $this->showForm = true;
    }

    public function edit(Product $product): void
    {
        $product->load(['brand', 'unitOptions.unit', 'variants.unitOptions.unit']);
        $this->initialStocks = [];

        $this->editingProductId = $product->id;
        $this->categoryId = $product->category_id;
        $this->sku = $product->sku;
        $this->name = $product->name;
        $this->brandName = $product->brand?->name ?? '';
        $this->diameter = $product->diameter ?? '';
        $this->length = $product->length ?? '';
        $this->height = $product->height ?? '';
        $this->width = $product->width ?? '';
        $this->shape = $product->shape ?? '';
        $this->type = $product->type ?? '';
        $this->photo = null;
        $this->currentImagePath = $product->image_path ?? '';
        $this->removeCurrentImage = false;
        $this->productOptions = $product->unitOptions->map(fn (ProductUnitOption $option): array => $this->optionInput($option))->all();
        $this->variants = $product->variants->map(function (ProductVariant $variant): array {
            $legacySpecifications = $variant->specifications ?? [];

            return [
                'id' => $variant->id,
                'name' => $variant->name ?? collect($legacySpecifications)->values()->filter()->implode(' · '),
                'diameter' => $variant->diameter ?? $legacySpecifications['diameter'] ?? $legacySpecifications['diameter_besi'] ?? '',
                'length' => $variant->length ?? $legacySpecifications['length'] ?? $legacySpecifications['panjang'] ?? '',
                'height' => $variant->height ?? $legacySpecifications['height'] ?? $legacySpecifications['tinggi'] ?? '',
                'width' => $variant->width ?? $legacySpecifications['width'] ?? $legacySpecifications['lebar'] ?? '',
                'shape' => $variant->shape ?? $legacySpecifications['shape'] ?? $legacySpecifications['bentuk'] ?? '',
                'type' => $variant->type ?? $legacySpecifications['type'] ?? $legacySpecifications['tipe'] ?? '',
                'options' => $variant->unitOptions->map(fn (ProductUnitOption $option): array => $this->optionInput($option))->all(),
            ];
        })->all();
        $this->showForm = true;
    }

    public function addProductOption(): void
    {
        $this->productOptions[] = ['id' => null, 'unit_id' => '', 'price' => '', 'stock' => '0', 'minimum_stock' => '0'];
    }

    public function removeProductOption(int $index): void
    {
        unset($this->productOptions[$index]);
        $this->productOptions = array_values($this->productOptions);
    }

    public function addVariant(): void
    {
        $this->variants[] = [
            'id' => null,
            'name' => '',
            'diameter' => '',
            'length' => '',
            'height' => '',
            'width' => '',
            'shape' => '',
            'type' => '',
            'options' => [],
        ];
    }

    public function removeVariant(int $index): void
    {
        $variantId = $this->variants[$index]['id'] ?? null;
        if ($variantId !== null && ProductVariant::query()->whereKey($variantId)->whereHas('unitOptions', fn (Builder $query) => $query->where('stock', '>', 0))->exists()) {
            $this->addError('variants.'.$index, 'Kosongkan stok variasi sebelum menghapusnya.');

            return;
        }

        unset($this->variants[$index]);
        $this->variants = array_values($this->variants);
    }

    public function addVariantOption(int $variantIndex): void
    {
        $this->variants[$variantIndex]['options'][] = ['id' => null, 'unit_id' => '', 'price' => '', 'stock' => '0'];
    }

    public function removeVariantOption(int $variantIndex, int $optionIndex): void
    {
        unset($this->variants[$variantIndex]['options'][$optionIndex]);
        $this->variants[$variantIndex]['options'] = array_values($this->variants[$variantIndex]['options']);
    }

    public function save(): void
    {
        $this->normalizeProductOptionAmounts();
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:180'],
            'categoryId' => ['required', 'integer', Rule::exists('categories', 'id')],
            'brandName' => ['nullable', 'string', 'max:120'],
            'diameter' => ['nullable', 'string', 'max:80'],
            'length' => ['nullable', 'string', 'max:80'],
            'height' => ['nullable', 'string', 'max:80'],
            'width' => ['nullable', 'string', 'max:80'],
            'shape' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', 'max:100'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'productOptions' => ['array', 'max:30'],
            'productOptions.*.id' => ['nullable', 'integer'],
            'productOptions.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'productOptions.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'productOptions.*.stock' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999999.999'],
            'productOptions.*.minimum_stock' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999999.999'],
            'variants' => ['array', 'max:100'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['nullable', 'string', 'max:180'],
            'variants.*.diameter' => ['nullable', 'string', 'max:80'],
            'variants.*.length' => ['nullable', 'string', 'max:80'],
            'variants.*.height' => ['nullable', 'string', 'max:80'],
            'variants.*.width' => ['nullable', 'string', 'max:80'],
            'variants.*.shape' => ['nullable', 'string', 'max:100'],
            'variants.*.type' => ['nullable', 'string', 'max:100'],
            'variants.*.options' => ['array', 'max:30'],
            'variants.*.options.*.id' => ['nullable', 'integer'],
            'variants.*.options.*.unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'variants.*.options.*.price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'variants.*.options.*.stock' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999999.999'],
            'variants.*.options.*.minimum_stock' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999999.999'],
        ], [
            'name.required' => 'Nama barang wajib diisi.',
            'photo.image' => 'File harus berupa gambar.',
        ]);

        $this->validateUniqueUnits($validated['productOptions'] ?? [], 'productOptions');

        foreach ($validated['variants'] ?? [] as $index => $variant) {
            $this->validateUniqueUnits($variant['options'] ?? [], 'variants.'.$index.'.options');

            if (filled($variant['id'] ?? null) && ! ProductVariant::query()->where('product_id', $this->editingProductId)->whereKey($variant['id'])->exists()) {
                throw ValidationException::withMessages(['variants.'.$index.'.id' => 'Variasi tidak terhubung dengan barang ini.']);
            }
        }

        $previousImagePath = $this->editingProductId ? Product::query()->whereKey($this->editingProductId)->value('image_path') : null;
        $newImagePath = $this->photo?->store('products', 'public');

        try {
            DB::transaction(function () use ($validated, $newImagePath): void {
                $brand = filled($validated['brandName'])
                    ? Brand::firstOrCreate(['name' => trim($validated['brandName'])], ['is_active' => true])
                    : null;
                $defaultUnitId = Unit::query()->where('is_active', true)->orderBy('id')->value('id');
                if ($defaultUnitId === null) {
                    throw ValidationException::withMessages(['productOptions' => 'Tambahkan satuan terlebih dahulu.']);
                }

                $defaultUnitMinimumStock = collect($validated['productOptions'] ?? [])
                    ->first(fn (array $option): bool => (int) ($option['unit_id'] ?? 0) === $defaultUnitId)['minimum_stock'] ?? 0;

                $product = $this->editingProductId
                    ? Product::query()->lockForUpdate()->findOrFail($this->editingProductId)
                    : new Product;

                if ($this->editingProductId === null) {
                    $product->sku = $this->generateSku();
                }

                $product->fill([
                    'name' => trim($validated['name']),
                    'category_id' => $validated['categoryId'],
                    'brand_id' => $brand?->id,
                    'diameter' => $validated['diameter'] ?: null,
                    'unit_id' => $defaultUnitId,
                    'product_type' => 'general',
                    'pricing_method' => 'unit',
                    'description' => null,
                    'length' => $validated['length'] ?: null,
                    'height' => $validated['height'] ?: null,
                    'width' => $validated['width'] ?: null,
                    'shape' => $validated['shape'] ?: null,
                    'type' => $validated['type'] ?: null,
                    'purchase_price' => 0,
                    'selling_price' => 0,
                    'minimum_stock' => $defaultUnitMinimumStock,
                    'is_active' => true,
                ])->save();

                if ($newImagePath !== null) {
                    $product->update(['image_path' => $newImagePath]);
                } elseif ($this->removeCurrentImage) {
                    $product->update(['image_path' => null]);
                }

                $this->syncOptions($product, null, $validated['productOptions'] ?? []);
                $savedVariantIds = [];

                foreach ($validated['variants'] ?? [] as $variantData) {
                    $variant = filled($variantData['id'] ?? null)
                        ? $product->variants()->lockForUpdate()->findOrFail($variantData['id'])
                        : new ProductVariant(['product_id' => $product->id]);
                    $variant->fill([
                        'name' => filled($variantData['name'] ?? null) ? trim($variantData['name']) : $this->variantLabel($variantData),
                        'diameter' => $variantData['diameter'] ?: null,
                        'length' => $variantData['length'] ?: null,
                        'height' => $variantData['height'] ?: null,
                        'width' => $variantData['width'] ?: null,
                        'shape' => $variantData['shape'] ?: null,
                        'type' => $variantData['type'] ?: null,
                        'specifications' => collect($variantData)->only(['diameter', 'length', 'height', 'width', 'shape', 'type'])->filter()->all(),
                        'selling_price' => collect($variantData['options'] ?? [])->first(fn (array $option): bool => filled($option['price'] ?? null))['price'] ?? 0,
                        'is_active' => true,
                    ])->save();
                    $savedVariantIds[] = $variant->id;
                    $this->syncOptions($product, $variant, $variantData['options'] ?? []);
                }

                $removedVariants = $product->variants()->when($savedVariantIds !== [], fn (Builder $query) => $query->whereNotIn('id', $savedVariantIds));
                if ($removedVariants->whereHas('unitOptions', fn (Builder $query) => $query->where('stock', '>', 0))->exists()) {
                    throw ValidationException::withMessages(['variants' => 'Kosongkan stok variasi sebelum menghapusnya.']);
                }
                $removedVariants->delete();
            });
        } catch (ValidationException $exception) {
            if ($newImagePath !== null) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $exception;
        }

        if (($newImagePath !== null || $this->removeCurrentImage) && $previousImagePath !== null) {
            Storage::disk('public')->delete($previousImagePath);
        }

        $this->resetForm();
        session()->flash('status', 'Data barang berhasil disimpan.');
    }

    public function delete(Product $product): void
    {
        $product->delete();
        session()->flash('status', 'Barang diarsipkan. Riwayat transaksi tetap tersimpan.');
    }

    public function viewDetails(Product $product): void
    {
        $this->detailsProductId = $product->id;
    }

    public function closeDetails(): void
    {
        $this->detailsProductId = null;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function removeCurrentPhoto(): void
    {
        $this->photo = null;
        $this->currentImagePath = '';
        $this->removeCurrentImage = true;
    }

    private function syncOptions(Product $product, ?ProductVariant $variant, array $options): void
    {
        $scope = $variant ? 'v:'.$variant->id : 'product';
        $unitIds = collect($options)->filter(fn (array $option): bool => filled($option['unit_id'] ?? null))
            ->pluck('unit_id')->map(fn (mixed $id): int => (int) $id)->all();
        $existingOptions = ProductUnitOption::query()->where('product_id', $product->id)->where('variant_scope', $scope)->get()->keyBy('unit_id');

        foreach ($existingOptions as $unitId => $existingOption) {
            if (! in_array((int) $unitId, $unitIds, true) && (float) $existingOption->stock > 0) {
                throw ValidationException::withMessages(['productOptions' => 'Stok '.$existingOption->unit->name.' masih tersedia. Sesuaikan menjadi nol sebelum menghapus satuan ini.']);
            }
        }

        foreach ($options as $optionData) {
            if (blank($optionData['unit_id'] ?? null)) {
                continue;
            }

            $option = $existingOptions->get((int) $optionData['unit_id']) ?? new ProductUnitOption([
                'product_id' => $product->id,
                'variant_scope' => $scope,
                'unit_id' => (int) $optionData['unit_id'],
            ]);
            $oldStock = (float) ($option->stock ?? 0);
            $submittedStock = (float) ($optionData['stock'] ?? 0);
            $optionId = isset($optionData['id']) ? (int) $optionData['id'] : null;
            $isStockEdited = $optionId === null || isset($this->editedStockOptionIds[$optionId]);
            $attributes = [
                'product_variant_id' => $variant?->id,
                'price' => filled($optionData['price'] ?? null) ? $optionData['price'] : null,
                'minimum_stock' => $optionData['minimum_stock'] ?? 0,
            ];
            if ($isStockEdited) {
                $attributes['stock'] = $submittedStock;
            }
            $option->fill($attributes)->save();

            $delta = $isStockEdited ? round($submittedStock - $oldStock, 3) : 0.0;
            if ($delta !== 0.0) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'unit_id' => (int) $optionData['unit_id'],
                    'user_id' => auth()->id(),
                    'movement_type' => $oldStock === 0.0 ? 'in' : 'adjustment',
                    'quantity' => $delta,
                    'balance_after' => $submittedStock,
                    'inventory_type' => 'finished',
                    'notes' => 'Penyesuaian stok melalui Data Barang',
                ]);
            }
        }

        if ($unitIds !== []) {
            ProductUnitOption::query()->where('product_id', $product->id)->where('variant_scope', $scope)->whereNotIn('unit_id', $unitIds)->delete();
        } else {
            ProductUnitOption::query()->where('product_id', $product->id)->where('variant_scope', $scope)->delete();
        }
    }

    private function validateUniqueUnits(array $options, string $field): void
    {
        $unitIds = collect($options)->pluck('unit_id')->filter()->map(fn (mixed $id): int => (int) $id);

        if ($unitIds->count() !== $unitIds->unique()->count()) {
            throw ValidationException::withMessages([$field => 'Satuan yang sama hanya boleh ditambahkan satu kali pada barang atau variasi ini.']);
        }
    }

    /** @return array{id: ?int, unit_id: int, price: string, stock: string, minimum_stock: string} */
    private function optionInput(ProductUnitOption $option): array
    {
        $this->initialStocks[$option->id] = (string) $option->stock;

        return [
            'id' => $option->id,
            'unit_id' => $option->unit_id,
            'price' => $option->price !== null ? $this->formatAmount($option->price, 2) : '',
            'stock' => $this->formatAmount($option->stock, 3),
            'minimum_stock' => $this->formatAmount($option->minimum_stock, 3),
        ];
    }

    private function normalizeProductOptionAmounts(): void
    {
        foreach ($this->productOptions as $index => $option) {
            $this->productOptions[$index]['price'] = $this->normalizeAmount($option['price'] ?? null);
            $this->productOptions[$index]['stock'] = $this->normalizeAmount($option['stock'] ?? null);
            $this->productOptions[$index]['minimum_stock'] = $this->normalizeAmount($option['minimum_stock'] ?? null);
        }

        foreach ($this->variants as $variantIndex => $variant) {
            foreach ($variant['options'] ?? [] as $optionIndex => $option) {
                $this->variants[$variantIndex]['options'][$optionIndex]['price'] = $this->normalizeAmount($option['price'] ?? null);
                $this->variants[$variantIndex]['options'][$optionIndex]['stock'] = $this->normalizeAmount($option['stock'] ?? null);
                $this->variants[$variantIndex]['options'][$optionIndex]['minimum_stock'] = $this->normalizeAmount($option['minimum_stock'] ?? null);
            }
        }
    }

    private function normalizeAmount(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        $value = trim($value);
        if (str_contains($value, ',')) {
            return str_replace(',', '.', str_replace('.', '', $value));
        }

        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $value) === 1) {
            return str_replace('.', '', $value);
        }

        return $value;
    }

    private function formatAmount(string|int|float $value, int $maximumFractionDigits): string
    {
        $formattedValue = number_format((float) $value, $maximumFractionDigits, ',', '.');

        if ($maximumFractionDigits > 0) {
            $formattedValue = rtrim(rtrim($formattedValue, '0'), ',');
        }

        return $formattedValue;
    }

    private function variantLabel(array $variant): string
    {
        return collect([
            filled($variant['length'] ?? null) && filled($variant['width'] ?? null) ? $variant['length'].' × '.$variant['width'] : null,
            $variant['height'] ?? null,
            $variant['shape'] ?? null,
            $variant['diameter'] ?? null,
        ])->filter()->implode(' ');
    }

    private function resetForm(): void
    {
        $this->reset('sku', 'name', 'categoryId', 'brandName', 'diameter', 'length', 'height', 'width', 'shape', 'type', 'productOptions', 'variants', 'initialStocks', 'editedStockOptionIds', 'editingProductId');
        $this->photo = null;
        $this->currentImagePath = '';
        $this->removeCurrentImage = false;
        $this->showForm = false;
        $this->resetValidation();
    }

    private function generateSku(): string
    {
        $lastSequence = Product::withTrashed()
            ->where('sku', 'like', 'BRG-%')
            ->pluck('sku')
            ->map(fn (string $sku): int => preg_match('/^BRG-(\d+)$/', $sku, $matches) === 1 ? (int) $matches[1] : 0)
            ->max() ?? 0;

        return 'BRG-'.str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT);
    }

    public function render(): View
    {
        $units = Unit::query()->where('is_active', true)->orderBy('name')->get();

        return view('livewire.products.manage-products', [
            'products' => Product::query()->with(['brand', 'category'])
                ->when($this->search, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', '%'.$this->search.'%')->orWhere('sku', 'like', '%'.$this->search.'%')))
                ->orderBy('name')->paginate(18),
            'units' => $units,
            'categories' => Category::query()->orderBy('name')->get(),
            'detailsProduct' => $this->detailsProductId
                ? Product::query()->with(['brand', 'category', 'unitOptions' => fn (HasMany $query) => $query->whereNull('product_variant_id')->with('unit')])->find($this->detailsProductId)
                : null,
        ]);
    }
}
