<div class="custom-orders-page" x-data="{
    formatCurrency(value) { return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0); },
    updateOrderCartTotals(control) {
        const cart = control.closest('.order-cashier-cart-panel');
        if (!cart) return;
        const lines = [...cart.querySelectorAll('[data-order-cart-line]')];
        lines.forEach((line) => {
            const input = line.querySelector('input[type=number]');
            const quantity = Number(input?.value) || 0;
            const unitPrice = Number(line.dataset.unitPrice) || 0;
            const total = line.dataset.priceBasis === 'fixed' ? unitPrice : quantity * unitPrice;
            const label = line.querySelector('[data-order-line-total]');
            if (label) label.textContent = this.formatCurrency(total);
        });
        const total = lines.filter((line) => line.querySelector('input[type=checkbox]')?.checked)
            .reduce((sum, line) => {
                const quantity = Number(line.querySelector('input[type=number]')?.value) || 0;
                const unitPrice = Number(line.dataset.unitPrice) || 0;
                return sum + (line.dataset.priceBasis === 'fixed' ? unitPrice : quantity * unitPrice);
            }, 0);
        cart.querySelectorAll('[data-order-cart-total]').forEach((label) => { label.textContent = this.formatCurrency(total); });
    }
}">
    @if (session('status'))<div class="notice-card"><strong>{{ session('status') }}</strong></div>@endif
    <div class="orders-layout">
        <section id="buat-pesanan" class="catalog-panel order-form-panel">
            <div class="catalog-panel-heading"><div><h2>Buat pesanan</h2><p>Catat barang dan jadwal pengambilan pelanggan.</p></div></div>
            <form class="catalog-form" wire:submit="createOrder">
                <div class="pos-input-grid"><label>Nama pelanggan<input wire:model="customerName" maxlength="160">@error('customerName')<small>{{ $message }}</small>@enderror</label><label>Nomor telepon (opsional)<input type="tel" wire:model="customerPhone" maxlength="40" placeholder="Boleh dikosongkan"></label></div>
                <div class="pos-input-grid"><label>Tanggal pesanan<input type="date" wire:model="orderDate">@error('orderDate')<small>{{ $message }}</small>@enderror</label><label>Jadwal pengambilan<input type="date" wire:model="estimatedCompletionDate">@error('estimatedCompletionDate')<small>{{ $message }}</small>@enderror</label></div>
                <div class="order-builder-grid">
                    <section class="order-catalog-section" aria-label="Pilih barang untuk pesanan">
                <div class="cashier-catalog-filters order-product-filters">
                    <label class="cashier-search"><span class="sr-only">Cari barang</span><input class="catalog-input" type="search" wire:model.live.debounce.300ms="productSearch" placeholder="Cari nama barang atau ID"></label>
                    <label class="cashier-category-filter">Kategori<select class="catalog-input" wire:model.live="productCategoryFilter"><option value="">Semua kategori</option>@foreach($productCategories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
                </div>
                @error('productId')<small>{{ $message }}</small>@enderror
                <div class="cashier-product-grid order-product-grid">
                    @forelse($products as $product)
                        <button class="cashier-product-card {{ $productId === $product->id ? 'selected' : '' }}" wire:key="order-product-{{ $product->id }}" wire:click="selectProduct({{ $product->id }})" type="button" aria-label="Pilih {{ $product->name }}">
                            <img src="{{ $product->image_path ? asset('storage/'.$product->image_path) : asset('images/product-placeholder-steel.svg') }}" alt="{{ $product->name }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/product-placeholder-steel.svg') }}'">
                            <div class="cashier-product-copy"><strong class="cashier-product-name">{{ $product->name }}</strong><small class="cashier-product-brand">{{ $product->brand?->name ?? 'Tanpa merek' }}</small><small class="cashier-product-category">Kategori · {{ $product->category?->name ?? 'Tanpa kategori' }}</small>
                                @php
                                    $orderCardSpecs = collect([
                                        'Panjang' => $product->length,
                                        'Lebar' => $product->width,
                                        'Tinggi' => $product->height,
                                        'Diameter' => $product->diameter,
                                        'Bentuk' => $product->shape,
                                        'Tipe' => $product->type,
                                    ])->filter();
                                @endphp
                                @if($orderCardSpecs->isNotEmpty())<p>@foreach($orderCardSpecs as $label => $value){{ $label }} {{ $value }}@if(!$loop->last)<span aria-hidden="true"> · </span>@endif @endforeach</p>@endif
                            </div>
                        </button>
                    @empty
                        <div class="catalog-empty"><strong>Barang belum tersedia</strong><p>Barang aktif yang dibuat pada Data Barang akan tampil di sini.</p></div>
                    @endforelse
                </div>
                    </section>
                    <aside class="cashier-cart-panel order-cashier-cart-panel" aria-labelledby="order-cart-panel-title">
                        <header class="cashier-cart-panel-heading"><div class="cashier-cart-title"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 9H6"/><circle cx="10" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg><h2 id="order-cart-panel-title">Keranjang Pesanan</h2></div><span class="cashier-cart-badge">{{ count($orderItems) }} item</span></header>
                        <div class="cashier-cart-panel-content">
                            @error('orderItems')<p class="catalog-error">{{ $message }}</p>@enderror
                            @forelse($orderCartGroups as $cartDate => $items)
                                <section class="cashier-panel-day" wire:key="order-cart-day-{{ $cartDate }}">
                                    @php
                                        $dateItemKeys = collect($items)->pluck('key')->all();
                                        $allDateItemsSelected = $dateItemKeys !== [] && count(array_intersect($dateItemKeys, $selectedOrderItemKeys)) === count($dateItemKeys);
                                    @endphp
                                    <header class="cashier-panel-day-heading"><h3>{{ \Illuminate\Support\Carbon::parse($cartDate, 'Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y') }}</h3><button class="cashier-panel-day-toggle" wire:click="toggleOrderDateSelection('{{ $cartDate }}')" type="button">{{ $allDateItemsSelected ? 'Batal pilih' : 'Pilih semua' }}</button></header>
                                    @foreach($items as $item)
                                        <article class="cashier-panel-item {{ in_array($item['key'], $selectedOrderItemKeys, true) ? 'is-selected' : '' }}" data-order-cart-line data-price-basis="{{ $item['price_basis'] }}" data-unit-price="{{ $item['agreed_price'] }}" wire:key="order-cart-item-{{ $item['key'] }}">
                                            <label class="cashier-panel-select" aria-label="Pilih {{ $item['product_name'] }}"><input type="checkbox" wire:model.live="selectedOrderItemKeys" value="{{ $item['key'] }}" x-on:change="updateOrderCartTotals($event.target)"><span></span></label>
                                            <div class="cashier-panel-item-copy"><div class="cashier-panel-item-title"><strong>{{ $item['product_name'] }}</strong><button class="cashier-panel-remove" wire:click="removeOrderItem('{{ $item['key'] }}')" type="button" aria-label="Hapus {{ $item['product_name'] }}">&times;</button></div>
                                                @if($item['specifications']['Ukuran'] ?? false)<small class="cashier-panel-variant">{{ $item['specifications']['Ukuran'] }}</small>@endif
                                                @if(collect($item['specifications'])->except('Ukuran')->isNotEmpty())<small class="cashier-panel-specs">{{ collect($item['specifications'])->except('Ukuran')->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                                <small class="cashier-panel-price">@rupiah($item['agreed_price']) / {{ $item['price_basis'] === 'weight' ? 'kg' : $item['stock_unit'] }}</small>
                                                <div class="cashier-panel-item-bottom"><label>Jumlah <input type="number" min="0.001" step="0.001" value="{{ $item['price_basis'] === 'weight' ? ($item['estimated_weight'] ?? 1) : $item['quantity'] }}" x-on:input="updateOrderCartTotals($event.target)" wire:change="updateOrderItemQuantity('{{ $item['key'] }}', $event.target.value)"></label><strong>Rp <span data-order-line-total>{{ number_format((float) $item['total_price'], 0, ',', '.') }}</span></strong></div>
                                            </div>
                                        </article>
                                    @endforeach
                                </section>
                            @empty
                                <div class="cashier-cart-empty"><svg viewBox="0 0 96 84" fill="none" aria-hidden="true"><path d="M16 15h8l8 42a7 7 0 0 0 7 5h34a7 7 0 0 0 7-5l8-29H28"/><circle cx="43" cy="73" r="5"/><circle cx="70" cy="73" r="5"/><path d="M47 40h21m-10.5-10.5v21"/><path class="cart-spark" d="m17 28 3 4 5-2-3 5 3 4-6-1-3 5v-6l-5-2 6-1v-6Z"/></svg><strong>Keranjang masih kosong</strong><p>Pilih barang terlebih dahulu untuk membuat pesanan.</p></div>
                            @endforelse
                        </div>
                        <footer class="cashier-cart-panel-footer"><div class="cashier-panel-subtotal"><span>Subtotal pilihan</span><strong>Rp <span data-order-cart-total>{{ number_format($orderCartSubtotal, 0, ',', '.') }}</span></strong></div><div class="cashier-panel-total"><span><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 5h13a2 2 0 0 1 2 2v9H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h11v3"/><path d="M14 11h4"/><circle cx="14" cy="11" r=".7" fill="currentColor"/></svg>Total Pesanan</span><strong>Rp <span data-order-cart-total>{{ number_format($orderCartSubtotal, 0, ',', '.') }}</span></strong></div><button class="button-primary cashier-panel-checkout" type="submit" wire:loading.attr="disabled" wire:target="createOrder" @disabled($selectedOrderItemKeys === [])><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m4 10 4 4 8-8"/></svg>Buat pesanan<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 10h13m-5-5 5 5-5 5"/></svg></button></footer>
                    </aside>
                </div>
                <?php if ($showProductDetails && $selectedProduct): ?>
                    <div class="catalog-modal-backdrop order-product-modal-backdrop" wire:key="order-product-detail-{{ $selectedProduct->id }}" wire:click.self="closeProductDetails">
                        <section class="catalog-modal order-product-detail-modal" role="dialog" aria-modal="true" aria-labelledby="order-product-detail-title">
                            <header class="order-product-modal-heading">
                                <div><span class="catalog-eyebrow">PILIH BARANG</span><h2 id="order-product-detail-title">{{ $selectedProduct->name }}</h2><p>Kode barang: {{ $selectedProduct->sku }}</p></div>
                                <button class="button-secondary button-small" wire:click="closeProductDetails" type="button" aria-label="Tutup detail barang">Tutup</button>
                            </header>
                            <div class="order-product-modal-content">
                    @php
                        $usesDiameterPrices = collect($dimensionSets)->contains(fn ($set) => filled($set['diameter'] ?? null));
                        $hasSizeOptions = collect($dimensionSets)->contains(fn ($set) => filled($set['shape'] ?? null) || filled($set['length'] ?? null) || filled($set['width'] ?? null));
                        $selectedOrderSpecifications = [];
                        foreach ($visibleOrderSpecifications as $specification) {
                            $selection = $specificationInputs[$specification->key] ?? '';
                            $value = $selection === '__custom__' ? ($customSpecificationInputs[$specification->key] ?? '') : $selection;
                            if (filled($value)) {
                                $selectedOrderSpecifications[$specification->name] = $value;
                            }
                        }
                        $estimatedAmount = $priceBasis === 'weight' ? (float) ($estimatedWeight ?: 0) : (float) ($quantity ?: 0);
                        $estimatedTotal = $estimatedAmount * (float) ($agreedPrice ?: 0);
                    @endphp
                    <div class="pos-selected-product">
                        <img src="{{ $selectedProduct->image_path ? asset('storage/'.$selectedProduct->image_path) : asset('images/product-placeholder-steel.svg') }}" alt="Foto {{ $selectedProduct->name }}" onerror="this.onerror=null;this.src='{{ asset('images/product-placeholder-steel.svg') }}'">
                        <div>@if($selectedProduct->brand?->name)<small>Merk: {{ $selectedProduct->brand->name }}</small>@endif<small>Kategori: {{ $selectedProduct->category?->name ?? 'Tanpa kategori' }}</small>@if($selectedProduct->description)<small>{{ $selectedProduct->description }}</small>@endif</div>
                    </div>
                    @php($orderProductAttributes = ['Panjang' => $selectedVariant?->length ?: $selectedProduct->length, 'Lebar' => $selectedVariant?->width ?: $selectedProduct->width, 'Tinggi' => $selectedVariant?->height ?: $selectedProduct->height, 'Bentuk' => $selectedVariant?->shape ?: $selectedProduct->shape, 'Diameter' => $selectedVariant?->diameter ?: $selectedProduct->diameter, 'Tipe' => $selectedVariant?->type ?: $selectedProduct->type])
                    <section class="order-product-attributes"><h3>Data barang</h3><div class="detail-attributes">@foreach($orderProductAttributes as $attributeLabel => $attributeValue)<div><span>{{ $attributeLabel }}</span><strong>{{ $attributeValue ?: '—' }}</strong></div>@endforeach</div></section>
                    @if($selectedProduct->variants->isNotEmpty())
                        <section class="detail-list-section"><div class="editor-section-heading"><div><h3>Pilih variasi</h3><p>Pilih ukuran barang sebelum menentukan satuan.</p></div></div><div class="cashier-variant-grid">
                            @foreach($selectedProduct->variants as $variant)
                                <button type="button" wire:key="order-variant-{{ $variant->id }}" class="cashier-choice {{ $variantId === $variant->id ? 'active' : '' }}" wire:click="selectOrderVariant({{ $variant->id }})"><strong>{{ $variant->name ?: collect($variant->specifications ?? [])->values()->filter()->implode(' · ') ?: 'Variasi '.$loop->iteration }}</strong>@if($variant->diameter)<small>Diameter {{ $variant->diameter }}</small>@endif</button>
                            @endforeach
                        </div></section>
                        @error('variantId')<small class="catalog-error">{{ $message }}</small>@enderror
                    @endif
                    @php($orderPriceOptions = $selectedOrderOptions)
                    @if($selectedProduct->variants->isEmpty() || $selectedVariant)
                        <section class="order-price-list" aria-labelledby="order-price-list-title">
                            <div class="order-price-list-heading"><div><strong id="order-price-list-title">Pilihan satuan dan harga</strong><small>Harga dan stok aktif seperti yang ditampilkan di Kasir.</small></div></div>
                            @if($orderPriceOptions->isNotEmpty())
                                <div class="order-price-grid">
                                    @foreach($orderPriceOptions as $priceOption)
                                        <button type="button" class="order-price-option {{ $unitOptionId === $priceOption->id ? 'active' : '' }}" wire:key="order-price-option-{{ $priceOption->id }}" wire:click="selectUnitOption({{ $priceOption->id }})" aria-pressed="{{ $unitOptionId === $priceOption->id ? 'true' : 'false' }}">
                                            <strong>{{ $priceOption->unit->name }}</strong>
                                            <span>Rp {{ number_format((float) $priceOption->price, 0, ',', '.') }}</span>
                                            <small>Stok {{ rtrim(rtrim(number_format((float) $priceOption->stock, 3, ',', '.'), '0'), ',') }} {{ $priceOption->unit->name }}</small>
                                        </button>
                                    @endforeach
                                </div>
                            @else
                                <p class="order-price-empty">Belum ada daftar harga satuan untuk barang ini.</p>
                            @endif
                        </section>
                    @endif
                    @if($selectedProduct->variants->isEmpty() && $selectedProduct->category->specifications->isNotEmpty())
                        <section class="pos-size-picker" aria-labelledby="order-size-picker-title">
                            <div class="pos-size-picker-heading"><strong id="order-size-picker-title">Pilih ukuran atau spesifikasi barang</strong><small>Daftar dari kategori {{ $selectedProduct->category->name }}</small></div>
                            @if($dimensionSets !== [])
                                @if($hasSizeOptions)
                                    <div class="pos-spec-option-group"><span class="pos-spec-option-label">Ukuran</span><div class="pos-spec-options" role="group" aria-label="Pilihan ukuran barang">
                                        @foreach($dimensionSets as $optionIndex => $dimensionSet)
                                            @if(filled($dimensionSet['shape'] ?? null) || filled($dimensionSet['length'] ?? null) || filled($dimensionSet['width'] ?? null))
                                                @php($dimensionLabel = collect([filled($dimensionSet['shape'] ?? '') ? $dimensionSet['shape'] : null, filled($dimensionSet['length'] ?? '') ? 'P '.$dimensionSet['length'] : null, filled($dimensionSet['width'] ?? '') ? 'L '.$dimensionSet['width'] : null])->filter()->implode(', '))
                                                <button type="button" wire:key="order-size-{{ $optionIndex }}" class="pos-spec-option {{ $sizePresetId === 'dimension:'.$optionIndex ? 'active' : '' }}" wire:click="selectSizePreset('dimension:{{ $optionIndex }}')">{{ $dimensionLabel }}</button>
                                            @endif
                                        @endforeach
                                        <button type="button" class="pos-spec-option {{ $sizePresetId === '__custom__' ? 'active' : '' }}" wire:click="selectSizePreset('__custom__')">Custom</button>
                                    </div></div>
                                @endif
                                @if($usesDiameterPrices)
                                    <div class="pos-spec-option-group"><span class="pos-spec-option-label">Diameter besi · harga per satuan</span><div class="pos-spec-options" role="group" aria-label="Pilihan diameter besi">
                                        @php($listedDiameters = [])
                                        @foreach($dimensionSets as $diameterIndex => $dimensionSet)
                                            @if(filled($dimensionSet['diameter'] ?? null) && !in_array(mb_strtolower($dimensionSet['diameter']), $listedDiameters, true))
                                                @php($listedDiameters[] = mb_strtolower($dimensionSet['diameter']))
                                                <button type="button" wire:key="order-diameter-{{ $diameterIndex }}" class="pos-spec-option {{ ($specificationInputs['diameter_besi'] ?? '') === $dimensionSet['diameter'] ? 'active' : '' }}" wire:click="selectDiameterPreset('diameter:{{ $diameterIndex }}')">{{ $dimensionSet['diameter'] }} · @rupiah($dimensionSet['price'] ?? 0)/{{ $dimensionSet['price_unit'] ?? 'kg' }}</button>
                                            @endif
                                        @endforeach
                                    </div>@error('diameterPresetId')<small>{{ $message }}</small>@enderror</div>
                                @endif
                            @endif
                            @foreach($visibleOrderSpecifications as $specification)
                                @if($dimensionSets !== [] && in_array($specification->key, ['bentuk', 'panjang', 'lebar', 'diameter_besi'], true))
                                    @if($sizePresetId === '__custom__' && in_array($specification->key, ['bentuk', 'panjang', 'lebar'], true))
                                        <label>{{ $specification->name }}@if($specification->measurement_unit) ({{ $specification->measurement_unit }})@endif<input type="{{ in_array($specification->data_type, ['number', 'integer'], true) ? 'number' : 'text' }}" @if($specification->data_type === 'number')step="any"@elseif($specification->data_type === 'integer')step="1"@endif wire:model.live.debounce.250ms="customSpecificationInputs.{{ $specification->key }}" placeholder="Masukkan {{ strtolower($specification->name) }} custom"></label>
                                    @endif
                                    @continue
                                @endif
                                @php($specificationSelection = $specificationInputs[$specification->key] ?? '')
                                <div class="pos-spec-option-group" wire:key="order-specification-{{ $specification->id }}"><span class="pos-spec-option-label">{{ $specification->name }}@if($specification->measurement_unit) ({{ $specification->measurement_unit }})@endif @if($specification->is_required)<span aria-hidden="true">*</span>@endif</span>
                                    @if(filled($specification->options))
                                        <div class="pos-spec-options" role="group" aria-label="{{ $specification->name }}">
                                            @foreach($specification->options as $optionIndex => $option)
                                                <button type="button" wire:key="order-spec-option-{{ $specification->id }}-{{ $optionIndex }}" class="pos-spec-option {{ $specificationSelection === (string) $option ? 'active' : '' }}" wire:click="$set('specificationInputs.{{ $specification->key }}', @js((string) $option))">{{ $option }}</button>
                                            @endforeach
                                            @if($specification->allow_custom)<button type="button" class="pos-spec-option {{ $specificationSelection === '__custom__' ? 'active' : '' }}" wire:click="$set('specificationInputs.{{ $specification->key }}', '__custom__')">Custom</button>@endif
                                        </div>
                                    @elseif($specification->data_type === 'boolean')
                                        <select wire:model.live="specificationInputs.{{ $specification->key }}"><option value="">Pilih</option><option value="1">Ya</option><option value="0">Tidak</option></select>
                                    @else
                                        <input type="{{ in_array($specification->data_type, ['number', 'integer'], true) ? 'number' : 'text' }}" @if($specification->data_type === 'number')step="any"@elseif($specification->data_type === 'integer')step="1"@endif wire:model.live.debounce.250ms="specificationInputs.{{ $specification->key }}" placeholder="Isi {{ strtolower($specification->name) }}">
                                    @endif
                                    @if($specificationSelection === '__custom__')<input type="{{ in_array($specification->data_type, ['number', 'integer'], true) ? 'number' : 'text' }}" @if($specification->data_type === 'number')step="any"@elseif($specification->data_type === 'integer')step="1"@endif wire:model.live.debounce.250ms="customSpecificationInputs.{{ $specification->key }}" placeholder="Masukkan {{ strtolower($specification->name) }} custom">@endif
                                    @error('specificationInputs.'.$specification->key)<small>{{ $message }}</small>@enderror
                                </div>
                            @endforeach
                        </section>
                    @endif
                    @error('sizePresetId')<small class="catalog-error">{{ $message }}</small>@enderror
                    @error('unitOptionId')<small class="catalog-error">{{ $message }}</small>@enderror
                    @if($selectedUnitOption = $orderPriceOptions->firstWhere('id', $unitOptionId))
                        @if($priceBasis === 'weight')
                            <label class="cashier-quantity">Jumlah ({{ $selectedUnitOption->unit->name }})<input type="number" min="0.001" step="0.001" wire:model.live="estimatedWeight">@error('estimatedWeight')<small class="catalog-error">{{ $message }}</small>@enderror</label>
                        @else
                            <label class="cashier-quantity">Jumlah ({{ $selectedUnitOption->unit->name }})<input type="number" min="0.001" step="0.001" wire:model.live="quantity">@error('quantity')<small class="catalog-error">{{ $message }}</small>@enderror</label>
                        @endif
                    @endif
                    @if($selectedOrderSpecifications)<div class="pos-estimated-total"><span>Spesifikasi terpilih</span><strong>{{ collect($selectedOrderSpecifications)->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</strong></div>@endif
                    @if($estimatedAmount > 0 && (float) $agreedPrice > 0)<div class="pos-estimated-total"><span>Estimasi nilai pesanan</span><strong>@rupiah($estimatedTotal)</strong></div>@endif
                            </div>
                            <footer class="order-product-modal-actions">
                                <button class="button-secondary" wire:click="closeProductDetails" type="button">Kembali ke daftar barang</button>
                                <button class="button-primary" type="button" wire:click="addSelectedToOrderCart" wire:loading.attr="disabled" wire:target="addSelectedToOrderCart">Buat pesanan</button>
                            </footer>
                        </section>
                    </div>
                <?php endif; ?>
                @error('orderItems')<small class="catalog-error">{{ $message }}</small>@enderror
            </form>
        </section>
        <section class="catalog-panel order-list-panel">
            <div class="catalog-panel-heading"><div><h2>Pesanan dalam proses</h2><p>Pesanan yang lunas dan dibatalkan dipindahkan ke daftar masing-masing di bawah.</p></div></div>
            <div class="pos-input-grid"><input class="catalog-input" type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nomor atau pelanggan"><select class="catalog-input" wire:model.live="statusFilter"><option value="">Semua status</option>@foreach(['pending'=>'Menunggu','producing'=>'Diproduksi','made'=>'Selesai dibuat','ready'=>'Siap diambil'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
            @include('livewire.orders.order-list')
        </section>
    </div>
    @include('livewire.orders.payment-modal')
</div>
