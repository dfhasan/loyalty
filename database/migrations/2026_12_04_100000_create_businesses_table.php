<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo_path')->nullable();
            $table->string('icon_path')->nullable();
            $table->string('stamp_icon_path')->nullable(); // custom uploaded stamp glyph
            $table->string('theme_preset', 20)->default('noir');
            $table->char('background_color', 7)->default('#111827');
            $table->char('foreground_color', 7)->default('#FFFFFF');
            $table->char('label_color', 7)->default('#D1D5DB');
            $table->string('stamp_icon', 20)->default('check');
            $table->string('default_locale', 2)->default('en');
            $table->string('timezone', 64)->default('UTC');
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_admin')->default(false)->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_platform_admin');
        });
        Schema::dropIfExists('businesses');
    }
};
