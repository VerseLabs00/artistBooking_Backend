<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artist_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('artist_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_id')->unique();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('currency', 10)->default('LKR');
            // pending -> paid (customer completed payment) -> approved/rejected (admin reviewed)
            $table->string('status')->default('pending')->index();
            $table->string('payhere_payment_id')->nullable();
            $table->integer('payhere_status_code')->nullable();
            $table->text('payhere_raw_notify')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_payments');
    }
};