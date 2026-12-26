<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bakery_settings', function (Blueprint $table) {
            $table->string('working_hours', 40)->default('09:00 às 18:00')->after('working_days');
        });
    }

    public function down(): void
    {
        Schema::table('bakery_settings', function (Blueprint $table) {
            $table->dropColumn('working_hours');
        });
    }
};
