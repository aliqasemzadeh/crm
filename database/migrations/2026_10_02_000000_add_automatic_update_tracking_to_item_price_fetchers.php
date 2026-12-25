<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_price_fetchers', function (Blueprint $table): void {
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_price_change_at')->nullable();
            $table->timestamp('last_alert_at')->nullable();
            $table->string('price_unit', 8)->nullable();
            $table->index('last_attempt_at');
            $table->index('item_id');
        });

        Schema::create('item_price_fetch_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_price_fetcher_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at');
            $table->string('status');
            $table->bigInteger('previous_price')->nullable();
            $table->bigInteger('received_price')->nullable();
            $table->string('unit', 8)->nullable();
            $table->bigInteger('change_amount')->nullable();
            $table->unsignedBigInteger('floor_toman');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_price_fetch_attempts');

        Schema::table('item_price_fetchers', function (Blueprint $table): void {
            $table->dropIndex(['last_attempt_at']);
            $table->dropIndex(['item_id']);
            $table->dropColumn(['last_attempt_at', 'last_success_at', 'last_price_change_at', 'last_alert_at', 'price_unit']);
        });
    }
};
