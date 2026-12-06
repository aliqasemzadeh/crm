<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('crm_customer_contacts', 'phone')) {
            Schema::table('crm_customer_contacts', function (Blueprint $table) {
                $table->string('phone')->nullable()->after('title');
            });
        }

        DB::table('crm_customer_contacts')
            ->where(function ($query) {
                $query->whereNull('phone')->orWhere('phone', '');
            })
            ->update(['phone' => '-']);

        Schema::table('crm_customer_contacts', function (Blueprint $table) {
            $table->string('phone')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('crm_customer_contacts', 'phone')) {
            Schema::table('crm_customer_contacts', function (Blueprint $table) {
                $table->dropColumn('phone');
            });
        }
    }
};
