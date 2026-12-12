@extends('layouts.account')
@section('title', 'Order ' . $order->order_number)

@section('account-content')
<div class="d-flex align-items-center gap-3 mb-4">
    <a href="{{ route('orders.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i></a>
    <div>
        <h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px;margin:0">Order Details</h6>
        <p class="text-muted small mb-0" style="color:var(--gold) !important;font-weight:700">{{ $order->order_number }}</p>
    </div>
</div>

    @php
    $statusColors = ['confirmed'=>'bg-warning','processing'=>'bg-info','shipped'=>'bg-primary','delivered'=>'bg-success','cancelled'=>'bg-danger'];
    @endphp

    {{-- Tracking Timeline --}}
    @php
        $steps = ['confirmed' => 'Order Confirmed', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered'];
        $stepKeys = array_keys($steps);
        $currentIndex = array_search($order->status, $stepKeys);
    @endphp
    <div class="card-dark p-4 mb-4">
        @if($order->status === 'cancelled')
        <div class="d-flex align-items-center gap-2 text-danger">
            <i class="bi bi-x-circle-fill fs-4"></i>
            <span class="fw-bold">This order was cancelled.</span>
        </div>
        @else
        <div class="d-flex justify-content-between position-relative" style="padding:0 4px">
            <div class="position-absolute" style="top:14px;left:24px;right:24px;height:2px;background:#2a2a2a;z-index:0"></div>
            <div class="position-absolute" style="top:14px;left:24px;height:2px;background:var(--primary);z-index:0;width:{{ $currentIndex > 0 ? ($currentIndex / (count($stepKeys) - 1)) * 100 : 0 }}%;max-width:calc(100% - 48px)"></div>
            @foreach($steps as $key => $label)
            @php $done = $currentIndex !== false && array_search($key, $stepKeys) <= $currentIndex; @endphp
            <div class="text-center position-relative" style="z-index:1;flex:1">
                <div style="width:28px;height:28px;border-radius:50%;margin:0 auto;display:flex;align-items:center;justify-content:center;background:{{ $done ? 'var(--primary)' : '#2a2a2a' }};color:#fff;font-size:.8rem">
                    <i class="bi {{ $done ? 'bi-check-lg' : 'bi-circle' }}"></i>
                </div>
                <div class="small mt-2 {{ $done ? 'text-white fw-bold' : 'text-muted' }}" style="font-size:.75rem">{{ $label }}</div>
            </div>
            @endforeach
        </div>
        @endif
    </div>

    <div class="row g-4">
        <div class="col-md-8">
            {{-- Items --}}
            <div class="card-dark p-4 mb-4">
                <h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px" class="mb-3">Order Items</h6>
                @php $reviewedProductIds = $order->reviews->pluck('product_id')->all(); @endphp
                @foreach($order->items as $item)
                <div class="d-flex gap-3 align-items-center {{ !$loop->last ? 'mb-3 pb-3 border-bottom border-secondary' : '' }}">
                    <div style="width:55px;height:55px;background:var(--surface2);border-radius:4px;overflow:hidden;flex-shrink:0;display:flex;align-items:center;justify-content:center">
                        @if($item->product && $item->product->image && file_exists(public_path($item->product->image)))
                            <img src="{{ asset($item->product->image) }}" style="width:100%;height:100%;object-fit:cover">
                        @else
                            <i class="bi bi-box text-muted"></i>
                        @endif
                    </div>
                    <div class="flex-grow-1">
                        <div class="fw-bold small">{{ $item->product_name }}</div>
                        <div class="text-muted small">Qty: {{ $item->quantity }} × ৳{{ number_format($item->price) }}</div>
                        @if($order->status === 'delivered' && $item->product)
                            @if(in_array($item->product_id, $reviewedProductIds))
                            <span class="badge mt-1" style="background:#2a2a2a;color:#7bc47b;font-size:.68rem"><i class="bi bi-check-circle me-1"></i>Reviewed</span>
                            @else
                            <a href="{{ route('account.reviews.create', ['order_id' => $order->id, 'product_id' => $item->product_id]) }}" class="btn btn-outline-primary btn-sm mt-1" style="font-size:.72rem;padding:.2rem .6rem">
                                <i class="bi bi-star me-1"></i>Rate &amp; Review
                            </a>
                            @endif
                        @endif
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
                    <span>Delivery Charge</span><span>৳{{ number_format($order->delivery_charge) }}</span>
                </div>
                <div class="d-flex justify-content-between fw-bold fs-5">
                    <span>Total</span><span class="price-tag">৳{{ number_format($order->total_amount) }}</span>
                </div>
            </div>

            {{-- Shipping --}}
            <div class="card-dark p-4">
                <h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px" class="mb-3">Shipping Information</h6>
                <p class="mb-1"><strong>{{ $order->shipping_name }}</strong></p>
                <p class="text-muted small mb-1"><i class="bi bi-telephone me-2"></i>{{ $order->shipping_phone }}</p>
                <p class="text-muted small mb-1"><i class="bi bi-geo-alt me-2"></i>{{ $order->shipping_address }}</p>
                <p class="text-muted small mb-0"><i class="bi bi-map me-2"></i>{{ $order->shipping_district }}</p>
                @if($order->notes)
                <hr class="border-secondary">
                <p class="text-muted small mb-0"><i class="bi bi-sticky me-2"></i>{{ $order->notes }}</p>
                @endif
            </div>
        </div>

        <div class="col-md-4">
            {{-- Status --}}
            <div class="card-dark p-4 mb-4">
                <h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px" class="mb-3">Order Status</h6>
                <div class="mb-2">
                    <span class="badge {{ $statusColors[$order->status] ?? 'bg-secondary' }} me-2" style="font-size:.85rem;padding:.4em .7em">{{ $order->status_label }}</span>
                </div>
                <div class="text-muted small mb-3">
                    <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : ($order->payment_status === 'refunded' ? 'bg-warning' : 'bg-secondary') }}" style="font-size:.8rem">
                        Payment: {{ ucfirst($order->payment_status) }}
                    </span>
                </div>
                <div class="text-muted small">
                    <i class="bi bi-credit-card me-2"></i>{{ str_replace('_', ' ', ucfirst($order->payment_method)) }}
                </div>
                <div class="text-muted small mt-1">
                    <i class="bi bi-calendar me-2"></i>{{ $order->created_at->format('d M Y, h:i A') }}
                </div>
            </div>

            @if(!in_array($order->status, ['delivered', 'cancelled']))
            <a href="{{ route('account.cancel-orders') }}" class="btn btn-outline-danger btn-sm w-100 mb-4">
                <i class="bi bi-x-circle me-2"></i>Cancel This Order
            </a>
            @endif

            {{-- Delivery info --}}
            <div class="card-dark p-4" style="background:rgba(255,193,7,.05);border-color:rgba(255,193,7,.15)">
                <h6 style="font-family:'Bebas Neue';font-size:1.1rem;letter-spacing:1px;color:var(--gold)" class="mb-2">Delivery Info</h6>
                <p class="text-muted small mb-1"><i class="bi bi-geo me-2"></i>{{ $order->shipping_district }}</p>
                <p class="mb-0" style="color:#ffc107;font-size:.9rem;font-weight:700"><i class="bi bi-truck me-2"></i>Charge: ৳{{ number_format($order->delivery_charge) }}</p>
            </div>
        </div>
    </div>
@endsection
