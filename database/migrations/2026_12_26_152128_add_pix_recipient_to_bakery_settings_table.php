<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bakery_settings', function (Blueprint $table) {
            $table->string('pix_recipient', 100)->default('')->after('whatsapp');
        });
    }

    public function down(): void
    {
        Schema::table('bakery_settings', function (Blueprint $table) {
            $table->dropColumn('pix_recipient');
        });
    }
};
