<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable(); // normalized, see App\Support\PhoneNumber
            $table->string('locale', 2)->default('en');
            $table->boolean('marketing_consent')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['business_id', 'email']);
            $table->unique(['business_id', 'phone']);
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            // Translatable (spatie/laravel-translatable): {"en": "...", "ar": "..."}
            $table->json('name');
            $table->json('description')->nullable();
            $table->json('reward_title');
            $table->json('reward_description')->nullable();
            $table->json('terms')->nullable();
            $table->unsignedTinyInteger('stamps_required');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('stamp_cooldown_minutes')->default(60);
            $table->unsignedTinyInteger('max_stamps_per_day')->nullable();
            $table->unsignedSmallInteger('reward_validity_days')->nullable();
            // Optional per-program overrides of the business branding.
            $table->char('background_color', 7)->nullable();
            $table->char('foreground_color', 7)->nullable();
            $table->char('label_color', 7)->nullable();
            $table->string('stamp_icon', 20)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['business_id', 'is_active']);
        });

        Schema::create('loyalty_program_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('loyalty_programs')->cascadeOnDelete();
            $table->json('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['program_id', 'is_active']);
        });

        Schema::create('loyalty_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('loyalty_programs')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->uuid('serial')->unique();
            $table->char('qr_token_hash', 64)->unique();
            $table->text('qr_token_encrypted');
            $table->char('public_token_hash', 64)->unique();
            $table->text('public_token_encrypted');
            $table->string('display_code', 9)->index();
            $table->unsignedSmallInteger('stamps_count')->default(0);
            $table->unsignedSmallInteger('rewards_available')->default(0);
            $table->unsignedInteger('lifetime_stamps')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamp('last_stamped_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['program_id', 'customer_id']);
            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_cards');
        Schema::dropIfExists('loyalty_program_items');
        Schema::dropIfExists('loyalty_programs');
        Schema::dropIfExists('customers');
    }
};
