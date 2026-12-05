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
        Schema::create('item_usdt_price_stats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('item_id')->unique();

            $table->decimal('purchase_avg_usdt', 18, 6)->nullable();
            $table->decimal('purchase_min_usdt', 18, 6)->nullable();
            $table->date('purchase_min_date')->nullable();
            $table->decimal('purchase_max_usdt', 18, 6)->nullable();
            $table->date('purchase_max_date')->nullable();
            $table->decimal('purchase_first_usdt', 18, 6)->nullable();
            $table->date('purchase_first_date')->nullable();
            $table->decimal('purchase_last_usdt', 18, 6)->nullable();
            $table->date('purchase_last_date')->nullable();

            $table->decimal('sale_avg_usdt', 18, 6)->nullable();
            $table->decimal('sale_min_usdt', 18, 6)->nullable();
            $table->date('sale_min_date')->nullable();
            $table->decimal('sale_max_usdt', 18, 6)->nullable();
            $table->date('sale_max_date')->nullable();
            $table->decimal('sale_first_usdt', 18, 6)->nullable();
            $table->date('sale_first_date')->nullable();
            $table->decimal('sale_last_usdt', 18, 6)->nullable();
            $table->date('sale_last_date')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_usdt_price_stats');
    }
};
