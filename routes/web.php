<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\CancelOrderController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/addresses', [ProfileController::class, 'storeAddress'])->name('profile.addresses.store');
    Route::delete('/profile/addresses/{address}', [ProfileController::class, 'destroyAddress'])->name('profile.addresses.destroy');
    Route::post('/profile/addresses/{address}/default', [ProfileController::class, 'setDefaultAddress'])->name('profile.addresses.default');

    // My Account hub
    Route::get('/account', [AccountController::class, 'index'])->name('account.index');
    Route::get('/account/addresses', [ProfileController::class, 'addresses'])->name('account.addresses');
    Route::get('/account/reviews', [ReviewController::class, 'index'])->name('account.reviews');
    Route::get('/account/reviews/create', [ReviewController::class, 'create'])->name('account.reviews.create');
    Route::post('/account/reviews', [ReviewController::class, 'store'])->name('account.reviews.store');
    Route::get('/account/rewards', [AccountController::class, 'rewards'])->name('account.rewards');

    // Wishlist
    Route::get('/account/wishlist', [WishlistController::class, 'index'])->name('account.wishlist');
    Route::post('/wishlist', [WishlistController::class, 'store'])->name('wishlist.store');
    Route::delete('/wishlist/{product}', [WishlistController::class, 'destroy'])->name('wishlist.destroy');

    // Cancel Order
    Route::get('/account/cancel-orders', [CancelOrderController::class, 'index'])->name('account.cancel-orders');
    Route::post('/account/cancel-orders', [CancelOrderController::class, 'store'])->name('account.cancel-orders.store');

    // Reward point redemption
    Route::post('/rewards/apply', [RewardController::class, 'apply'])->name('rewards.apply');
    Route::post('/rewards/remove', [RewardController::class, 'remove'])->name('rewards.remove');

    // Notifications
    Route::get('/account/notifications', [NotificationController::class, 'index'])->name('account.notifications');
    Route::get('/account/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('account.notifications.unread-count');
    Route::get('/account/notifications/recent', [NotificationController::class, 'recent'])->name('account.notifications.recent');
    Route::get('/account/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('account.notifications.read');
    Route::post('/account/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])->name('account.notifications.mark-all-read');
});

Route::get('auth/google', [GoogleController::class, 'redirectToGoogle'])->name('google.login');
Route::get('auth/google/callback', [GoogleController::class, 'handleGoogleCallback']);

require __DIR__.'/auth.php';

// Cart
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::post('/cart/update/{id}', [CartController::class, 'update'])->name('cart.update');
Route::post('/cart/remove/{id}', [CartController::class, 'remove'])->name('cart.remove');
Route::post('/cart/clear', [CartController::class, 'clear'])->name('cart.clear');
Route::get('/cart/count', [CartController::class, 'count'])->name('cart.count');

// Promo code / coupon
Route::post('/coupon/apply', [CouponController::class, 'apply'])->name('coupon.apply');
Route::post('/coupon/remove', [CouponController::class, 'remove'])->name('coupon.remove');

// Sales (customer)
Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
Route::get('/sales/{sale}', [SaleController::class, 'show'])->name('sales.show');

// Orders (auth required)
Route::middleware('auth')->group(function () {
    Route::get('/checkout', [OrderController::class, 'checkout'])->name('orders.checkout');
    Route::post('/checkout', [OrderController::class, 'placeOrder'])->name('orders.place');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
});

// SSLCommerz Payment Callbacks
Route::get('/payment/result/{order}', [OrderController::class, 'paymentResult'])->name('payment.result');
Route::post('/payment/success', [OrderController::class, 'paymentSuccess'])->name('payment.success');
Route::post('/payment/fail',    [OrderController::class, 'paymentFail'])->name('payment.fail');
Route::post('/payment/cancel',  [OrderController::class, 'paymentCancel'])->name('payment.cancel');
Route::post('/payment/ipn',     [OrderController::class, 'paymentIPN'])->name('payment.ipn');

// Admin Panel Routes
use App\Http\Controllers\Admin\AdminProductController;
use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminPromoCodeController;
use App\Http\Controllers\Admin\AdminReviewController;
use App\Http\Controllers\Admin\AdminWishlistController;
use App\Http\Controllers\Admin\AdminCancellationController;
use App\Http\Controllers\Admin\AdminSaleController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminCustomerController;
use App\Http\Controllers\Admin\AdminAnalyticsController;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    // Dashboard
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Customers
    Route::get('/customers', [AdminCustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/{customer}', [AdminCustomerController::class, 'show'])->name('customers.show');

    // Analytics
    Route::prefix('analytics')->name('analytics.')->group(function () {
        Route::get('/sales', [AdminAnalyticsController::class, 'sales'])->name('sales');
        Route::get('/customers', [AdminAnalyticsController::class, 'customers'])->name('customers');
        Route::get('/delivery', [AdminAnalyticsController::class, 'delivery'])->name('delivery');
        Route::get('/behavior', [AdminAnalyticsController::class, 'behavior'])->name('behavior');
    });

    // Products
    Route::get('/products', [AdminProductController::class, 'index'])->name('products.index');
    Route::get('/products/create', [AdminProductController::class, 'create'])->name('products.create');
    Route::post('/products', [AdminProductController::class, 'store'])->name('products.store');
    Route::get('/products/{product}/edit', [AdminProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [AdminProductController::class, 'update'])->name('products.update');
    Route::delete('/products/{product}', [AdminProductController::class, 'destroy'])->name('products.destroy');
    Route::post('/products/{product}/stock', [AdminProductController::class, 'updateStock'])->name('products.stock');

    // Categories
    Route::get('/categories', [AdminCategoryController::class, 'index'])->name('categories.index');
    Route::get('/categories/create', [AdminCategoryController::class, 'create'])->name('categories.create');
    Route::post('/categories', [AdminCategoryController::class, 'store'])->name('categories.store');
    Route::get('/categories/{category}/edit', [AdminCategoryController::class, 'edit'])->name('categories.edit');
    Route::put('/categories/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy'])->name('categories.destroy');

    // Orders
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::post('/orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status');

    // Sales
    Route::get('/sales', [AdminSaleController::class, 'index'])->name('sales.index');
    Route::get('/sales/create', [AdminSaleController::class, 'create'])->name('sales.create');
    Route::post('/sales', [AdminSaleController::class, 'store'])->name('sales.store');
    Route::get('/sales/{sale}/edit', [AdminSaleController::class, 'edit'])->name('sales.edit');
    Route::put('/sales/{sale}', [AdminSaleController::class, 'update'])->name('sales.update');
    Route::delete('/sales/{sale}', [AdminSaleController::class, 'destroy'])->name('sales.destroy');
    Route::post('/sales/{sale}/toggle', [AdminSaleController::class, 'toggle'])->name('sales.toggle');

    // Promo Codes
    Route::get('/promo-codes', [AdminPromoCodeController::class, 'index'])->name('promo-codes.index');
    Route::get('/promo-codes/create', [AdminPromoCodeController::class, 'create'])->name('promo-codes.create');
    Route::post('/promo-codes', [AdminPromoCodeController::class, 'store'])->name('promo-codes.store');
    Route::get('/promo-codes/{promoCode}/edit', [AdminPromoCodeController::class, 'edit'])->name('promo-codes.edit');
    Route::put('/promo-codes/{promoCode}', [AdminPromoCodeController::class, 'update'])->name('promo-codes.update');
    Route::delete('/promo-codes/{promoCode}', [AdminPromoCodeController::class, 'destroy'])->name('promo-codes.destroy');
    Route::post('/promo-codes/{promoCode}/toggle', [AdminPromoCodeController::class, 'toggleStatus'])->name('promo-codes.toggle');

    // Reviews
    Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
    Route::post('/reviews/{review}/reply', [AdminReviewController::class, 'reply'])->name('reviews.reply');
    Route::delete('/reviews/{review}', [AdminReviewController::class, 'destroy'])->name('reviews.destroy');

    // Wishlist demand
    Route::get('/wishlist', [AdminWishlistController::class, 'index'])->name('wishlist.index');

    // Order Cancellations
    Route::get('/cancellations', [AdminCancellationController::class, 'index'])->name('cancellations.index');
    Route::post('/cancellations/{order}/approve', [AdminCancellationController::class, 'approve'])->name('cancellations.approve');
    Route::post('/cancellations/{order}/reject', [AdminCancellationController::class, 'reject'])->name('cancellations.reject');
});

// Chat Widget (Customer <-> Admin, bot + live chat hybrid)
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Admin\AdminChatController;

Route::get('/chat/open', [ChatController::class, 'open'])->name('chat.open');
Route::get('/chat/poll', [ChatController::class, 'poll'])->name('chat.poll');
Route::post('/chat/send', [ChatController::class, 'send'])->name('chat.send');
Route::post('/chat/talk-to-admin', [ChatController::class, 'talkToAdmin'])->name('chat.talk-to-admin');
Route::post('/chat/back-to-bot', [ChatController::class, 'backToBot'])->name('chat.back-to-bot');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/chat', [AdminChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/unread-count', [AdminChatController::class, 'unreadCount'])->name('chat.unread-count');
    Route::get('/chat/{session}', [AdminChatController::class, 'show'])->name('chat.show');
    Route::get('/chat/{session}/poll', [AdminChatController::class, 'poll'])->name('chat.poll');
    Route::post('/chat/{session}/reply', [AdminChatController::class, 'reply'])->name('chat.reply');
    Route::post('/chat/{session}/resolve', [AdminChatController::class, 'resolve'])->name('chat.resolve');
    Route::post('/chat/{session}/reopen', [AdminChatController::class, 'reopen'])->name('chat.reopen');
});

// Customer-facing routes
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProductController;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/{product:slug}', [ProductController::class, 'show'])->name('products.show');
