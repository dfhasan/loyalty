<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only ledger: every stamp, reward and adjustment.
        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_id')->constrained('loyalty_cards')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->smallInteger('quantity');
            $table->foreignId('program_item_id')->nullable()->constrained('loyalty_program_items')->nullOnDelete();
            $table->string('idempotency_key', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['business_id', 'idempotency_key']);
            $table->index(['business_id', 'created_at']);
            $table->index(['card_id', 'type', 'created_at']);
            $table->index(['employee_id', 'created_at']);
        });

        Schema::create('loyalty_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_id')->constrained('loyalty_cards')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('loyalty_programs')->cascadeOnDelete();
            $table->json('title'); // snapshot of the program's reward title at issue time (translatable)
            $table->string('status', 16)->default('available');
            $table->foreignId('issued_transaction_id')->nullable()->constrained('loyalty_transactions')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();

            $table->index(['card_id', 'status']);
            $table->index(['business_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_rewards');
        Schema::dropIfExists('loyalty_transactions');
    }
};
