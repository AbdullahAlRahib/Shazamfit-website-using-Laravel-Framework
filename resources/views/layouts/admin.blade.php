<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin | @yield('title') — Shazam Fit</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Barlow:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #E8000D;
            --dark: #0a0a0a;
            --gold: #FFD700;
            --surface: #111;
            --surface2: #1a1a1a;
            --text: #f0f0f0;
            --muted: #888;
        }
        body { background: #0d0d0d; color: var(--text); font-family: 'Barlow', sans-serif; margin: 0; }
        /* Sidebar */
        .admin-sidebar {
            background: #000;
            height: 100vh;
            border-right: 1px solid #1a1a1a;
            width: 220px;
            position: fixed;
            top: 0; left: 0;
            z-index: 100;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        .sidebar-scroll {
            flex: 1;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
        }
        .sidebar-scroll::-webkit-scrollbar { display: none; }
        .sidebar-scroll { scrollbar-width: none; -ms-overflow-style: none; }
        .sidebar-brand {
            font-family: 'Bebas Neue';
            font-size: 1.4rem;
            color: var(--primary);
            padding: 1.2rem 1.5rem;
            border-bottom: 1px solid #1a1a1a;
            display: block;
            text-decoration: none;
            line-height: 1.2;
        }
        .sidebar-brand span { color: #fff; }
        .sidebar-section {
            padding: .5rem 1rem;
            font-size: .7rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #444;
            font-weight: 700;
            margin-top: .5rem;
        }
        .sidebar .nav-link {
            color: #aaa;
            padding: .55rem 1.5rem;
            font-size: .88rem;
            font-weight: 500;
            transition: all .2s;
            border-left: 3px solid transparent;
            border-radius: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: rgba(232,0,13,.1);
            color: var(--primary);
            border-left-color: var(--primary);
        }
        .sidebar .nav-link i { width: 16px; text-align: center; font-size: 1rem; }
        .sidebar-logout {
            margin-top: auto;
            border-top: 1px solid #1a1a1a;
            padding: .5rem 0 1rem;
        }
        /* Content */
        .admin-content { margin-left: 220px; min-height: 100vh; }
        .admin-topbar {
            background: #000;
            border-bottom: 1px solid #1a1a1a;
            padding: .8rem 1.5rem;
            position: sticky;
            top: 0;
            z-index: 99;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .admin-main { padding: 1.5rem; }
        /* Cards & tables */
        .card-dark { background: var(--surface); border: 1px solid #1a1a1a; border-radius: 8px; }
        .form-control, .form-select {
            background: var(--surface2);
            border: 1px solid #2a2a2a;
            color: var(--text);
        }
        .form-control:focus, .form-select:focus {
            background: var(--surface2);
            color: var(--text);
            border-color: var(--primary);
            box-shadow: 0 0 0 .2rem rgba(232,0,13,.15);
        }
        .form-control::placeholder { color: #555; }
        .form-label { font-weight: 600; font-size: .88rem; color: #ccc; }
        .table { color: var(--text); }
        .table th { color: var(--muted); font-size: .78rem; text-transform: uppercase; border-color: #1a1a1a; font-weight: 600; }
        .table td { border-color: #1a1a1a; vertical-align: middle; }
        .table tr:hover td { background: rgba(255,255,255,.07); color: #fff; }
        .btn-primary { background: var(--primary); border-color: var(--primary); font-weight: 700; }
        .btn-primary:hover { background: #c0000b; border-color: #c0000b; }
        .btn-outline-primary { border-color: var(--primary); color: var(--primary); }
        .btn-outline-primary:hover { background: var(--primary); color: #fff; }
        .alert-success { background: rgba(25,135,84,.15); color: #75b798; border: none; border-left: 3px solid #198754 !important; border-radius: 4px; }
        .alert-danger { background: rgba(220,53,69,.15); color: #ea868f; border: none; border-left: 3px solid var(--primary) !important; border-radius: 4px; }
        .badge.bg-warning { color: #000 !important; }
        .page-link { background: var(--surface); border-color: #333; color: var(--text); }
        .page-link:hover { background: var(--primary); border-color: var(--primary); }
        .active > .page-link { background: var(--primary); border-color: var(--primary); }
        .fw-600 { font-weight: 600; }
        /* Mobile */
        @media (max-width: 768px) {
            .admin-sidebar { width: 100%; min-height: auto; position: relative; }
            .admin-content { margin-left: 0; }
        }
    </style>
</head>
<body>

<aside class="admin-sidebar sidebar">
    <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
        SHAZAM <span>FIT</span>
        <small style="font-size:.7rem;display:block;color:#555;font-family:'Barlow';letter-spacing:0;font-weight:400">Admin Panel</small>
    </a>

    <div class="sidebar-scroll">
    <nav class="nav flex-column" style="padding-top:.5rem">
        <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
    </nav>

    <div class="sidebar-section">Customers</div>
    <nav class="nav flex-column">
        <a class="nav-link {{ request()->routeIs('admin.customers*') ? 'active' : '' }}" href="{{ route('admin.customers.index') }}">
            <i class="bi bi-people"></i> All Customers
        </a>
    </nav>

    <div class="sidebar-section">Analytics</div>
    <nav class="nav flex-column">
        <a class="nav-link {{ request()->routeIs('admin.analytics.sales') ? 'active' : '' }}" href="{{ route('admin.analytics.sales') }}">
            <i class="bi bi-graph-up-arrow"></i> Sales Analytics
        </a>
        <a class="nav-link {{ request()->routeIs('admin.analytics.customers') ? 'active' : '' }}" href="{{ route('admin.analytics.customers') }}">
            <i class="bi bi-star"></i> Customer Analytics
        </a>
        <a class="nav-link {{ request()->routeIs('admin.analytics.delivery') ? 'active' : '' }}" href="{{ route('admin.analytics.delivery') }}">
            <i class="bi bi-truck"></i> Delivery & Operations
        </a>
        <a class="nav-link {{ request()->routeIs('admin.analytics.behavior') ? 'active' : '' }}" href="{{ route('admin.analytics.behavior') }}">
            <i class="bi bi-emoji-smile"></i> Customer Behavior
        </a>
    </nav>

    <div class="sidebar-section">Catalog</div>
    <nav class="nav flex-column">
        <a class="nav-link {{ request()->routeIs('admin.products*') ? 'active' : '' }}" href="{{ route('admin.products.index') }}">
            <i class="bi bi-box-seam"></i> Products
        </a>
        <a class="nav-link {{ request()->routeIs('admin.categories*') ? 'active' : '' }}" href="{{ route('admin.categories.index') }}">
            <i class="bi bi-tags"></i> Categories
        </a>
    </nav>

    <div class="sidebar-section">Orders</div>
    <nav class="nav flex-column">
        <a class="nav-link {{ request()->routeIs('admin.orders*') && !request('status') ? 'active' : '' }}" href="{{ route('admin.orders.index') }}">
            <i class="bi bi-bag"></i> All Orders
            @php $pendingCnt = \App\Models\Order::where('status','confirmed')->count(); @endphp
            @if($pendingCnt > 0)
            <span class="badge bg-danger ms-auto" style="font-size:.65rem">{{ $pendingCnt }}</span>
            @endif
        </a>
        <a class="nav-link {{ request()->routeIs('admin.orders.index') && request('status')=='confirmed' ? 'active' : '' }}" href="{{ route('admin.orders.index', ['status'=>'confirmed']) }}">
            <i class="bi bi-clock"></i> Order Confirmed
        </a>
    </nav>

    <div class="sidebar-section">Marketing</div>
    <nav class="nav flex-column">
        <a class="nav-link {{ request()->routeIs('admin.sales*') ? 'active' : '' }}" href="{{ route('admin.sales.index') }}">
            <i class="bi bi-tags-fill"></i> Sales
        </a>
        <a class="nav-link {{ request()->routeIs('admin.promo-codes*') ? 'active' : '' }}" href="{{ route('admin.promo-codes.index') }}">
            <i class="bi bi-ticket-perforated"></i> Promo Codes
        </a>
        <a class="nav-link {{ request()->routeIs('admin.reviews*') ? 'active' : '' }}" href="{{ route('admin.reviews.index') }}">
            <i class="bi bi-star"></i> Reviews
        </a>
        <a class="nav-link {{ request()->routeIs('admin.wishlist*') ? 'active' : '' }}" href="{{ route('admin.wishlist.index') }}">
            <i class="bi bi-heart"></i> Wishlist
        </a>
        <a class="nav-link {{ request()->routeIs('admin.chat*') ? 'active' : '' }}" href="{{ route('admin.chat.index') }}">
            <i class="bi bi-chat-dots"></i> Chat Support
            @php $liveChatCnt = \App\Models\ChatSession::where('status','live')->where('admin_unread_count','>',0)->count(); @endphp
            @if($liveChatCnt > 0)
            <span class="badge bg-danger ms-auto" style="font-size:.65rem">{{ $liveChatCnt }}</span>
            @endif
        </a>
        <a class="nav-link {{ request()->routeIs('admin.cancellations*') ? 'active' : '' }}" href="{{ route('admin.cancellations.index') }}">
            <i class="bi bi-x-circle"></i> Cancellations
        </a>
    </nav>

    <div class="sidebar-logout">
        <div class="sidebar-section">Account</div>
        <nav class="nav flex-column">
            <a class="nav-link" href="{{ route('home') }}" target="_blank">
                <i class="bi bi-shop"></i> View Store
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="nav-link w-100 text-start" style="background:none;border:none;cursor:pointer;">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </button>
            </form>
        </nav>
    </div>
    </div>
</aside>

<div class="admin-content">
    <div class="admin-topbar">
        <h6 class="mb-0" style="font-family:'Bebas Neue';font-size:1.1rem;letter-spacing:1px">@yield('title')</h6>
        <div class="d-flex align-items-center gap-3">
            <span class="text-muted small"><i class="bi bi-person-circle me-1"></i>{{ Auth::user()->name }}</span>
        </div>
    </div>

    <div class="admin-main">
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                <i class="bi bi-exclamation-circle me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @yield('content')
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>