<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Sale;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PromoCode;
use App\Models\UserAddress;
use App\Services\RewardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except([
            'paymentSuccess', 'paymentFail', 'paymentCancel', 'paymentIPN', 'paymentResult'
        ]);
    }

    public function checkout(Request $request)
    {
        $cartItems = Cart::where('user_id', Auth::id())->with('product')->get();
        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty!');
        }
        // Apply sale discounts if any active sales
        $activeSales = Sale::active()->with('products')->get();
        $subtotal = $cartItems->sum(function ($i) use ($activeSales) {
            $price = $i->product->effective_price;
            foreach ($activeSales as $sale) {
                if ($sale->products->contains($i->product_id)) {
                    $discounted = $sale->getDiscountedPrice($price);
                    if ($discounted < $price) $price = $discounted;
                }
            }
            return $price * $i->quantity;
        });

        // Attach sale price to each item for checkout view
        foreach ($cartItems as $item) {
            $price = $item->product->effective_price;
            foreach ($activeSales as $sale) {
                if ($sale->products->contains($item->product_id)) {
                    $discounted = $sale->getDiscountedPrice($price);
                    if ($discounted < $price) $price = $discounted;
                }
            }
            $item->sale_price     = $price;
            $item->original_price = $item->product->effective_price;
            $item->has_discount   = $price < $item->product->effective_price;
        }
        $addresses = Auth::user()->addresses()->orderByDesc('is_default')->get();
        $districts = $this->getDistricts();

        [$couponCode, $discount] = $this->resolveCoupon($request, $subtotal);
        [$redeemPoints, $rewardDiscount] = $this->resolveRewardRedemption($request, $subtotal - $discount);

        return view('orders.checkout', compact('cartItems', 'subtotal', 'addresses', 'districts', 'couponCode', 'discount', 'redeemPoints', 'rewardDiscount'));
    }

    public function placeOrder(Request $request)
    {
        $request->validate([
            'shipping_name'     => 'required|string|max:255',
            'shipping_phone'    => 'required|string|max:20',
            'shipping_address'  => 'required|string',
            'shipping_district' => 'required|string',
            'payment_method'    => 'required|in:cod,bkash,rocket,credit_card',
            'is_gift'           => 'nullable|in:0,1',
            'notes'             => 'nullable|string|max:500',
        ]);

        $isGift = $request->input('is_gift', 0) == 1;
        if ($isGift && $request->payment_method === 'cod') {
            return back()->withInput()->with('error', 'Cash on Delivery is not available for gift addresses. Please choose an online payment method.');
        }

        $cartItems = Cart::where('user_id', Auth::id())->with('product')->get();
        if ($cartItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Cart is empty!');
        }

        DB::beginTransaction();
        try {
            $activeSales = Sale::active()->with('products')->get();
            $subtotal = $cartItems->sum(function ($i) use ($activeSales) {
                $price = $i->product->effective_price;
                foreach ($activeSales as $sale) {
                    if ($sale->products->contains($i->product_id)) {
                        $discounted = $sale->getDiscountedPrice($price);
                        if ($discounted < $price) $price = $discounted;
                    }
                }
                return $price * $i->quantity;
            });
            $deliveryCharge = Order::getDeliveryCharge($request->shipping_district);

            [$couponCode, $discount] = $this->resolveCoupon($request, $subtotal);
            [$redeemPoints, $rewardDiscount] = $this->resolveRewardRedemption($request, $subtotal - $discount);
            $total = ($subtotal - $discount - $rewardDiscount) + $deliveryCharge;

            $order = Order::create([
                'user_id'                 => Auth::id(),
                'order_number'            => 'SZF-' . strtoupper(uniqid()),
                'total_amount'            => $total,
                'coupon_code'             => $couponCode,
                'discount_amount'         => $discount,
                'reward_points_redeemed'  => $redeemPoints,
                'reward_discount_amount'  => $rewardDiscount,
                'delivery_charge'         => $deliveryCharge,
                'payment_method'    => $request->payment_method,
                'payment_status'    => 'unpaid',
                'is_gift'           => $isGift,
                'shipping_name'     => $request->shipping_name,
                'shipping_phone'    => $request->shipping_phone,
                'shipping_address'  => $request->shipping_address,
                'shipping_district' => $request->shipping_district,
                'notes'             => $request->notes,
            ]);

            foreach ($cartItems as $item) {
                OrderItem::create([
                    'order_id'     => $order->id,
                    'product_id'   => $item->product_id,
                    'product_name' => $item->product->name,
                    'quantity'     => $item->quantity,
                    'price'        => $item->sale_price ?? $item->product->effective_price,
                ]);
                $item->product->decrement('stock', $item->quantity);
            }

            Cart::where('user_id', Auth::id())->delete();

            if ($couponCode) {
                PromoCode::whereRaw('UPPER(code) = ?', [strtoupper($couponCode)])->first()?->incrementUsage();
                $request->session()->forget('coupon_code');
            }

            if ($redeemPoints > 0) {
                app(RewardService::class)->redeem(Auth::user(), $redeemPoints, $rewardDiscount, $order);
                $request->session()->forget('redeem_points');
            }

            DB::commit();

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Order placement failed: ' . $e->getMessage());
            return back()->with('error', 'Something went wrong. Please try again.');
        }

        if ($request->payment_method === 'cod') {
            return redirect()->route('orders.show', $order)
                ->with('success', 'Order placed! Your order number is ' . $order->order_number);
        }

        return $this->initiateSSLCommerz($order);
    }

    // ─────────────────────────────────────────────────────────────
    // SSLCommerz Payment Initiation
    // ─────────────────────────────────────────────────────────────
    private function initiateSSLCommerz(Order $order)
    {
        $storeId       = config('sslcommerz.store_id');
        $storePassword = config('sslcommerz.store_password');
        $sandboxMode   = config('sslcommerz.sandbox', true);

        $baseUrl = $sandboxMode
            ? 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php';

        $user   = Auth::user();
        $appUrl = config('app.url');

        $postData = [
            'store_id'         => $storeId,
            'store_passwd'     => $storePassword,
            'total_amount'     => $order->total_amount,
            'currency'         => 'BDT',
            'tran_id'          => $order->order_number,
            'success_url'      => rtrim($appUrl, '/') . '/payment/success',
            'fail_url'         => rtrim($appUrl, '/') . '/payment/fail',
            'cancel_url'       => rtrim($appUrl, '/') . '/payment/cancel',
            'ipn_url'          => rtrim($appUrl, '/') . '/payment/ipn',
            'cus_name'         => $order->shipping_name,
            'cus_email'        => $user->email,
            'cus_add1'         => $order->shipping_address,
            'cus_city'         => $order->shipping_district,
            'cus_state'        => $order->shipping_district,
            'cus_postcode'     => '1000',
            'cus_country'      => 'Bangladesh',
            'cus_phone'        => $order->shipping_phone,
            'ship_name'        => $order->shipping_name,
            'ship_add1'        => $order->shipping_address,
            'ship_city'        => $order->shipping_district,
            'ship_state'       => $order->shipping_district,
            'ship_postcode'    => '1000',
            'ship_country'     => 'Bangladesh',
            'shipping_method'  => 'Courier',
            'num_of_item'      => $order->items()->count(),
            'product_name'     => 'Shazam Fit Supplements',
            'product_category' => 'Fitness Supplements',
            'product_profile'  => 'physical-goods',
        ];

        $methodMap = [
            'bkash'       => 'mobile_banking',
            'rocket'      => 'mobile_banking',
            'credit_card' => 'card',
        ];
        if (isset($methodMap[$order->payment_method])) {
            $postData['payment_option'] = $methodMap[$order->payment_method];
        }

        try {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $baseUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            $response = curl_exec($ch);
            curl_close($ch);

            $result = json_decode($response, true);

            if (isset($result['status']) && $result['status'] === 'SUCCESS') {
                $order->update(['ssl_session_id' => $result['sessionkey'] ?? null]);
                return redirect()->away($result['GatewayPageURL']);
            }

            Log::error('SSLCommerz init failed', ['result' => $result]);
            $order->update(['status' => 'cancelled', 'payment_status' => 'unpaid']);
            return redirect()->route('orders.show', $order)
                ->with('error', 'Payment gateway error. Order: ' . $order->order_number);

        } catch (\Exception $e) {
            Log::error('SSLCommerz curl exception: ' . $e->getMessage());
            return redirect()->route('orders.show', $order)
                ->with('error', 'Could not connect to payment gateway.');
        }
    }

    // ─────────────────────────────────────────────────────────────
    // SSLCommerz Callbacks — NO auth middleware
    // ─────────────────────────────────────────────────────────────

    public function paymentSuccess(Request $request)
    {
        $tranId = $request->input('tran_id');
        $order  = Order::where('order_number', $tranId)->first();

        if (!$order) {
            return $this->paymentPage('error', 'Order not found.', null);
        }

        $order->update([
            'payment_status' => 'paid',
            'transaction_id' => $request->input('bank_tran_id') ?? $tranId,
        ]);

        // Auto-login the user so session is restored after payment
        Auth::loginUsingId($order->user_id);

        return $this->paymentPage('success', 'Payment Successful! Order ' . $order->order_number . ' confirmed.', $order);
    }

    public function paymentFail(Request $request)
    {
        $tranId = $request->input('tran_id');
        $order  = Order::where('order_number', $tranId)->first();

        if ($order) {
            $order->update(['payment_status' => 'unpaid', 'status' => 'cancelled']);
            Auth::loginUsingId($order->user_id);
        }

        return $this->paymentPage('error', 'Payment failed. Please try again.', $order);
    }

    public function paymentCancel(Request $request)
    {
        $tranId = $request->input('tran_id');
        $order  = Order::where('order_number', $tranId)->first();

        if ($order) {
            $order->update(['payment_status' => 'unpaid', 'status' => 'cancelled']);
            Auth::loginUsingId($order->user_id);
        }

        return $this->paymentPage('warning', 'Payment was cancelled.', $order);
    }

    public function paymentIPN(Request $request)
    {
        $tranId = $request->input('tran_id');
        $order  = Order::where('order_number', $tranId)->first();

        if (!$order) return response('Order not found', 404);

        if ($request->input('status') === 'VALID') {
            $order->update([
                'payment_status' => 'paid',
                'transaction_id' => $request->input('bank_tran_id'),
            ]);
        }

        return response('IPN received', 200);
    }

    // ─────────────────────────────────────────────────────────────
    // Payment result page — no session needed
    // ─────────────────────────────────────────────────────────────
    public function paymentResult(Order $order)
    {
        $order->load('items');
        $isPaid = $order->payment_status === 'paid';
        $appUrl = config('app.url');

        $color = $isPaid ? '#28a745' : '#dc3545';
        $icon  = $isPaid ? '✅' : '❌';
        $title = $isPaid ? 'Payment Successful!' : 'Payment Failed';
        $msg   = $isPaid
            ? 'Your order has been confirmed and is being processed.'
            : 'Your order was cancelled. Please try again.';

        $itemsHtml = '';
        foreach ($order->items as $item) {
            $itemsHtml .= "<div class='item-row'><span>{$item->product_name} x{$item->quantity}</span><span>৳" . number_format($item->price * $item->quantity) . "</span></div>";
        }

        $homeUrl   = rtrim($appUrl, '/');
        $ordersUrl = rtrim($appUrl, '/') . '/orders';

        return response("
<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <title>Payment Result - Shazam Fit</title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:Arial,sans-serif;background:#111;color:#fff;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px}
        .box{background:#1a1a1a;border:1px solid #333;border-radius:12px;padding:36px;max-width:520px;width:100%;text-align:center}
        .icon{font-size:3.5rem;margin-bottom:14px}
        h1{color:{$color};font-size:1.6rem;margin-bottom:8px}
        .msg{color:#aaa;font-size:.93rem;margin-bottom:20px}
        .order-num{background:#222;border-radius:8px;padding:10px 16px;display:inline-block;font-size:1rem;margin-bottom:18px}
        hr{border:none;border-top:1px solid #333;margin:16px 0}
        .item-row{display:flex;justify-content:space-between;padding:5px 0;font-size:.88rem;color:#bbb}
        .total-row{display:flex;justify-content:space-between;padding:8px 0;font-weight:bold;font-size:1rem}
        .total-row span:last-child{color:#E8000D}
        .btns{display:flex;flex-direction:column;gap:10px;margin-top:22px}
        .btn{padding:12px;border-radius:8px;text-decoration:none;font-weight:bold;font-size:.95rem}
        .btn-red{background:#E8000D;color:#fff}
        .btn-outline{background:transparent;border:1px solid #555;color:#ccc}
    </style>
</head>
<body>
<div class='box'>
    <div class='icon'>{$icon}</div>
    <h1>{$title}</h1>
    <p class='msg'>{$msg}</p>
    <div class='order-num'>Order: <strong>{$order->order_number}</strong></div>
    <hr>
    {$itemsHtml}
    <hr>
    <div class='item-row'><span>Delivery Charge</span><span>৳" . number_format($order->delivery_charge) . "</span></div>
    <div class='total-row'><span>Total Paid</span><span>৳" . number_format($order->total_amount) . "</span></div>
    <div class='btns'>
        <a href='{$homeUrl}' class='btn btn-red'>Back to Home</a>
        <a href='{$ordersUrl}' class='btn btn-outline'>My Orders</a>
    </div>
</div>
</body>
</html>
        ");
    }

    // ─────────────────────────────────────────────────────────────
    // Payment loading page — redirects to result
    // ─────────────────────────────────────────────────────────────
    private function paymentPage(string $type, string $message, ?Order $order)
    {
        $appUrl   = config('app.url');
        $redirect = $order
            ? rtrim($appUrl, '/') . '/orders/' . $order->id
            : rtrim($appUrl, '/');

        $color = $type === 'success' ? '#28a745' : ($type === 'warning' ? '#ffc107' : '#dc3545');
        $icon  = $type === 'success' ? '✅' : ($type === 'warning' ? '⚠️' : '❌');
        $h1    = $type === 'success' ? 'Payment Successful!' : ($type === 'warning' ? 'Payment Cancelled' : 'Payment Failed');

        return response("
<!DOCTYPE html>
<html>
<head>
    <meta charset='utf-8'>
    <title>Payment Result - Shazam Fit</title>
    <meta http-equiv='refresh' content='3;url={$redirect}'>
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:Arial,sans-serif;background:#111;color:#fff;display:flex;align-items:center;justify-content:center;min-height:100vh}
        .box{text-align:center;padding:40px;background:#1a1a1a;border-radius:12px;border:1px solid #333;max-width:460px;width:90%}
        .icon{font-size:3.5rem;margin-bottom:14px}
        h1{color:{$color};font-size:1.5rem;margin-bottom:10px}
        p{color:#aaa;font-size:.9rem;margin-bottom:8px}
        .spinner{width:28px;height:28px;border:3px solid #333;border-top:3px solid #E8000D;border-radius:50%;animation:spin 1s linear infinite;margin:18px auto 0}
        @keyframes spin{to{transform:rotate(360deg)}}
        .btn{display:inline-block;margin-top:16px;padding:10px 24px;background:#E8000D;color:#fff;text-decoration:none;border-radius:6px;font-weight:bold;font-size:.9rem}
    </style>
</head>
<body>
<div class='box'>
    <div class='icon'>{$icon}</div>
    <h1>{$h1}</h1>
    <p>{$message}</p>
    " . ($order ? "<p style='margin-top:8px'>Order: <strong style='color:#fff'>{$order->order_number}</strong></p>" : '') . "
    <div class='spinner'></div>
    <p style='margin-top:14px;font-size:.8rem;color:#555'>Redirecting in 3 seconds...</p>
    <a href='{$redirect}' class='btn'>Go Now</a>
</div>
</body>
</html>
        ");
    }

    // ─────────────────────────────────────────────────────────────
    // Standard order views
    // ─────────────────────────────────────────────────────────────

    public function index()
    {
        $orders = Order::where('user_id', Auth::id())
            ->with('items')
            ->latest()
            ->paginate(10);
        return view('orders.index', compact('orders'));
    }

    public function show(Order $order)
    {
        if ($order->user_id !== Auth::id() && !Auth::user()->is_admin) {
            abort(403);
        }
        $order->load('items.product', 'reviews');
        return view('orders.show', compact('order'));
    }

    /**
     * Re-validates any coupon stored in the session against the current subtotal.
     * Returns [couponCode|null, discountAmount].
     */
    private function resolveCoupon(Request $request, float $subtotal): array
    {
        $code = $request->session()->get('coupon_code');
        if (!$code) {
            return [null, 0];
        }

        $promo = PromoCode::whereRaw('UPPER(code) = ?', [strtoupper($code)])->first();
        if (!$promo || !$promo->validateFor($subtotal)['valid']) {
            $request->session()->forget('coupon_code');
            return [null, 0];
        }

        return [$promo->code, $promo->calculateDiscount($subtotal)];
    }

    /**
     * Re-validates any reward-point redemption stored in the session against the current
     * order amount (after coupon discount). Returns [pointsToRedeem, discountAmount].
     */
    private function resolveRewardRedemption(Request $request, float $amountAfterCoupon): array
    {
        $requestedPoints = (int) $request->session()->get('redeem_points', 0);
        if ($requestedPoints <= 0 || !Auth::check()) {
            return [0, 0];
        }

        $result = app(RewardService::class)->calculateRedemption(Auth::user(), $requestedPoints, $amountAfterCoupon);

        if ($result['points'] <= 0) {
            $request->session()->forget('redeem_points');
            return [0, 0];
        }

        // Keep session in sync in case the amount had to be capped
        $request->session()->put('redeem_points', $result['points']);

        return [$result['points'], $result['discount']];
    }

    private function getDistricts(): array
    {
        return [
            'Dhaka', 'Faridpur', 'Gazipur', 'Gopalganj', 'Kishoreganj',
            'Madaripur', 'Manikganj', 'Munshiganj', 'Narayanganj', 'Narsingdi',
            'Rajbari', 'Shariatpur', 'Tangail',
            'Mymensingh', 'Jamalpur', 'Netrokona', 'Sherpur',
            'Chittagong', 'Bandarban', 'Brahmanbaria', 'Chandpur', 'Comilla',
            "Cox's Bazar", 'Feni', 'Khagrachhari', 'Lakshmipur', 'Noakhali', 'Rangamati',
            'Sylhet', 'Habiganj', 'Moulvibazar', 'Sunamganj',
            'Rajshahi', 'Bogra', 'Chapainawabganj', 'Joypurhat', 'Naogaon',
            'Natore', 'Pabna', 'Sirajganj',
            'Rangpur', 'Dinajpur', 'Gaibandha', 'Kurigram', 'Lalmonirhat',
            'Nilphamari', 'Panchagarh', 'Thakurgaon',
            'Khulna', 'Bagerhat', 'Chuadanga', 'Jessore', 'Jhenaidah',
            'Kushtia', 'Magura', 'Meherpur', 'Narail', 'Satkhira',
            'Barisal', 'Barguna', 'Bhola', 'Jhalokati', 'Patuakhali', 'Pirojpur',
        ];
    }
}
