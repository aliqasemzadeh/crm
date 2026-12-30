<?php

namespace Tests\Feature\Sale;

use App\Livewire\Panels\Accounting\PriceNote\Fetchers as PriceNoteFetchers;
use App\Livewire\Panels\Sale\ItemPrice\FetcherCard;
use App\Livewire\Panels\Sale\ItemPrice\Fetchers;
use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Models\User;
use App\Services\Sale\SaleItemPriceStockSnapshot;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\UsesHrSqliteDatabase;
use Tests\TestCase;

use function Livewire\on;

class ItemPriceFetchersTest extends TestCase
{
    use UsesHrSqliteDatabase;

    private const REFRESH_EVENT = 'panels.sale.item-price.items.refresh';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHrSqliteDatabase();
        $this->setUpSepidarSqlite();

        Cache::put('fetcher-receipt-sqlsrv-down', true, now()->addMinutes(5));
        // The real snapshot talks to redis directly, whatever CACHE_STORE says.
        $this->mock(SaleItemPriceStockSnapshot::class)->shouldIgnoreMissing();

        $this->user = User::query()->create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'mobile' => '09120000031',
            'email' => 'fetchers@example.test',
            'password' => 'password',
        ]);
        foreach (['sales_item_fetchers', 'sales_item_index'] as $permission) {
            Permission::findOrCreate($permission, 'web');
            $this->user->givePermissionTo($permission);
        }
    }

    public function test_fetcher_can_be_created_from_the_form(): void
    {
        $this->manage(10049)
            ->call('create')
            ->set('form.fetcher', 'FafaitPriceFetcher')
            ->set('form.link', 'https://fafait.net/product/a')
            ->set('form.floor', 5000)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched(self::REFRESH_EVENT)
            ->assertSee('https://fafait.net/product/a');

        $row = ItemPriceFetcher::query()->sole();
        $this->assertSame(10049, (int) $row->item_id);
        $this->assertSame(500, (int) $row->floor_toman);
    }

    public function test_editing_the_link_updates_the_row_and_clears_the_old_result(): void
    {
        $row = $this->makeFetcher();

        $this->manage(10049)
            ->call('edit', $row->id)
            ->assertSet('form.fetcher', 'FafaitPriceFetcher')
            ->assertSet('form.link', 'https://fafait.net/product/a')
            ->set('form.link', 'https://fafait.net/product/b')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched(self::REFRESH_EVENT)
            ->assertSet('editingId', null);

        $fresh = ItemPriceFetcher::query()->sole();
        $this->assertSame($row->id, $fresh->id);
        $this->assertSame('https://fafait.net/product/b', $fresh->link);
        $this->assertNull($fresh->price);
        $this->assertNull($fresh->last_test);
    }

    public function test_editing_only_the_floor_keeps_the_last_price_and_test(): void
    {
        $row = $this->makeFetcher();

        $this->manage(10049)
            ->call('edit', $row->id)
            ->set('form.floor', 20000)
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $row->fresh();
        $this->assertSame(2000, (int) $fresh->floor_toman);
        $this->assertSame('100000', $fresh->price);
        $this->assertSame(100000, $fresh->last_test['amount']);
    }

    public function test_invalid_link_is_rejected(): void
    {
        $this->manage(10049)
            ->call('create')
            ->set('form.fetcher', 'FafaitPriceFetcher')
            ->set('form.link', 'not-a-url')
            ->call('save')
            ->assertHasErrors('form.link');

        $this->assertSame(0, ItemPriceFetcher::query()->count());
    }

    public function test_sale_form_accepts_a_pasted_link_with_spaces_around_it(): void
    {
        $this->manage(10049)
            ->call('create')
            ->set('form.fetcher', 'MytisfoonPriceFetcher')
            ->set('form.link', ' https://mytisfoon.com/product/kingmax-zeus-3200mhz-ddr4-8g/ ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(
            'https://mytisfoon.com/product/kingmax-zeus-3200mhz-ddr4-8g/',
            ItemPriceFetcher::query()->sole()->link
        );
    }

    public function test_price_note_form_accepts_a_pasted_link_with_spaces_around_it(): void
    {
        Livewire::actingAs($this->user)
            ->test(PriceNoteFetchers::class)
            ->set('itemId', 10049)
            ->set('fetcher', 'MytisfoonPriceFetcher')
            ->set('link', ' https://mytisfoon.com/product/kingmax-zeus-3200mhz-ddr4-8g/?utm_source=Torob ')
            ->call('add')
            ->assertHasNoErrors();

        $this->assertSame(
            'https://mytisfoon.com/product/kingmax-zeus-3200mhz-ddr4-8g/?utm_source=Torob',
            ItemPriceFetcher::query()->sole()->link
        );
    }

    public function test_fetcher_of_another_item_cannot_be_edited(): void
    {
        $row = $this->makeFetcher(['item_id' => 777]);

        $this->expectException(ModelNotFoundException::class);
        $this->manage(10049)->call('edit', $row->id);
    }

    public function test_card_drops_its_cached_rows_on_refresh(): void
    {
        $row = $this->makeFetcher();
        $card = Livewire::withoutLazyLoading()
            ->actingAs($this->user)
            ->test(FetcherCard::class, ['itemId' => 10049])
            ->assertSee('fafait.net');

        $row->update(['link' => 'https://sikaskala.com/product/c']);

        $card->dispatch(self::REFRESH_EVENT)
            ->assertSee('sikaskala.com')
            ->assertDontSee('fafait.net')
            ->assertNotDispatched(self::REFRESH_EVENT);
    }

    public function test_fetchers_page_list_follows_changes(): void
    {
        // The flag is normally set from the route name, which component tests do not have.
        $off = on('render', function ($component): void {
            if (property_exists($component, 'fetcherPage')) {
                $component->fetcherPage = true;
                $component->viewMode = 'list';
            }
        });

        try {
            $row = $this->makeFetcher();
            $page = Livewire::actingAs($this->user)
                ->test('pages::panels.sale.item.index')
                ->set('siteCodeFilter', 'with_site_code')
                ->assertSee('Sample item')
                ->assertSee('fafait.net');

            $row->update(['link' => 'https://sikaskala.com/product/c']);
            $page->dispatch(self::REFRESH_EVENT)
                ->assertSee('sikaskala.com')
                ->assertDontSee('fafait.net');

            $page->set('siteCodeFilter', 'without_fetcher')->assertDontSee('Sample item');
            $row->delete();
            $page->dispatch(self::REFRESH_EVENT)->assertSee('Sample item');
        } finally {
            $off();
        }
    }

    private function manage(int $itemId)
    {
        return Livewire::actingAs($this->user)
            ->test(Fetchers::class)
            ->dispatch('panels.sale.item-price.fetchers.assign-data', id: $itemId)
            ->assertSet('itemId', $itemId);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function makeFetcher(array $extra = []): ItemPriceFetcher
    {
        return ItemPriceFetcher::query()->create(array_merge([
            'item_id' => 10049,
            'fetcher' => 'FafaitPriceFetcher',
            'link' => 'https://fafait.net/product/a',
            'output_unit' => 'toman',
            'floor_toman' => 0,
            'price' => '100000',
            'last_test' => [
                'amount' => 100000,
                'unit' => 'toman',
                'toman' => 100000,
                'basis' => 'تنظیم دستی',
                'status' => 'قبول',
                'at' => '2026-12-30 12:00:00',
            ],
        ], $extra));
    }

    private function setUpSepidarSqlite(): void
    {
        config(['database.connections.sqlsrv' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('sqlsrv');
        $db = DB::connection('sqlsrv');
        // SQLite rejects "schema"."table".* in a select list.
        $db->setQueryGrammar(new class($db) extends SQLiteGrammar
        {
            public function compileSelect(Builder $query)
            {
                return str_replace('"INV"."Item".*', '"Item".*', parent::compileSelect($query));
            }
        });

        foreach (['INV', 'GNR', 'FMK'] as $schema) {
            $db->statement("ATTACH DATABASE ':memory:' AS {$schema}");
        }

        $db->statement('CREATE TABLE INV.Item (ItemID INTEGER PRIMARY KEY, Code TEXT, Title TEXT, IranCode TEXT, CodingGroupRef INTEGER, Creator INTEGER, CreationDate TEXT)');
        $db->statement('CREATE TABLE INV.ItemStockSummary (ItemRef INTEGER, FiscalYearRef TEXT, Quantity REAL)');
        $db->statement('CREATE TABLE INV.ItemImage (ItemImageID INTEGER PRIMARY KEY, ItemRef INTEGER, Thumbnail BLOB)');
        $db->statement('CREATE TABLE INV.InventoryReceipt (InventoryReceiptID INTEGER PRIMARY KEY, IsReturn INTEGER)');
        $db->statement('CREATE TABLE INV.InventoryReceiptItem (InventoryReceiptItemID INTEGER PRIMARY KEY, InventoryReceiptRef INTEGER, ItemRef INTEGER, Fee REAL, Price REAL, Quantity REAL, Tax REAL)');
        $db->statement('CREATE TABLE GNR."Grouping" (GroupingID INTEGER PRIMARY KEY, ParentGroupRef INTEGER, EntityType TEXT, Title TEXT)');
        $db->statement('CREATE TABLE FMK.User (UserID INTEGER PRIMARY KEY, Name TEXT)');
        $db->statement("INSERT INTO INV.Item VALUES (10049, 'C-1', 'Sample item', '555', 1, 1, '2026-12-01')");
        $db->statement('INSERT INTO INV.ItemStockSummary VALUES (10049, ?, 3)', [(string) config('sepidar.FiscalYearRef')]);
    }
}
