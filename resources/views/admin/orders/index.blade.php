@extends('layouts.admin')
@section('title', 'Orders')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 style="font-family:'Bebas Neue';font-size:1.4rem;letter-spacing:1px;margin:0">All Orders</h5>
        <p class="text-muted small mb-0">Manage and track customer orders</p>
    </div>
    @if($pendingCount > 0)
    <span class="badge bg-warning text-dark" style="font-size:.85rem;padding:.5em .9em">
        <i class="bi bi-clock me-1"></i>{{ $pendingCount }} Order Confirmed
    </span>
    @endif
</div>

{{-- Filters --}}
<div class="card-dark p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-4">
            <input type="text" name="search" class="form-control" placeholder="Search order # or customer name..." value="{{ request('search') }}">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                @foreach(['confirmed','processing','shipped','delivered','cancelled'] as $s)
                <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ \App\Models\Order::STATUS_LABELS[$s] ?? ucfirst($s) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-auto d-flex gap-2">
            <button type="submit" class="btn btn-outline-primary">Filter</button>
            <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary">Clear</a>
        </div>
    </form>
</div>

<div class="card-dark">
    <div class="table-responsive">
        <table class="table mb-0">
            <thead>
                <tr>
                    <th>Order #</th>
                    <th>Customer</th>
                    <th>District</th>
                    <th>Items</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orders as $order)
                @php
                $statusColors = ['confirmed'=>'bg-warning','processing'=>'bg-info','shipped'=>'bg-primary','delivered'=>'bg-success','cancelled'=>'bg-danger'];
                @endphp
                <tr>
                    <td><span style="color:var(--gold);font-weight:700;font-size:.85rem">{{ $order->order_number }}</span></td>
                    <td>
                        <div class="small fw-600">{{ $order->user->name }}</div>
                        <div class="text-muted" style="font-size:.75rem">{{ $order->shipping_phone }}</div>
                    </td>
                    <td>
                        <div class="small">{{ $order->shipping_district }}</div>
                        <div class="text-muted" style="font-size:.73rem">Delivery: ৳{{ number_format($order->delivery_charge) }}</div>
                    </td>
                    <td><span class="badge bg-secondary">{{ $order->items->count() }}</span></td>
                    <td><span class="fw-bold" style="color:var(--primary)">৳{{ number_format($order->total_amount) }}</span></td>
                    <td>
                        <div class="text-capitalize small">{{ str_replace('_', ' ', $order->payment_method) }}</div>
                        <span class="badge {{ $order->payment_status === 'paid' ? 'bg-success' : ($order->payment_status === 'refunded' ? 'bg-warning' : 'bg-secondary') }}" style="font-size:.7rem">{{ ucfirst($order->payment_status) }}</span>
                    </td>
                    <td>
                        <span class="badge {{ $statusColors[$order->status] ?? 'bg-secondary' }}">{{ $order->status_label }}</span>
                    </td>
                    <td><span class="text-muted small">{{ $order->created_at->format('d M Y') }}</span></td>
                    <td>
                        <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-eye"></i>
                        </a>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" class="text-center text-muted py-4">No orders found.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($orders->hasPages())
    <div class="p-3 border-top border-secondary">{{ $orders->withQueryString()->links() }}</div>
    @endif
</div>
@endsection
