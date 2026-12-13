<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Simulated calls stay out of spend, quota and budget: every query filters on it.
        Schema::table('ai_call_logs', function (Blueprint $table) {
            $table->boolean('is_fake')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('ai_call_logs', function (Blueprint $table) {
            $table->dropIndex(['is_fake']);
            $table->dropColumn('is_fake');
        });
    }
};
