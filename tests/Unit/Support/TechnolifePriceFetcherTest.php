<?php

namespace Tests\Unit\Support;

use App\Support\FetcherOutOfStockException;
use App\Support\TechnolifePriceFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TechnolifePriceFetcherTest extends TestCase
{
    public function test_in_stock_product_uses_main_seller_price(): void
    {
        Http::fake([
            'www.technolife.com/*' => Http::response($this->inStockHtml(), 200),
        ]);

        $price = TechnolifePriceFetcher::fetchPrice(
            'https://www.technolife.com/product-61733/asus-prime-h610m-r-si-d5'
        );

        $this->assertSame(17600000, $price);
        $this->assertNotSame(19008000, $price);
        $this->assertNotSame(26200000, $price);
    }

    public function test_out_of_stock_product_does_not_use_alternative_product_price(): void
    {
        Http::fake([
            'www.technolife.com/*' => Http::response($this->outOfStockHtml(), 200),
        ]);

        $this->expectException(FetcherOutOfStockException::class);

        TechnolifePriceFetcher::fetchPrice(
            'https://www.technolife.com/product-161384/rtx-5070-ti-windforce-oc-sff-16g'
        );
    }

    public function test_discounted_price_is_preferred_over_normal_price(): void
    {
        Http::fake([
            'www.technolife.com/*' => Http::response($this->discountedHtml(), 200),
        ]);

        $price = TechnolifePriceFetcher::fetchPrice(
            'https://www.technolife.com/product-100/discounted'
        );

        $this->assertSame(15000000, $price);
    }

    private function inStockHtml(): string
    {
        $nextData = [
            'props' => [
                'pageProps' => [
                    'dehydratedState' => [
                        'queries' => [
                            [
                                'state' => [
                                    'data' => [
                                        'product_info' => [
                                            'is_available' => true,
                                            'color_items' => [
                                                [
                                                    'price' => 17600000,
                                                    'discounted_price' => 17600000,
                                                    'available' => 1,
                                                ],
                                            ],
                                        ],
                                        'seller_items_component' => [
                                            [
                                                'seller_items' => [
                                                    [
                                                        'price' => 17600000,
                                                        'discounted_price' => 17600000,
                                                        'available' => 1,
                                                    ],
                                                ],
                                                'cluster_seller_items' => [
                                                    [
                                                        'seller_items' => [
                                                            [
                                                                'price' => 19008000,
                                                                'discounted_price' => 19008000,
                                                                'available' => 1,
                                                            ],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                        'related_products' => [
                                            [
                                                'TabContent' => [
                                                    ['normal_price' => 26200000],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return '<!DOCTYPE html><html><body>'
            .'<p class="text-[19px] font-semiBold !leading-5 xl:text-[22px] text-primary-shade-1">17,600,000</p>'
            .'<p class=" text-sm font-semiBold leading-8 text-primary-shade-1">26,200,000</p>'
            .'<script id="__NEXT_DATA__" type="application/json">'.json_encode($nextData).'</script>'
            .'</body></html>';
    }

    private function outOfStockHtml(): string
    {
        $nextData = [
            'props' => [
                'pageProps' => [
                    'isUnavailable' => false,
                    'dehydratedState' => [
                        'queries' => [
                            [
                                'state' => [
                                    'data' => [
                                        'product_info' => [
                                            'is_available' => false,
                                            'color_items' => [],
                                        ],
                                        'related_products' => [
                                            [
                                                'TabContent' => [
                                                    [
                                                        'name' => 'کارت گرافیک ایسوس مدل PRIME GeForce RTX 5070 Ti 16GB GDDR7 OC',
                                                        'normal_price' => 585000000,
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return '<!DOCTYPE html><html><body>'
            .'<span>ناموجود</span>'
            .'<p>این محصول در حال حاضر موجود نیست. می‌توانید از محصولات جایگزین در بالای صفحه دیدن نمایید.</p>'
            .'<h2 id="alternative_product">محصولات جایگزین</h2>'
            .'<p class=" text-sm font-semiBold leading-8 text-primary-shade-1 2md:text-lg lg:text-xl">585,000,000</p>'
            .'<script type="application/ld+json">{"@type":"Product","name":"RTX 5070 Ti","sku":"161384"}</script>'
            .'<script id="__NEXT_DATA__" type="application/json">'.json_encode($nextData).'</script>'
            .'</body></html>';
    }

    private function discountedHtml(): string
    {
        $nextData = [
            'props' => [
                'pageProps' => [
                    'dehydratedState' => [
                        'queries' => [
                            [
                                'state' => [
                                    'data' => [
                                        'product_info' => [
                                            'is_available' => true,
                                            'color_items' => [
                                                [
                                                    'price' => 18000000,
                                                    'discounted_price' => 15000000,
                                                    'available' => 1,
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return '<!DOCTYPE html><html><body>'
            .'<script id="__NEXT_DATA__" type="application/json">'.json_encode($nextData).'</script>'
            .'</body></html>';
    }
}
