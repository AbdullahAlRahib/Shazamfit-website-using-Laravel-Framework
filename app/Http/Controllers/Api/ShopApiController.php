<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PromoCode;
use App\Models\User;
use App\Notifications\OrderCancelRequested;
use App\Services\RewardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Cart, checkout, orders and payment for the mobile app. */
class ShopApiController extends Controller
{
    use ApiHelpers;

    // ------------------------------------------------------------------ cart

    private function cartItems(Request $r)
    {
        $items = Cart::where('user_id', $r->user()->id)->with('product.category')->get();

        // Products removed or hidden by the admin disappear from the cart.
        $gone = $items->filter(fn ($i) => ! $i->product || ! $i->product->is_active);
        if ($gone->isNotEmpty()) {
            Cart::whereIn('id', $gone->pluck('id'))->delete();
        }

        return $items->reject(fn ($i) => ! $i->product || ! $i->product->is_active)->values();
    }

    private function cartData(Request $r): array
    {
        $items = $this->cartItems($r);
        $wish  = $this->wishlistIds();

        $rows = $items->map(function ($i) use ($wish) {
            $p = $this->productData($i->product, $wish);

            return [
                'id'         => $i->id,
                'quantity'   => $i->quantity,
                'product'    => $p,
                'line_total' => round($p['final_price'] * $i->quantity, 2),
            ];
        })->values();

        return [
            'items'    => $rows,
            'subtotal' => round($rows->sum('line_total'), 2),
            'count'    => (int) $items->sum('quantity'),
        ];
    }

    public function cart(Request $r): JsonResponse
    {
        return response()->json($this->cartData($r));
    }

    public function cartAdd(Request $r): JsonResponse
    {
        $r->validate([
            'product_id' => ['required', 'exists:products,id'],
            'quantity'   => ['required', 'integer', 'min:1'],
        ]);

        $p = Product::where('is_active', true)->find($r->product_id);
        if (! $p) {
            return response()->json(['message' => 'This product is not available.'], 422);
        }

        $uid  = $r->user()->id;
        $cart = Cart::where('user_id', $uid)->where('product_id', $p->id)->first();
        $qty  = ($cart?->quantity ?? 0) + (int) $r->quantity;

        if ($p->stock < $qty) {
            return response()->json(['message' => 'Not enough stock!'], 422);
        }

        $cart
            ? $cart->update(['quantity' => $qty])
            : Cart::create(['user_id' => $uid, 'product_id' => $p->id, 'quantity' => $qty]);

        return response()->json(['message' => $p->name . ' added to cart!'] + $this->cartData($r));
    }

    public function cartUpdate(Request $r, $id): JsonResponse
    {
        $r->validate(['quantity' => ['required', 'integer', 'min:1']]);

        $item = Cart::where('user_id', $r->user()->id)->with('product')->findOrFail($id);

        if (! $item->product || $item->product->stock < $r->quantity) {
            return response()->json(['message' => 'Not enough stock available!'], 422);
        }

        $item->update(['quantity' => $r->quantity]);

        return response()->json($this->cartData($r));
    }

    public function cartRemove(Request $r, $id): JsonResponse
    {
        Cart::where('user_id', $r->user()->id)->findOrFail($id)->delete();

        return response()->json($this->cartData($r));
    }

    public function cartClear(Request $r): JsonResponse
    {
        Cart::where('user_id', $r->user()->id)->delete();

        return response()->json($this->cartData($r));
    }

    // -------------------------------------------------------------- checkout

