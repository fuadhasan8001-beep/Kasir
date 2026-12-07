<div class="catalog-panel transaction-history records-panel">
    @if($ordersView)<div class="catalog-panel-heading"><div><h2>Pesanan lunas</h2><p>Pesanan dari menu Pesanan muncul di sini setelah dibayar dan juga tercatat di Transaksi.</p></div></div>@endif
    @unless($ordersView)<div class="transaction-stats">
        <article class="transaction-stat-card">
            <span class="transaction-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M6 3h9l4 4v14H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"/><path d="M14 3v5h5M8 13h8M8 17h6"/></svg></span>
            <div><span>Total transaksi</span><strong>{{ number_format($transactionCount, 0, ',', '.') }}</strong></div>
            <svg class="transaction-stat-spark" viewBox="0 0 80 48" fill="none" aria-hidden="true"><path d="M3 40 21 29l13 7 18-19 12 8L77 5"/><path d="M63 5h14v14"/></svg>
        </article>
        <article class="transaction-stat-card">
            <span class="transaction-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M7 15h4m7-14v4"/></svg></span>
            <div><span>Total nilai transaksi</span><strong>@rupiah($totalValue)</strong></div>
            <svg class="transaction-stat-spark" viewBox="0 0 80 48" fill="none" aria-hidden="true"><path d="M3 40 21 29l13 7 18-19 12 8L77 5"/><path d="M63 5h14v14"/></svg>
        </article>
    </div>@endunless
    @unless($ordersView)<div class="transaction-filter-panel">
        <label class="transaction-search"><span class="sr-only">Cari nomor invoice</span><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.5 4.5"/></svg><input class="catalog-input" type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nomor invoice..."></label>
        <label class="transaction-filter-field"><span>Pilih tanggal</span><input class="catalog-input" type="date" wire:model.live="transactionDate"></label>
        <label class="transaction-filter-field"><span>{{ $ordersView ? 'Status pesanan' : 'Status transaksi' }}</span><select class="catalog-input" wire:model.live="status">@if($ordersView)<option value="">Semua status</option><option value="unpaid">Belum lunas</option><option value="paid">Lunas</option>@else<option value="paid">Lunas</option>@endif</select></label>
    </div>@endunless
    <div class="table-scroll transaction-table-scroll"><table class="catalog-table transaction-table"><thead><tr><th>Invoice / waktu</th><th>Pelanggan</th><th>Admin</th><th>Produk</th><th>Total</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
        @if($sales->isNotEmpty())
        @foreach(['unpaid' => 'Belum lunas', 'paid' => 'Sudah lunas', 'cancelled' => 'Dibatalkan'] as $paymentStatus => $sectionTitle)
            @php
                $sectionSales = $saleGroups->get($paymentStatus, collect());
            @endphp
            @if($sectionSales->isNotEmpty())
                <tr class="transaction-section-row"><th colspan="7"><span class="transaction-section-dot {{ $paymentStatus === 'unpaid' ? 'is-unpaid' : ($paymentStatus === 'paid' ? 'is-paid' : 'is-cancelled') }}"></span>{{ $sectionTitle }}<small>{{ $sectionSales->count() }} transaksi</small></th></tr>
                @foreach($sectionSales as $sale)
            <tr wire:key="sale-{{ $sale->id }}"><td><strong class="transaction-invoice">{{ $sale->invoice_number }}</strong><small class="table-subtext">{{ $sale->created_at->timezone('Asia/Jakarta')->locale('id')->translatedFormat('l, d F Y · H:i') }}</small></td><td>{{ $sale->customer_name ?: '—' }}</td><td>{{ $sale->user->name }}</td><td>{{ $sale->items->count() }} jenis barang</td><td><strong class="transaction-total">@rupiah($sale->total)</strong></td><td>
                <span class="transaction-status {{ $sale->payment_status === 'paid' ? 'is-paid' : ($sale->payment_status === 'unpaid' ? 'is-unpaid' : 'is-cancelled') }}">{{ $sale->payment_status === 'paid' ? 'Lunas' : ($sale->payment_status === 'unpaid' ? 'Belum lunas' : 'Dibatalkan') }}</span>
            </td><td>
                @if($sale->payment_status === 'unpaid')
                    <button class="button-primary button-small transaction-pay-button" type="button" wire:click="startPayment({{ $sale->id }})">Bayar</button>
                @elseif($sale->payment_status === 'paid')
                    <button class="button-secondary button-small transaction-detail-button" type="button" wire:click="toggleDetails({{ $sale->id }})">{{ $expandedSaleId === $sale->id ? 'Tutup' : 'Detail' }}</button>
                @else
                    <span class="transaction-status is-cancelled">—</span>
                @endif
            </td></tr>
            @if($sale->payment_status === 'paid' && $expandedSaleId === $sale->id)
                <tr wire:key="sale-detail-{{ $sale->id }}">
                    <td colspan="7">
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
                                            @php
                                                $receiptSpecifications = collect($item->specifications ?? []);
                                                $receiptSpecifications = $receiptSpecifications->merge(collect([
                                                    'Merek' => $item->product?->brand?->name,
                                                    'Kategori' => $item->product?->category?->name,
                                                    'SKU' => $item->product?->sku,
                                                    'Panjang' => $item->product?->length,
                                                    'Lebar' => $item->product?->width,
                                                    'Tinggi' => $item->product?->height,
                                                    'Diameter' => $item->product?->diameter,
                                                    'Bentuk' => $item->product?->shape,
                                                    'Tipe' => $item->product?->type,
                                                ])->filter(fn ($value, $key): bool => filled($value) && ! $receiptSpecifications->has($key)));
                                                if ($item->variant?->name && ! $receiptSpecifications->has('Ukuran')) {
                                                    $receiptSpecifications->put('Ukuran', $item->variant->name);
                                                }
                                            @endphp
                                            <div class="sale-line-product">
                                                <strong>{{ $item->product_name }}</strong>
                                                @if($receiptSpecifications->isNotEmpty())<small>{{ $receiptSpecifications->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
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
                                    @php
                                        $printSpecifications = collect($item->specifications ?? []);
                                        $printSpecifications = $printSpecifications->merge(collect([
                                            'Merek' => $item->product?->brand?->name,
                                            'Kategori' => $item->product?->category?->name,
                                            'SKU' => $item->product?->sku,
                                            'Panjang' => $item->product?->length,
                                            'Lebar' => $item->product?->width,
                                            'Tinggi' => $item->product?->height,
                                            'Diameter' => $item->product?->diameter,
                                            'Bentuk' => $item->product?->shape,
                                            'Tipe' => $item->product?->type,
                                        ])->filter(fn ($value, $key): bool => filled($value) && ! $printSpecifications->has($key)));
                                        if ($item->variant?->name && ! $printSpecifications->has('Ukuran')) {
                                            $printSpecifications->put('Ukuran', $item->variant->name);
                                        }
                                    @endphp
                                    <div class="receipt-print-item">
                                        <span><strong>{{ $item->product_name }}</strong><br>
                                            @if($item->pricing_basis === 'weight')
                                                Berat @quantity($item->actual_weight) kg
                                            @else
                                                Jumlah @quantity($item->quantity) {{ $item->unit_name }}
                                                @if($item->actual_weight) · stok @quantity($item->actual_weight) kg @endif
                                            @endif
                                            <br>Harga satuan @rupiah($item->unit_price) / {{ $item->unit_name }}
                                        </span>
                                        <b>@rupiah($item->line_total)</b>
                                    </div>
                                    @if($printSpecifications->isNotEmpty())<p class="receipt-print-note">{{ $printSpecifications->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</p>@endif
                                    @if($item->notes)<p class="receipt-print-note">Catatan: {{ $item->notes }}</p>@endif
                                @endforeach
                                <hr>
                                <div><span>Subtotal</span><b>@rupiah($sale->subtotal)</b></div>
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
                @endforeach
            @endif
        @endforeach
        @else
            <tr><td colspan="7" class="transaction-empty">Tidak ada transaksi pada rentang ini.</td></tr>
        @endif
    </tbody></table></div>
    {{ $sales->links() }}
    @if($ordersView)
        <section class="canceled-orders-panel" aria-labelledby="canceled-orders-title">
            <div class="catalog-panel-heading"><div><h2 id="canceled-orders-title">Pesanan dibatalkan</h2><p>Pesanan yang dibatalkan dipindahkan ke sini dan tidak lagi muncul dalam daftar proses.</p></div></div>
            <div class="table-scroll transaction-table-scroll">
                <table class="catalog-table transaction-table custom-order-table">
                    <thead><tr><th>Waktu pesanan</th><th>Pelanggan</th><th>Admin</th><th>Produk</th><th>Total</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @forelse($canceledOrders as $canceledOrder)
                            <tr wire:key="canceled-order-{{ $canceledOrder->id }}">
                                <td><strong class="transaction-invoice">{{ $canceledOrder->order_number }}</strong><small class="table-subtext">{{ $canceledOrder->order_date->locale('id')->translatedFormat('l, d F Y') }} · Ambil {{ $canceledOrder->estimated_completion_date?->format('d/m/Y') ?? 'belum dijadwalkan' }}</small></td>
                                <td>{{ $canceledOrder->customer_name }}@if($canceledOrder->customer_phone)<small class="table-subtext">{{ $canceledOrder->customer_phone }}</small>@endif</td>
                                <td>{{ $canceledOrder->creator?->name ?? '—' }}</td>
                                <td>{{ $canceledOrder->items->count() }} jenis barang</td>
                                <td><strong class="transaction-total">@rupiah($canceledOrder->total_price)</strong></td>
                                <td><span class="transaction-status is-cancelled">Dibatalkan</span></td>
                                <td><button class="button-secondary button-small transaction-detail-button" type="button" wire:click="toggleCanceledOrderDetails({{ $canceledOrder->id }})">{{ $expandedCanceledOrderId === $canceledOrder->id ? 'Tutup' : 'Detail' }}</button></td>
                            </tr>
                            @if($expandedCanceledOrderId === $canceledOrder->id)
                                <tr wire:key="canceled-order-detail-{{ $canceledOrder->id }}"><td colspan="7"><section class="order-details custom-order-detail" aria-label="Rincian pesanan dibatalkan {{ $canceledOrder->order_number }}">
                                    @foreach($canceledOrder->items as $item)
                                        <article class="order-draft-item"><span><strong>{{ $item->product_name }}</strong><small>@quantity($item->quantity) {{ $item->stock_unit }} · {{ $item->price_basis === 'weight' ? 'harga/kg' : ($item->price_basis === 'unit' ? 'harga/satuan' : 'harga tetap') }}</small>@if($item->diameter || $item->shape || $item->specifications)<small>{{ collect([$item->diameter, $item->shape])->filter()->implode(' · ') }} {{ collect($item->specifications ?? [])->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif</span><strong>@rupiah($item->total_price)</strong></article>
                                    @endforeach
                                    @php($cancellationRecord = $canceledOrder->statusHistories->firstWhere('to_status', 'canceled'))
                                    <div class="cancellation-note"><strong>Catatan pembatalan</strong><p>{{ $cancellationRecord?->reason ?: 'Tidak ada catatan pembatalan.' }}</p></div>
                                </section></td></tr>
                            @endif
                        @empty
                            <tr><td colspan="7" class="transaction-empty">Belum ada pesanan yang dibatalkan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $canceledOrders->links() }}
        </section>
    @endif
    @if($paymentSale)
        <div class="catalog-modal-backdrop" wire:key="transaction-payment-modal" wire:click.self="cancelPayment">
            <section class="catalog-modal transaction-payment-modal" role="dialog" aria-modal="true" aria-labelledby="transaction-payment-title">
                <div class="catalog-panel-heading"><div><span class="catalog-eyebrow">PEMBAYARAN TUNAI</span><h2 id="transaction-payment-title">Bayar transaksi</h2><p>{{ $paymentSale->invoice_number }}</p></div><button class="button-secondary button-small" wire:click="cancelPayment" type="button" aria-label="Tutup pembayaran">Tutup</button></div>
                <section class="transaction-payment-cart" aria-label="Barang yang dibeli">
                    <header class="transaction-payment-cart-heading"><h3>Keranjang Belanja</h3><span>{{ $paymentSale->items->count() }} item</span></header>
                    <div class="transaction-payment-items">
                        @foreach($paymentSale->items as $item)
                            <article class="transaction-payment-item" wire:key="payment-item-{{ $item->id }}">
                                <div class="transaction-payment-item-copy">
                                    <strong>{{ $item->product_name }}</strong>
                                    @if($item->variant?->name)<small>{{ $item->variant->name }}</small>@endif
                                    @if($item->specifications)<small>{{ collect($item->specifications)->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                    @if($item->notes)<small>Catatan: {{ $item->notes }}</small>@endif
                                    <small>Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }} / {{ $item->unit_name }}</small>
                                    <label class="transaction-payment-quantity">Jumlah <input class="catalog-input" type="number" min="0.001" step="0.001" wire:model="paymentItemQuantities.{{ $item->id }}" wire:change="updatePaymentItemQuantity({{ $item->id }})"> <span>{{ $item->pricing_basis === 'weight' ? 'kg' : $item->unit_name }}</span></label>
                                    @error('paymentItemQuantities.'.$item->id)<small class="catalog-error">{{ $message }}</small>@enderror
                                </div>
                                <strong class="transaction-payment-item-total">@rupiah($item->line_total)</strong>
                            </article>
                        @endforeach
                    </div>
                    <footer class="transaction-payment-summary">
                        <div><span>Subtotal</span><strong>@rupiah($paymentSale->subtotal)</strong></div>
                        @if((float) $paymentSale->discount > 0)<div><span>Diskon</span><strong>− @rupiah($paymentSale->discount)</strong></div>@endif
                        <div class="transaction-payment-grand-total"><span>Total Pembayaran</span><strong>@rupiah($paymentSale->total)</strong></div>
                    </footer>
                </section>
                @error('paymentSaleId')<p class="catalog-error">{{ $message }}</p>@enderror
                <label class="transaction-payment-field">Uang diterima<input class="catalog-input" type="number" min="0" step="1" wire:model.live="paymentAmountReceived" placeholder="Masukkan nominal tunai">@error('paymentAmountReceived')<small class="catalog-error">{{ $message }}</small>@enderror</label>
                @if(filled($paymentAmountReceived))
                    <div class="cashier-change-summary {{ (float) $paymentAmountReceived >= (float) $paymentSale->total ? 'is-change' : 'is-short' }}"><span>{{ (float) $paymentAmountReceived >= (float) $paymentSale->total ? 'Kembalian' : 'Uang kurang' }}</span><strong>@rupiah(abs((float) $paymentAmountReceived - (float) $paymentSale->total))</strong></div>
                @endif
                <div class="cashier-actions"><button class="button-secondary" wire:click="cancelPayment" type="button">Kembali</button><button class="button-primary" wire:click="completePayment" type="button">Simpan pembayaran</button></div>
            </section>
        </div>
    @endif
</div>
