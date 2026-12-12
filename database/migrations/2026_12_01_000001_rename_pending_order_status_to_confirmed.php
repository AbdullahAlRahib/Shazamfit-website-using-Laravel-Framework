<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New order flow: a new order starts as "confirmed" (Order Confirmed) instead of "pending".
 * Existing "pending" orders become "confirmed".
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE orders MODIFY status ENUM('pending','confirmed','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'confirmed'");
        DB::table('orders')->where('status', 'pending')->update(['status' => 'confirmed']);
        DB::statement("ALTER TABLE orders MODIFY status ENUM('confirmed','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'confirmed'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE orders MODIFY status ENUM('pending','confirmed','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending'");
        DB::table('orders')->where('status', 'confirmed')->update(['status' => 'pending']);
        DB::statement("ALTER TABLE orders MODIFY status ENUM('pending','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending'");
    }
};
