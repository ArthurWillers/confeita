<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingredients', function (Blueprint $table) {
            $table->string('kind', 20)->default('ingredient')->after('name');
            $table->decimal('stock_quantity', 12, 2)->default(0)->after('package_price_cents');
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('ingredient_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingredient_id')->constrained('ingredients')->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->unsignedInteger('total_paid_cents');
            $table->date('purchased_at');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredient_purchases');
        Schema::dropIfExists('suppliers');
        Schema::table('ingredients', function (Blueprint $table) {
            $table->dropColumn(['kind', 'stock_quantity']);
        });
    }
};
