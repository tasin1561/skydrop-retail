<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Marketplace;
use App\Models\Product;
use App\Services\Catalog\CatalogService;
use App\Services\Catalog\CategoryGuesser;
use App\Services\Catalog\MarketResolver;
use App\Services\Catalog\ProductWriter;
use App\Services\Catalog\ProviderChain;
use App\Services\Catalog\UrlResolver;
use App\Services\Categories\CategoryMatcher;
use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Exceptions\SourceException;
use App\Sources\MeeshoSource;
use App\Sources\Parsers\AjioParser;
use App\Sources\Parsers\LenskartParser;
use App\Sources\Parsers\MeeshoParser;
use Database\Seeders\CategoryTreeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** AJIO, Lenskart and Meesho, on real pages (30 Dec 2026). */
class MoreStoresTest extends TestCase
{
    use RefreshDatabase;

    private function page(string $file): string
    {
        return (string) gzdecode((string) file_get_contents(__DIR__.'/../../Fixtures/'.$file));
    }

    /** Answers every provider call with one page and records the store addresses asked for. */
    private function fakeProviders(string $body, array &$asked): void
    {
        config(['retail.scrapedo.token' => 'test-token', 'retail.zyte.key' => 'test-key']);
        Http::fake(function (Request $r) use ($body, &$asked) {
            if (str_contains($r->url(), 'zyte.com')) {
                $asked[] = ['by' => 'zyte'] + $r->data();

                return Http::response(isset($r->data()['browserHtml']) ? ['statusCode' => 200, 'browserHtml' => $body] : ['statusCode' => 200, 'httpResponseBody' => base64_encode($body)]);
            }
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $asked[] = ['by' => 'scrapedo'] + $q;

            return Http::response($body, 200, ['Scrape.do-Request-Cost' => '1']);
        });
    }

    public function test_ajio_search_and_product(): void
    {
        $page = (new AjioParser)->listing(json_decode($this->page('ajio_search_kurti_p2.json.gz'), true));
        $this->assertCount(45, $page->items);
        $this->assertSame(1651, $page->pages);
        $first = $page->items[0];
        $this->assertSame(['aj702519042_navy', 'Maheshvi Women Floral Kurta', 170.0, 999.0, 3.6, 601], [$first['id'], $first['title'], $first['price_inr'], $first['mrp_inr'], $first['rating'], $first['reviews']]);
        $this->assertSame(['Women', 'Ethnic Wear', 'Kurtas'], $first['category_path']);
        $this->assertTrue(collect($page->items)->every(fn ($r) => $r['price_inr'] > 0 && $r['price_inr'] <= $r['mrp_inr'] && str_starts_with((string) $r['image'], 'https://assets.ajio.com/') && AjioParser::code($r['id'])));

        $d = json_decode($this->page('ajio_product_702125754_purple.json.gz'), true);
        $p = (new AjioParser)->product($d, 'aj702125754_purple');
        $this->assertSame([360.0, 1799.0, true], [$p['price_inr'], $p['mrp_inr'], $p['in_stock']]);
        $this->assertCount(5, $p['images']);
        $this->assertSame(['aj702125754_pink', 'aj702125754_green', 'aj702125754_grey'], array_values(array_filter(array_column($p['variants'], 'id'))));
        $sizes = array_values(array_filter($p['variants'], fn ($v) => $v['id'] === null));
        $this->assertSame(['XS', 'S', 'M', 'L', 'XL', 'XXL'], array_column(array_column($sizes, 'dimensions'), 'Size'));
        $this->assertSame('Purple / XS', $sizes[0]['label']);
        $this->assertSame('India', $p['specs']['Country of origin']);
        $this->assertSame('Women', $p['category_path'][0]);

        // a sold-out size cannot be picked, and the dearest size still on sale sets the price
        $d['variantOptions'][0]['stock'] = ['stockLevelStatus' => 'outOfStock', 'stockLevel' => 0];
        $d['variantOptions'][5]['priceData']['value'] = 399;
        $p = (new AjioParser)->product($d, 'aj702125754_purple');
        $this->assertSame(399.0, $p['price_inr']);
        $sizes = array_values(array_filter($p['variants'], fn ($v) => $v['id'] === null));
        $this->assertSame([false, true], array_slice(array_column($sizes, 'in_stock'), 0, 2));
        $this->assertSame([false, true], array_slice(array_column($sizes, 'selected'), 0, 2));
    }

