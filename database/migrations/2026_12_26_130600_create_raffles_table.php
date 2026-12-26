<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('raffles', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->unsignedInteger('ticket_price_cents');
            $table->unsignedInteger('total_numbers');
            $table->date('draw_date');
            $table->string('status', 20)->default('open');
            $table->unsignedInteger('winner_number')->nullable();
            $table->string('winner_name')->nullable();
            $table->string('winner_phone')->nullable();
            $table->timestamp('drawn_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('raffles');
    }
};
