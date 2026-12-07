<div class="cashier-rebuild">
    @if(session('status'))<div class="catalog-notice cashier-status">{{ session('status') }}</div>@endif
    <main class="cashier-main">
        <header class="cashier-heading"><div><span class="catalog-eyebrow">KASIR</span><h2>Pilih barang</h2><p>Klik gambar barang untuk memilih variasi, satuan, dan jumlah.</p></div><button class="cashier-cart-toggle" wire:click="openCart" type="button" aria-label="Buka keranjang" title="Keranjang"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 9H6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1.4" fill="currentColor"/><circle cx="18" cy="20" r="1.4" fill="currentColor"/></svg><span>{{ count($cart) }}</span></button></header>
        <div class="cashier-catalog-filters">
            <label class="cashier-search"><span class="sr-only">Cari barang</span><input class="catalog-input" type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama barang atau ID"></label>
            <label class="cashier-category-filter">Kategori<select class="catalog-input" wire:model.live="categoryFilter"><option value="">Semua kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
        </div>
        @error('product-selection')<p class="catalog-error">{{ $message }}</p>@enderror
        <div class="cashier-product-grid">
            @forelse($products as $product)
                <button class="cashier-product-card" wire:key="cashier-product-{{ $product->id }}" wire:click="addProduct({{ $product->id }})" type="button" aria-label="Pilih {{ $product->name }}">
                    <img src="{{ $product->image_path ? asset('storage/'.$product->image_path) : asset('images/product-placeholder-steel.svg') }}" alt="{{ $product->name }}" loading="lazy">
                    <div class="cashier-product-copy"><strong class="cashier-product-name">{{ $product->name }}</strong><small class="cashier-product-brand">{{ $product->brand?->name ?? 'Tanpa merek' }}</small><small class="cashier-product-category">Kategori · {{ $product->category?->name ?? 'Tanpa kategori' }}</small>
                        @php($cashierCardSpecs = collect(['Panjang' => $product->length, 'Lebar' => $product->width, 'Tinggi' => $product->height, 'Diameter' => $product->diameter, 'Bentuk' => $product->shape, 'Tipe' => $product->type])->filter())
                        @if($cashierCardSpecs->isNotEmpty())<p>@foreach($cashierCardSpecs as $label => $value){{ $label }} {{ $value }}@if(!$loop->last)<span aria-hidden="true"> · </span>@endif @endforeach</p>@endif
                    </div>
                </button>
            @empty
                <div class="catalog-empty"><strong>Barang belum tersedia</strong><p>Barang aktif yang dibuat pada Data Barang akan tampil di sini.</p></div>
            @endforelse
        </div>
    </main>

    @if($showCart)
        <div class="catalog-modal-backdrop" wire:key="cashier-cart-modal" wire:click.self="closeCart">
            <section class="catalog-modal cashier-cart-modal" role="dialog" aria-modal="true" aria-labelledby="cashier-cart-title">
                <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">KASIR</span><h2 id="cashier-cart-title">Keranjang <span class="cashier-cart-count">({{ count($cart) }})</span></h2><p>Centang barang yang ingin diproses sekarang.</p></div><button class="button-secondary button-small" wire:click="closeCart" type="button" aria-label="Tutup keranjang">Tutup</button></div>
                @error('cart')<p class="catalog-error">{{ $message }}</p>@enderror
                @forelse($cartGroups as $date => $items)
                    <section class="cashier-cart-day" wire:key="cart-day-{{ $date }}">
                        @php($dateItemKeys = collect($items)->pluck('key')->all())
                        @php($allDateItemsSelected = $dateItemKeys !== [] && count(array_intersect($dateItemKeys, $selectedCartKeys)) === count($dateItemKeys))
                        <header class="cashier-cart-day-heading"><h3>{{ \Illuminate\Support\Carbon::parse($date, 'Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y') }}</h3><button class="button-secondary button-small" wire:click="toggleDateSelection('{{ $date }}')" type="button">{{ $allDateItemsSelected ? 'Batal pilih' : 'Pilih semua' }}</button></header>
                        @foreach($items as $item)
                            <article class="cashier-cart-line" wire:key="cart-item-{{ $item['key'] }}">
                                <label class="cashier-cart-select"><input type="checkbox" wire:model.live="selectedCartKeys" value="{{ $item['key'] }}"><span>Pilih barang</span></label>
                                <div class="cashier-cart-item-content"><div class="cashier-cart-line-header"><strong>{{ $item['product_name'] }}</strong><button class="button-danger button-small" wire:click="removeItem('{{ $item['key'] }}')" type="button">Hapus</button></div>
                                    @if($item['variant_name'])<small>{{ $item['variant_name'] }}</small>@endif
                                    @if(collect($item['specifications'])->except('Ukuran')->isNotEmpty())<small>{{ collect($item['specifications'])->except('Ukuran')->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                    <small>Rp {{ number_format((float) $item['unit_price'], 0, ',', '.') }} / {{ $item['unit_name'] }}</small>
                                    <div class="cashier-cart-line-header"><label>Jumlah <input type="number" min="0.001" step="0.001" value="{{ $item['quantity'] }}" wire:change="updateQuantity('{{ $item['key'] }}', $event.target.value)"></label><strong>Rp {{ number_format((float) $item['line_total'], 0, ',', '.') }}</strong></div>
                                </div>
                            </article>
                        @endforeach
                    </section>
                @empty
                    <div class="catalog-empty"><strong>Keranjang masih kosong</strong><p>Pilih barang lalu tekan ikon keranjang untuk menambahkannya.</p></div>
                @endforelse
                <div class="cashier-cart-total"><span>Total barang dipilih</span><strong>Rp {{ number_format($subtotal, 0, ',', '.') }}</strong></div>
                <button class="button-primary w-full" wire:click="startCheckout" type="button" @disabled($selectedCartKeys === [])>Lanjut pembayaran</button>
            </section>
        </div>
    @endif

    @if($showProductDetails && $selectedProduct)
        <div class="catalog-modal-backdrop" wire:key="cashier-product-detail" wire:click.self="clearProductSelection">
            <section class="catalog-modal cashier-detail" role="dialog" aria-modal="true" aria-labelledby="cashier-detail-title">
                <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">PILIH BARANG</span><h2 id="cashier-detail-title">{{ $selectedProduct->name }}</h2><p>{{ $selectedProduct->sku }}</p></div><button class="button-secondary button-small" wire:click="clearProductSelection" type="button">Tutup</button></div>
                <div class="detail-product-summary"><img src="{{ $selectedProduct->image_path ? asset('storage/'.$selectedProduct->image_path) : asset('images/product-placeholder-steel.svg') }}" alt="{{ $selectedProduct->name }}"><div><p>{{ $selectedProduct->brand?->name ?? 'Tanpa merek' }}</p><p>Kategori · {{ $selectedProduct->category?->name ?? 'Tanpa kategori' }}</p></div></div>

                @php($cashierSpecifications = [
                    'Panjang' => $selectedVariant?->length ?: $selectedProduct->length,
                    'Lebar' => $selectedVariant?->width ?: $selectedProduct->width,
                    'Tinggi' => $selectedVariant?->height ?: $selectedProduct->height,
                    'Bentuk' => $selectedVariant?->shape ?: $selectedProduct->shape,
                    'Diameter' => $selectedVariant?->diameter ?: $selectedProduct->diameter,
                    'Tipe' => $selectedVariant?->type ?: $selectedProduct->type,
                ])
                <section class="detail-list-section"><div class="editor-section-heading"><div><h3>Data barang</h3></div></div><div class="detail-attributes">@foreach($cashierSpecifications as $label => $value)<div><span>{{ $label }}</span><strong>{{ $value ?: '—' }}</strong></div>@endforeach</div></section>

                @if($selectedProduct->variants->isNotEmpty())
                    <section class="detail-list-section"><div class="editor-section-heading"><div><h3>Pilih ukuran</h3><p>Pilihan diambil dari variasi Data Barang.</p></div></div><div class="cashier-variant-grid">
                        @foreach($selectedProduct->variants as $variant)
                            <button class="cashier-choice {{ $variantId === $variant->id ? 'active' : '' }}" wire:key="cashier-variant-{{ $variant->id }}" wire:click="selectVariant({{ $variant->id }})" type="button"><strong>{{ $variant->name ?: collect($variant->specifications ?? [])->values()->filter()->implode(' · ') ?: 'Variasi '.$loop->iteration }}</strong>@if($variant->diameter ?: ($variant->specifications['diameter_besi'] ?? null))<small>Diameter {{ $variant->diameter ?: $variant->specifications['diameter_besi'] }}</small>@endif</button>
                        @endforeach
                    </div></section>
                @endif

                @if(!$selectedProduct->variants->isNotEmpty() || $selectedVariant)
                    <section class="detail-list-section"><div class="editor-section-heading"><div><h3>Pilih satuan dan harga</h3><p>Hanya satuan dengan harga aktif yang ditampilkan.</p></div></div>
                        @if($selectedOptions->isNotEmpty())
                            <div class="cashier-unit-grid">
                                @foreach($selectedOptions as $option)
                                    <button class="cashier-choice {{ $unitOptionId === $option->id ? 'active' : '' }}" wire:key="cashier-unit-{{ $option->id }}" wire:click="selectUnitOption({{ $option->id }})" type="button"><strong>{{ $option->unit->name }}</strong><span>Rp {{ number_format((float) $option->price, 0, ',', '.') }}</span><small>Stok {{ rtrim(rtrim(number_format((float) $option->stock, 3, ',', '.'), '0'), ',') }} {{ $option->unit->name }}</small></button>
                                @endforeach
                            </div>
                        @else
                            <p class="catalog-empty">Belum ada harga untuk pilihan ini.</p>
                        @endif
                    </section>
                @endif

                @if($selectedOption)
                    <form wire:submit="addItem">
                        <label class="cashier-quantity">Jumlah ({{ $selectedOption->unit->name }})<input type="number" min="0.001" step="0.001" wire:model.live="quantity">@error('quantity')<small class="catalog-error">{{ $message }}</small>@enderror</label>
                        <div class="cashier-subtotal"><span>Subtotal</span><strong>Rp {{ number_format((float) $selectedOption->price * (float) $quantity, 0, ',', '.') }}</strong></div>
                        @error('unitOptionId')<p class="catalog-error">{{ $message }}</p>@enderror
                        <div class="cashier-actions"><button class="button-secondary" wire:click="clearProductSelection" type="button">Batal</button><button class="button-primary cashier-order-button" data-purchase-submit wire:click="orderNow" type="button">Pesan</button><button class="button-secondary cashier-add-cart-button" data-purchase-submit type="submit" aria-label="Masukkan ke keranjang" title="Masukkan ke keranjang"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 9H6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1.4" fill="currentColor"/><circle cx="18" cy="20" r="1.4" fill="currentColor"/></svg></button></div>
                    </form>
                @endif
            </section>
        </div>
    @endif

    @if($showConfirmation)
        <div class="catalog-modal-backdrop" wire:key="cashier-confirmation">
            <section class="catalog-modal checkout-modal" role="dialog" aria-modal="true" aria-labelledby="checkout-title">
                <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">PEMBAYARAN</span><h2 id="checkout-title">Konfirmasi transaksi</h2><p>Harga transaksi dikunci dari data terbaru saat pembayaran disimpan.</p></div><button class="button-secondary button-small" wire:click="cancelCheckout" type="button">Tutup</button></div>
                <label class="catalog-form">Nama pelanggan (opsional)<input class="catalog-input" wire:model="customerName" maxlength="160"></label>
                <div class="cashier-cart-total"><span>Total pembayaran</span><strong>Rp {{ number_format($subtotal, 0, ',', '.') }}</strong></div>
                <label class="catalog-form">Uang diterima<input class="catalog-input" type="number" min="0" step="1" wire:model.live="amountReceived" placeholder="Masukkan nominal tunai">@error('amountReceived')<small class="catalog-error">{{ $message }}</small>@enderror</label>
                @if(filled($amountReceived))
                    <div class="cashier-change-summary"><span>{{ (float) $amountReceived >= $subtotal ? 'Kembalian' : 'Uang kurang' }}</span><strong>Rp {{ number_format(abs((float) $amountReceived - $subtotal), 0, ',', '.') }}</strong></div>
                @endif
                <div class="cashier-actions"><button class="button-secondary" wire:click="cancelCheckout" type="button">Kembali</button><button class="button-primary" wire:click="checkout" type="button">Simpan transaksi</button></div>
            </section>
        </div>
    @endif

    <div id="purchase-success-toast" class="purchase-success-toast" role="status" aria-live="polite" aria-hidden="true">
        <span class="purchase-success-flame" aria-hidden="true">🔥✨🔥</span>
        <span class="purchase-success-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4 4L19 6"/></svg></span>
        <span class="purchase-success-copy"><strong id="purchase-success-title">Pesanan berhasil!</strong><p id="purchase-success-message"></p></span>
        <button class="purchase-success-close" type="button" data-dismiss-purchase-toast aria-label="Tutup notifikasi">×</button>
    </div>
</div>
