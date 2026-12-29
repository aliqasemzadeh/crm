<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_torob_price_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('item_id')->unique();
            $table->text('torob_url')->nullable();
            $table->string('torob_product_key', 36)->nullable();
            $table->string('torob_title')->nullable();
            $table->json('own_shop_names')->nullable();
            $table->unsignedBigInteger('min_price_rial')->default(0);
            $table->unsignedBigInteger('step_amount_rial')->default(0);
            $table->unsignedBigInteger('max_price_rial')->nullable();
            $table->string('status')->default('idle');
            $table->string('last_competitor_shop')->nullable();
            $table->unsignedBigInteger('last_competitor_price_rial')->nullable();
            $table->unsignedBigInteger('last_target_price_rial')->nullable();
            $table->json('last_offers')->nullable();
            $table->json('last_reference_prices')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_torob_price_rules');
    }
};
