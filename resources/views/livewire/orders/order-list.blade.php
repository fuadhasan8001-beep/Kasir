            <div class="table-scroll transaction-table-scroll order-table-scroll">
                <table class="catalog-table transaction-table custom-order-table">
                    <thead>
                        <tr><th>Waktu pesanan</th><th>Pelanggan</th><th>Admin</th><th>Produk</th><th>Total</th><th>Status</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        @forelse($orders as $order)
                            @php
                                $orderStatusLabels = ['pending' => 'Menunggu', 'producing' => 'Diproduksi', 'made' => 'Selesai dibuat', 'ready' => 'Siap diambil', 'delivered' => 'Lunas', 'canceled' => 'Dibatalkan'];
                                $nextOrderStatus = match ($order->status) { 'pending' => 'producing', 'producing' => 'made', 'made' => 'ready', 'ready' => 'delivered', default => null };
                                $nextOrderStatusLabel = $nextOrderStatus === 'producing' ? 'Mulai produksi' : ($orderStatusLabels[$nextOrderStatus] ?? null);
                            @endphp
                            <tr wire:key="order-{{ $order->id }}">
                                <td><strong class="transaction-invoice">{{ $order->order_number }}</strong><small class="table-subtext">{{ $order->order_date->locale('id')->translatedFormat('l, d F Y') }} · Ambil {{ $order->estimated_completion_date?->format('d/m/Y') ?? 'belum dijadwalkan' }}</small></td>
                                <td>{{ $order->customer_name }}@if($order->customer_phone)<small class="table-subtext">{{ $order->customer_phone }}</small>@endif</td>
                                <td>{{ $order->creator?->name ?? '—' }}</td>
                                <td>{{ $order->items->count() }} jenis barang</td>
                                <td><strong class="transaction-total">@rupiah($order->total_price)</strong></td>
                                <td><label class="order-status-field"><span>Status pesanan</span><select class="catalog-status order-status-select order-status-{{ $order->status }}" aria-label="Status pesanan {{ $order->order_number }}" wire:change="changeOrderStatus({{ $order->id }}, $event.target.value)"><option value="{{ $order->status }}">{{ $orderStatusLabels[$order->status] }}</option>@if($nextOrderStatus)<option value="{{ $nextOrderStatus }}">{{ $nextOrderStatusLabel }}</option>@endif</select></label></td>
                                <td class="custom-order-actions"><button class="button-secondary button-small transaction-detail-button" type="button" wire:click="showDetails({{ $order->id }})">{{ $expandedOrderId === $order->id ? 'Tutup' : 'Detail' }}</button>@if($order->status === 'ready')<button class="button-primary button-small transaction-pay-button" type="button" wire:click="preparePayment({{ $order->id }})">Bayar</button>@endif</td>
                            </tr>
                            @if($expandedOrderId === $order->id)
                                <tr wire:key="order-detail-{{ $order->id }}"><td colspan="7"><section class="order-details custom-order-detail">
                                    @error('orderStatus')<small class="catalog-error">{{ $message }}</small>@enderror
                                    @foreach($order->items as $item)
                                        @php
                                            $productAttributes = collect([
                                                'Panjang' => $item->product?->length,
                                                'Lebar' => $item->product?->width,
                                                'Tinggi' => $item->product?->height,
                                                'Bentuk' => $item->shape ?: $item->product?->shape,
                                                'Diameter' => $item->diameter ?: $item->product?->diameter,
                                                'Tipe' => $item->product?->type,
                                            ])->filter(fn ($value) => filled($value));
                                            $savedSpecifications = collect($item->specifications ?? [])->filter(fn ($value) => filled($value));
                                        @endphp
                                        <article class="order-draft-item order-detail-product">
                                            <span>
                                                <strong>{{ $item->product_name }}</strong>
                                                @if($item->product?->brand?->name)<small>Merek: {{ $item->product->brand->name }}</small>@endif
                                                @if($item->product?->category?->name)<small>Kategori: {{ $item->product->category->name }}</small>@endif
                                                <small>Jumlah: @quantity($item->quantity) {{ $item->stock_unit }}@if($item->estimated_weight) · Berat estimasi: @quantity($item->estimated_weight) kg @endif</small>
                                                @if($productAttributes->isNotEmpty())<small>{{ $productAttributes->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                                @if($savedSpecifications->isNotEmpty())<small>{{ $savedSpecifications->map(fn ($value, $key) => $key.': '.$value)->implode(' · ') }}</small>@endif
                                                <small>{{ $item->price_basis === 'weight' ? 'Harga satuan/kg' : ($item->price_basis === 'unit' ? 'Harga satuan/'.$item->stock_unit : 'Harga total') }}: @rupiah($item->agreed_price)</small>
                                            </span>
                                            <strong>@rupiah($item->total_price)</strong>
                                        </article>
                                        @if(in_array($order->status, ['producing', 'made', 'ready'], true))
                                            <div class="pos-input-grid order-item-edit"><label>Berat aktual (kg)<input type="number" min="0.001" step="0.001" wire:model="itemChanges.{{ $item->id }}.actual_weight">@error('itemChanges.'.$item->id.'.actual_weight')<small>{{ $message }}</small>@enderror</label><label>{{ $item->price_basis === 'weight' ? 'Harga per kg' : ($item->price_basis === 'unit' ? 'Harga per satuan' : 'Harga total') }}<input type="number" min="0.01" step="1" wire:model="itemChanges.{{ $item->id }}.agreed_price">@error('itemChanges.'.$item->id.'.agreed_price')<small>{{ $message }}</small>@enderror</label></div>
                                        @endif
                                    @endforeach
                                    <div class="custom-order-detail-actions">
                                        @if($order->status === 'pending')<button class="button-primary button-small" wire:click="preparePayment({{ $order->id }})">Lunas</button>@elseif($order->status === 'producing')<button class="button-primary button-small" wire:click="transitionOrderStatus({{ $order->id }}, 'made')">Simpan detail & tandai selesai dibuat</button>@elseif($order->status === 'made')<button class="button-primary button-small" wire:click="transitionOrderStatus({{ $order->id }}, 'ready')">Tandai siap diambil</button>@elseif($order->status === 'ready')<button class="button-primary button-small" wire:click="preparePayment({{ $order->id }})">Lunas</button>@endif
                                        @if(in_array($order->status, ['pending', 'producing', 'made'], true))
                                            <div class="cancel-order">
                                                <div class="cancel-order-copy"><strong>Batalkan pesanan</strong></div>
                                                <label for="cancellation-reason-{{ $order->id }}">Catatan pembatalan <span>(opsional)</span><textarea id="cancellation-reason-{{ $order->id }}" rows="3" maxlength="1000" placeholder="Tambahkan alasan pembatalan bila diperlukan." wire:model="cancellationReason"></textarea></label>
                                                @error('cancellationReason')<small class="catalog-error">{{ $message }}</small>@enderror
                                                <button class="button-danger button-small" wire:click="transitionOrderStatus({{ $order->id }}, 'canceled')" wire:confirm="Batalkan pesanan ini?">Batalkan pesanan</button>
                                            </div>
                                        @endif
                                    </div>
                                    @if($order->stockMovements->isNotEmpty())<div class="order-timeline"><strong>Pergerakan stok pesanan</strong>@foreach($order->stockMovements as $movement)<div class="timeline-row"><span>{{ $movement->movement_type === 'custom_order_ready' ? 'Barang jadi masuk' : 'Barang diambil' }} · @quantity(abs($movement->quantity)) {{ $movement->product?->unit?->abbreviation ?? '' }}</span><small>{{ $movement->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</small></div>@endforeach</div>@endif
                                </section></td></tr>
                            @endif
                        @empty
                            <tr><td colspan="7" class="transaction-empty">Belum ada pesanan dalam proses.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $orders->links() }}
