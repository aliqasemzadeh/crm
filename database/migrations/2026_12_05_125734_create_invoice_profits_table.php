<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_profits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_ref')->index();
            $table->unsignedBigInteger('invoice_item_ref')->unique();
            $table->unsignedBigInteger('item_ref')->nullable()->index();
            $table->unsignedBigInteger('buy_receipt_item_ref')->nullable();
            $table->decimal('buy_fee_irr', 18, 0)->nullable();
            $table->decimal('buy_price_irr', 18, 0)->nullable();
            $table->decimal('sell_price_irr', 18, 0)->nullable();
            $table->decimal('profit_irr', 18, 0)->nullable();
            $table->decimal('buy_price_usdt', 18, 6)->nullable();
            $table->decimal('sell_price_usdt', 18, 6)->nullable();
            $table->decimal('profit_usdt', 18, 6)->nullable();
            $table->unsignedBigInteger('buy_rate_irr')->nullable();
            $table->unsignedBigInteger('sell_rate_irr')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_profits');
    }
};