    public function test_lenskart_listing_and_product(): void
    {
        $page = (new LenskartParser)->listing(json_decode($this->page('lenskart_category_sunglasses.json.gz'), true), 30);
        $this->assertCount(30, $page->items);
        $this->assertSame(43, $page->pages);
        $this->assertSame('Vincent Chase VC S11113 Polarized Square Sunglasses, Demi', $page->items[4]['title']);
        $this->assertSame(['Eyewear', 'Sunglasses', 'Square Sunglasses'], $page->items[4]['category_path']);
        $this->assertSame('Madonna Sunglasses', $page->items[0]['title']); // "BRANDED" is not a brand

        $web = LenskartParser::state($this->page('lenskart_search_aviator.html.gz'));
        $this->assertSame('22683', LenskartParser::categoryId($web));
        $rows = (new LenskartParser)->page($web)->items;
        $this->assertCount(12, $rows, 'glasses that need eye power are left out');

        $p = (new LenskartParser)->product(LenskartParser::state($this->page('lenskart_product_200513.html.gz')), 'lk200513');
        $this->assertSame(['Vincent Chase VC S14122 Square Sunglasses, Crystal', 1000.0, 1500.0, 4.8, 570, true], [$p['title'], $p['price_inr'], $p['mrp_inr'], $p['rating'], $p['reviews'], $p['in_stock']]);
        $this->assertGreaterThanOrEqual(8, count($p['images']));
        $this->assertCount(5, $p['star_breakdown']);
        $this->assertNotEmpty($p['review_list']);
        $this->assertSame('144 mm', $p['specs']['Frame width']);
        $this->assertSame([], $p['variants']);
    }

    public function test_meesho_category_search_and_product(): void
    {
        $list = (new MeeshoParser)->listing($this->page('meesho_category_kurta_sets.html.gz'));
        $this->assertGreaterThanOrEqual(19, count($list->items));
        $this->assertSame(['me-8vm3it', 'Cotton Woman Kurta Set With Pant', 230.0, 4.2, 1273], [$list->items[0]['id'], $list->items[0]['title'], $list->items[0]['price_inr'], $list->items[0]['rating'], $list->items[0]['reviews']]);

        $search = (new MeeshoParser)->listing($this->page('meesho_search_kurti.html.gz'));
        $this->assertCount(20, $search->items);
        $this->assertSame(20, $search->total);
        $this->assertSame(['me-5qsaci', 180.0, 4.0, 1303], [$search->items[1]['id'], $search->items[1]['price_inr'], $search->items[1]['rating'], $search->items[1]['reviews']]);

        $html = $this->page('meesho_product_joipha.html.gz');
        $p = (new MeeshoParser)->product(MeeshoParser::state($html), $html, 'me-joipha');
        $this->assertSame([342.0, 1199.0], [$p['price_inr'], $p['mrp_inr']], 'the dearest size on sale');
        $this->assertSame(['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'], array_column($p['variants'], 'label'));
        $this->assertSame(['Women', 'Women Ethnic Wear', 'Kurta Sets'], $p['category_path']);
        $this->assertSame([], $p['bullets']);
        $this->assertSame('Cotton', $p['specs']['Kurta fabric']);
        $gone = $this->page('meesho_gone.html.gz');
        $this->assertNull((new MeeshoParser)->product(MeeshoParser::state($gone), $gone, 'me-zzzzzz'));
    }

