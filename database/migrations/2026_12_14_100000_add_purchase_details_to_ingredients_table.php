<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A price is for a pack ("2.19 for 250 g"): price, purchase_quantity and unit belong together.
        Schema::table('ingredients', function (Blueprint $table) {
            $table->decimal('purchase_quantity', 10, 3)->default(1)->after('unit');
            $table->string('price_source', 20)->default('manual')->after('price');
            $table->timestamp('price_observed_at')->nullable()->after('price_source');
        });
    }

    public function down(): void
    {
        Schema::table('ingredients', function (Blueprint $table) {
            $table->dropColumn(['purchase_quantity', 'price_source', 'price_observed_at']);
        });
    }
};
