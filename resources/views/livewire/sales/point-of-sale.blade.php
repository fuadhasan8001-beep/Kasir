<div class="cashier-rebuild" x-data="{
    formatCurrency(value) { return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Number(value) || 0); },
    updateCartTotals(control) {
        const cart = control.closest('.cashier-cart-panel, .cashier-cart-modal');
        if (!cart) return;

        const lines = [...cart.querySelectorAll('[data-cart-line]')];
        lines.forEach((line) => {
            const quantityInput = line.querySelector('input[type=number]');
            const lineTotal = (Number(quantityInput?.value) || 0) * (Number(line.dataset.unitPrice) || 0);
            const lineTotalLabel = line.querySelector('[data-line-total]');
            if (lineTotalLabel) lineTotalLabel.textContent = this.formatCurrency(lineTotal);
        });

        const total = lines.filter((line) => line.querySelector('input[type=checkbox]')?.checked)
            .reduce((sum, line) => sum + (Number(line.querySelector('input[type=number]')?.value) || 0) * (Number(line.dataset.unitPrice) || 0), 0);
        cart.querySelectorAll('[data-cart-total]').forEach((label) => { label.textContent = this.formatCurrency(total); });
    }
}">
    @if(session('status'))<div class="catalog-notice cashier-status">{{ session('status') }}</div>@endif
    <header class="cashier-hero">
        <div class="cashier-hero-fire" aria-hidden="true"></div>
        <div class="cashier-hero-copy"><span class="cashier-hero-kicker">GUNAWAN JAYA STEEL · POINT OF SALE</span><h1>Kasir</h1><p>Transaksi cepat, mudah, dan akurat.</p></div>
        <div class="cashier-hero-brand" aria-hidden="true"><span>Gunawan Jaya Steel</span><small>Membangun Bersama, Lebih Kuat.</small></div>
        <svg class="cashier-hero-steel" viewBox="0 0 320 150" fill="none" aria-hidden="true">
            <g stroke="currentColor" stroke-width="3">
                <path d="m74 45 19-11h119l-18 11H74Z"/><path d="M74 45v18l120 1V45"/><path d="m194 45 18-11v19l-18 11"/>
                <path d="m42 73 18-11h119l-18 11H42Z"/><path d="M42 73v18l119 1V73"/><path d="m161 73 18-11v19l-18 11"/>
                <path d="m104 101 18-11h119l-18 11h-119Z"/><path d="M104 101v18l119 1v-19"/><path d="m223 101 18-11v19l-18 11"/>
                <path d="m164 17 20-12h99l-19 12h-100Z"/><path d="M164 17v18h100V17"/><path d="m264 17 19-12v18l-19 12"/>
            </g>
            <g fill="currentColor"><circle cx="43" cy="30" r="2"/><circle cx="25" cy="47" r="1.5"/><circle cx="286" cy="79" r="2"/><circle cx="272" cy="113" r="1.5"/></g>
        </svg>
        <button class="cashier-cart-toggle" wire:click="openCart" type="button" aria-label="Buka keranjang" title="Keranjang"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 9H6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="10" cy="20" r="1.4" fill="currentColor"/><circle cx="18" cy="20" r="1.4" fill="currentColor"/></svg><span>{{ count($cart) }}</span></button>
    </header>

    <div class="cashier-workspace">
        <main class="cashier-main">
            <section class="cashier-catalog-toolbar" aria-label="Pencarian dan filter produk">
                <label class="cashier-search"><span class="sr-only">Cari nama barang atau ID</span><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg><input class="catalog-input" type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama barang atau ID..."></label>
                <div class="cashier-category-chips" aria-label="Filter kategori">
                    <button class="cashier-category-chip {{ $categoryFilter === '' ? 'active' : '' }}" wire:click="$set('categoryFilter', '')" type="button"><svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><rect x="1" y="1" width="5" height="5" rx="1"/><rect x="10" y="1" width="5" height="5" rx="1"/><rect x="1" y="10" width="5" height="5" rx="1"/><rect x="10" y="10" width="5" height="5" rx="1"/></svg>Semua</button>
                    @foreach($categories as $category)
                        <button class="cashier-category-chip {{ (string) $categoryFilter === (string) $category->id ? 'active' : '' }}" wire:key="cashier-category-{{ $category->id }}" wire:click="$set('categoryFilter', '{{ $category->id }}')" type="button">{{ $category->name }}</button>
                    @endforeach
                </div>
            </section>
            @error('product-selection')<p class="catalog-error">{{ $message }}</p>@enderror
            <div class="cashier-product-grid">
                @forelse($products as $product)
                    <button class="cashier-product-card" wire:key="cashier-product-{{ $product->id }}" wire:click="addProduct({{ $product->id }})" type="button" aria-label="Pilih {{ $product->name }}">
                        <img src="{{ $product->image_path ? asset('storage/'.$product->image_path) : asset('images/product-placeholder-steel.svg') }}" alt="{{ $product->name }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/product-placeholder-steel.svg') }}'">
                        <div class="cashier-product-copy"><strong class="cashier-product-name">{{ $product->name }}</strong><small class="cashier-product-brand">Merk: {{ $product->brand?->name ?? '—' }}</small><small class="cashier-product-category">Kategori: {{ $product->category?->name ?? 'Tanpa kategori' }}</small>
                            @php($cashierCardSpecs = collect(['Panjang' => $product->length, 'Lebar' => $product->width, 'Tinggi' => $product->height, 'Diameter' => $product->diameter, 'Bentuk' => $product->shape, 'Tipe' => $product->type])->filter())
                            @if($cashierCardSpecs->isNotEmpty())<p>@foreach($cashierCardSpecs as $label => $value){{ $label }} {{ $value }}@if(!$loop->last)<span aria-hidden="true"> · </span>@endif @endforeach</p>@endif
                        </div>
                    </button>
                @empty
                    <div class="catalog-empty cashier-products-empty"><strong>Barang belum tersedia</strong><p>Barang aktif yang dibuat pada Data Barang akan tampil di sini.</p></div>
                @endforelse
            </div>
        </main>

        <aside class="cashier-cart-panel" aria-labelledby="cashier-cart-panel-title">
            <header class="cashier-cart-panel-heading"><div class="cashier-cart-title"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h8.9a2 2 0 0 0 1.9-1.4L22 9H6"/><circle cx="10" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg><h2 id="cashier-cart-panel-title">Keranjang Belanja</h2></div><span class="cashier-cart-badge">{{ count($cart) }} item</span></header>
            <div class="cashier-cart-panel-content">
                @error('cart')<p class="catalog-error">{{ $message }}</p>@enderror
                @forelse($cartGroups as $cartDate => $items)
                    <section class="cashier-panel-day" wire:key="cashier-panel-day-{{ $cartDate }}">
                        @php($dateItemKeys = collect($items)->pluck('key')->all())
                        @php($allDateItemsSelected = $dateItemKeys !== [] && count(array_intersect($dateItemKeys, $selectedCartKeys)) === count($dateItemKeys))
                        <header class="cashier-panel-day-heading"><h3>{{ \Illuminate\Support\Carbon::parse($cartDate, 'Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y') }}</h3><button class="cashier-panel-day-toggle" wire:click="toggleDateSelection('{{ $cartDate }}')" type="button">{{ $allDateItemsSelected ? 'Batal pilih' : 'Pilih semua' }}</button></header>
                        @foreach($items as $item)
                            <article class="cashier-panel-item {{ in_array($item['key'], $selectedCartKeys, true) ? 'is-selected' : '' }}" data-cart-line data-unit-price="{{ $item['unit_price'] }}" wire:key="cashier-panel-item-{{ $item['key'] }}">
                                <label class="cashier-panel-select" aria-label="Pilih {{ $item['product_name'] }}"><input type="checkbox" wire:model.live="selectedCartKeys" value="{{ $item['key'] }}" x-on:change="updateCartTotals($event.target)"><span></span></label>
                                <div class="cashier-panel-item-copy"><div class="cashier-panel-item-title"><strong>{{ $item['product_name'] }}</strong><button class="cashier-panel-remove" wire:click="removeItem('{{ $item['key'] }}')" type="button" aria-label="Hapus {{ $item['product_name'] }}">&times;</button></div>
                                    @if($item['variant_name'])<small class="cashier-panel-variant">{{ $item['variant_name'] }}</small>@endif
                                    @if(collect($item['specifications'])->except('Ukuran')->isNotEmpty())<small class="cashier-panel-specs">{{ collect($item['specifications'])->except('Ukuran')->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                    <small class="cashier-panel-price">Rp {{ number_format((float) $item['unit_price'], 0, ',', '.') }} / {{ $item['unit_name'] }}</small>
                                    <div class="cashier-panel-item-bottom"><label>Jumlah <input type="number" min="0.001" step="0.001" value="{{ $item['quantity'] }}" x-on:input="updateCartTotals($event.target)" wire:change="updateQuantity('{{ $item['key'] }}', $event.target.value)"></label><strong>Rp <span data-line-total>{{ number_format((float) $item['line_total'], 0, ',', '.') }}</span></strong></div>
                                </div>
                            </article>
                        @endforeach
                    </section>
                @empty
                    <div class="cashier-cart-empty"><svg viewBox="0 0 96 84" fill="none" aria-hidden="true"><path d="M16 15h8l8 42a7 7 0 0 0 7 5h34a7 7 0 0 0 7-5l8-29H28"/><circle cx="43" cy="73" r="5"/><circle cx="70" cy="73" r="5"/><path d="M47 40h21m-10.5-10.5v21"/><path class="cart-spark" d="m17 28 3 4 5-2-3 5 3 4-6-1-3 5v-6l-5-2 6-1v-6Z"/></svg><strong>Keranjang masih kosong</strong><p>Pilih barang terlebih dahulu untuk melanjutkan transaksi.</p></div>
                @endforelse
            </div>
            <footer class="cashier-cart-panel-footer"><div class="cashier-panel-subtotal"><span>Subtotal pilihan</span><strong>Rp <span data-cart-total>{{ number_format($subtotal, 0, ',', '.') }}</span></strong></div><div class="cashier-panel-total"><span><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 5h13a2 2 0 0 1 2 2v9H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h11v3"/><path d="M14 11h4"/><circle cx="14" cy="11" r=".7" fill="currentColor"/></svg>Total Pembayaran</span><strong>Rp <span data-cart-total>{{ number_format($subtotal, 0, ',', '.') }}</span></strong></div><button class="button-primary cashier-panel-checkout" wire:click="startCheckout" type="button" @disabled($selectedCartKeys === [])><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m4 10 4 4 8-8"/></svg>Proses Pembayaran<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3 10h13m-5-5 5 5-5 5"/></svg></button></footer>
        </aside>
    </div>

    @if($showCart)
        <div class="catalog-modal-backdrop cashier-cart-backdrop" wire:key="cashier-cart-modal" wire:click.self="closeCart">
            <section class="catalog-modal cashier-cart-modal" role="dialog" aria-modal="true" aria-labelledby="cashier-cart-title">
                <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">KASIR</span><h2 id="cashier-cart-title">Keranjang <span class="cashier-cart-count">({{ count($cart) }})</span></h2><p>Centang barang yang ingin diproses sekarang.</p></div><button class="button-secondary button-small" wire:click="closeCart" type="button" aria-label="Tutup keranjang">Tutup</button></div>
                @error('cart')<p class="catalog-error">{{ $message }}</p>@enderror
                @forelse($cartGroups as $date => $items)
                    <section class="cashier-cart-day" wire:key="cart-day-{{ $date }}">
                        @php($dateItemKeys = collect($items)->pluck('key')->all())
                        @php($allDateItemsSelected = $dateItemKeys !== [] && count(array_intersect($dateItemKeys, $selectedCartKeys)) === count($dateItemKeys))
                        <header class="cashier-cart-day-heading"><h3>{{ \Illuminate\Support\Carbon::parse($date, 'Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y') }}</h3><button class="button-secondary button-small" wire:click="toggleDateSelection('{{ $date }}')" type="button">{{ $allDateItemsSelected ? 'Batal pilih' : 'Pilih semua' }}</button></header>
                        @foreach($items as $item)
                            <article class="cashier-cart-line" data-cart-line data-unit-price="{{ $item['unit_price'] }}" wire:key="cart-item-{{ $item['key'] }}">
                                <label class="cashier-cart-select"><input type="checkbox" wire:model.live="selectedCartKeys" value="{{ $item['key'] }}" x-on:change="updateCartTotals($event.target)"><span>Pilih barang</span></label>
                                <div class="cashier-cart-item-content"><div class="cashier-cart-line-header"><strong>{{ $item['product_name'] }}</strong><button class="button-danger button-small" wire:click="removeItem('{{ $item['key'] }}')" type="button">Hapus</button></div>
                                    @if($item['variant_name'])<small>{{ $item['variant_name'] }}</small>@endif
                                    @if(collect($item['specifications'])->except('Ukuran')->isNotEmpty())<small>{{ collect($item['specifications'])->except('Ukuran')->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                    <small>Rp {{ number_format((float) $item['unit_price'], 0, ',', '.') }} / {{ $item['unit_name'] }}</small>
                                    <div class="cashier-cart-line-header"><label>Jumlah <input type="number" min="0.001" step="0.001" value="{{ $item['quantity'] }}" x-on:input="updateCartTotals($event.target)" wire:change="updateQuantity('{{ $item['key'] }}', $event.target.value)"></label><strong>Rp <span data-line-total>{{ number_format((float) $item['line_total'], 0, ',', '.') }}</span></strong></div>
                                </div>
                            </article>
                        @endforeach
                    </section>
                @empty
                    <div class="catalog-empty"><strong>Keranjang masih kosong</strong><p>Pilih barang lalu tekan ikon keranjang untuk menambahkannya.</p></div>
                @endforelse
                <div class="cashier-cart-total"><span>Total barang dipilih</span><strong>Rp <span data-cart-total>{{ number_format($subtotal, 0, ',', '.') }}</span></strong></div>
                <button class="button-primary w-full" wire:click="startCheckout" type="button" @disabled($selectedCartKeys === [])>Lanjut pembayaran</button>
            </section>
        </div>
    @endif

    @if($showProductDetails && $selectedProduct)
        <div class="catalog-modal-backdrop" wire:key="cashier-product-detail" wire:click.self="clearProductSelection">
            <section class="catalog-modal cashier-detail" role="dialog" aria-modal="true" aria-labelledby="cashier-detail-title">
                <div class="catalog-panel-heading cashier-detail-heading"><div><span class="catalog-eyebrow">PILIH BARANG</span><h2 id="cashier-detail-title">{{ $selectedProduct->name }}</h2><p>Kode barang: {{ $selectedProduct->sku }}</p></div><button class="button-secondary button-small cashier-detail-close" wire:click="clearProductSelection" type="button" aria-label="Tutup detail barang">Tutup</button></div>
                <div class="detail-product-summary cashier-detail-summary"><img src="{{ $selectedProduct->image_path ? asset('storage/'.$selectedProduct->image_path) : asset('images/product-placeholder-steel.svg') }}" alt="{{ $selectedProduct->name }}"><div>@if($selectedProduct->brand?->name)<p>Merk: {{ $selectedProduct->brand->name }}</p>@endif<p>Kategori: {{ $selectedProduct->category?->name ?? 'Tanpa kategori' }}</p></div></div>

                @php($cashierSpecifications = [
                    'Panjang' => $selectedVariant?->length ?: $selectedProduct->length,
                    'Lebar' => $selectedVariant?->width ?: $selectedProduct->width,
                    'Tinggi' => $selectedVariant?->height ?: $selectedProduct->height,
                    'Bentuk' => $selectedVariant?->shape ?: $selectedProduct->shape,
                    'Diameter' => $selectedVariant?->diameter ?: $selectedProduct->diameter,
                    'Tipe' => $selectedVariant?->type ?: $selectedProduct->type,
                ])
                <section class="detail-list-section cashier-detail-data"><div class="editor-section-heading"><div><h3>Data barang</h3></div></div><div class="detail-attributes">@foreach($cashierSpecifications as $label => $value)<div><span>{{ $label }}</span><strong>{{ $value ?: '—' }}</strong></div>@endforeach</div></section>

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
                <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">PEMBAYARAN KASIR</span><h2 id="checkout-title">Periksa barang dan pembayaran</h2><p>Masukkan uang diterima untuk menghitung kembalian sebelum menyelesaikan transaksi.</p></div><button class="button-secondary button-small" wire:click="cancelCheckout" type="button">Tutup</button></div>
                <label class="checkout-customer-field">Nama pelanggan (opsional)<input class="catalog-input" wire:model="customerName" maxlength="160"></label>
                <section class="checkout-items" aria-label="Daftar barang yang dibeli">
                    <header><strong>Barang yang dibeli</strong><span>{{ count($selectedCartItems) }} item</span></header>
                    <div class="checkout-items-list">
                        @foreach($selectedCartItems as $item)
                            <article class="checkout-item" wire:key="checkout-item-{{ $item['key'] }}">
                                <div><strong>{{ $item['product_name'] }}</strong>
                                    @if($item['variant_name'])<small>{{ $item['variant_name'] }}</small>@endif
                                    @if(collect($item['specifications'])->except('Ukuran')->isNotEmpty())<small>{{ collect($item['specifications'])->except('Ukuran')->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                    <small>Rp {{ number_format((float) $item['unit_price'], 0, ',', '.') }} / {{ $item['unit_name'] }}</small>
                                    <small>Jumlah: {{ rtrim(rtrim(number_format((float) $item['quantity'], 3, ',', '.'), '0'), ',') }} {{ $item['unit_name'] }}</small>
                                </div>
                                <strong>@rupiah($item['line_total'])</strong>
                            </article>
                        @endforeach
                    </div>
                </section>
                <div class="cashier-cart-total checkout-total"><span>Total pembayaran</span><strong>@rupiah($subtotal)</strong></div>
                <label class="checkout-cash-field">Uang diterima<input class="catalog-input" type="number" min="0" step="1" wire:model.live="paymentAmountReceived" placeholder="Masukkan nominal dari pembeli">@error('paymentAmountReceived')<small class="catalog-error">{{ $message }}</small>@enderror</label>
                @if(filled($paymentAmountReceived))
                    <div class="cashier-change-summary {{ (float) $paymentAmountReceived >= (float) $subtotal ? 'is-change' : 'is-short' }}"><span>{{ (float) $paymentAmountReceived >= (float) $subtotal ? 'Kembalian' : 'Uang kurang' }}</span><strong>@rupiah(abs((float) $paymentAmountReceived - (float) $subtotal))</strong></div>
                @endif
                <div class="cashier-actions"><button class="button-secondary" wire:click="cancelCheckout" type="button">Kembali</button><button class="button-primary" wire:click="checkout" type="button">Bayar</button></div>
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
