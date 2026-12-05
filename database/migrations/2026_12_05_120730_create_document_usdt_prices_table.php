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
        Schema::create('document_usdt_prices', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 32);
            $table->unsignedBigInteger('sepidar_document_id');
            $table->unsignedBigInteger('rate_irr');
            $table->decimal('price_usdt', 18, 6);
            $table->date('rate_date');
            $table->timestamps();

            $table->unique(['document_type', 'sepidar_document_id']);
            $table->index('rate_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_usdt_prices');
    }
};
