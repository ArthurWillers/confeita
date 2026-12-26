<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->dateTime('delivery_at');
            $table->string('delivery_type', 20)->default('pickup');
            $table->string('delivery_address')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('total_cents')->default(0);
            $table->unsignedInteger('deposit_cents')->default(0);
            $table->timestamp('deposit_paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->index(['delivery_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
