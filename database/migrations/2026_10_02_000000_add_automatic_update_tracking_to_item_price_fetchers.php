<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->convertFetchersTableToInnoDb();

        Schema::table('item_price_fetchers', function (Blueprint $table): void {
            if (! Schema::hasColumn('item_price_fetchers', 'last_attempt_at')) {
                $table->timestamp('last_attempt_at')->nullable();
            }

            if (! Schema::hasColumn('item_price_fetchers', 'last_success_at')) {
                $table->timestamp('last_success_at')->nullable();
            }

            if (! Schema::hasColumn('item_price_fetchers', 'last_price_change_at')) {
                $table->timestamp('last_price_change_at')->nullable();
            }

            if (! Schema::hasColumn('item_price_fetchers', 'last_alert_at')) {
                $table->timestamp('last_alert_at')->nullable();
            }

            if (! Schema::hasColumn('item_price_fetchers', 'price_unit')) {
                $table->string('price_unit', 8)->nullable();
            }
        });

        Schema::table('item_price_fetchers', function (Blueprint $table): void {
            if (! Schema::hasIndex('item_price_fetchers', ['last_attempt_at'])) {
                $table->index('last_attempt_at');
            }

            if (! Schema::hasIndex('item_price_fetchers', ['item_id'])) {
                $table->index('item_id');
            }
        });

        if (! Schema::hasTable('item_price_fetch_attempts')) {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('item_price_fetch_attempts');

        Schema::table('item_price_fetchers', function (Blueprint $table): void {
            if (Schema::hasIndex('item_price_fetchers', ['last_attempt_at'])) {
                $table->dropIndex(['last_attempt_at']);
            }

            if (Schema::hasIndex('item_price_fetchers', ['item_id'])) {
                $table->dropIndex(['item_id']);
            }

            $columns = array_values(array_filter(
                ['last_attempt_at', 'last_success_at', 'last_price_change_at', 'last_alert_at', 'price_unit'],
                fn (string $column): bool => Schema::hasColumn('item_price_fetchers', $column),
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }

    private function convertFetchersTableToInnoDb(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        $table = DB::selectOne(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [Schema::getConnection()->getDatabaseName(), 'item_price_fetchers'],
        );

        $engine = $table->ENGINE ?? $table->engine ?? null;

        if (is_string($engine) && strcasecmp($engine, 'InnoDB') === 0) {
            return;
        }

        DB::statement('ALTER TABLE item_price_fetchers ENGINE = InnoDB');
    }
};
