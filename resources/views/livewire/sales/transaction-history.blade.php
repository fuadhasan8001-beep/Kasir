<div class="catalog-panel transaction-history records-panel">
    <div class="history-summary"><article><span>Transaksi</span><strong>{{ number_format($transactionCount, 0, ",", ".") }}</strong></article><article><span>Total nilai</span><strong>@rupiah($totalValue)</strong></article></div>
    <div class="filter-row">
        <label class="history-search">Cari invoice<input class="catalog-input" type="search" wire:model.live.debounce.300ms="search" placeholder="INV-…"></label>
        <label>Cari tanggal<input class="catalog-input" type="date" wire:model.live="transactionDate"></label>
        <label>Status<select class="catalog-input" wire:model.live="status"><option value="">Semua</option><option value="paid">Lunas</option><option value="unpaid">Belum lunas</option></select></label>
    </div>
    <div class="table-scroll"><table class="catalog-table"><thead><tr><th>Invoice / waktu</th><th>Pelanggan</th><th>Admin</th><th>Produk</th><th>Total / status</th><th></th></tr></thead><tbody>
        @forelse($sales as $sale)
            <tr wire:key="sale-{{ $sale->id }}"><td><strong>{{ $sale->invoice_number }}</strong><small class="table-subtext">{{ $sale->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y · H:i') }}</small></td><td>{{ $sale->customer_name ?: '—' }}</td><td>{{ $sale->user->name }}</td><td>{{ $sale->items->count() }} jenis barang</td><td>@rupiah($sale->total)<small class="table-subtext">{{ $sale->payment_status === 'paid' ? 'Lunas · tunai' : 'Belum lunas' }}</small></td><td><button class="button-secondary button-small" type="button" wire:click="toggleDetails({{ $sale->id }})">{{ $expandedSaleId === $sale->id ? 'Tutup' : 'Detail' }}</button></td></tr>
            @if($expandedSaleId === $sale->id)
                <tr wire:key="sale-detail-{{ $sale->id }}">
                    <td colspan="6">
                        <section class="sale-detail" aria-label="Rincian transaksi {{ $sale->invoice_number }}">
                            <div class="sale-receipt-card">
                                <header class="sale-receipt-header">
                                    <img src="{{ asset('images/logo-gjs.png') }}" alt="Logo Gunawan Jaya Steel">
                                    <div>
                                        <span>BUKTI TRANSAKSI</span>
                                        <h3>Gunawan Jaya Steel</h3>
                                        <p>Terima kasih telah berbelanja</p>
                                    </div>
                                    <button class="button-secondary button-small no-print" type="button" onclick="window.print()">Cetak struk</button>
                                </header>

                                <div class="sale-receipt-meta">
                                    <div><small>No. invoice</small><strong>{{ $sale->invoice_number }}</strong></div>
                                    <div><small>Hari, tanggal dan waktu</small><strong>{{ $sale->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y · H:i') }}</strong></div>
                                    <div><small>Pelanggan</small><strong>{{ $sale->customer_name ?: 'Umum' }}</strong></div>
                                    <div><small>Kasir</small><strong>{{ $sale->user->name }}</strong></div>
                                </div>

                                <div class="sale-receipt-items">
                                    <div class="sale-receipt-items-heading"><span>Barang</span><span>Jumlah</span><span>Total</span></div>
                                    @foreach($sale->items as $item)
                                        <article class="sale-line" wire:key="sale-item-{{ $item->id }}">
                                            <div class="sale-line-product">
                                                <strong>{{ $item->product_name }}</strong>
                                                @if($item->specifications)<small>{{ collect($item->specifications)->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                                @if($item->notes)<small>Catatan: {{ $item->notes }}</small>@endif
                                            </div>
                                            <div class="sale-line-quantity">
                                                @if($item->pricing_basis === 'weight')
                                                    <span>Berat: @quantity($item->actual_weight) kg</span>
                                                @else
                                                    <span>Jumlah: @quantity($item->quantity) {{ $item->unit_name }}</span>
                                                    @if($item->actual_weight)<span>Stok terpakai: @quantity($item->actual_weight) kg</span>@endif
                                                @endif
                                                <span>Harga satuan: @rupiah($item->unit_price) / {{ $item->unit_name }}</span>
                                            </div>
                                            <strong class="sale-line-total">@rupiah($item->line_total)</strong>
                                        </article>
                                    @endforeach
                                </div>

                                <div class="sale-receipt-summary">
                                    <div><span>Subtotal</span><strong>@rupiah($sale->subtotal)</strong></div>
                                    <div><span>Diskon</span><strong>@rupiah($sale->discount)</strong></div>
                                    <div class="sale-receipt-grand-total"><span>Total pembayaran</span><strong>@rupiah($sale->total)</strong></div>
                                    <div><span>Uang diterima</span><strong>@rupiah($sale->amount_received)</strong></div>
                                    <div><span>Kembalian</span><strong>@rupiah($sale->change_amount)</strong></div>
                                    <div><span>Metode pembayaran</span><strong>{{ $sale->payment_method === 'cash' ? 'Tunai' : '—' }} · {{ $sale->payment_status === 'paid' ? 'Lunas' : 'Belum lunas' }}</strong></div>
                                </div>
                                <p class="sale-receipt-thanks">Barang yang sudah dibeli tidak dapat dikembalikan tanpa bukti transaksi.</p>
                            </div>

                            <div class="print-receipt">
                                <img class="print-receipt-logo" src="{{ asset('images/logo-gjs.png') }}" alt="Gunawan Jaya Steel">
                                <h2>Gunawan Jaya Steel</h2>
                                <p>BUKTI TRANSAKSI</p>
                                <div><span>No. invoice</span><b>{{ $sale->invoice_number }}</b></div>
                                <div><span>Waktu</span><b>{{ $sale->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y · H:i') }}</b></div>
                                <div><span>Pelanggan</span><b>{{ $sale->customer_name ?: 'Umum' }}</b></div>
                                <div><span>Kasir</span><b>{{ $sale->user->name }}</b></div>
                                <div><span>Pembayaran</span><b>{{ $sale->payment_method === 'cash' ? 'Tunai' : $sale->payment_method }}</b></div>
                                <hr>
                                @foreach($sale->items as $item)
                                    <div class="receipt-print-item">
                                        <span><strong>{{ $item->product_name }}</strong><br>@if($item->pricing_basis === 'weight')Berat @quantity($item->actual_weight) kg @elseJumlah @quantity($item->quantity) {{ $item->unit_name }}@if($item->actual_weight) · stok @quantity($item->actual_weight) kg @endif @endif<br>Harga satuan @rupiah($item->unit_price) / {{ $item->unit_name }}</span>
                                        <b>@rupiah($item->line_total)</b>
                                    </div>
                                    @if($item->specifications)<p class="receipt-print-note">{{ collect($item->specifications)->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</p>@endif
                                    @if($item->notes)<p class="receipt-print-note">Catatan: {{ $item->notes }}</p>@endif
                                @endforeach
                                <hr>
                                <div><span>Subtotal</span><b>@rupiah($sale->subtotal)</b></div>
                                <div><span>Diskon</span><b>@rupiah($sale->discount)</b></div>
                                <div><strong>Total</strong><strong>@rupiah($sale->total)</strong></div>
                                <div><span>Tunai diterima</span><b>@rupiah($sale->amount_received)</b></div>
                                <div><span>Kembalian</span><b>@rupiah($sale->change_amount)</b></div>
                                <hr>
                                <p class="receipt-print-thanks">Terima kasih telah berbelanja.</p>
                            </div>
                        </section>
                    </td>
                </tr>
            @endif
        @empty <tr><td colspan="6">Tidak ada transaksi pada rentang ini.</td></tr> @endforelse
    </tbody></table></div>
    {{ $sales->links() }}
</div>
