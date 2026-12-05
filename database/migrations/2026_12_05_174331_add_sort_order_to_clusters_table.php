<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('clusters', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->index()->after('is_active');
        });

        $ids = DB::table('clusters')->orderBy('id')->pluck('id');
        foreach ($ids as $index => $id) {
            DB::table('clusters')->where('id', $id)->update(['sort_order' => $index]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clusters', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
