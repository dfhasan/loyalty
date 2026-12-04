<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reward_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reward_id')->unique()->constrained('loyalty_rewards')->cascadeOnDelete();
            $table->foreignId('card_id')->constrained('loyalty_cards')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('transaction_id')->constrained('loyalty_transactions')->cascadeOnDelete();
            $table->timestamp('redeemed_at');

            $table->index(['business_id', 'redeemed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_redemptions');
    }
};
