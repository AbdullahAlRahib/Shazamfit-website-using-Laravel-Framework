<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\RewardPointTransaction;
use App\Models\UserAddress;
use App\Models\Wishlist;
use App\Services\RewardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Wishlist, addresses, profile, rewards, notifications and reviews for the mobile app. */
class AccountApiController extends Controller
{
    use ApiHelpers;

    // -------------------------------------------------------------- wishlist

    public function wishlist(Request $r): JsonResponse
    {
        $items = Wishlist::where('user_id', $r->user()->id)
            ->with(['product' => fn ($q) => $q->with('category')->withAvg('reviews', 'rating')->withCount('reviews')])
            ->latest()->get()
            ->filter(fn ($w) => $w->product && $w->product->is_active);

        return response()->json([
            'data' => $items->map(fn ($w) => $this->productData($w->product, [$w->product_id]))->values(),
        ]);
    }

    public function wishlistAdd(Request $r): JsonResponse
    {
        $r->validate(['product_id' => ['required', 'exists:products,id']]);
        Wishlist::firstOrCreate(['user_id' => $r->user()->id, 'product_id' => $r->product_id]);

        return response()->json(['message' => 'Added to wishlist!', 'wishlisted' => true]);
    }

    public function wishlistRemove(Request $r, Product $product): JsonResponse
    {
        Wishlist::where('user_id', $r->user()->id)->where('product_id', $product->id)->delete();

        return response()->json(['message' => 'Removed from wishlist.', 'wishlisted' => false]);
    }

    // ------------------------------------------------------------- addresses

    private function addressData(UserAddress $a): array
    {
        return [
            'id' => $a->id, 'type' => $a->type, 'label' => $a->label,
            'address_details' => $a->address_details, 'district' => $a->district, 'is_default' => $a->is_default,
        ];
    }

    public function addresses(Request $r): JsonResponse
    {
        return response()->json([
            'data'      => $r->user()->addresses()->orderByDesc('is_default')->get()->map(fn ($a) => $this->addressData($a))->values(),
            'districts' => $this->districts(),
        ]);
    }

    public function addressStore(Request $r): JsonResponse
    {
        $r->validate([
            'type'            => ['required', 'in:home,office'],
            'label'           => ['nullable', 'string', 'max:100'],
            'address_details' => ['required', 'string', 'max:500'],
            'district'        => ['required', 'string', 'max:100'],
            'is_default'      => ['nullable', 'boolean'],
        ]);

        $user = $r->user();
        $isDefault = $user->addresses()->count() === 0;

        if ($r->boolean('is_default')) {
            $user->addresses()->update(['is_default' => false]);
            $isDefault = true;
        }

        UserAddress::create([
            'user_id'         => $user->id,
            'type'            => $r->type,
            'label'           => $r->label,
            'address_details' => $r->address_details,
            'district'        => $r->district,
            'is_default'      => $isDefault,
        ]);

        return $this->addresses($r);
    }

    public function addressDestroy(Request $r, UserAddress $address): JsonResponse
    {
        abort_unless($address->user_id === $r->user()->id, 403);
        $address->delete();

        return $this->addresses($r);
    }

    public function addressDefault(Request $r, UserAddress $address): JsonResponse
    {
        abort_unless($address->user_id === $r->user()->id, 403);
        $r->user()->addresses()->update(['is_default' => false]);
        $address->update(['is_default' => true]);

        return $this->addresses($r);
    }

    // --------------------------------------------------------------- profile

    public function profileUpdate(Request $r): JsonResponse
    {
        $user = $r->user();

        $data = $r->validate([
            'name'  => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email,' . $user->id],
            'phone' => ['nullable', 'string', 'max:20'],
            'image' => ['nullable', 'image', 'max:2048'],
        ]);

        $user->name  = $data['name'];
        $user->email = $data['email'];
        $user->phone = $data['phone'] ?? null;
        if ($r->hasFile('image')) {
            $user->image = $r->file('image')->store('profiles', 'public');
        }
        $user->save();

        return response()->json(['message' => 'Profile updated successfully!', 'user' => [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
            'image' => $user->image, 'reward_points_balance' => (int) $user->reward_points_balance,
        ]]);
    }

    // --------------------------------------------------------------- rewards

    public function rewards(Request $r): JsonResponse
    {
        $user = $r->user();
        $page = RewardPointTransaction::where('user_id', $user->id)->latest()->paginate(30);

        return response()->json([
            'balance'      => (int) $user->reward_points_balance,
            'transactions' => collect($page->items())->map(fn ($t) => [
                'type' => $t->type, 'points' => $t->points, 'description' => $t->description,
                'created_at' => $t->created_at?->toIso8601String(),
            ])->values(),
            'rules' => [
                'points_per_order'  => RewardService::POINTS_PER_ORDER,
                'points_per_review' => RewardService::POINTS_PER_REVIEW,
                'monthly_threshold' => RewardService::MONTHLY_ORDER_THRESHOLD,
                'monthly_bonus'     => RewardService::MONTHLY_ORDER_BONUS,
                'redeem_block'      => RewardService::REDEEM_BLOCK_POINTS,
                'redeem_value'      => RewardService::REDEEM_BLOCK_VALUE,
            ],
        ]);
    }

