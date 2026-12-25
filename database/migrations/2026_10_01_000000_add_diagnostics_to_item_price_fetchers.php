<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('item_price_fetchers', function (Blueprint $table) {
            $table->unsignedBigInteger('floor_toman')->default(0);
            $table->string('output_unit', 8)->default('auto');
            $table->json('last_test')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('item_price_fetchers', fn (Blueprint $table) => $table->dropColumn(['floor_toman', 'output_unit', 'last_test']));
    }
};
