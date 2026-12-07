@extends('layouts.app')
@section('page-title', 'Transaksi')
@section('content')
    <div class="transactions-page">
    <header class="operations-hero page-intro transactions-hero">
        <div class="transactions-hero-glow" aria-hidden="true"></div>
        <div class="operations-hero-copy">
            <span class="operations-eyebrow">Gunawan Jaya Steel · Point of Sale</span>
            <h2>Transaksi</h2>
            <p>Daftar penjualan yang sudah lunas.</p>
        </div>
        <div class="transactions-hero-brand" aria-hidden="true"><strong>Gunawan Jaya Steel</strong><span>Membangun Bersama, Lebih Kuat.</span></div>
        <svg class="transactions-hero-steel" viewBox="0 0 320 150" fill="none" aria-hidden="true">
            <g stroke="currentColor" stroke-width="3">
                <path d="m74 45 19-11h119l-18 11H74Z"/><path d="M74 45v18l120 1V45"/><path d="m194 45 18-11v19l-18 11"/>
                <path d="m42 73 18-11h119l-18 11H42Z"/><path d="M42 73v18l119 1V73"/><path d="m161 73 18-11v19l-18 11"/>
                <path d="m104 101 18-11h119l-18 11h-119Z"/><path d="M104 101v18l119 1v-19"/><path d="m223 101 18-11v19l-18 11"/>
                <path d="m164 17 20-12h99l-19 12h-100Z"/><path d="M164 17v18h100V17"/><path d="m264 17 19-12v18l-19 12"/>
            </g>
            <g fill="currentColor"><circle cx="43" cy="30" r="2"/><circle cx="25" cy="47" r="1.5"/><circle cx="286" cy="79" r="2"/><circle cx="272" cy="113" r="1.5"/></g>
        </svg>
    </header>
    @if(session('status'))
        <div id="purchase-success-toast" class="purchase-success-toast is-completed is-visible" role="status" aria-live="polite" aria-hidden="false">
            <span class="purchase-success-flame" aria-hidden="true">🔥✨🔥</span>
            <span class="purchase-success-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4 4L19 6"/></svg></span>
            <span class="purchase-success-copy"><strong>Pesanan berhasil!</strong><p>{{ session('status') }}</p></span>
            <button class="purchase-success-close" type="button" data-dismiss-purchase-toast aria-label="Tutup notifikasi">×</button>
        </div>
    @endif
    <livewire:sales.transaction-history />
    </div>
@endsection
