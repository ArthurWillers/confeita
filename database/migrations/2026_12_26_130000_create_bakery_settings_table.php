<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bakery_settings', function (Blueprint $table) {
            $table->id();
            $table->string('bakery_name')->default('Minha Confeitaria');
            $table->string('owner_name')->default('');
            $table->string('whatsapp')->default('');
            $table->string('pix_key')->default('');
            $table->string('pix_city')->default('Brasil');
            $table->json('categories')->nullable();
            $table->json('working_days')->nullable();
            $table->unsignedInteger('daily_order_limit')->default(5);
            $table->unsignedInteger('default_margin_percent')->default(100);
            $table->timestamp('onboarding_completed_at')->nullable();
            $table->boolean('is_demo_seeded')->default(false);
            $table->string('menu_pdf_path')->nullable();
            $table->timestamp('menu_pdf_generated_at')->nullable();
            $table->string('menu_pdf_status')->default('idle');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bakery_settings');
    }
};
