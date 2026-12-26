<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_records', function (Blueprint $table) {
            $table->string('status')->default('pending')->index()->after('is_device_approved');
            $table->unsignedBigInteger('reviewed_by')->nullable()->index()->after('status');
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('admin_note')->nullable()->after('reviewed_at');
        });

        // Existing punches are treated as already reviewed so the review queue starts clean.
        DB::table('hr_records')->update(['status' => 'approved']);
    }

    public function down(): void
    {
        Schema::table('hr_records', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['reviewed_by']);
            $table->dropColumn(['status', 'reviewed_by', 'reviewed_at', 'admin_note']);
        });
    }
};
