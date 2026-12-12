<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderCancelRequested;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CancelOrderController extends Controller
{
    public function index()
    {
        $userId = Auth::id();

        $cancellableOrders = Order::where('user_id', $userId)
            ->where('status', 'confirmed')
            ->where('cancel_status', 'none')
            ->latest()
            ->get();

        $requests = Order::where('user_id', $userId)
            ->where('cancel_status', '!=', 'none')
            ->latest('cancel_requested_at')
            ->get();

        return view('account.cancel-orders', compact('cancellableOrders', 'requests'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'order_id' => 'required|exists:orders,id',
            'reason'   => 'required|string|max:1000',
        ]);

        $order = Order::where('id', $data['order_id'])->where('user_id', Auth::id())->firstOrFail();

        if (!$order->isCancellable()) {
            return back()->with('error', 'This order can no longer be cancelled.');
        }

        $order->update([
            'cancel_status'        => 'requested',
            'cancel_reason'        => $data['reason'],
            'cancel_requested_at'  => now(),
        ]);

        User::where('is_admin', true)->get()->each(function ($admin) use ($order) {
            $admin->notify(new OrderCancelRequested($order));
        });

        return redirect()->route('account.cancel-orders')->with('success', 'Your cancellation request has been submitted. We\'ll review it shortly.');
    }
}
