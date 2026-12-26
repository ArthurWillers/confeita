<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('unit', 10)->default('g');
            $table->decimal('package_quantity', 10, 2)->default(1);
            $table->unsignedInteger('package_price_cents')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::table('recipe_ingredients', function (Blueprint $table) {
            $table->foreignId('ingredient_id')->nullable()->after('product_id')->constrained('ingredients')->nullOnDelete();
            $table->decimal('used_quantity', 10, 2)->nullable()->after('quantity_label');
            $table->string('used_unit', 10)->nullable()->after('used_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('recipe_ingredients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ingredient_id');
            $table->dropColumn(['used_quantity', 'used_unit']);
        });

        Schema::dropIfExists('ingredients');
    }
};
