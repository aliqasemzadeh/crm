<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_opportunity_activities', function (Blueprint $table) {
            $table->text('completion_note')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('crm_opportunity_activities', function (Blueprint $table) {
            $table->dropColumn('completion_note');
        });
    }
};
