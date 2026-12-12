<?php

use App\Http\Controllers\Api\AccountApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\CatalogApiController;
use App\Http\Controllers\Api\ChatApiController;
use App\Http\Controllers\Api\ShopApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// ---------------------------------------------------- mobile app: login / signup
Route::prefix('auth')->group(function () {
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('register',        [AuthApiController::class, 'register']);
        Route::post('verify-otp',      [AuthApiController::class, 'verifyOtp']);
        Route::post('resend-otp',      [AuthApiController::class, 'resendOtp']);
        Route::post('login',           [AuthApiController::class, 'login']);
        Route::post('google',          [AuthApiController::class, 'google']);
        Route::post('forgot-password', [AuthApiController::class, 'forgotPassword']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me',      [AuthApiController::class, 'me']);
        Route::post('logout', [AuthApiController::class, 'logout']);
    });
});

// ---------------------------------------------------- mobile app: shop (login required)
Route::middleware('auth:sanctum')->group(function () {
    // catalog
    Route::get('home',             [CatalogApiController::class, 'home']);
    Route::get('products',         [CatalogApiController::class, 'products']);
    Route::get('products/{product}', [CatalogApiController::class, 'show']);
    Route::get('sales/{sale}',     [CatalogApiController::class, 'sale']);

    // cart + checkout
    Route::get('cart',             [ShopApiController::class, 'cart']);
    Route::post('cart',            [ShopApiController::class, 'cartAdd']);
    Route::put('cart/{id}',        [ShopApiController::class, 'cartUpdate']);
    Route::delete('cart/{id}',     [ShopApiController::class, 'cartRemove']);
    Route::delete('cart',          [ShopApiController::class, 'cartClear']);
    Route::get('checkout/info',    [ShopApiController::class, 'checkoutInfo']);
    Route::post('checkout/summary', [ShopApiController::class, 'summary']);

    // orders
    Route::post('orders',                   [ShopApiController::class, 'placeOrder']);
    Route::get('orders',                    [ShopApiController::class, 'orders']);
    Route::get('orders/{order}',            [ShopApiController::class, 'orderShow']);
    Route::get('orders/{order}/payment-status', [ShopApiController::class, 'paymentStatus']);
    Route::post('orders/{order}/cancel',    [ShopApiController::class, 'cancel']);
    Route::get('cancel-orders',             [ShopApiController::class, 'cancelOrders']);

    // account
    Route::get('wishlist',                  [AccountApiController::class, 'wishlist']);
    Route::post('wishlist',                 [AccountApiController::class, 'wishlistAdd']);
    Route::delete('wishlist/{product}',     [AccountApiController::class, 'wishlistRemove']);

    Route::get('addresses',                 [AccountApiController::class, 'addresses']);
    Route::post('addresses',                [AccountApiController::class, 'addressStore']);
    Route::delete('addresses/{address}',    [AccountApiController::class, 'addressDestroy']);
    Route::post('addresses/{address}/default', [AccountApiController::class, 'addressDefault']);

    Route::put('profile',                   [AccountApiController::class, 'profileUpdate']);
    Route::post('profile',                  [AccountApiController::class, 'profileUpdate']); // with photo
    Route::get('rewards',                   [AccountApiController::class, 'rewards']);

    Route::get('notifications',             [AccountApiController::class, 'notifications']);
    Route::get('notifications/unread-count', [AccountApiController::class, 'unreadCount']);
    Route::post('notifications/read-all',   [AccountApiController::class, 'notificationsReadAll']);
    Route::post('notifications/{id}/read',  [AccountApiController::class, 'notificationRead']);

    Route::get('reviews',                   [AccountApiController::class, 'reviews']);
    Route::post('reviews',                  [AccountApiController::class, 'reviewStore']);

    // support chat (bot + live admin)
    Route::get('chat/open',                 [ChatApiController::class, 'open']);
    Route::get('chat/poll',                 [ChatApiController::class, 'poll']);
    Route::post('chat/send',                [ChatApiController::class, 'send']);
    Route::post('chat/talk-to-admin',       [ChatApiController::class, 'talkToAdmin']);
    Route::post('chat/back-to-bot',         [ChatApiController::class, 'backToBot']);
});
