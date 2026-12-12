<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Notifications\OrderStatusUpdated;
use App\Services\RewardService;
use Illuminate\Http\Request;

class AdminOrderController extends Controller
{
    public function index(Request $request)
    {
        $query = Order::with('user')->latest();

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('order_number', 'like', '%' . $request->search . '%')
                  ->orWhereHas('user', fn($u) => $u->where('name', 'like', '%' . $request->search . '%'));
            });
        }

        $orders = $query->paginate(15)->withQueryString();
        $pendingCount = Order::where('status', 'confirmed')->count();

        return view('admin.orders.index', compact('orders', 'pendingCount'));
    }

    public function show(Order $order)
    {
        $order->load('items.product', 'user');
        return view('admin.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status'         => 'required|in:confirmed,processing,shipped,delivered,cancelled',
            'payment_status' => 'required|in:unpaid,paid,refunded',
        ]);

        $statusChanged = $order->status !== $request->status;

        $order->update([
            'status'         => $request->status,
            'payment_status' => $request->payment_status,
        ]);

        if ($statusChanged) {
            $order->user->notify(new OrderStatusUpdated($order));

            if ($request->status === 'delivered') {
                app(RewardService::class)->awardForDeliveredOrder($order->fresh());
            }
        }

        return back()->with('success', 'Order status updated!');
    }
}
