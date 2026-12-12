<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Notification;

class OrderStatusUpdated extends Notification
{
    public function __construct(public Order $order)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $messages = [
            'confirmed'  => 'Your order has been confirmed.',
            'processing' => 'Your order is now being processed.',
            'shipped'    => 'Your order has been shipped and is on its way!',
            'delivered'  => 'Your order has been delivered. Enjoy!',
            'cancelled'  => 'Your order has been cancelled.',
        ];

        return [
            'type'         => 'order_status',
            'order_id'     => $this->order->id,
            'order_number' => $this->order->order_number,
            'status'       => $this->order->status,
            'title'        => 'Order ' . $this->order->order_number,
            'message'      => $messages[$this->order->status] ?? ('Order status updated to ' . ucfirst($this->order->status) . '.'),
            'url'          => route('orders.show', $this->order),
            'icon'         => 'bi-box-seam',
        ];
    }
}