    /** Totals with coupon + reward points + delivery. Nothing is stored in a session. */
    private function calculate(Request $r, RewardService $rewards): array
    {
        $cart     = $this->cartData($r);
        $subtotal = $cart['subtotal'];

        $couponCode = null;
        $discount = 0.0;
        $couponMessage = null;
        $couponError = null;

        if (filled($r->coupon_code)) {
            $promo = PromoCode::whereRaw('UPPER(code) = ?', [strtoupper(trim($r->coupon_code))])->first();
            if (! $promo) {
                $couponError = 'Invalid promo code.';
            } else {
                $v = $promo->validateFor($subtotal);
                if ($v['valid']) {
                    $couponCode    = $promo->code;
                    $discount      = $promo->calculateDiscount($subtotal);
                    $couponMessage = $v['message'];
                } else {
                    $couponError = $v['message'];
                }
            }
        }

        $points = 0;
        $rewardDiscount = 0.0;
        $rewardError = null;

        if ((int) $r->redeem_points > 0) {
            if ($r->user()->reward_points_balance < RewardService::REDEEM_BLOCK_POINTS) {
                $rewardError = 'You need at least ' . number_format(RewardService::REDEEM_BLOCK_POINTS) . ' points to redeem.';
            } else {
                $res = $rewards->calculateRedemption($r->user(), (int) $r->redeem_points, max(0, $subtotal - $discount));
                if ($res['points'] <= 0) {
                    $rewardError = 'Enter points in multiples of ' . number_format(RewardService::REDEEM_BLOCK_POINTS) . '.';
                } else {
                    $points         = $res['points'];
                    $rewardDiscount = (float) $res['discount'];
                }
            }
        }

        $district = $r->input('district', $r->input('shipping_district'));
        $delivery = filled($district) ? Order::getDeliveryCharge($district) : 0;
        $total    = round(max(0, $subtotal - $discount - $rewardDiscount) + $delivery, 2);

        return [
            'items'           => $cart['items'],
            'count'           => $cart['count'],
            'subtotal'        => $subtotal,
            'coupon_code'     => $couponCode,
            'discount'        => $discount,
            'coupon_message'  => $couponMessage,
            'coupon_error'    => $couponError,
            'points'          => $points,
            'reward_discount' => $rewardDiscount,
            'reward_error'    => $rewardError,
            'delivery'        => $delivery,
            'total'           => $total,
        ];
    }

    public function summary(Request $r, RewardService $rewards): JsonResponse
    {
        return response()->json($this->calculate($r, $rewards));
    }

    public function checkoutInfo(Request $r): JsonResponse
    {
        $user = $r->user();

        return response()->json([
            'name'            => $user->name,
            'phone'           => $user->phone,
            'addresses'       => $user->addresses()->orderByDesc('is_default')->get()->map(fn ($a) => [
                'id' => $a->id, 'type' => $a->type, 'label' => $a->label,
                'address_details' => $a->address_details, 'district' => $a->district, 'is_default' => $a->is_default,
            ])->values(),
            'districts'       => $this->districts(),
            'delivery_inside' => Order::DELIVERY_INSIDE_DHAKA,
            'delivery_outside' => Order::DELIVERY_OUTSIDE_DHAKA,
            'reward_balance'  => (int) $user->reward_points_balance,
            'redeem_block'    => RewardService::REDEEM_BLOCK_POINTS,
            'redeem_value'    => RewardService::REDEEM_BLOCK_VALUE,
        ]);
    }

