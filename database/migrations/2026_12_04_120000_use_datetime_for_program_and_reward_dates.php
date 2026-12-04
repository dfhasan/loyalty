<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL TIMESTAMP stops at 2038-01-19. Program dates are typed in by businesses and reward expiry is
 * now + up to 10 years, so both need DATETIME.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table) {
            $table->dateTime('starts_at')->nullable()->change();
            $table->dateTime('ends_at')->nullable()->change();
        });

        Schema::table('loyalty_rewards', function (Blueprint $table) {
            $table->dateTime('expires_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_programs', function (Blueprint $table) {
            $table->timestamp('starts_at')->nullable()->change();
            $table->timestamp('ends_at')->nullable()->change();
        });

        Schema::table('loyalty_rewards', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->change();
        });
    }
};
