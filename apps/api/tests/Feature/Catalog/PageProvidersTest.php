<?php

namespace Tests\Feature\Catalog;

use App\Models\ApiLog;
use App\Models\ProductDetail;
use App\Services\Alerts;
use App\Services\Catalog\BudgetGuard;
use App\Services\Catalog\ProductWriter;
use App\Services\Catalog\ProviderChain;
use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Parsers\AmazonListingHtmlParser;
use App\Sources\Parsers\AmazonListingMapper;
use App\Sources\Support\ScrapeDoClient;
use App\Sources\Support\SourceProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Scrape.do (main) and Zyte (backup) in front of the store parsers. */
class PageProvidersTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'sdo-secret-token-1234567890';

    protected function setUp(): void
    {
        parent::setUp();
        config(['retail.scrapedo.token' => self::TOKEN, 'retail.zyte.key' => 'zyte-secret-key-123', 'retail.oxylabs.token' => null, 'retail.oxylabs.username' => null]);
        Http::preventStrayRequests();
    }

    private function page(string $name): string
    {
        return (string) gzdecode((string) file_get_contents(base_path("tests/Fixtures/$name.html.gz")));
    }

    /** @return array<string, string> */
    private function credits(int $left = 9000): array
    {
        return ['Scrape.do-Remaining-Credits' => (string) $left, 'Scrape.do-Request-Cost' => '1'];
    }

    private function chain(): ProviderChain
    {
        return app(ProviderChain::class);
    }

    public function test_amazon_search_page_is_read_like_the_old_provider(): void
    {
        $page = app(AmazonListingMapper::class)->search(app(AmazonListingHtmlParser::class)->search($this->page('amazon_search_face_serum')));
        $this->assertGreaterThan(40, count($page->items));
        $this->assertSame(7, $page->pages);
        $this->assertSame(14509, $page->total);
        $row = collect($page->items)->firstWhere('id', 'B0CTHW9JZ6');
        $this->assertSame(127.0, $row['price_inr']);
        $this->assertSame(121.92, $row['effective_price_inr']); // "You pay ₹121.92 with coupon"
        foreach ($page->items as $r) {
            $this->assertNotSame('', $r['title']);
            $this->assertGreaterThan(0, $r['price_inr']);
            $this->assertGreaterThanOrEqual($r['price_inr'], $r['mrp_inr']);
            $this->assertStringStartsWith('https://', (string) $r['image']);
        }
        $this->assertGreaterThan(15, collect($page->items)->where('reviews', '>', 0)->where('rating', '>', 0)->count());
    }

    public function test_bestsellers_never_show_a_price_a_hundred_times_too_high(): void
    {
        $page = app(AmazonListingMapper::class)->bestsellers(app(AmazonListingHtmlParser::class)->bestsellers($this->page('amazon_bestsellers_beauty')));
        $this->assertCount(25, $page->items); // the other five are "5 offers from ..." without a price of their own
        $this->assertNull(collect($page->items)->firstWhere('id', 'B01CCGW4OE'));
        $this->assertLessThan(3000, collect($page->items)->max('price_inr'));
        $this->assertGreaterThan(30, collect($page->items)->min('price_inr'));
    }

    public function test_scrapedo_serves_all_three_stores(): void
    {
        Http::fake(['api.scrape.do/*' => function (Request $r) {
            $url = $r->data()['url'];

            return Http::response(match (true) {
                str_contains($url, 'amazon.in/s?') => $this->page('amazon_search_face_serum'),
                str_contains($url, 'amazon.in/dp') => $this->page('amazon_B0FMDLD86P'),
                str_contains($url, 'flipkart.com') => $this->page('flipkart_product_shoe_SHOHAHU3YXJTAHYF'),
                default => $this->page('myntra_product_12027436'),
            }, 200, $this->credits());
        }]);

        $p = $this->chain()->product('amazon', 'B0FMDLD86P');
        $this->assertSame('scrapedo', $p->provider);
        $this->assertTrue($p->pincodeVerified);
        $this->assertGreaterThan(0, $p->data['price_inr']);
        $this->assertGreaterThan(40, count($this->chain()->search('amazon', 'face serum', 2, 'price_asc')->items));
        $this->assertNotSame('', $this->chain()->product('flipkart', 'itm0-SHOHAHU3YXJTAHYF')->data['title']);
        $this->assertNotSame('', $this->chain()->product('myntra', 'my12027436')->data['title']);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/plugin/amazon/') && $r->data()['zipcode'] === '700001' && $r->data()['url'] === 'https://www.amazon.in/dp/B0FMDLD86P');
        Http::assertSent(fn (Request $r) => $r->data()['url'] === 'https://www.amazon.in/s?k=face%20serum&page=2&s=price-asc-rank');
        Http::assertNotSent(fn (Request $r) => isset($r->data()['render']));
        $this->assertSame(4, ApiLog::query()->where('provider', 'scrapedo')->where('success', true)->count());
        $this->assertSame(9000, app(ScrapeDoClient::class)->creditsLeft());
    }

    public function test_zyte_takes_over_and_keys_never_reach_the_logs(): void
    {
        $html = $this->page('myntra_product_12027436');
        Http::fake([
            'api.scrape.do/*' => fn (Request $r) => throw new ConnectionException('cURL error 28 for '.$r->url()),
            'api.zyte.com/*' => Http::response(['statusCode' => 200, 'httpResponseBody' => base64_encode($html)]),
        ]);
        $p = $this->chain()->product('myntra', 'my12027436');
        $this->assertSame('zyte', $p->provider);
        $failed = ApiLog::query()->where('provider', 'scrapedo')->firstOrFail();
        $this->assertStringContainsString('cURL error 28', $failed->error);
        $this->assertStringNotContainsString(self::TOKEN, $failed->error);
        $this->assertEqualsWithDelta(0.00127, (float) ApiLog::query()->where('provider', 'zyte')->value('cost_usd'), 0.000001);
    }

    public function test_a_removed_product_is_gone_but_a_provider_error_is_not(): void
    {
        Http::fake(['api.scrape.do/*' => Http::sequence()
            ->push('<html>Page Not Found</html>', 404, $this->credits())
            ->push(['StatusCode' => 404, 'Message' => ['route not found']], 404),
            'api.zyte.com/*' => Http::response(['title' => 'Website Ban'], 520)]);
        try {
            $this->chain()->product('amazon', 'B000000000');
            $this->fail('expected gone');
        } catch (ProductGoneException) {
        }
        $this->assertNull($this->chain()->product('amazon', 'B000000000'));
    }

    public function test_background_loading_stops_first_when_credits_run_low(): void
    {
        Http::fake(['api.scrape.do/*' => Http::response($this->page('myntra_listing_men_tshirts'), 200, $this->credits(800))]);
        $this->assertTrue($this->chain()->canImport('myntra'));
        $this->assertNotEmpty($this->chain()->search('myntra', 'tshirts', 1, 'relevance')->items); // now it knows 800 are left
        $this->assertFalse($this->chain()->canImport('myntra'));
        $this->assertNull($this->chain()->deals('myntra'));
        $this->assertNotNull($this->chain()->search('myntra', 'tshirts', 2, 'relevance')); // shoppers still served
    }

    public function test_zyte_stops_at_its_budget(): void
    {
        config(['retail.scrapedo.token' => null, 'retail.zyte.monthly_budget_usd' => 1]);
        ApiLog::query()->create(['provider' => 'zyte', 'type' => 'product', 'status' => 200, 'ms' => 1, 'cost_usd' => 1.2]);
        Http::fake();
        $this->assertNull($this->chain()->product('myntra', 'my12027436'));
        Http::assertNothingSent();
    }

    public function test_low_credits_warn_once(): void
    {
        Http::fake(['api.scrape.do/info*' => Http::response(['RemainingMonthlyRequest' => 150, 'MaxMonthlyRequest' => 1000])]);
        $this->mock(Alerts::class)->shouldReceive('send')->once()->withArgs(fn ($m) => str_contains($m, '150 of 1,000'));
        app(BudgetGuard::class)->checkCredits();
        app(BudgetGuard::class)->checkCredits();
    }

    public function test_a_shorter_page_keeps_known_specs_and_weight(): void
    {
        $data = ['id' => 'B0TESTSPEC', 'market' => 'amazon', 'title' => 'Bag', 'price_inr' => 500, 'mrp_inr' => 900, 'in_stock' => true];
        $w = app(ProductWriter::class);
        $w->detailed(new SourceProduct($data + ['specs' => ['Weight' => '1 kg', 'Colour' => 'Red'], 'weight' => '1 kg'], 'scrapedo', true));
        $w->detailed(new SourceProduct($data + ['specs' => ['Colour' => 'Blue']], 'zyte', false));
        $d = ProductDetail::query()->findOrFail('B0TESTSPEC');
        $this->assertSame('1 kg', $d->weight);
        $this->assertEquals(['Colour' => 'Blue', 'Weight' => '1 kg'], $d->specs);
    }
}
