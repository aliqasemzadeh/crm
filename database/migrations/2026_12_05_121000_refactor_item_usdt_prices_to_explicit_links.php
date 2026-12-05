<?php

use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\SLS\InvoiceItem;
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
        if (! Schema::hasTable('item_usdt_prices') || ! Schema::hasColumn('item_usdt_prices', 'priceable_type')) {
            return;
        }

        Schema::table('item_usdt_prices', function (Blueprint $table) {
            $table->string('item_type', 32)->nullable()->after('id');
            $table->unsignedBigInteger('sepidar_item_id')->nullable()->after('item_type');
        });

        DB::table('item_usdt_prices')->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $itemType = match ($row->priceable_type) {
                    InvoiceItem::class => 'invoice_item',
                    InventoryReceiptItem::class => 'inventory_receipt_item',
                    default => null,
                };

                if ($itemType === null) {
                    DB::table('item_usdt_prices')->where('id', $row->id)->delete();

                    continue;
                }

                DB::table('item_usdt_prices')->where('id', $row->id)->update([
                    'item_type' => $itemType,
                    'sepidar_item_id' => $row->priceable_id,
                ]);
            }
        });

        DB::table('item_usdt_prices')
            ->where(function ($query) {
                $query->whereNull('item_type')->orWhereNull('sepidar_item_id');
            })
            ->delete();

        Schema::table('item_usdt_prices', function (Blueprint $table) {
            $table->dropUnique(['priceable_type', 'priceable_id']);
            $table->dropColumn(['priceable_type', 'priceable_id']);
        });

        // Recreate table with non-null columns to avoid doctrine/dbal change().
        Schema::rename('item_usdt_prices', 'item_usdt_prices_legacy');

        Schema::create('item_usdt_prices', function (Blueprint $table) {
            $table->id();
            $table->string('item_type', 32);
            $table->unsignedBigInteger('sepidar_item_id');
            $table->unsignedBigInteger('rate_irr');
            $table->decimal('price_usdt', 18, 6);
            $table->date('rate_date');
            $table->timestamps();

            $table->unique(['item_type', 'sepidar_item_id']);
            $table->index('rate_date');
        });

        DB::table('item_usdt_prices_legacy')->orderBy('id')->chunkById(500, function ($rows) {
            $payload = [];

            foreach ($rows as $row) {
                $payload[] = [
                    'item_type' => $row->item_type,
                    'sepidar_item_id' => $row->sepidar_item_id,
                    'rate_irr' => $row->rate_irr,
                    'price_usdt' => $row->price_usdt,
                    'rate_date' => $row->rate_date,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            }

            if ($payload !== []) {
                DB::table('item_usdt_prices')->insert($payload);
            }
        });

        Schema::drop('item_usdt_prices_legacy');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('item_usdt_prices') || ! Schema::hasColumn('item_usdt_prices', 'item_type')) {
            return;
        }

        Schema::rename('item_usdt_prices', 'item_usdt_prices_new');

        Schema::create('item_usdt_prices', function (Blueprint $table) {
            $table->id();
            $table->string('priceable_type');
            $table->unsignedBigInteger('priceable_id');
            $table->unsignedBigInteger('rate_irr');
            $table->decimal('price_usdt', 18, 6);
            $table->date('rate_date');
            $table->timestamps();

            $table->unique(['priceable_type', 'priceable_id']);
        });

        DB::table('item_usdt_prices_new')->orderBy('id')->chunkById(500, function ($rows) {
            $payload = [];

            foreach ($rows as $row) {
                $priceableType = match ($row->item_type) {
                    'invoice_item' => InvoiceItem::class,
                    'inventory_receipt_item' => InventoryReceiptItem::class,
                    default => null,
                };

                if ($priceableType === null) {
                    continue;
                }

                $payload[] = [
                    'priceable_type' => $priceableType,
                    'priceable_id' => $row->sepidar_item_id,
                    'rate_irr' => $row->rate_irr,
                    'price_usdt' => $row->price_usdt,
                    'rate_date' => $row->rate_date,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ];
            }

            if ($payload !== []) {
                DB::table('item_usdt_prices')->insert($payload);
            }
        });

        Schema::drop('item_usdt_prices_new');
    }
};
