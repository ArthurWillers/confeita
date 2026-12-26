<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description', 280)->nullable();
            $table->string('photo_path')->nullable();
            $table->unsignedInteger('price_cents');
            $table->string('unit', 20)->default('un');
            $table->string('availability', 20)->default('available');
            $table->unsignedInteger('min_lead_days')->default(1);
            $table->unsignedInteger('packaging_cost_cents')->default(0);
            $table->unsignedInteger('energy_cost_cents')->default(0);
            $table->unsignedInteger('yield_quantity')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->index(['is_active', 'availability']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
