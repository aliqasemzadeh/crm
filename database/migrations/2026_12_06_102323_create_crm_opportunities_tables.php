<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_opportunities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->index();
            $table->unsignedBigInteger('contact_id')->nullable()->index();
            $table->text('description');
            $table->string('source', 30);
            $table->string('setad_need_number')->nullable();
            $table->string('status', 30)->default('new')->index();
            $table->unsignedBigInteger('price')->nullable();
            $table->unsignedBigInteger('profit_amount')->nullable();
            $table->unsignedBigInteger('profit_set_by')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('last_editor_id')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('crm_opportunity_invoice', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('opportunity_id')->index();
            $table->unsignedInteger('invoice_id')->index();
            $table->string('invoice_number')->index();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->timestamps();

            $table->unique(['opportunity_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_opportunity_invoice');
        Schema::dropIfExists('crm_opportunities');
    }
};
