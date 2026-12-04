            <div class="orders-list">
                @forelse($orders as $order)
                    @php
                        $orderStatusLabels = ['pending' => 'Menunggu', 'producing' => 'Diproduksi', 'made' => 'Selesai dibuat', 'ready' => 'Siap diambil', 'delivered' => 'Selesai', 'canceled' => 'Dibatalkan'];
                        $nextOrderStatus = match ($order->status) { 'pending' => 'producing', 'producing' => 'made', 'made' => 'ready', 'ready' => 'delivered', default => null };
                        $nextOrderStatusLabel = $nextOrderStatus === 'producing' ? 'Mulai produksi' : ($orderStatusLabels[$nextOrderStatus] ?? null);
                    @endphp
                    <article class="order-card" wire:key="order-{{ $order->id }}">
                        <div class="order-card-main"><div><div class="order-heading"><strong>{{ $order->order_number }}</strong><select class="catalog-status order-status-select order-status-{{ $order->status }}" aria-label="Status pesanan {{ $order->order_number }}" wire:change="changeOrderStatus({{ $order->id }}, $event.target.value)"><option value="{{ $order->status }}">{{ $orderStatusLabels[$order->status] }}</option>@if($nextOrderStatus)<option value="{{ $nextOrderStatus }}">{{ $nextOrderStatusLabel }}</option>@endif</select></div><p>{{ $order->customer_name }} @if($order->customer_phone)· {{ $order->customer_phone }}@endif</p><small>{{ $order->items->count() }} jenis barang · {{ $order->order_date->format('d/m/Y') }} · Pengambilan {{ $order->estimated_completion_date?->format('d/m/Y') ?? 'belum dijadwalkan' }}</small></div><div class="order-money"><strong>@rupiah($order->total_price)</strong><small>Nilai pesanan</small></div></div>
                        @error('orderStatus')<small class="catalog-error">{{ $message }}</small>@enderror
                        <button class="button-secondary button-small" type="button" wire:click="showDetails({{ $order->id }})">{{ $expandedOrderId === $order->id ? 'Perbarui detail' : 'Detail pesanan' }}</button>
                        @php
                            if ($expandedOrderId === $order->id) {
                        @endphp
                            <div class="order-details">
                                @php
                                    foreach ($order->items as $item) {
                                @endphp
                                    <div class="order-draft-item"><span><strong>{{ $item->product_name }}</strong><small>@quantity($item->quantity) {{ $item->stock_unit }} · {{ $item->price_basis === 'weight' ? 'harga/kg' : ($item->price_basis === 'unit' ? 'harga/satuan' : 'harga tetap') }}</small>@if($item->diameter || $item->shape || $item->specifications)<small>{{ $item->diameter }} {{ $item->shape }} {{ collect($item->specifications ?? [])->map(fn($v,$k)=>$k.': '.$v)->implode(' · ') }}</small>@endif</span><strong>@rupiah($item->total_price)</strong></div>
                                    @if(in_array($order->status, ['producing','made','ready'], true))<div class="pos-input-grid order-item-edit"><label>Berat aktual (kg)<input type="number" min="0.001" step="0.001" wire:model="itemChanges.{{ $item->id }}.actual_weight">@error('itemChanges.'.$item->id.'.actual_weight')<small>{{ $message }}</small>@enderror</label><label>{{ $item->price_basis === 'weight' ? 'Harga per kg' : ($item->price_basis === 'unit' ? 'Harga per satuan' : 'Harga total') }}<input type="number" min="0.01" step="1" wire:model="itemChanges.{{ $item->id }}.agreed_price">@error('itemChanges.'.$item->id.'.agreed_price')<small>{{ $message }}</small>@enderror</label></div>@endif
                                @php
                                    }
                                @endphp
                                @if($order->status === 'pending')<button class="button-primary button-small" wire:click="transitionOrderStatus({{ $order->id }}, 'producing')">Mulai produksi</button>@elseif($order->status === 'producing')<button class="button-primary button-small" wire:click="transitionOrderStatus({{ $order->id }}, 'made')">Simpan detail & tandai selesai dibuat</button>@elseif($order->status === 'made')<button class="button-primary button-small" wire:click="transitionOrderStatus({{ $order->id }}, 'ready')">Tandai siap diambil</button>@elseif($order->status === 'ready')<button class="button-primary button-small" wire:click="preparePayment({{ $order->id }})">Terima pembayaran tunai</button>@endif
                                @if(in_array($order->status,['pending','producing','made'],true))<div class="cancel-order"><label>Alasan pembatalan<input wire:model="cancellationReason"></label><button class="button-danger button-small" wire:click="transitionOrderStatus({{ $order->id }}, 'canceled')" wire:confirm="Batalkan pesanan ini?">Batalkan</button>@error('cancellationReason')<small>{{ $message }}</small>@enderror</div>@endif
                                @php
                                    if ($order->stockMovements->isNotEmpty()) {
                                @endphp
                                    <div class="order-timeline"><strong>Pergerakan stok pesanan</strong>@foreach($order->stockMovements as $movement)<div class="timeline-row"><span>{{ $movement->movement_type === 'custom_order_ready' ? 'Barang jadi masuk' : 'Barang diambil' }} · @quantity(abs($movement->quantity)) {{ $movement->product?->unit?->abbreviation ?? '' }}</span><small>{{ $movement->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</small></div>@endforeach</div>
                                @php
                                    }
                                @endphp
                            </div>
                        @php
                            }
                        @endphp
                    </article>
                @empty
                    <p class="empty-state">Belum ada pesanan.</p>
                @endforelse
            </div>{{ $orders->links() }}
