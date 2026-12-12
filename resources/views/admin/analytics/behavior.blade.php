@extends('layouts.admin')
@section('title', 'Customer Behavior')

@section('content')
<div class="mb-4">
    <h5 style="font-family:'Bebas Neue';font-size:1.4rem;letter-spacing:1px;margin:0">⭐ CUSTOMER BEHAVIOR</h5>
    <p class="text-muted small mb-0">Sentiment, wishlist conversion, page interest, and churn risk</p>
</div>

<div class="row g-3 mb-4">
    {{-- REVIEW SENTIMENT --}}
    <div class="col-lg-6">
        <div class="card-dark p-3 h-100">
            <h6 class="mb-3" style="font-family:'Bebas Neue';letter-spacing:1px">REVIEW SENTIMENT SCORE</h6>
            @if($sentiment['total'] > 0)
            <div class="d-flex align-items-center gap-4">
                <canvas id="sentimentChart" width="140" height="140" style="max-width:140px"></canvas>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between small mb-1">
                        <span><span class="dot" style="background:#22c55e"></span> Positive (4-5★)</span>
                        <span class="fw-bold">{{ $sentiment['positive'] }}% ({{ $sentiment['positive_count'] }})</span>
                    </div>
                    <div class="d-flex justify-content-between small mb-1">
                        <span><span class="dot" style="background:#f59e0b"></span> Neutral (3★)</span>
                        <span class="fw-bold">{{ $sentiment['neutral'] }}% ({{ $sentiment['neutral_count'] }})</span>
                    </div>
                    <div class="d-flex justify-content-between small">
                        <span><span class="dot" style="background:#dc2626"></span> Negative (1-2★)</span>
                        <span class="fw-bold">{{ $sentiment['negative'] }}% ({{ $sentiment['negative_count'] }})</span>
                    </div>
                    <div class="text-muted small mt-2">{{ $sentiment['total'] }} total reviews</div>
                </div>
            </div>
            @else
            <p class="text-muted text-center py-4 mb-0">No reviews yet.</p>
            @endif
        </div>
    </div>

    {{-- WISHLIST CONVERSION --}}
    <div class="col-lg-6">
        <div class="card-dark p-3 h-100">
            <h6 class="mb-3" style="font-family:'Bebas Neue';letter-spacing:1px">WISHLIST → PURCHASE CONVERSION</h6>
            <div class="d-flex align-items-baseline gap-2 mb-2">
                <span class="stat-value">{{ $wishlistConversionRate }}%</span>
                <span class="text-muted small">of wishlisted items were later purchased</span>
            </div>
            <div style="background:#1a1a1a;border-radius:6px;height:10px;overflow:hidden;margin-bottom:.75rem">
                <div style="width:{{ $wishlistConversionRate }}%;background:var(--primary);height:100%"></div>
            </div>
            <div class="text-muted small">{{ $convertedCount }} converted out of {{ $totalWishlisted }} total wishlist entries</div>

            <hr class="border-secondary my-3">
            <div class="small fw-600 mb-2">Most Wishlisted Products</div>
            @forelse($topWishlistedProducts as $w)
            <div class="d-flex justify-content-between small py-1 border-bottom" style="border-color:#1a1a1a!important">
                <span>{{ $w->product->name ?? 'Deleted product' }}</span>
                <span class="badge bg-secondary">{{ $w->wishlist_count }}</span>
            </div>
            @empty
            <p class="text-muted small mb-0">No wishlist data yet.</p>
            @endforelse
        </div>
    </div>
</div>

<!-- 
<div class="row g-3">
    {{-- SESSION REPLAY SUMMARY (proxy: most-viewed product pages) --}}
    <div class="col-lg-6">
        <div class="card-dark p-3 h-100">
            <h6 class="mb-1" style="font-family:'Bebas Neue';letter-spacing:1px">SESSION REPLAY SUMMARY</h6>
            <p class="text-muted" style="font-size:.75rem">
                <i class="bi bi-info-circle me-1"></i>Based on recorded page views (most-visited product pages).
                Time-on-page tracking isn't instrumented yet, so this shows visit frequency, not duration.
            </p>
            @forelse($mostViewedProducts as $row)
            <div class="d-flex justify-content-between align-items-center small py-2 border-bottom" style="border-color:#1a1a1a!important">
                <span>{{ $row->product->name }}</span>
                <span class="badge bg-primary">{{ $row->view_count }} views</span>
            </div>
            @empty
            <p class="text-muted small mb-0">No page-view data recorded yet.</p>
            @endforelse
        </div>
    </div>
-->
    {{-- CHURN RISK --}}
    <div class="col-lg-6">
        <div class="card-dark h-100">
            <div class="p-3 border-bottom" style="border-color:#1a1a1a!important">
                <h6 class="mb-0" style="font-family:'Bebas Neue';letter-spacing:1px">CUSTOMER CHURN RISK (90+ DAYS INACTIVE)</h6>
            </div>
            <div class="table-responsive" style="max-height:420px;overflow-y:auto">
                <table class="table mb-0">
                    <thead><tr><th>Customer</th><th>Last Order</th><th>Days Since</th><th>Lifetime Spend</th></tr></thead>
                    <tbody>
                        @forelse($churnRisk as $customer)
                        <tr>
                            <td>
                                <a href="{{ route('admin.customers.show', $customer) }}" class="fw-600">{{ $customer->name }}</a>
                            </td>
                            <td class="text-muted small">{{ \Carbon\Carbon::parse($customer->last_order_at)->format('d M Y') }}</td>
                            <td><span class="badge bg-danger">{{ \Carbon\Carbon::parse($customer->last_order_at)->diffInDays(now()) }}d</span></td>
                            <td style="color:var(--gold)" class="small">৳{{ number_format($customer->total_spent) }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No at-risk customers right now 🎉</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<!--   text-white text-decoration-none small fw-600   -->
<style>
    .dot { display:inline-block; width:8px; height:8px; border-radius:50%; margin-right:5px; }
    .stat-value { font-size: 1.8rem; font-weight: 800; color: #fff; }
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
@if($sentiment['total'] > 0)
new Chart(document.getElementById('sentimentChart'), {
    type: 'doughnut',
    data: {
        labels: ['Positive', 'Neutral', 'Negative'],
        datasets: [{
            data: [{{ $sentiment['positive'] }}, {{ $sentiment['neutral'] }}, {{ $sentiment['negative'] }}],
            backgroundColor: ['#22c55e', '#f59e0b', '#dc2626'],
            borderWidth: 0,
        }]
    },
    options: { plugins: { legend: { display: false } }, cutout: '65%' }
});
@endif
</script>
@endsection