    public function test_ids_links_and_categories(): void
    {
        $links = new UrlResolver;
        $this->assertSame(['market' => 'ajio', 'id' => 'aj443118489_offwhite'], $links->resolve('https://www.ajio.com/avaasa-mix-n-match-women-foil-print/p/443118489_offwhite?user=old'));
        $this->assertSame(['market' => 'meesho', 'id' => 'me-joipha'], $links->resolve('meesho.com/s/p/joipha?utm_source=s'));
        $this->assertSame('lk200513', $links->resolve('https://www.lenskart.com/vincent-chase-vc-s14118-c7-sunglasses.html?productId=200513')['id']);
        $this->assertNull($links->resolve('https://www.meesho.com/kurta-sets-women/pl/3k9'));

        // a plain Lenskart link does not name the product: the page is looked at once
        config(['retail.scrapedo.token' => 't']);
        $asked = [];
        $this->fakeProviders($this->page('lenskart_product_200513.html.gz'), $asked);
        foreach ([1, 2] as $_) {
            $this->assertSame('lk200513', $links->resolve('https://www.lenskart.com/vincent-chase-vc-s14118-c7-sunglasses.html')['id']);
        }
        $this->assertCount(1, $asked);

        $market = fn (string $id) => app(MarketResolver::class)->forId($id);
        $this->assertSame(['ajio', 'ajio', 'lenskart', 'meesho', 'amazon'], array_map($market, ['aj443118489_offwhite', 'aj443118489001', 'lk200513', 'me-joipha', 'LK20051312']));
        $this->assertSame('fashion', (new CategoryGuesser)->guess('lenskart', 'Vincent Chase VC S14122 Square Sunglasses', ['Eyewear', 'Sunglasses']));

        $this->seed(CategoryTreeSeeder::class);
        $match = fn (string $m, string $title, array $crumbs = []) => app(CategoryMatcher::class)->match($m, $title, $crumbs)['path'] ?? null;
        $this->assertSame('fashion/eyewear/sunglasses/square-sunglasses', $match('lenskart', 'Vincent Chase VC S14122 Square Sunglasses, Crystal', ['Eyewear', 'Sunglasses', 'Square Sunglasses']));
        $this->assertSame('fashion/eyewear/sunglasses', $match('lenskart', 'Madonna Sunglasses', ['Eyewear', 'Sunglasses']));
        $this->assertSame('fashion/eyewear/sunglasses', $match('amazon', 'Ray-Ban Aviator Sunglasses'));
        $this->assertSame('fashion/women/clothing/kurtas-kurtis', $match('ajio', 'Maheshvi Women Floral Kurta', ['Women', 'Ethnic Wear', 'Kurtas']));
        $this->assertSame('fashion/women/clothing/sarees', $match('meesho', 'Banarasi silk saree', ['Women', 'Women Ethnic Wear', 'Sarees']));
        $this->assertSame('home-kitchen/furnishing/bedsheets', $match('meesho', 'Double bed cotton bedsheet with 2 pillow covers', ['Home & Kitchen', 'Home Textiles', 'Bedsheets']));
        $this->assertStringStartsWith('fashion', (string) $match('ajio', 'Performax Zen Pro'));
        $this->assertSame('fashion/women/clothing/tops-t-shirts', $match('ajio', 'theallchemy Women Relaxed Fit Round Neck T-shirt', ['Women', 'Western Wear', 'Tshirts']));
        $this->assertSame('fashion/women/clothing/tops-t-shirts', $match('ajio', 'Ajile by Pantaloons Women V-Neck Fitted T-Shirt'));
        $this->assertStringStartsWith('fashion/kids', (string) $match('ajio', 'MAX Boys Sandals with PU upper'));
        $this->assertSame('fashion/watches/womens-watches', $match('ajio', 'FOSSIL Women Analogue Watch', ['Women', 'Accessories', 'Watches']));

        // the department in a listing decides, not only the title
        $row = ['id' => 'aj700000001_red', 'market' => 'ajio', 'title' => 'ROCIA Open-Toe Slip-On Heeled Sandals', 'price_inr' => 900, 'mrp_inr' => 1200, 'image' => null, 'reviews' => 0];
        $path = fn (Product $p) => Category::query()->find($p->category_id)?->path;
        $this->assertStringStartsWith('fashion/women/footwear', (string) $path(app(ProductWriter::class)->listing($row + ['category_path' => ['Women', 'Footwear', 'Heeled Sandals']], 'zyte', false)));
    }

