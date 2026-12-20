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
        Schema::create('item_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('item_ref')->index();
            $table->string('title');
            $table->date('action_date');
            $table->string('link', 2048)->nullable();
            $table->unsignedInteger('sales_quantity')->default(0);
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();

            $table->index(['item_ref', 'action_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_actions');
    }
};
