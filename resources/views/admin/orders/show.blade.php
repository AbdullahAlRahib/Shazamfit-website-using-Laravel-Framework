@extends('layouts.admin')
@section('title', 'Order ' . $order->order_number)

@section('content')
<div class="d-flex align-items-center gap-3 mb-4">
    <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i></a>
    <div>
        <h5 style="font-family:'Bebas Neue';font-size:1.4rem;letter-spacing:1px;margin:0">Order Details</h5>
        <span style="color:var(--gold);font-size:.9rem;font-weight:700">{{ $order->order_number }}</span>
    </div>
</div>

@php
$statusColors = ['confirmed'=>'bg-warning','processing'=>'bg-info','shipped'=>'bg-primary','delivered'=>'bg-success','cancelled'=>'bg-danger'];
@endphp

<div class="row g-4">
    <div class="col-md-8">
        {{-- Items --}}
        <div class="card-dark p-4 mb-4">
            <h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px" class="mb-3">Order Items</h6>
            @foreach($order->items as $item)
            <div class="d-flex gap-3 align-items-center {{ !$loop->last ? 'mb-3 pb-3 border-bottom border-secondary' : '' }}">
                <div style="width:50px;height:50px;background:var(--surface2);border-radius:4px;overflow:hidden;flex-shrink:0;display:flex;align-items:center;justify-content:center">
                    @if($item->product && $item->product->image && file_exists(public_path($item->product->image)))
                        <img src="{{ asset($item->product->image) }}" style="width:100%;height:100%;object-fit:cover">
                    @else
                        <i class="bi bi-box text-muted"></i>
                    @endif
                </div>
                <div class="flex-grow-1">
                    <div class="fw-bold small">{{ $item->product_name }}</div>
                    <div class="text-muted small">Qty: {{ $item->quantity }} × ৳{{ number_format($item->price) }}</div>
                </div>
                <div class="fw-bold" style="color:var(--primary)">৳{{ number_format($item->price * $item->quantity) }}</div>
            </div>
            @endforeach
            <hr class="border-secondary">
            @php $itemsSubtotal = $order->items->sum(fn($i) => $i->price * $i->quantity); @endphp
            <div class="d-flex justify-content-between text-muted small mb-1">
                <span>Subtotal</span><span>৳{{ number_format($itemsSubtotal) }}</span>
            </div>
            @if($order->coupon_code && $order->discount_amount > 0)
            <div class="d-flex justify-content-between small mb-1" style="color:#75b798">
                <span><i class="bi bi-ticket-perforated-fill me-1"></i>Promo: {{ $order->coupon_code }}</span><span>-৳{{ number_format($order->discount_amount) }}</span>
            </div>
            @endif
            @if($order->reward_points_redeemed > 0)
            <div class="d-flex justify-content-between small mb-1" style="color:#c47be8">
                <span><i class="bi bi-gem me-1"></i>Reward points ({{ number_format($order->reward_points_redeemed) }})</span><span>-৳{{ number_format($order->reward_discount_amount) }}</span>
            </div>
            @endif
            <div class="d-flex justify-content-between text-muted small mb-2">
                <span>Delivery ({{ $order->shipping_district }})</span><span>৳{{ number_format($order->delivery_charge) }}</span>
            </div>
            <div class="d-flex justify-content-between fw-bold fs-5">
                <span>Total</span><span style="color:var(--primary)">৳{{ number_format($order->total_amount) }}</span>
            </div>
        </div>

        {{-- Customer & Shipping --}}
        <div class="card-dark p-4">
            <h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px" class="mb-3">Customer & Shipping</h6>
            <div class="row g-3">
                <div class="col-sm-6">
                    <div class="text-muted small mb-1">Customer</div>
                    <div class="fw-bold">{{ $order->user->name }}</div>
                    <div class="text-muted small">{{ $order->user->email }}</div>
                </div>
                <div class="col-sm-6">
                    <div class="text-muted small mb-1">Contact</div>
                    <div>{{ $order->shipping_name }}</div>
                    <div class="text-muted small">{{ $order->shipping_phone }}</div>
                </div>
                <div class="col-12">
                    <div class="text-muted small mb-1">Delivery Address</div>
                    <div>{{ $order->shipping_address }}</div>
                    <div class="text-muted small"><i class="bi bi-geo-alt me-1"></i>{{ $order->shipping_district }}</div>
                </div>
                @if($order->notes)
                <div class="col-12">
                    <div class="text-muted small mb-1">Notes</div>
                    <div class="small" style="color:#ccc">{{ $order->notes }}</div>
                </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-md-4">
        {{-- Update Status --}}
        <div class="card-dark p-4 mb-4">
            <h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px" class="mb-3">Update Status</h6>
            <form method="POST" action="{{ route('admin.orders.status', $order) }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label">Order Status</label>
                    <select name="status" class="form-select">
                        @foreach(['confirmed','processing','shipped','delivered','cancelled'] as $s)
                        <option value="{{ $s }}" {{ $order->status === $s ? 'selected' : '' }}>{{ \App\Models\Order::STATUS_LABELS[$s] ?? ucfirst($s) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Payment Status</label>
                    <select name="payment_status" class="form-select">
                        @foreach(['unpaid','paid','refunded'] as $ps)
                        <option value="{{ $ps }}" {{ $order->payment_status === $ps ? 'selected' : '' }}>{{ ucfirst($ps) }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-check-circle me-2"></i>Update Order
                </button>
            </form>
        </div>

        {{-- Order Info --}}
        <div class="card-dark p-4">
            <h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px" class="mb-3">Order Info</h6>
            <div class="mb-2">
                <div class="text-muted small">Status</div>
                <span class="badge {{ $statusColors[$order->status] ?? 'bg-secondary' }} mt-1">{{ $order->status_label }}</span>
            </div>
            <div class="mb-2">
                <div class="text-muted small">Payment</div>
                <div class="small mt-1">{{ str_replace('_', ' ', ucfirst($order->payment_method)) }}</div>
                <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : ($order->payment_status === 'refunded' ? 'bg-warning' : 'bg-secondary') }}">{{ ucfirst($order->payment_status) }}</span>
            </div>
            <div class="mb-2">
                <div class="text-muted small">Placed</div>
                <div class="small mt-1">{{ $order->created_at->format('d M Y, h:i A') }}</div>
            </div>
        </div>
    </div>
</div>
@endsection
