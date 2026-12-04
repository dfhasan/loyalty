<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_passes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->constrained('loyalty_cards')->cascadeOnDelete();
            $table->string('platform', 10); // apple | google
            $table->string('pass_type_identifier')->nullable();
            $table->string('google_object_id')->nullable()->unique();
            $table->char('authentication_token_hash', 64)->nullable()->unique();
            $table->text('authentication_token_encrypted')->nullable();
            $table->timestamp('last_updated_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique(['card_id', 'platform']);
            $table->index(['pass_type_identifier', 'last_updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_passes');
    }
};
