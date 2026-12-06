<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_customers', function (Blueprint $table) {
            if (! Schema::hasColumn('crm_customers', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('party_id')->index();
            }

            if (! Schema::hasColumn('crm_customers', 'last_editor_id')) {
                $table->unsignedBigInteger('last_editor_id')->nullable()->after('created_by')->index();
            }

            if (! Schema::hasColumn('crm_customers', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('crm_customer_contacts', function (Blueprint $table) {
            if (! Schema::hasColumn('crm_customer_contacts', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('title')->index();
            }

            if (! Schema::hasColumn('crm_customer_contacts', 'last_editor_id')) {
                $table->unsignedBigInteger('last_editor_id')->nullable()->after('created_by')->index();
            }

            if (! Schema::hasColumn('crm_customer_contacts', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('crm_customer_contacts', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('crm_customer_contacts', 'created_by') ? 'created_by' : null,
                Schema::hasColumn('crm_customer_contacts', 'last_editor_id') ? 'last_editor_id' : null,
                Schema::hasColumn('crm_customer_contacts', 'deleted_at') ? 'deleted_at' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('crm_customers', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('crm_customers', 'created_by') ? 'created_by' : null,
                Schema::hasColumn('crm_customers', 'last_editor_id') ? 'last_editor_id' : null,
                Schema::hasColumn('crm_customers', 'deleted_at') ? 'deleted_at' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
