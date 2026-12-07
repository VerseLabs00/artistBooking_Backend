<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Customers no longer pay for bookings (the artist pays the registration
     * fee), so bookings are stored with payment_status = 'not_required'.
     * The column was an enum that did not allow that value, which made every
     * booking insert fail.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE bookings MODIFY COLUMN payment_status ENUM('pending','paid','failed','refunded','not_required') NOT NULL DEFAULT 'not_required'");
    }

    public function down(): void
    {
        DB::table('bookings')->where('payment_status', 'not_required')->update(['payment_status' => 'pending']);

        DB::statement("ALTER TABLE bookings MODIFY COLUMN payment_status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending'");
    }
};