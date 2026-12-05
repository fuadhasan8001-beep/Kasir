<div class="category-livewire">
    @if (session('status'))
        <div class="rounded-lg border border-neutral-200 bg-neutral-50 px-4 py-3 text-sm text-neutral-800">{{ session('status') }}</div>
    @endif

    <section class="catalog-panel category-directory-panel" aria-labelledby="category-list-title">
        <div class="category-directory-heading">
            <div class="category-directory-title">
                <span class="category-directory-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M3 6.5A2.5 2.5 0 0 1 5.5 4H10l2 2h6.5A2.5 2.5 0 0 1 21 8.5v9a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5v-11Z"/><path d="M3.5 9h17"/></svg></span>
                <div><h2 id="category-list-title">Daftar Kategori</h2><p>Atur kategori dan buka atribut hanya saat dibutuhkan.</p></div>
            </div>
            <button class="button-primary category-add-button" wire:click="createCategory" type="button"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14"/></svg>Tambah Kategori</button>
        </div>
        <section class="mb-4 rounded-xl border border-neutral-200 bg-neutral-50 p-4" aria-labelledby="category-price-units-title">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 id="category-price-units-title" class="text-sm font-semibold text-neutral-900">Daftar satuan harga</h3>
                    <p class="mt-1 text-xs text-neutral-500">Satuan ini muncul sebagai pilihan harga di pengaturan diameter kategori.</p>
                </div>
                <button class="button-primary button-small" wire:click="savePriceUnits" type="button">Simpan satuan</button>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                @foreach($priceUnits as $priceUnitIndex => $priceUnit)
                    <label class="w-36 text-xs font-medium text-neutral-600" wire:key="price-unit-{{ $priceUnitIndex }}">
                        Satuan {{ $priceUnitIndex + 1 }}
                        <span class="flex items-center gap-1">
                            <input class="catalog-input" wire:model="priceUnits.{{ $priceUnitIndex }}" type="text" maxlength="24" placeholder="Contoh: batang">
                            @if(!in_array($priceUnit, ['kg', 'pcs'], true))
                                <button class="button-danger button-small" wire:click="removePriceUnit({{ $priceUnitIndex }})" type="button" aria-label="Hapus satuan {{ $priceUnit }}">&times;</button>
                            @endif
                        </span>
                        @error('priceUnits.'.$priceUnitIndex)<small class="catalog-error">{{ $message }}</small>@enderror
                    </label>
                @endforeach
                <button class="button-secondary button-small" wire:click="addPriceUnit" type="button">+ Tambah satuan</button>
            </div>
            @error('priceUnits')<p class="catalog-error mt-2">{{ $message }}</p>@enderror
        </section>
        <label class="category-search">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
            <input class="catalog-input" wire:model.live.debounce.300ms="search" type="search" placeholder="Cari kategori..." aria-label="Cari kategori">
        </label>
        <div class="category-chips mt-4 flex-nowrap overflow-x-auto" role="tablist" aria-label="Pilih kategori">
            @forelse($categories as $category)
                <button type="button" id="category-tab-{{ $category->id }}" role="tab" aria-selected="{{ $activeCategory?->id === $category->id ? 'true' : 'false' }}" wire:key="category-tab-{{ $category->id }}" class="category-chip shrink-0 {{ $activeCategory?->id === $category->id ? 'active' : '' }}" wire:click="selectCategory({{ $category->id }})">{{ $category->name }} <span>({{ $category->products_count }})</span></button>
            @empty
                <p class="category-empty-state">Belum ada kategori.</p>
            @endforelse
        </div>
        @if($activeCategory)
            <section class="mt-5" role="tabpanel" aria-labelledby="category-tab-{{ $activeCategory->id }}">
                <div class="catalog-panel-heading">
                    <div><h3 id="selected-category-title">Barang · {{ $activeCategory->name }}</h3><p>Daftar barang dalam kategori yang dipilih.</p></div>
                    <div class="category-row-actions">
                        @if($categoryProducts->isNotEmpty())
                            <button class="button-primary button-small" wire:click="addBrandProduct({{ $activeCategory->id }}, {{ $categoryProducts->first()->id }})" type="button">+ Tambah merek</button>
                        @endif
                        <button class="button-secondary category-action-button" wire:click="editCategory({{ $activeCategory->id }})" type="button"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none"><path d="m14 5 5 5M4 20l4.5-.9L20 7.6 16.4 4 4.9 15.5 4 20Z"/></svg>Ubah</button>
                        <button class="button-danger category-action-button" wire:click="prepareCategoryDeletion({{ $activeCategory->id }})" type="button"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3"/></svg>Hapus</button>
                    </div>
                </div>
                <div class="category-table-wrap">
                    <table class="category-table">
                        <thead><tr><th scope="col">Merek</th><th scope="col"><div class="category-variant-heading"><span>Ukuran / diameter</span><span>Harga jual</span><span>Stok</span></div></th><th scope="col" class="category-actions-heading">Atur</th></tr></thead>
                        <tbody>
                            @forelse($categoryProducts as $product)
                                @php
                                    $stock = (float) ($product->inventoryLevels->firstWhere('inventory_type', 'finished')?->quantity ?? 0);
                                    $stockUnit = $product->pricing_method === 'weight' ? 'kg' : ($product->pricing_method === 'bar' ? 'batang' : $product->unit->abbreviation);
                                    $productDimensionSets = is_array($product->dimension_sets) ? $product->dimension_sets : $categoryDimensionSets;
                                    $hasDiameterVariants = collect($productDimensionSets)->contains(fn (array $set): bool => filled($set['diameter'] ?? null));
                                    $sizeEntries = collect($productDimensionSets)
                                        ->filter(fn (array $set): bool => ! filled($set['diameter'] ?? null)
                                            && collect(['shape', 'length', 'width', 'height'])->contains(fn (string $field): bool => filled($set[$field] ?? null)))
                                        ->map(fn (array $set): string => collect([$set['shape'] ?? null, $set['length'] ?? null, $set['width'] ?? null, $set['height'] ?? null])->filter()->join(' × '))
                                        ->values();
                                    $stockableCategoryDimensionSets = collect($productDimensionSets)
                                        ->filter(fn (array $set): bool => $hasDiameterVariants
                                            ? filled($set['diameter'] ?? null)
                                            : collect(['shape', 'length', 'width', 'height'])->contains(fn (string $field): bool => filled($set[$field] ?? null)));
                                    $variantEntries = $stockableCategoryDimensionSets
                                        ->map(function (array $set) use ($product, $stockUnit): ?array {
                                            $diameter = trim((string) ($set['diameter'] ?? ''));
                                            $sizeLabel = collect([$set['shape'] ?? null, $set['length'] ?? null, $set['width'] ?? null, $set['height'] ?? null])->filter()->join(' × ');
                                            $label = $diameter !== '' ? $diameter : $sizeLabel;

                                            if ($label === '') {
                                                return null;
                                            }

                                            $prices = $set['prices'] ?? [];
                                            if ($prices === [] && is_numeric($set['price'] ?? null) && (float) $set['price'] > 0) {
                                                $prices = [$set['price_unit'] ?? 'kg' => $set['price']];
                                            } elseif ($prices === [] && $diameter === '' && (float) $product->selling_price > 0) {
                                                $prices = [$stockUnit => $product->selling_price];
                                            }

                                            $stockKey = $diameter !== ''
                                                ? sha1(json_encode(['dimension_set_id' => (string) ($set['id'] ?? 'legacy-'.$diameter)], JSON_THROW_ON_ERROR))
                                                : sha1(json_encode([
                                                    'shape' => mb_strtolower(trim((string) ($set['shape'] ?? ''))),
                                                    'length' => mb_strtolower(trim((string) ($set['length'] ?? ''))),
                                                    'width' => mb_strtolower(trim((string) ($set['width'] ?? ''))),
                                                    'height' => mb_strtolower(trim((string) ($set['height'] ?? ''))),
                                                ], JSON_THROW_ON_ERROR));

                                            return ['label' => $label, 'prices' => $prices, 'stock_key' => $stockKey];
                                        })
                                        ->filter()
                                        ->values();
                                @endphp
                                <tr wire:key="category-product-{{ $product->id }}">
                                    <td>{{ $product->brand?->name ?: '—' }}</td>
                                    <td>
                                        @if($hasDiameterVariants && $sizeEntries->isNotEmpty())
                                            <section class="category-variant-reference">
                                                <h4>Ukuran barang</h4>
                                                <div class="category-variant-size-list">
                                                    @foreach($sizeEntries as $sizeEntry)
                                                        <span>{{ $sizeEntry }}</span>
                                                    @endforeach
                                                </div>
                                            </section>
                                        @endif
                                        @if($variantEntries->isNotEmpty())
                                            <h4 class="category-variant-group-title">{{ $hasDiameterVariants ? 'Diameter besi · harga dan stok per diameter' : 'Ukuran barang · harga dan stok per ukuran' }}</h4>
                                            @if($variantEntries->contains(fn (array $variant): bool => ! array_key_exists($variant['stock_key'], $product->dimension_stocks ?? [])))
                                                <small class="category-stock-note">Stok total di Inventaris: @quantity($stock) {{ $stockUnit }}. Stok ini belum dibagi ke setiap diameter.</small>
                                            @endif
                                            <div class="category-variant-list">
                                                @foreach($variantEntries as $variantIndex => $variant)
                                                    <div class="category-variant-row" wire:key="category-variant-{{ $product->id }}-{{ $variantIndex }}-{{ $variant['stock_key'] }}">
                                                        <strong class="category-variant-name">{{ $variant['label'] }}</strong>
                                                        <div class="category-variant-prices">
                                                            @forelse($variant['prices'] as $unit => $price)
                                                                <span>@rupiah($price) / {{ $unit }}</span>
                                                            @empty
                                                                <span class="category-variant-price-empty">Harga belum diatur</span>
                                                            @endforelse
                                                        </div>
                                                        <label class="category-variant-stock">
                                                            <input class="catalog-input" wire:model="dimensionStocks.{{ $product->id }}.{{ $variant['stock_key'] }}" type="number" min="0" step="0.001" value="{{ $product->dimension_stocks[$variant['stock_key']] ?? '' }}" placeholder="Isi stok" aria-label="Stok {{ $variant['label'] }}">
                                                            <span>{{ $stockUnit }}</span>
                                                        </label>
                                                        @error('dimensionStocks.'.$product->id.'.'.$variant['stock_key'])<small class="catalog-error">{{ $message }}</small>@enderror
                                                    </div>
                                                @endforeach
                                            </div>
                                            <button class="button-secondary button-small category-stock-save" wire:click="saveProductDimensionStocks({{ $product->id }})" type="button">Simpan stok varian</button>
                                        @else
                                            @php
                                                $priceUnit = $product->pricing_method === 'weight' ? 'kg' : ($product->pricing_method === 'bar' ? 'batang' : $product->unit->abbreviation);
                                            @endphp
                                            <div class="category-variant-list">
                                                <div class="category-variant-row">
                                                    <strong class="category-variant-name">Stok umum</strong>
                                                    <div class="category-variant-prices"><span>@rupiah($product->selling_price) / {{ $priceUnit }}</span></div>
                                                    <span class="category-variant-stock-total">@quantity($stock) {{ $stockUnit }}</span>
                                                </div>
                                            </div>
                                        @endif
                                    </td>
                                    <td><div class="category-row-actions"><button class="button-secondary category-action-button" wire:click="openSpecifications({{ $activeCategory->id }}, {{ $product->id }})" type="button"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none"><path d="M4 7h10M18 7h2M4 17h2m4 0h10M14 4v6M8 14v6"/></svg>Atur</button></div></td>
                                </tr>
                            @empty
                                <tr><td colspan="3"><div class="category-empty-state">Belum ada barang di kategori ini.</div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </section>
    @if ($deletingCategoryId !== null)
        <div class="catalog-modal-backdrop" wire:click.self="cancelCategoryDeletion">
            <section class="catalog-modal category-form-modal" role="dialog" aria-modal="true" aria-labelledby="category-delete-title">
                <div class="catalog-panel-heading">
                    <div>
                        <h2 id="category-delete-title">Hapus kategori?</h2>
                        <p>Kategori <strong>{{ $deletingCategoryName }}</strong> akan dihapus beserta atributnya.</p>
                    </div>
                </div>
                <div class="modal-actions">
                    <button class="button-secondary" wire:click="cancelCategoryDeletion" type="button">Batal</button>
                    <button class="button-danger" wire:click="deleteCategory" type="button">Ya, hapus</button>
                </div>
            </section>
        </div>
    @endif
    @if($showCategoryForm)
        <div class="catalog-modal-backdrop" wire:click.self="cancelCategoryEdit">
            <section class="catalog-modal category-form-modal" role="dialog" aria-modal="true" aria-labelledby="category-form-title">
                <div class="catalog-panel-heading"><div><h2 id="category-form-title">{{ $editingCategoryId ? 'Ubah kategori' : 'Tambah kategori' }}</h2><p>Kelompokkan material dan produk konstruksi.</p></div><button class="button-secondary button-small" wire:click="cancelCategoryEdit" type="button">Tutup</button></div>
                <form wire:submit="saveCategory" class="catalog-form">
                    <label>Nama kategori<input wire:model="name" type="text" maxlength="120" placeholder="Contoh: Besi Konstruksi">@error('name')<small>{{ $message }}</small>@enderror</label>
                    <div class="flex gap-2"><button class="button-primary" type="submit">{{ $editingCategoryId ? 'Simpan perubahan' : 'Simpan kategori' }}</button><button class="button-secondary" wire:click="cancelCategoryEdit" type="button">Batal</button></div>
                </form>
            </section>
        </div>
    @endif

    @if ($selectedCategory)
        <div class="catalog-modal-backdrop" wire:click.self="$set('specificationCategoryId', null)">
            <section class="catalog-modal category-specifications-modal" role="dialog" aria-modal="true" aria-labelledby="category-specifications-title">
                <div class="catalog-panel-heading"><div><h2 id="category-specifications-title">Atribut · {{ $selectedCategory->name }}</h2><p>Gunakan atribut berbeda untuk kebutuhan tiap jenis produk.</p></div><button class="button-secondary button-small" wire:click="$set('specificationCategoryId', null)" type="button">Tutup</button></div>
                @error('specification')<p class="catalog-error mb-3">{{ $message }}</p>@enderror
                <div class="category-specification-layout">
                    <aside class="category-specification-saved-panel" aria-label="Data spesifikasi tersimpan">
                        <h3>Data tersimpan</h3>
                        @php
                            $storedDimensionGroups = [
                                ['type' => 'size', 'title' => 'Data ukuran', 'sets' => collect($storedDimensionSets)->filter(fn (array $set): bool => ! filled($set['diameter'] ?? null))],
                                ['type' => 'diameter', 'title' => 'Data diameter', 'sets' => collect($storedDimensionSets)->filter(fn (array $set): bool => filled($set['diameter'] ?? null))],
                            ];
                        @endphp
                        @foreach($storedDimensionGroups as $storedGroup)
                            <section class="category-specification-saved-group" aria-label="{{ $storedGroup['title'] }}">
                                <h4>{{ $storedGroup['title'] }}</h4>
                                @forelse($storedGroup['sets'] as $storedIndex => $storedSet)
                                    @php
                                        $storedType = $storedGroup['type'];
                                        $storedLabel = $storedType === 'diameter'
                                            ? $storedSet['diameter']
                                            : collect([$storedSet['shape'] ?? null, $storedSet['length'] ?? null, $storedSet['width'] ?? null, $storedSet['height'] ?? null])->filter()->join(' × ');
                                        $storedPrices = $storedSet['prices'] ?? [];
                                        if ($storedPrices === [] && is_numeric($storedSet['price'] ?? null) && (float) $storedSet['price'] > 0) {
                                            $storedPrices = [$storedSet['price_unit'] ?? 'kg' => $storedSet['price']];
                                        }
                                    @endphp
                                    <article class="category-specification-saved-item" wire:key="saved-specification-{{ $storedType }}-{{ $storedIndex }}">
                                        <div><strong>{{ $storedLabel ?: 'Ukuran tanpa nama' }}</strong></div>
                                        @if($storedPrices !== [])
                                            <div class="category-specification-saved-prices">
                                                @foreach($storedPrices as $unit => $price)
                                                    <span>@rupiah($price) / {{ $unit }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                        <div class="category-row-actions">
                                            <button class="button-secondary button-small" wire:click="{{ $storedType === 'diameter' ? 'editDiameterOption' : 'editDimensionSet' }}({{ $storedIndex }})" type="button">Edit</button>
                                            <button class="button-danger button-small" wire:click="deleteStoredDimensionSet({{ $storedIndex }}, '{{ $storedType }}')" wire:confirm="Hapus {{ $storedType === 'diameter' ? 'diameter' : 'ukuran' }} {{ $storedLabel }}?" type="button">Hapus</button>
                                        </div>
                                    </article>
                                @empty
                                    <p class="category-specification-empty">Belum ada {{ $storedGroup['type'] === 'diameter' ? 'diameter' : 'ukuran' }} tersimpan.</p>
                                @endforelse
                            </section>
                        @endforeach
                    </aside>
                    <div class="category-specification-editor">
                        @if($brandFormOpen && $brandTemplateProductId === null)
                            <form wire:submit="saveProductBrand" class="catalog-form category-brand-edit-form">
                                <h3 class="mb-1 text-sm font-semibold">Edit merek barang</h3>
                                <p class="mb-3 text-xs text-neutral-500">Perubahan berlaku untuk barang ini.</p>
                                <label class="dimension-set-input">Merek
                                    <input class="dimension-option-input" wire:model="brandName" type="text" maxlength="120" placeholder="Contoh: Tiga Gajah">
                                    @error('brandName')<small class="catalog-error">{{ $message }}</small>@enderror
                                </label>
                                <button class="button-primary mt-3" type="submit">Simpan merek</button>
                            </form>
                        @endif
                        <div wire:key="dimension-form-{{ $dimensionFormKey }}" class="catalog-form rounded-lg border border-neutral-200 bg-neutral-50 p-4">
                            @if($brandTemplateProductId !== null)
                                <div class="category-brand-edit-form">
                                    <h3 class="mb-1 text-sm font-semibold">Tambah merek barang</h3>
                                    <p class="mb-3 text-xs text-neutral-500">Ukuran dan harga disimpan khusus untuk merek baru ini. Stok awal 0.</p>
                                    <label class="dimension-set-input">Merek
                                        <input class="dimension-option-input" wire:model="brandName" type="text" maxlength="120" placeholder="Contoh: Tiga Gajah">
                                        @error('brandName')<small class="catalog-error">{{ $message }}</small>@enderror
                                    </label>
                                </div>
                            @endif
                            <h3 class="mb-1 text-sm font-semibold">{{ $editingDimensionType === 'diameter' ? 'Daftar diameter besi dan harga per satuan' : 'Bentuk dan ukuran barang' }}</h3>
                            <p class="mb-3 text-xs text-neutral-500">Atur data ukuran dan harga yang digunakan di kasir.</p>
                            <div class="dimension-set-list">
                                @if($editingDimensionType !== 'diameter')
                                @foreach(range(0, max(array_map('count', collect($dimensionOptions)->only(['shape', 'length', 'width', 'height'])->all())) - 1) as $optionIndex)
                                    <div class="dimension-set-card" wire:key="dimension-set-{{ $dimensionFormKey }}-{{ $optionIndex }}">
                                        <div class="dimension-set-card-heading"><strong>{{ $editingDimensionSetIndex !== null ? 'Ubah ukuran '.($editingDimensionSetIndex + 1) : 'Atribut ukuran' }}</strong>@if($editingDimensionSetIndex === null && max(array_map('count', collect($dimensionOptions)->only(['shape', 'length', 'width', 'height'])->all())) > 1)<button class="dimension-option-remove" wire:click="removeDimensionRow({{ $optionIndex }})" type="button" aria-label="Hapus ukuran">&times;</button>@endif</div>
                                        <div class="dimension-set-fields">
                                            @foreach(['shape' => ['label' => 'Bentuk', 'placeholder' => 'Contoh: Bulat'], 'length' => ['label' => 'Panjang', 'placeholder' => 'Contoh: 6 m'], 'width' => ['label' => 'Lebar', 'placeholder' => 'Contoh: 2 cm'], 'height' => ['label' => 'Tinggi', 'placeholder' => 'Contoh: 3 cm']] as $field => $definition)
                                                <label class="dimension-set-input">{{ $definition['label'] }}<input class="dimension-option-input" wire:key="dimension-input-{{ $dimensionFormKey }}-{{ $field }}-{{ $optionIndex }}" wire:model.live="dimensionOptions.{{ $field }}.{{ $optionIndex }}" type="text" maxlength="120" placeholder="{{ $definition['placeholder'] }}">@error('dimensionOptions.'.$field.'.'.$optionIndex)<small>{{ $message }}</small>@enderror</label>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                                <button class="dimension-option-add" wire:click="addDimensionRow" type="button">+ Tambah ukuran</button>
                                @endif
                                @if($editingDimensionType !== 'size')
                                <div class="dimension-set-card" wire:key="diameter-list-{{ $dimensionFormKey }}">
                                    <div class="dimension-set-card-heading"><strong>Daftar diameter besi dan harga per satuan</strong></div>
                                    @foreach(range(0, max(array_map('count', [$dimensionOptions['diameter'], $dimensionOptions['prices']])) - 1) as $diameterIndex)
                                        <div class="dimension-set-fields items-end" wire:key="diameter-row-{{ $dimensionFormKey }}-{{ $diameterIndex }}">
                                            <label class="dimension-set-input">Diameter besi<input class="dimension-option-input" wire:model.live="dimensionOptions.diameter.{{ $diameterIndex }}" type="text" maxlength="120" placeholder="Contoh: Ø8 mm">@error('dimensionOptions.diameter.'.$diameterIndex)<small>{{ $message }}</small>@enderror</label>
                                            <div class="dimension-set-input"><span>Daftar harga</span><div class="grid grid-cols-2 gap-2">
                                                @foreach($priceUnits as $priceUnitIndex => $priceUnit)
                                                    @if(filled($priceUnit))
                                                        <label>Harga per {{ $priceUnit }}<input class="dimension-option-input" wire:model.live="dimensionOptions.prices.{{ $diameterIndex }}.{{ $priceUnitIndex }}" type="number" min="0" step="0.01" placeholder="Contoh: 25000">@error('dimensionOptions.prices.'.$diameterIndex.'.'.$priceUnitIndex)<small>{{ $message }}</small>@enderror</label>
                                                    @endif
                                                @endforeach
                                            </div>@error('dimensionOptions.prices.'.$diameterIndex)<small>{{ $message }}</small>@enderror</div>
                                            @if($diameterIndex > 0 || filled($dimensionOptions['diameter'][$diameterIndex] ?? null))<button class="dimension-option-remove" wire:click="removeDiameterOption({{ $diameterIndex }})" type="button" aria-label="Hapus diameter">&times;</button>@endif
                                        </div>
                                    @endforeach
                                    @if($editingDimensionType !== 'diameter')
                                        <button class="dimension-option-add mt-3" wire:click="addDiameterOption" type="button">+ Tambah diameter</button>
                                    @endif
                                </div>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if($editingDimensionSetIndex !== null)
                                    <button class="button-secondary" wire:click="cancelDimensionSetEdit" type="button">Batal edit</button>
                                @endif
                            </div>
                            @error('dimensionOptions')<small>{{ $message }}</small>@enderror
                            @foreach(['shape', 'length', 'width', 'height', 'diameter', 'prices'] as $field)
                                @error('dimensionOptions.'.$field)<small>{{ $message }}</small>@enderror
                            @endforeach
                            @error('priceUnits')<small class="catalog-error">{{ $message }}</small>@enderror
                            @error('specificationCategoryId')<small class="catalog-error">{{ $message }}</small>@enderror
                            <button class="button-primary" wire:click="saveDimensionOptions('{{ $editingDimensionType ?? 'all' }}')" type="button">Simpan</button>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    @endif
</div>
