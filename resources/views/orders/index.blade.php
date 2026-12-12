@extends('layouts.account')
@section('title', 'My Orders')

@section('account-content')
<h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px;margin:0" class="mb-3">
    <i class="bi bi-bag me-2" style="color:var(--primary)"></i>My Orders
</h6>

    @if($orders->count())
    <div class="card-dark">
        @foreach($orders as $order)
        @php
        $statusColors = ['confirmed'=>'bg-warning','processing'=>'bg-info','shipped'=>'bg-primary','delivered'=>'bg-success','cancelled'=>'bg-danger'];
        @endphp
        <div class="p-4 {{ !$loop->last ? 'border-bottom border-secondary' : '' }}">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <h6 class="mb-1" style="font-family:'Bebas Neue';font-size:1.1rem;letter-spacing:1px;color:var(--gold)">
                        {{ $order->order_number }}
                    </h6>
                    <p class="text-muted small mb-1"><i class="bi bi-calendar me-1"></i>{{ $order->created_at->format('d M Y, h:i A') }}</p>
                    <p class="text-muted small mb-0"><i class="bi bi-box me-1"></i>{{ $order->items->count() }} item(s)</p>
                </div>
                <div class="text-end">
                    <div class="price-tag mb-1">৳{{ number_format($order->total_amount) }}</div>
                    <div class="d-flex gap-1 justify-content-end flex-wrap">
                        <span class="badge {{ $statusColors[$order->status] ?? 'bg-secondary' }}" style="font-size:.78rem">{{ $order->status_label }}</span>
                        <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : ($order->payment_status === 'refunded' ? 'bg-warning' : 'bg-secondary') }}" style="font-size:.78rem">{{ ucfirst($order->payment_status) }}</span>
                    </div>
                    <div class="text-muted small mt-1">via {{ str_replace('_', ' ', ucfirst($order->payment_method)) }}</div>
                </div>
            </div>
            <div class="mt-3 d-flex gap-2 flex-wrap align-items-center">
                <div class="text-muted small">
                    <i class="bi bi-geo-alt me-1"></i>{{ $order->shipping_district }}
                    &nbsp;·&nbsp;<i class="bi bi-truck me-1"></i>Delivery: ৳{{ number_format($order->delivery_charge) }}
                </div>
                <a href="{{ route('orders.show', $order) }}" class="btn btn-outline-primary btn-sm ms-auto">
                    <i class="bi bi-eye me-1"></i>View Details
                </a>
            </div>
        </div>
        @endforeach
    </div>
    <div class="mt-3 d-flex justify-content-center">{{ $orders->links() }}</div>

    @else
    <div class="text-center py-5 card-dark">
        <i class="bi bi-bag-x" style="font-size:5rem;color:#333"></i>
        <h4 class="mt-3" style="font-family:'Bebas Neue';font-size:2rem">No Orders Yet</h4>
        <p class="text-muted">You haven't placed any orders. Start shopping!</p>
        <a href="{{ route('products.index') }}" class="btn btn-primary btn-lg mt-2">
            <i class="bi bi-bag me-2"></i>Shop Now
        </a>
    </div>
    @endif
@endsection
