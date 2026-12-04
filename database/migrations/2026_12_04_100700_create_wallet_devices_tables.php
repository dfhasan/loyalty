<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_library_identifier')->unique();
            $table->string('push_token');
            $table->timestamps();
        });

        // Apple: one device holds many passes and one pass can sit on many devices.
        Schema::create('wallet_device_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('wallet_devices')->cascadeOnDelete();
            $table->foreignId('wallet_pass_id')->constrained('wallet_passes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['device_id', 'wallet_pass_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_device_registrations');
        Schema::dropIfExists('wallet_devices');
    }
};
