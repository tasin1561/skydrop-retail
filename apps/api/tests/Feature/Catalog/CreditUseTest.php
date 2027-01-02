<?php

namespace Tests\Feature\Catalog;

use App\Models\ApiLog;
use App\Models\FetchJob;
use App\Models\Product;
use App\Models\SearchCache;
use App\Services\Catalog\CatalogService;
use App\Sources\Support\ScrapeDoClient;
use App\Support\Limits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Every store page costs credits: who may start one, and that nothing is fetched twice or for nobody. */
class CreditUseTest extends TestCase
{
    use CatalogTestHelpers, RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/140.0 Mobile Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        config(['security.internal_key' => 'k', 'retail.live_search_in_all' => ['amazon', 'flipkart', 'myntra']]);
    }

    private function visitor(?string $pass, string $ip = '103.87.212.10', string $ua = self::UA): array
    {
        return array_filter(['X-Internal-Key' => 'k', 'X-Client-IP' => $ip, 'X-Client-UA' => $ua, 'X-Client-Pass' => $pass ? str_pad($pass, 32, '0') : null]);
    }

    private function keys(): array
    {
        return FetchJob::query()->where('type', 'search')->pluck('key')->sort()->values()->all();
    }

    public function test_a_visitor_without_a_browser_pass_costs_nothing(): void
    {
        $this->goLive('amazon');
        Queue::fake();
        Product::query()->whereKey('B0FMDLD86P')->update(['details_fetched_at' => now()->subDays(20), 'price_checked_at' => now()->subDays(20)]);

        $this->getJson('/api/v1/search?q=charger', $this->visitor(null))->assertOk()->assertJsonPath('status', 'ready')->assertJsonPath('gate', 'check');
        $this->getJson('/api/v1/products/B0FMDLD86P', $this->visitor(null))->assertOk()->assertJsonPath('status', 'ready')->assertJsonPath('gate', 'check');
        $this->getJson('/api/v1/products/B0NEWNEW01', $this->visitor(null))->assertStatus(202)->assertJsonPath('status', 'check');
        $this->postJson('/api/v1/products/resolve', ['url' => 'https://www.amazon.in/dp/B0NEWNEW01'], $this->visitor(null))->assertStatus(202)->assertJsonPath('status', 'held');
        $this->assertSame(0, FetchJob::query()->count());

        $this->getJson('/api/v1/search?q=charger', $this->visitor('a'))->assertJsonPath('status', 'pending')->assertJsonMissingPath('gate');
        $this->assertSame(1, FetchJob::query()->count());
    }

    public function test_crawlers_by_name_address_or_no_name_never_fetch(): void
    {
        $this->goLive('amazon');
        Queue::fake();
        foreach ([$this->visitor('a', '66.249.70.3'), $this->visitor('a', ua: 'python-httpx/0.27'), $this->visitor('a', ua: 'Mozilla/5.0'), array_diff_key($this->visitor('a'), ['X-Client-UA' => 1])] as $h) {
            $this->getJson('/api/v1/search?q=charger', $h)->assertOk()->assertJsonPath('status', 'ready');
            $this->getJson('/api/v1/products/B0NEWNEW01', $h)->assertNotFound();
        }
        $this->assertSame(0, FetchJob::query()->count());
    }

    public function test_limits_per_visitor_address_and_everyone(): void
    {
        $this->goLive('amazon');
        Queue::fake();
        Limits::set('catalog.live_all_hour', 100);
        Limits::set('catalog.live_per_visitor_min', 2);
        $go = fn (string $q, string $pass, string $ip = '103.87.212.10') => $this->getJson("/api/v1/search?q=$q", $this->visitor($pass, $ip))->assertOk()->json('gate');
        $this->assertNull($go('lamp', 'a'));
        $this->assertNull($go('mug', 'a'));
        $this->assertSame('limit', $go('plate', 'a'));
        $this->assertNull($go('plate', 'b'), 'someone else on the same address goes on');

        Limits::set('catalog.live_per_ip_hour', 3);
        $this->assertSame('limit', $go('spoon', 'c'), 'the address is over its hour');
        $this->assertNull($go('spoon', 'c', '103.87.212.11'));

        Limits::set('catalog.live_all_hour', 4);
        $this->assertSame('limit', $go('fork', 'd', '103.87.212.12'), 'everyone together is over the hour');
    }

    public function test_all_stores_fetch_only_the_pages_they_need(): void
    {
        foreach (['amazon', 'flipkart', 'myntra'] as $m) {
            $this->goLive($m);
        }
        Queue::fake();
        $this->getJson('/api/v1/search?q=zzqx&page=1')->assertJsonPath('status', 'pending');
        $this->assertCount(3, $this->keys());
        $this->getJson('/api/v1/search?q=zzqx&page=5');
        $this->assertCount(3, $this->keys(), 'three stores of 48 fill six pages of 24');
        $this->getJson('/api/v1/search?q=zzqx&page=6');
        $this->assertCount(6, $this->keys(), 'the next page of each store is fetched ahead');
        $this->getJson('/api/v1/search?q=zzqx&sort=price_asc');
        $this->assertCount(6, $this->keys(), 'sorting all stores costs nothing');
    }

    public function test_singular_and_plural_share_one_answer(): void
    {
        $this->goLive('amazon');
        SearchCache::query()->create(['cache_key' => 'amazon|zzqxcharger|1|relevance', 'market' => 'amazon', 'query' => 'zzqxcharger', 'source' => 'oxylabs', 'page' => 1, 'sort' => 'relevance', 'product_ids' => '[]', 'fetched_at' => now()->subHours(20)]);
        Queue::fake();
        $this->getJson('/api/v1/search?q=zzqxchargers&store=amazon')->assertJsonPath('status', 'ready');
        $this->assertSame(0, FetchJob::query()->count());
    }

    public function test_opening_a_product_fetches_that_page_only(): void
    {
        $this->goLive('amazon');
        $this->fakeOxylabs();
        $this->getJson('/api/v1/products/B0ABCDEFGH')->assertStatus(202);
        Http::assertSentCount(1); // not its colours and sizes
    }

    public function test_a_price_seen_in_a_list_today_keeps_the_page_fresh_for_a_week(): void
    {
        $catalog = app(CatalogService::class);
        $p = Product::query()->find('B0FMDLD86P');
        $p->forceFill(['detailed' => true, 'deal_ends_at' => null, 'details_fetched_at' => now()->subDays(5), 'price_checked_at' => now()->subHours(3)]);
        $this->assertTrue($catalog->isFresh($p));
        $p->price_checked_at = now()->subDays(4);
        $this->assertFalse($catalog->isFresh($p));
        $p->forceFill(['details_fetched_at' => now()->subDays(8), 'price_checked_at' => now()]);
        $this->assertFalse($catalog->isFresh($p));
    }

    public function test_checkout_does_not_pay_twice_for_the_same_check(): void
    {
        $this->goLive('amazon');
        config(['retail.checkout.verify_reuse_minutes' => 10]);
        $this->fakeOxylabs();
        Product::query()->whereKey('B0FMDLD86P')->update(['details_fetched_at' => now()->subHours(3)]);
        $items = [['productId' => 'B0FMDLD86P', 'qty' => 1, 'unitBdt' => 1]];
        $first = app(CatalogService::class)->verify($items)['results'][0];
        $second = app(CatalogService::class)->verify($items)['results'][0];
        Http::assertSentCount(1);
        $this->assertSame($first['freshBdt'], $second['freshBdt']);
        $this->assertTrue($second['ok']);
    }

    public function test_a_dead_link_is_asked_for_once(): void
    {
        $this->goLive('amazon');
        Http::fake();
        Cache::put('catalog:gone:B0DEAD0001', true, 60);
        $this->getJson('/api/v1/products/B0DEAD0001')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_daily_share_of_the_credits(): void
    {
        $client = app(ScrapeDoClient::class);
        $this->assertSame(0, $client->dailyCap(), 'free or unknown plan: no daily stop');
        Cache::put('scrapedo:plan', 250000, 600);
        Cache::put('scrapedo:credits-left', 250000, 600);
        $this->assertSame(30000, $client->dailyCap());
        Cache::put('scrapedo:credits-left', 20000, 600);
        $this->assertSame(8333, $client->dailyCap());

        Limits::set('catalog.credits_daily', 100);
        $this->assertTrue($client->allows(false));
        ApiLog::query()->create(['provider' => 'scrapedo', 'type' => 'search', 'status' => 200, 'ms' => 1, 'cost_usd' => 0.116, 'created_at' => now()]);
        $this->travel(2)->minutes();
        $this->assertFalse($client->allows(false));
    }
}
