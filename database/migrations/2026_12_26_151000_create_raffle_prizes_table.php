<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raffles', function (Blueprint $table) {
            $table->boolean('allow_repeat_winners')->default(false)->after('status');
        });

        Schema::create('raffle_prizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raffle_id')->constrained('raffles')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description', 160);
            $table->unsignedSmallInteger('winner_number')->nullable();
            $table->string('winner_name', 120)->nullable();
            $table->string('winner_phone', 30)->nullable();
            $table->timestamp('drawn_at')->nullable();
            $table->timestamps();

            $table->unique(['raffle_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('raffle_prizes');

        Schema::table('raffles', function (Blueprint $table) {
            $table->dropColumn('allow_repeat_winners');
        });
    }
};
