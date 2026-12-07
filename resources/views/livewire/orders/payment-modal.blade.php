    @if($paymentOrderId)
        @php
            $paymentOrder = $orders->getCollection()->firstWhere('id', $paymentOrderId);
        @endphp
        @if($paymentOrder)
            @php
                $paymentTotal = $paymentOrder->items->sum(function ($item) use ($itemChanges) {
                    $values = $itemChanges[$item->id] ?? [];
                    $weight = filled($values['actual_weight'] ?? null) ? (float) $values['actual_weight'] : (float) ($item->actual_weight ?? $item->estimated_weight ?? 0);
                    $price = filled($values['agreed_price'] ?? null) ? (float) $values['agreed_price'] : (float) ($item->agreed_price ?? 0);

                    return match ($item->price_basis) {
                        'weight' => $weight * $price,
                        'unit' => (float) $item->quantity * $price,
                        default => $price,
                    };
                });
            @endphp
            <div class="catalog-modal-backdrop">
                <section class="catalog-modal checkout-modal" role="dialog" aria-modal="true" aria-labelledby="order-payment-title">
                    <div class="catalog-panel-heading"><div><h2 id="order-payment-title">Pembayaran tunai</h2><p>{{ $paymentOrder->order_number }} · {{ $paymentOrder->customer_name }}</p></div><button class="button-secondary button-small" wire:click="closePayment">Tutup</button></div>
                    <div class="confirmation-summary">@foreach($paymentOrder->items as $item)<div><span>{{ $item->product_name }}</span><strong>@rupiah($item->total_price)</strong></div>@endforeach</div>
                    <div class="confirmation-total"><span>Total akhir</span><strong>@rupiah($paymentTotal)</strong></div>
                    <label class="cash-input-label">Uang tunai diterima<input class="catalog-input" type="number" min="0" step="1" wire:model.live="amountReceived">@error('amountReceived')<small>{{ $message }}</small>@enderror</label>
                    <div class="change-summary"><span>Kembalian</span><strong>@rupiah(max(0, (float) $amountReceived - $paymentTotal))</strong></div>
                    <div class="modal-actions"><button class="button-primary" wire:click="confirmPayment" wire:loading.attr="disabled">Simpan pembayaran</button></div>
                </section>
            </div>
        @endif
    @endif
