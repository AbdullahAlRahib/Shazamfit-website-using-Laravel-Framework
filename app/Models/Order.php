<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'order_number', 'total_amount', 'coupon_code', 'discount_amount', 'delivery_charge',
        'reward_points_redeemed', 'reward_discount_amount', 'order_points_awarded',
        'status', 'payment_method', 'payment_status',
        'cancel_status', 'cancel_reason', 'cancel_requested_at', 'cancel_processed_at', 'refund_notes',
        'shipping_name', 'shipping_phone', 'shipping_address',
        'shipping_district', 'notes',
        'transaction_id', 'ssl_session_id', 'is_gift',
    ];

    protected $casts = [
        'is_gift'               => 'boolean',
        'order_points_awarded'  => 'boolean',
        'cancel_requested_at'   => 'datetime',
        'cancel_processed_at'   => 'datetime',
    ];

    // Dhaka delivery charge
    const DELIVERY_INSIDE_DHAKA  = 60;
    const DELIVERY_OUTSIDE_DHAKA = 120;

    public static function getDeliveryCharge(string $district): int
    {
        return strtolower(trim($district)) === 'dhaka'
            ? self::DELIVERY_INSIDE_DHAKA
            : self::DELIVERY_OUTSIDE_DHAKA;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public const STATUS_LABELS = [
        'confirmed'  => 'Order Confirmed',
        'processing' => 'Processing',
        'shipped'    => 'Shipped',
        'delivered'  => 'Delivered',
        'cancelled'  => 'Cancelled',
    ];

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst((string) $this->status);
    }

    /** A customer can cancel only while the order is still "Order Confirmed" (before processing starts). */
    public function isCancellable(): bool
    {
        return $this->status === 'confirmed' && $this->cancel_status === 'none';
    }
}