    public function test_addresses_asked_from_the_stores(): void
    {
        config(['retail.scrapedo.token' => 't']);
        $asked = [];
        $this->fakeProviders($this->page('ajio_search_kurti_p2.json.gz'), $asked);
        app('scrapedo.ajio')->search('kurti', 2, 'price_asc');
        $this->assertStringContainsString('currentPage=1&pageSize=45&format=json&query=kurti%3Aprce-asc&sortBy=prce-asc&text=kurti', $asked[0]['url']);
        $this->assertArrayNotHasKey('super', $asked[0]);
    }

    public function test_ajio_products_use_the_faster_route(): void
    {
        config(['retail.scrapedo.token' => 't']);
        $asked = [];
        $this->fakeProviders($this->page('ajio_product_702125754_purple.json.gz'), $asked);
        $this->assertSame('STYFUN Women Leaf Print Straight Kurti', app('scrapedo.ajio')->product('aj702125754_purple')->data['title']);
        $this->assertSame(['https://www.ajio.com/api/p/702125754_purple', 'true'], [$asked[0]['url'], $asked[0]['super']]);
    }

    public function test_lenskart_remembers_the_category_behind_a_search(): void
    {
        config(['retail.scrapedo.token' => 'test-token']);
        $urls = [];
        Http::fake(function (Request $r) use (&$urls) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $urls[] = $q['url'];

            return Http::response($this->page(str_contains($q['url'], '/search?') ? 'lenskart_search_aviator.html.gz' : 'lenskart_category_sunglasses.json.gz'));
        });
        $this->assertCount(30, app('scrapedo.lenskart')->search('Aviator')->items);
        $this->assertCount(30, app('scrapedo.lenskart')->search('aviator', 2, 'price_desc')->items);
        app('scrapedo.lenskart')->search('sunglasses');
        $this->assertSame([
            'https://www.lenskart.com/search?q=Aviator',
            'https://api-gateway.juno.lenskart.com/v2/products/category/22683?page=0&page-size=40',
            'https://api-gateway.juno.lenskart.com/v2/products/category/22683?page=1&page-size=40&sort=high_price',
            'https://api-gateway.juno.lenskart.com/v2/products/category/4062?page=0&page-size=40',
        ], $urls);
    }

    public function test_meesho_searches_use_category_pages_where_they_can(): void
    {
        foreach (["Women's Kurtis" => '3j0', 'saree' => '3iy', 'kurtis for women' => '3j0', 'men jeans' => '3nw', 'Bed sheets' => '3jm', 'women dresses' => '4ah', 'blue kurti' => null] as $q => $code) {
            $this->assertSame($code, MeeshoSource::pageFor($q), $q);
        }
        config(['retail.scrapedo.token' => 't']);
        $asked = [];
        $this->fakeProviders($this->page('meesho_search_kurti.html.gz'), $asked);
        // Scrape.do cannot show Meesho's search: the chain goes on to Zyte and does not count it as a failure
        config(['retail.sources.meesho' => ['scrapedo.meesho', 'zyte.meesho']]);
        foreach (range(1, 7) as $n) {
            $this->assertCount(20, app(ProviderChain::class)->search('meesho', "blue kurti $n", 1, 'relevance')->items);
        }
        $this->assertSame(['zyte'], array_values(array_unique(array_column($asked, 'by'))));
        $this->assertTrue($asked[0]['browserHtml']);
        app(ProviderChain::class)->search('meesho', 'kurta set for women', 1, 'relevance');
        $this->assertSame(['scrapedo', 'https://www.meesho.com/x/pl/3k9'], [end($asked)['by'], end($asked)['url']]);
        $this->assertSame([], app('zyte.meesho')->search('saree', 2)->items);
        $this->assertCount(8, $asked);
    }

    public function test_scrapfly_answers_meesho_searches_when_zyte_cannot(): void
    {
        config(['retail.zyte.key' => 'test-key', 'retail.scrapedo.token' => 'test-token', 'retail.scrapfly.key' => 'fly-key']);
        config(['retail.scrapedo.token' => 't']);
        $asked = [];
        Http::fake([
            'api.zyte.com/*' => Http::response(['title' => 'Website Ban'], 520),
            'api.scrapfly.io/*' => function (Request $r) use (&$asked) {
                $asked[] = $r->data();

                return Http::response(['result' => ['status_code' => 200, 'content' => $this->page('meesho_search_kurti.html.gz')]]);
            },
        ]);
        $page = app(ProviderChain::class)->search('meesho', 'blue kurti', 1, 'relevance');
        $this->assertSame('scrapfly', $page->provider);
        $this->assertCount(20, $page->items);
        $this->assertSame(['true', 'a[href*="/p/"]'], [$asked[0]['render_js'], $asked[0]['wait_for_selector']]);

        // ordinary pages never use its few credits
        $this->assertNull(app(ProviderChain::class)->search('meesho', 'saree', 1, 'relevance'));
        $this->assertCount(1, $asked);
    }

    public function test_removed_products_and_block_pages(): void
    {
        $gone = ['ajio' => ['aj999999999_black', '{}'], 'meesho' => ['me-zzzzzz', $this->page('meesho_gone.html.gz')]];
        config(['retail.scrapedo.token' => 'test-token']);
        $body = '';
        Http::fake(function () use (&$body) {
            return Http::response($body);
        });
        foreach ($gone as $market => [$id, $body]) {
            try {
                app("scrapedo.$market")->product($id);
                $this->fail("expected $market $id to be gone");
            } catch (ProductGoneException) {
                $this->addToAssertionCount(1);
            }
        }
        $body = '<html>Access Denied</html>';
        foreach (['ajio' => 'aj999999999_black', 'lenskart' => 'lk200513', 'meesho' => 'me-joipha'] as $market => $id) {
            foreach ([fn () => app("scrapedo.$market")->product($id), fn () => app("scrapedo.$market")->search('saree')] as $call) {
                try {
                    $call();
                    $this->fail("a block page of $market passed as data");
                } catch (SourceException $e) {
                    $this->assertNotInstanceOf(ProductGoneException::class, $e);
                }
            }
        }
    }

    public function test_all_stores_searches_only_ask_the_cheap_stores_live(): void
    {
        Queue::fake();
        foreach (['amazon', 'flipkart', 'myntra', 'nykaa', 'ajio', 'lenskart', 'meesho'] as $id) {
            Marketplace::query()->updateOrCreate(['id' => $id], ['name' => $id, 'source' => "$id.com", 'enabled' => true, 'live_fetch' => true, 'pincode' => '700001', 'budget_share' => 100]);
        }
        config(['retail.scrapedo.token' => 't']);
        $asked = [];
        $catalog = app()->make(CountingCatalog::class);
        $catalog->search(['q' => 'saree', 'store' => 'all']);
        sort($catalog->markets);
        $asked[] = $catalog->markets;
        $catalog->markets = [];
        $catalog->search(['q' => 'saree', 'store' => 'meesho']);
        $asked[] = $catalog->markets;
        $this->assertSame([['amazon', 'flipkart', 'myntra'], ['meesho']], $asked);
        $this->assertSame(0, Product::query()->count());
    }
}

/** Records which stores a search would ask instead of asking them. */
class CountingCatalog extends CatalogService
{
    /** @var list<string> */
    public array $markets = [];

    public function queueSearch(string $market, string $q, int $page, string $sort, ?string $category = null, ?string $usagePurpose = null): string
    {
        $this->markets = array_values(array_unique([...$this->markets, $market]));

        return 'job';
    }
}
