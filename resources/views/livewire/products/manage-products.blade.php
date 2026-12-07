<div class="products-livewire rebuilt-catalog">
    @if (session('status'))<div class="catalog-notice">{{ session('status') }}</div>@endif

    <header class="rebuilt-page-title">
        <span class="rebuilt-page-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4.5 7.7 7.5 4.4 7.5-4.4M12 12.1V21"/></svg></span>
        <div><span class="catalog-eyebrow">GUNAWAN JAYA STEEL · INVENTARIS</span><h2>Data Barang</h2><p>Tambah, daftar, dan kelola data barang dengan mudah.</p></div>
        <svg class="rebuilt-page-steel" viewBox="0 0 300 130" fill="none" aria-hidden="true"><path d="M45 79h118l26-16H70L45 79Z"/><path d="M45 79v18h118V79M163 79l26-16v18l-26 16"/><path d="M94 48h118l26-16H120L94 48Z"/><path d="M94 48v17h118V48M212 48l26-16v17l-26 16"/><path d="M143 18h95l25-14h-96l-24 14Z"/><path d="M143 18v14h95V18M238 18l25-14v14l-25 14"/></svg>
    </header>
    <section class="unit-settings">
        <div class="unit-settings-heading"><div><span class="catalog-eyebrow">PENGATURAN</span><h2>Daftar satuan</h2><p>Kelola satuan yang dapat dipakai untuk harga dan stok setiap barang.</p></div></div>
        <livewire:units.manage-units />
    </section>
    <livewire:products.manage-product-categories />

    <div class="rebuilt-catalog-heading"><p>Daftar barang</p><button class="button-primary" wire:click="create" type="button">Tambah barang</button></div>
    <label class="catalog-search"><span class="sr-only">Cari barang</span><input class="catalog-input" wire:model.live.debounce.300ms="search" type="search" placeholder="Cari nama barang atau ID"></label>

    <div class="rebuilt-product-grid">
        @forelse($products as $product)
            <button class="rebuilt-product-card" wire:key="admin-product-{{ $product->id }}" wire:click="viewDetails({{ $product->id }})" type="button" aria-label="Buka detail {{ $product->name }}">
                <span class="rebuilt-product-image"><img src="{{ $product->image_path ? asset('storage/'.$product->image_path) : asset('images/product-placeholder-steel.svg') }}" alt="{{ $product->name }}" loading="lazy" onerror="this.onerror=null;this.src='{{ asset('images/product-placeholder-steel.svg') }}'"></span>
                <span class="rebuilt-product-name">{{ $product->name }}</span>
                <span class="rebuilt-product-category">{{ $product->category?->name ?? 'Tanpa kategori' }}</span>
            </button>
        @empty
            <div class="catalog-empty"><strong>Belum ada barang</strong><p>Tambahkan barang untuk mulai mengelola harga dan stok.</p></div>
        @endforelse
    </div>
    <div class="catalog-pagination">{{ $products->links() }}</div>

    @if($showForm)
        <div class="catalog-modal-backdrop" wire:key="product-editor" wire:click.self="cancel">
            <section class="catalog-modal rebuilt-editor" role="dialog" aria-modal="true" aria-labelledby="product-editor-title">
                <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">DATA BARANG</span><h2 id="product-editor-title">{{ $editingProductId ? 'Edit barang' : 'Tambah barang' }}</h2><p>ID dibuat otomatis. Ukuran, harga, dan stok bersifat fleksibel.</p></div><button class="button-secondary button-small" wire:click="cancel" type="button">Tutup</button></div>
                <form wire:submit="save" class="catalog-form">
                    <div class="rebuilt-form-grid">
                        <label>ID barang<input type="text" value="{{ $sku }}" readonly></label>
                        <label>Nama barang *<input wire:model="name" maxlength="180" required placeholder="Contoh: Begel">@error('name')<small>{{ $message }}</small>@enderror</label>
                        <label>Kategori *<select wire:model="categoryId" required><option value="">Pilih kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select>@error('categoryId')<small>{{ $message }}</small>@enderror</label>
                        <label>Merek<input wire:model="brandName" maxlength="120" placeholder="Opsional"></label>
                        <label>Panjang<input wire:model="length" maxlength="80" placeholder="Opsional"></label>
                        <label>Lebar<input wire:model="width" maxlength="80" placeholder="Opsional"></label>
                        <label>Tinggi<input wire:model="height" maxlength="80" placeholder="Opsional"></label>
                        <label>Bentuk<input wire:model="shape" maxlength="100" placeholder="Opsional"></label>
                        <label>Diameter<input wire:model="diameter" maxlength="80" placeholder="Opsional"></label>
                        <label>Tipe<input wire:model="type" maxlength="100" placeholder="Opsional"></label>
                    </div>
                    <label>Gambar barang<input wire:model="photo" type="file" accept="image/jpeg,image/png,image/webp">@error('photo')<small>{{ $message }}</small>@enderror</label>
                    @if($photo)<img class="editor-photo-preview" src="{{ $photo->temporaryUrl() }}" alt="Pratinjau {{ $name }}">@elseif($currentImagePath)<img class="editor-photo-preview" src="{{ asset('storage/'.$currentImagePath) }}" alt="{{ $name }} saat ini">@endif
                    @if($currentImagePath)<button class="button-secondary button-small self-start" wire:click="removeCurrentPhoto" type="button">Hapus gambar saat ini</button>@endif

                    <section class="editor-section">
                        <div class="editor-section-heading"><div><h3>Harga dan stok barang</h3><p>Tambahkan satu baris untuk setiap satuan. Stok tiap satuan tidak dikonversi.</p></div><button class="button-secondary button-small" wire:click="addProductOption" type="button">Tambah satuan</button></div>
                        @error('productOptions')<small>{{ $message }}</small>@enderror
                        @foreach($productOptions as $optionIndex => $option)
                            <div class="unit-option-row" wire:key="product-option-{{ $option['id'] ?? 'new-'.$optionIndex }}">
                                <label>Satuan<select wire:model="productOptions.{{ $optionIndex }}.unit_id"><option value="">Pilih satuan</option>@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->name }}</option>@endforeach</select></label>
                                <label>Harga<input wire:model="productOptions.{{ $optionIndex }}.price" type="text" inputmode="decimal" x-on:focus="$el.value = $el.value.replaceAll('.', '').replace(',', '.')" x-on:blur="if ($el.value !== '') { const amount = Number($el.value.replace(',', '.')); if (!Number.isNaN(amount)) { $el.value = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(amount); $el.dispatchEvent(new Event('input', { bubbles: true })); } }" placeholder="Kosong jika belum dijual"></label>
                                <label>Stok<input wire:model="productOptions.{{ $optionIndex }}.stock" type="text" inputmode="decimal" x-on:focus="$el.value = $el.value.replaceAll('.', '').replace(',', '.')" x-on:blur="if ($el.value !== '') { const amount = Number($el.value.replace(',', '.')); if (!Number.isNaN(amount)) { $el.value = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(amount); $el.dispatchEvent(new Event('input', { bubbles: true })); } }"></label>
                                <label>Stok minimum<input wire:model="productOptions.{{ $optionIndex }}.minimum_stock" type="text" inputmode="decimal" x-on:focus="$el.value = $el.value.replaceAll('.', '').replace(',', '.')" x-on:blur="if ($el.value !== '') { const amount = Number($el.value.replace(',', '.')); if (!Number.isNaN(amount)) { $el.value = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(amount); $el.dispatchEvent(new Event('input', { bubbles: true })); } }" placeholder="0">@error('productOptions.'.$optionIndex.'.minimum_stock')<small class="catalog-error">{{ $message }}</small>@enderror</label>
                                <button class="button-danger button-small" wire:click="removeProductOption({{ $optionIndex }})" type="button" aria-label="Hapus satuan">Hapus</button>
                            </div>
                        @endforeach
                    </section>

                    <div class="editor-actions"><button class="button-secondary" wire:click="cancel" type="button">Batal</button><button class="button-primary" type="submit">Simpan barang</button></div>
                </form>
            </section>
        </div>
    @endif

    @if($detailsProduct && !$showForm)
        <div class="catalog-modal-backdrop" wire:key="product-detail-{{ $detailsProduct->id }}" wire:click.self="closeDetails">
            <section class="catalog-modal rebuilt-detail" role="dialog" aria-modal="true" aria-labelledby="product-detail-title">
                <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">DETAIL BARANG</span><h2 id="product-detail-title">{{ $detailsProduct->name }}</h2><p>ID {{ $detailsProduct->sku }}</p></div><div class="flex gap-2"><button class="button-secondary button-small" wire:click="edit({{ $detailsProduct->id }})" type="button">Edit barang</button><button class="button-secondary button-small" wire:click="closeDetails" type="button">Tutup</button></div></div>
                @if(session('status'))<div class="catalog-notice">{{ session('status') }}</div>@endif
                <div class="detail-product-summary"><img src="{{ $detailsProduct->image_path ? asset('storage/'.$detailsProduct->image_path) : asset('images/product-placeholder-steel.svg') }}" alt="{{ $detailsProduct->name }}"><div><p>{{ $detailsProduct->brand?->name ?? 'Tanpa merek' }}</p><p class="detail-category-label">Kategori · {{ $detailsProduct->category?->name ?? 'Tanpa kategori' }}</p></div></div>
                <div class="detail-attributes"><div><span>Panjang</span><strong>{{ $detailsProduct->length ?: '—' }}</strong></div><div><span>Lebar</span><strong>{{ $detailsProduct->width ?: '—' }}</strong></div><div><span>Tinggi</span><strong>{{ $detailsProduct->height ?: '—' }}</strong></div><div><span>Bentuk</span><strong>{{ $detailsProduct->shape ?: '—' }}</strong></div><div><span>Diameter</span><strong>{{ $detailsProduct->diameter ?: '—' }}</strong></div><div><span>Tipe</span><strong>{{ $detailsProduct->type ?: '—' }}</strong></div></div>
                <section class="detail-list-section"><div class="editor-section-heading"><h3>Stok</h3></div>
                    <div class="detail-stock-list">
                        @forelse($detailsProduct->unitOptions as $option)
                            @if($loop->first)<div class="detail-stock-header"><span>Satuan</span><span>Harga</span><span>Stok</span></div>@endif
                            <div class="detail-stock-row" wire:key="detail-stock-{{ $option->id }}"><strong>{{ $option->unit->name }}</strong><span>{{ $option->price !== null ? 'Rp '.number_format((float) $option->price, 0, ',', '.') : 'Belum diatur' }}</span><strong>{{ rtrim(rtrim(number_format((float) $option->stock, 3, ',', '.'), '0'), ',') }} {{ $option->unit->name }}</strong></div>
                        @empty
                            <p>Belum ada stok.</p>
                        @endforelse
                    </div>
                </section>
                <div class="editor-actions"><button class="button-danger" wire:click="delete({{ $detailsProduct->id }})" wire:confirm="Arsipkan barang {{ $detailsProduct->name }}? Riwayat transaksi akan tetap tersimpan." type="button">Hapus barang</button></div>
            </section>
        </div>
    @endif
</div>
