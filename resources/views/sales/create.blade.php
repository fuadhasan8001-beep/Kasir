@extends('layouts.app')
@section('page-title', request()->routeIs('orders.custom') ? 'Pesanan' : 'Kasir')
@section('content')
    @php($showOrders = request()->routeIs('orders.custom'))
    @if($showOrders)
        @if(session('status'))<div class="notice-card" role="status">{{ session('status') }}</div>@endif
        <livewire:orders.manage-custom-orders />
        <livewire:sales.transaction-history :orders-view="true" />
    @else
        <livewire:sales.point-of-sale />
    @endif
@endsection