    // --------------------------------------------------------- notifications

    public function notifications(Request $r): JsonResponse
    {
        $user = $r->user();
        $page = $user->notifications()->paginate(30);

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'data'         => collect($page->items())->map(fn ($n) => [
                'id'      => $n->id,
                'title'   => $n->data['title'] ?? 'Notification',
                'message' => $n->data['message'] ?? '',
                'read'    => $n->read_at !== null,
                'time'    => $n->created_at->diffForHumans(),
            ])->values(),
        ]);
    }

    public function unreadCount(Request $r): JsonResponse
    {
        return response()->json(['count' => $r->user()->unreadNotifications()->count()]);
    }

    public function notificationRead(Request $r, string $id): JsonResponse
    {
        $r->user()->notifications()->findOrFail($id)->markAsRead();

        return response()->json(['success' => true]);
    }

    public function notificationsReadAll(Request $r): JsonResponse
    {
        $r->user()->unreadNotifications->markAsRead();

        return response()->json(['success' => true]);
    }

    // --------------------------------------------------------------- reviews

    /** Delivered products waiting for a review + the customer's own reviews (with admin replies). */
    public function reviews(Request $r): JsonResponse
    {
        $uid = $r->user()->id;

        $reviewed = Review::where('user_id', $uid)->get(['order_id', 'product_id'])
            ->map(fn ($x) => $x->order_id . '-' . $x->product_id)->flip();

        $pending = OrderItem::whereHas('order', fn ($q) => $q->where('user_id', $uid)->where('status', 'delivered'))
            ->with(['product', 'order'])->get()
            ->unique(fn ($i) => $i->order_id . '-' . $i->product_id)
            ->reject(fn ($i) => ! $i->product || isset($reviewed[$i->order_id . '-' . $i->product_id]))
            ->map(fn ($i) => [
                'order_id'     => $i->order_id,
                'order_number' => $i->order->order_number,
                'product_id'   => $i->product_id,
                'product_name' => $i->product->name,
                'image'        => $this->imageUrl($i->product->image),
            ])->values();

        $mine = Review::where('user_id', $uid)->with('product')->latest()->get()->map(fn ($x) => [
            'id'               => $x->id,
            'product_name'     => $x->product?->name ?? 'Product',
            'image'            => $x->product ? $this->imageUrl($x->product->image) : null,
            'rating'           => $x->rating,
            'comment'          => $x->comment,
            'images'           => $this->reviewImages($x),
            'admin_reply'      => $x->admin_reply,
            'admin_replied_at' => $x->admin_replied_at?->toIso8601String(),
            'created_at'       => $x->created_at?->toIso8601String(),
        ])->values();

        return response()->json(['pending' => $pending, 'reviews' => $mine]);
    }

    public function reviewStore(Request $r, RewardService $rewards): JsonResponse
    {
        $data = $r->validate([
            'order_id'   => ['required', 'exists:orders,id'],
            'product_id' => ['required', 'exists:products,id'],
            'rating'     => ['required', 'integer', 'min:1', 'max:5'],
            'comment'    => ['nullable', 'string', 'max:2000'],
            'images'     => ['nullable', 'array', 'max:3'],
            'images.*'   => ['image', 'max:3072'],
        ]);

        $order = Order::where('id', $data['order_id'])->where('user_id', $r->user()->id)
            ->where('status', 'delivered')->first();

        if (! $order || ! OrderItem::where('order_id', $order->id)->where('product_id', $data['product_id'])->exists()) {
            return response()->json(['message' => 'You can review only products from your delivered orders.'], 422);
        }

        if (Review::where('order_id', $order->id)->where('product_id', $data['product_id'])->exists()) {
            return response()->json(['message' => "You've already reviewed this product for this order."], 422);
        }

        $paths = [];
        if ($r->hasFile('images')) {
            foreach ($r->file('images') as $img) {
                $paths[] = $img->store('reviews', 'public');
            }
        }

        $review = Review::create([
            'user_id'    => $r->user()->id,
            'product_id' => $data['product_id'],
            'order_id'   => $order->id,
            'rating'     => $data['rating'],
            'comment'    => $data['comment'] ?? null,
            'images'     => $paths ?: null,
        ]);

        $rewards->awardForReview($review);

        return response()->json(['message' => 'Thanks for your review! You earned ' . RewardService::POINTS_PER_REVIEW . ' reward points.'], 201);
    }
}
