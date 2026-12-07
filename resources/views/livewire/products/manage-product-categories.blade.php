<section class="category-settings" aria-labelledby="product-category-heading">
    @if(session('category-status'))<div class="catalog-notice">{{ session('category-status') }}</div>@endif
    <div class="category-settings-grid">
        <section class="catalog-panel category-editor-panel">
            <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">PENGELOMPOKAN BARANG</span><h2 id="product-category-heading">{{ $editingCategoryId ? 'Ubah kategori' : 'Tambah kategori' }}</h2><p>Kategori membantu mengelompokkan dan mencari barang.</p></div></div>
            <form wire:submit="save" class="catalog-form">
                <label>Nama kategori<input wire:model="name" type="text" maxlength="120" placeholder="Contoh: Besi beton">@error('name')<small>{{ $message }}</small>@enderror</label>
                <div class="category-editor-actions"><button class="button-primary" type="submit">{{ $editingCategoryId ? 'Simpan perubahan' : 'Simpan kategori' }}</button>@if($editingCategoryId)<button class="button-secondary" wire:click="cancelEdit" type="button">Batal</button>@endif</div>
            </form>
        </section>

        <section class="catalog-panel category-list-panel" aria-labelledby="product-category-list-heading">
            <div class="catalog-panel-heading"><div><h2 id="product-category-list-heading">Daftar kategori</h2><p>Pilih ubah untuk memperbarui nama kategori.</p></div><span class="category-count">{{ $categories->count() }} kategori</span></div>
            <div class="category-table-scroll"><table class="catalog-table"><thead><tr><th>Nama kategori</th><th>Jumlah</th><th class="text-right">Tindakan</th></tr></thead><tbody>
                @forelse($categories as $category)
                    <tr wire:key="product-category-{{ $category->id }}"><td class="font-medium text-neutral-900">{{ $category->name }}</td><td>{{ $category->products_count }}</td><td><div class="flex justify-end"><button class="button-secondary button-small" wire:click="edit({{ $category->id }})" type="button">Ubah</button></div></td></tr>
                @empty
                    <tr><td colspan="3" class="py-8 text-center text-neutral-500">Belum ada kategori. Tambahkan kategori sebelum membuat barang.</td></tr>
                @endforelse
            </tbody></table></div>
        </section>
    </div>
</section>
