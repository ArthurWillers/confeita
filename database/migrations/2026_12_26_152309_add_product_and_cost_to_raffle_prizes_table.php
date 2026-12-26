<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raffle_prizes', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('raffle_id')->constrained('products')->nullOnDelete();
            $table->string('prize_type', 20)->default('custom')->after('position');
            $table->decimal('quantity', 8, 2)->default(1)->after('description');
            $table->unsignedInteger('cost_cents')->default(0)->after('quantity');
            $table->unsignedInteger('sale_value_cents')->default(0)->after('cost_cents');
        });
    }

    public function down(): void
    {
        Schema::table('raffle_prizes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn(['prize_type', 'quantity', 'cost_cents', 'sale_value_cents']);
        });
    }
};