    public function placeOrder(Request $r, RewardService $rewards): JsonResponse
    {
        $r->validate([
            'shipping_name'     => ['required', 'string', 'max:255'],
            'shipping_phone'    => ['required', 'string', 'max:20'],
            'shipping_address'  => ['required', 'string'],
            'shipping_district' => ['required', 'string'],
            'payment_method'    => ['required', 'in:cod,bkash,rocket,credit_card'],
            'is_gift'           => ['nullable', 'boolean'],
            'notes'             => ['nullable', 'string', 'max:500'],
        ]);

        $isGift = $r->boolean('is_gift');
        if ($isGift && $r->payment_method === 'cod') {
            return response()->json(['message' => 'Cash on Delivery is not available for gift addresses. Please choose an online payment method.'], 422);
        }

        $c = $this->calculate($r, $rewards);

        if ($c['items']->isEmpty()) {
            return response()->json(['message' => 'Your cart is empty!'], 422);
        }
        foreach ($c['items'] as $row) {
            if ($row['product']['stock'] < $row['quantity']) {
                return response()->json(['message' => 'Not enough stock for ' . $row['product']['name'] . '.'], 422);
            }
        }

        $user = $r->user();

        DB::beginTransaction();
        try {
            $order = Order::create([
                'user_id'                => $user->id,
                'order_number'           => 'SZF-' . strtoupper(uniqid()),
                'total_amount'           => $c['total'],
                'coupon_code'            => $c['coupon_code'],
                'discount_amount'        => $c['discount'],
                'reward_points_redeemed' => $c['points'],
                'reward_discount_amount' => $c['reward_discount'],
                'delivery_charge'        => $c['delivery'],
                'payment_method'         => $r->payment_method,
                'payment_status'         => 'unpaid',
                'is_gift'                => $isGift,
                'shipping_name'          => $r->shipping_name,
                'shipping_phone'         => $r->shipping_phone,
                'shipping_address'       => $r->shipping_address,
                'shipping_district'      => $r->shipping_district,
                'notes'                  => $r->notes,
            ]);

            foreach ($c['items'] as $row) {
                OrderItem::create([
                    'order_id'     => $order->id,
                    'product_id'   => $row['product']['id'],
                    'product_name' => $row['product']['name'],
                    'quantity'     => $row['quantity'],
                    'price'        => $row['product']['final_price'],
                ]);
                Product::where('id', $row['product']['id'])->decrement('stock', $row['quantity']);
            }

            Cart::where('user_id', $user->id)->delete();

            if ($c['coupon_code']) {
                PromoCode::whereRaw('UPPER(code) = ?', [strtoupper($c['coupon_code'])])->first()?->incrementUsage();
            }
            if ($c['points'] > 0) {
                $rewards->redeem($user, $c['points'], $c['reward_discount'], $order);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('API order placement failed: ' . $e->getMessage());

            return response()->json(['message' => 'Something went wrong. Please try again.'], 500);
        }

        if ($order->payment_method === 'cod') {
            return response()->json(['order' => $this->orderBrief($order->load('items.product')), 'payment_url' => null], 201);
        }

        $url = $this->startPayment($order, $user);

        if (! $url) {
            foreach ($order->items as $it) {
                Product::where('id', $it->product_id)->increment('stock', $it->quantity);
            }
            $order->update(['status' => 'cancelled']);

            return response()->json(['message' => 'Payment gateway error. Please try again.'], 502);
        }

        return response()->json(['order' => $this->orderBrief($order->load('items.product')), 'payment_url' => $url], 201);
    }

    private function sslBase(): string
    {
        return config('sslcommerz.sandbox', true) ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    private function startPayment(Order $order, User $user): ?string
    {
        $app = rtrim(config('app.url'), '/');

        $post = [
            'store_id'         => config('sslcommerz.store_id'),
            'store_passwd'     => config('sslcommerz.store_password'),
            'total_amount'     => $order->total_amount,
            'currency'         => 'BDT',
            'tran_id'          => $order->order_number,
            'success_url'      => $app . '/payment/success',
            'fail_url'         => $app . '/payment/fail',
            'cancel_url'       => $app . '/payment/cancel',
            'ipn_url'          => $app . '/payment/ipn',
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

        $map = ['bkash' => 'mobile_banking', 'rocket' => 'mobile_banking', 'credit_card' => 'card'];
        if (isset($map[$order->payment_method])) {
            $post['payment_option'] = $map[$order->payment_method];
        }

        try {
            $res = Http::asForm()->withoutVerifying()->timeout(30)
                ->post($this->sslBase() . '/gwprocess/v4/api.php', $post)->json();
        } catch (\Throwable $e) {
            Log::error('SSLCommerz init exception: ' . $e->getMessage());

            return null;
        }

        if (($res['status'] ?? null) === 'SUCCESS') {
            $order->update(['ssl_session_id' => $res['sessionkey'] ?? null]);

            return $res['GatewayPageURL'] ?? null;
        }

        Log::error('SSLCommerz init failed', ['result' => $res]);

        return null;
    }

    /** The app calls this after the payment page closes. The server asks SSLCommerz itself. */
    public function paymentStatus(Request $r, Order $order): JsonResponse
    {
        abort_unless($order->user_id === $r->user()->id, 403);

        if ($order->payment_status !== 'paid' && $order->payment_method !== 'cod') {
            try {
                $res = Http::timeout(20)->get($this->sslBase() . '/validator/api/merchantTransIDvalidationAPI.php', [
                    'tran_id'      => $order->order_number,
                    'store_id'     => config('sslcommerz.store_id'),
                    'store_passwd' => config('sslcommerz.store_password'),
                    'format'       => 'json',
                ])->json();

                foreach (($res['element'] ?? []) as $el) {
                    if (in_array($el['status'] ?? '', ['VALID', 'VALIDATED'])) {
                        $order->update([
                            'payment_status' => 'paid',
                            'transaction_id' => $el['bank_tran_id'] ?? $order->order_number,
                        ]);
                        break;
                    }
                }
            } catch (\Throwable $e) {
                Log::error('SSLCommerz validate exception: ' . $e->getMessage());
            }
        }

        return response()->json(['order' => $this->orderBrief($order->fresh()->load('items.product'))]);
    }

    // ---------------------------------------------------------------- orders

    private function orderBrief(Order $o): array
    {
        $first = $o->items->first();

        return [
            'id'             => $o->id,
            'order_number'   => $o->order_number,
            'status'         => $o->status,
            'status_label'   => $o->status_label,
            'payment_status' => $o->payment_status,
            'payment_method' => $o->payment_method,
            'total_amount'   => (float) $o->total_amount,
            'cancel_status'  => $o->cancel_status,
            'items_count'    => $o->items->count(),
            'first_item'     => $first ? $first->product_name : null,
            'first_image'    => $first && $first->product ? $this->imageUrl($first->product->image) : null,
            'created_at'     => $o->created_at?->toIso8601String(),
        ];
    }

    public function orders(Request $r): JsonResponse
    {
        $page = Order::where('user_id', $r->user()->id)->with('items.product')->latest()->paginate(10);

        return response()->json([
            'data'         => collect($page->items())->map(fn ($o) => $this->orderBrief($o))->values(),
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
        ]);
    }

    public function orderShow(Request $r, Order $order): JsonResponse
    {
        abort_unless($order->user_id === $r->user()->id, 403);

        $order->load('items.product', 'reviews');

        $items = $order->items->map(fn ($i) => [
            'product_id'   => $i->product_id,
            'product_name' => $i->product_name,
            'image'        => $i->product ? $this->imageUrl($i->product->image) : null,
            'quantity'     => $i->quantity,
            'price'        => (float) $i->price,
            'can_review'   => $order->status === 'delivered' && $i->product
                && ! $order->reviews->contains('product_id', $i->product_id),
        ])->values();

        return response()->json(['order' => $this->orderBrief($order) + [
            'items'           => $items,
            'delivery_charge' => (float) $order->delivery_charge,
            'discount_amount' => (float) $order->discount_amount,
            'reward_discount' => (float) $order->reward_discount_amount,
            'coupon_code'     => $order->coupon_code,
            'is_gift'         => (bool) $order->is_gift,
            'shipping_name'   => $order->shipping_name,
            'shipping_phone'  => $order->shipping_phone,
            'shipping_address' => $order->shipping_address,
            'shipping_district' => $order->shipping_district,
            'notes'           => $order->notes,
            'can_cancel'      => $order->isCancellable(),
            'cancel_reason'   => $order->cancel_reason,
        ]]);
    }

    /** The "Cancel orders" page: orders that can still be cancelled + requests already sent. */
    public function cancelOrders(Request $r): JsonResponse
    {
        $uid = $r->user()->id;

        $cancellable = Order::where('user_id', $uid)->where('status', 'confirmed')
            ->where('cancel_status', 'none')->with('items.product')->latest()->get();

        $requests = Order::where('user_id', $uid)->where('cancel_status', '!=', 'none')
            ->with('items.product')->latest('cancel_requested_at')->get();

        return response()->json([
            'cancellable' => $cancellable->map(fn ($o) => $this->orderBrief($o))->values(),
            'requests'    => $requests->map(fn ($o) => $this->orderBrief($o) + [
                'cancel_reason'       => $o->cancel_reason,
                'cancel_requested_at' => $o->cancel_requested_at?->toIso8601String(),
                'refund_notes'        => $o->refund_notes,
            ])->values(),
        ]);
    }

    public function cancel(Request $r, Order $order): JsonResponse
    {
        abort_unless($order->user_id === $r->user()->id, 403);

        $data = $r->validate(['reason' => ['required', 'string', 'max:1000']]);

        if (! $order->isCancellable()) {
            return response()->json(['message' => 'This order can no longer be cancelled.'], 422);
        }

        $order->update([
            'cancel_status'       => 'requested',
            'cancel_reason'       => $data['reason'],
            'cancel_requested_at' => now(),
        ]);

        User::where('is_admin', true)->get()->each(fn ($a) => $a->notify(new OrderCancelRequested($order)));

        return response()->json(['message' => 'Your cancellation request has been submitted. We will review it shortly.']);
    }
}
