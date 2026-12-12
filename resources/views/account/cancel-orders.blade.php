@extends('layouts.account')
@section('title', 'Cancel Order')

@section('account-content')
<h6 style="font-family:'Bebas Neue';font-size:1.2rem;letter-spacing:1px;margin:0" class="mb-3">
    <i class="bi bi-x-circle me-2" style="color:var(--primary)"></i>Cancel Order
</h6>

{{-- Request form --}}
<div class="card-dark p-4 mb-4">
    @if($cancellableOrders->isEmpty())
    <div class="text-center py-3">
        <i class="bi bi-inbox" style="font-size:2.2rem;color:#333"></i>
        <p class="mt-2 mb-0" style="color:#999">You have no orders eligible for cancellation right now.</p>
        <p class="small" style="color:#777">Orders that are already delivered, cancelled, or have a pending request can't be cancelled here.</p>
    </div>
    @else
    <form method="POST" action="{{ route('account.cancel-orders.store') }}">
        @csrf
        <div class="mb-3">
            <label class="form-label">Select Order *</label>
            <select name="order_id" class="form-select @error('order_id') is-invalid @enderror" required>
                <option value="">— Choose an order —</option>
                @foreach($cancellableOrders as $order)
                <option value="{{ $order->id }}" {{ old('order_id') == $order->id ? 'selected' : '' }}>
                    {{ $order->order_number }} — ৳{{ number_format($order->total_amount) }} — {{ $order->status_label }} ({{ $order->created_at->format('d M Y') }})
                </option>
                @endforeach
            </select>
            @error('order_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label class="form-label">Reason for Cancellation *</label>
            <textarea name="reason" rows="3" class="form-control @error('reason') is-invalid @enderror" required
                      placeholder="Let us know why you want to cancel this order...">{{ old('reason') }}</textarea>
            @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="p-2 rounded mb-3 small" style="background:rgba(255,193,7,.08);color:#ffc107">
            <i class="bi bi-info-circle me-1"></i>Our team will review your request. If you've already paid, the refund will be processed to the same payment method after approval.
        </div>
        <button type="submit" class="btn btn-primary w-100">
            <i class="bi bi-send me-2"></i>Submit Cancellation Request
        </button>
    </form>
    @endif
</div>

{{-- Request history --}}
@if($requests->count())
<div class="card-dark p-4">
    <h6 class="mb-3" style="font-size:.9rem;color:#ccc">Your Cancellation Requests</h6>
    @php
    $statusStyle = [
        'requested' => ['bg' => 'rgba(255,193,7,.12)', 'color' => '#ffc107', 'label' => 'Pending Review'],
        'approved'  => ['bg' => 'rgba(25,135,84,.12)', 'color' => '#7bc47b', 'label' => 'Approved & Cancelled'],
        'rejected'  => ['bg' => 'rgba(232,0,13,.12)', 'color' => 'var(--primary)', 'label' => 'Not Approved'],
    ];
    @endphp
    @foreach($requests as $order)
    @php $s = $statusStyle[$order->cancel_status] ?? $statusStyle['requested']; @endphp
    <div class="p-3 rounded mb-2" style="background:var(--surface2)">
        <div class="d-flex justify-content-between align-items-start">
            <div>
                <div class="fw-bold small">{{ $order->order_number }}</div>
                <div class="small" style="color:#999">Requested {{ $order->cancel_requested_at?->format('d M Y') }}</div>
            </div>
            <span class="badge" style="background:{{ $s['bg'] }};color:{{ $s['color'] }}">{{ $s['label'] }}</span>
        </div>
        <p class="small mt-2 mb-0" style="color:#bbb"><strong>Reason:</strong> {{ $order->cancel_reason }}</p>
        @if($order->refund_notes)
        <p class="small mb-0 mt-1" style="color:#7bb3e8"><strong>Note from us:</strong> {{ $order->refund_notes }}</p>
        @endif
    </div>
    @endforeach
</div>
@endif
@endsection
