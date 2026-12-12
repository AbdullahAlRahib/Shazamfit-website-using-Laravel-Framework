<?php

namespace App\Services;

use App\Models\ChatSession;
use App\Models\Order;
use App\Models\Product;

class ChatBotService
{
    /**
     * Handle an incoming customer message for a session that is still in "bot" mode.
     * Returns an array: ['reply' => string, 'handoff' => bool]
     * 'handoff' = true means the bot could not resolve it and the widget should
     * nudge the customer toward the "Talk to Admin" button.
     */
    public function respond(ChatSession $session, string $text): array
    {
        $message = mb_strtolower(trim($text));

        // Step 2 of a multi-step flow: waiting for an order number
        if ($session->bot_context === 'awaiting_order_number') {
            $session->update(['bot_context' => null]);
            return $this->lookupOrderStatus($session, $message);
        }

        // Step 2 of a multi-step flow: waiting for a product name
        if ($session->bot_context === 'awaiting_product_name') {
            $session->update(['bot_context' => null]);
            return $this->lookupProductPrice($message);
        }

        if ($this->matchesAny($message, ['hi', 'hello', 'hey', 'assalamu', 'হাই', 'হ্যালো', 'হেলো'])) {
            return [
                'reply' => "হ্যালো! আমি Shazam Fit Assistant। আমি সাহায্য করতে পারি:\n📦 Order Status\n🚚 Delivery Info\n💳 Payment\n📜 Return Policy\n💰 Product Price\n📞 Contact\n\nনিচের বাটনে ক্লিক করুন অথবা লিখুন কী জানতে চান।",
                'handoff' => false,
            ];
        }

        if ($this->matchesAny($message, ['order status', 'order', 'অর্ডার', 'ট্র্যাক', 'track'])) {
            if (!$session->user_id) {
                return [
                    'reply' => 'অর্ডার স্ট্যাটাস চেক করতে দয়া করে আগে লগইন করুন। লগইন করার পর "Order Status" আবার লিখুন।',
                    'handoff' => false,
                ];
            }
            $session->update(['bot_context' => 'awaiting_order_number']);
            return [
                'reply' => 'আপনার Order Number টি লিখুন (যেমন: SF-2026-0001)।',
                'handoff' => false,
            ];
        }

        if ($this->matchesAny($message, ['delivery', 'charge', 'shipping', 'ডেলিভারি', 'শিপিং', 'ডেলিভারি চার্জ'])) {
            return [
                'reply' => "🚚 Delivery Charge:\n• ঢাকার ভিতরে: ৳" . Order::DELIVERY_INSIDE_DHAKA . "\n• ঢাকার বাইরে: ৳" . Order::DELIVERY_OUTSIDE_DHAKA,
                'handoff' => false,
            ];
        }

        if ($this->matchesAny($message, ['payment', 'pay', 'পেমেন্ট', 'বিকাশ', 'bkash', 'rocket', 'nagad'])) {
            return [
                'reply' => "💳 আমরা যে সকল Payment Method গ্রহণ করি:\n• bKash\n• Rocket\n• Nagad\n• Debit/Credit Card\n• Cash on Delivery (COD)",
                'handoff' => false,
            ];
        }

        if ($this->matchesAny($message, ['return', 'policy', 'রিটার্ন', 'রিফান্ড', 'refund'])) {
            return [
                'reply' => "📜 Return Policy:\nপণ্য হাতে পাওয়ার ৭ দিনের মধ্যে, প্যাকেট অক্ষত থাকলে return/exchange করা যাবে। কোনো সমস্যা হলে Order Details পেজ থেকে Cancel/Return request করুন অথবা আমাদের সাথে যোগাযোগ করুন।",
                'handoff' => false,
            ];
        }

        if ($this->matchesAny($message, ['product price', 'price', 'দাম', 'cost', 'কত টাকা'])) {
            $session->update(['bot_context' => 'awaiting_product_name']);
            return [
                'reply' => 'কোন পণ্যের দাম জানতে চান? Product এর নাম লিখুন।',
                'handoff' => false,
            ];
        }

        if ($this->matchesAny($message, ['contact', 'phone', 'number', 'যোগাযোগ', 'ইমেইল', 'email'])) {
            return [
                'reply' => "📞 যোগাযোগ করুন:\n☎️ +880 1700-000000\n✉️ info@shazamfit.com\n🕒 শনি–বৃহঃ, সকাল ১০টা – রাত ৮টা",
                'handoff' => false,
            ];
        }

        // Bot couldn't understand
        return [
            'reply' => "দুঃখিত, আমি এটা বুঝতে পারিনি। নিচের \"Talk to Admin\" বাটনে ক্লিক করলে আমাদের টিম সরাসরি আপনাকে সাহায্য করবে।",
            'handoff' => true,
        ];
    }

    protected function matchesAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, mb_strtolower($needle))) {
                return true;
            }
        }
        return false;
    }

    protected function lookupOrderStatus(ChatSession $session, string $orderNumberRaw): array
    {
        $orderNumber = trim(preg_replace('/[^A-Za-z0-9\-]/', '', $orderNumberRaw));

        if ($orderNumber === '') {
            return [
                'reply' => 'একটি সঠিক Order Number লিখুন (যেমন: SF-2026-0001)।',
                'handoff' => true,
            ];
        }

        $order = Order::where('user_id', $session->user_id)
            ->where('order_number', $orderNumber)
            ->first();

        if (!$order) {
            return [
                'reply' => "এই Order Number ({$orderNumber}) দিয়ে আপনার একাউন্টে কোনো অর্ডার পাওয়া যায়নি। নাম্বারটি আবার চেক করুন অথবা \"Talk to Admin\" এ ক্লিক করুন।",
                'handoff' => true,
            ];
        }

        $statusLabels = [
            'confirmed'  => 'Order Confirmed — অর্ডার কনফার্ম হয়েছে',
            'processing' => 'Processing — প্যাক করা হচ্ছে',
            'shipped'    => 'Shipped — কুরিয়ারে পাঠানো হয়েছে',
            'delivered'  => 'Delivered — ডেলিভারি সম্পন্ন হয়েছে',
            'cancelled'  => 'Cancelled — বাতিল হয়েছে',
        ];

        $label = $statusLabels[$order->status] ?? ucfirst($order->status);

        return [
            'reply' => "📦 Order #{$order->order_number}\nStatus: {$label}\nমোট: ৳{$order->total_amount}\nPayment: " . ucfirst($order->payment_status),
            'handoff' => false,
        ];
    }

    protected function lookupProductPrice(string $productName): array
    {
        $productName = trim($productName);

        if ($productName === '') {
            return [
                'reply' => 'একটি Product এর নাম লিখুন।',
                'handoff' => true,
            ];
        }

        $product = Product::where('is_active', true)
            ->where('name', 'LIKE', '%' . $productName . '%')
            ->first();

        if (!$product) {
            return [
                'reply' => "\"{$productName}\" নামে কোনো পণ্য খুঁজে পাওয়া যায়নি। বানান চেক করুন অথবা \"Talk to Admin\" এ ক্লিক করুন।",
                'handoff' => true,
            ];
        }

        $reply = "💰 {$product->name}\nমূল্য: ৳{$product->price}";
        if ($product->discount_price) {
            $reply = "💰 {$product->name}\nআসল মূল্য: ৳{$product->price}\nডিসকাউন্ট মূল্য: ৳{$product->discount_price}";
        }
        $reply .= $product->isInStock() ? "\nস্টকে আছে ✅" : "\nস্টকে নেই ❌";

        return [
            'reply' => $reply,
            'handoff' => false,
        ];
    }
}
