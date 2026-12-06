@extends('layouts.app')
@section('page-title', 'Transaksi')
@section('content')
    <header class="operations-hero page-intro"><div class="operations-hero-copy"><span class="operations-eyebrow">Riwayat penjualan</span><h2>Transaksi</h2><p>Lihat dan cari transaksi yang sudah berhasil dibayar.</p></div></header>
    @if(session('status'))
        <div id="purchase-success-toast" class="purchase-success-toast is-completed is-visible" role="status" aria-live="polite" aria-hidden="false">
            <span class="purchase-success-flame" aria-hidden="true">🔥✨🔥</span>
            <span class="purchase-success-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4 4L19 6"/></svg></span>
            <span class="purchase-success-copy"><strong>Transaksi berhasil!</strong><p>{{ session('status') }}</p></span>
            <button class="purchase-success-close" type="button" data-dismiss-purchase-toast aria-label="Tutup notifikasi">×</button>
        </div>
    @endif
    <livewire:sales.transaction-history />
@endsection
