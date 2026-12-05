<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('item_usdt_prices', function (Blueprint $table) {
            $table->unsignedBigInteger('item_ref')->nullable()->after('sepidar_item_id');
            $table->index('item_ref');
            $table->index(['item_type', 'item_ref']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('item_usdt_prices', function (Blueprint $table) {
            $table->dropIndex(['item_type', 'item_ref']);
            $table->dropIndex(['item_ref']);
            $table->dropColumn('item_ref');
        });
    }
};
