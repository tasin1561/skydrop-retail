<?php

namespace Tests\Feature\Catalog;

use App\Models\FetchJob;
use App\Models\Product;
use App\Services\Catalog\CatalogQuery;
use App\Services\Catalog\SearchWords;
use App\Support\Limits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Our own catalogue answers a search first; the stores are asked only when it holds too little. */
class SavedFirstTest extends TestCase
{
    use CatalogTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        config(['retail.live_search_in_all' => ['amazon', 'flipkart']]);
        $this->goLive('amazon');
        $this->goLive('flipkart');
        Limits::set('catalog.saved_first', 48);
        Queue::fake();
    }

    private function add(string $market, int $n, string $title, array $with = []): void
    {
        $from = Product::query()->where('market', $market)->firstOrFail();
        foreach (range(1, $n) as $i) {
            $p = $from->replicate();
            $p->forceFill($with + ['id' => strtoupper(substr(md5($market.$title.$i), 0, 10)), 'title' => "$title $i", 'hidden' => false, 'parent_id' => null, 'category_id' => null, 'price_checked_at' => now()->subDays(5)])->save();
        }
    }

    private function asked(): array
    {
        return FetchJob::query()->where('type', 'search')->pluck('key')->map(fn ($k) => strtok($k, '|'))->unique()->sort()->values()->all();
    }

    public function test_enough_saved_products_cost_nothing(): void
    {
        $this->add('amazon', 50, 'Zorbo Lamp');
        $r = $this->getJson('/api/v1/search?q=zorbos')->assertOk()->assertJsonPath('status', 'ready')->assertJsonPath('saved', true);
        $this->assertSame(50, $r->json('total'));
        $this->assertSame([], $this->asked());

        $this->getJson('/api/v1/search?q=zorbos&live=1')->assertJsonPath('status', 'pending')->assertJsonMissingPath('saved');
        $this->assertSame(['amazon', 'flipkart'], $this->asked(), 'the shopper asked for live results');
    }

    public function test_only_the_store_we_hold_little_of_is_asked(): void
    {
        $this->add('amazon', 30, 'Zorbo Lamp');
        $this->getJson('/api/v1/search?q=zorbo')->assertJsonPath('status', 'pending')->assertJsonPath('saved', true);
        $this->assertSame(['flipkart'], $this->asked());
    }

    public function test_old_prices_and_loose_matches_do_not_count(): void
    {
        $this->add('amazon', 60, 'Zorbo Lamp', ['price_checked_at' => now()->subDays(60)]);
        $this->add('flipkart', 60, 'Table Fan, Without Zorbo');
        $this->getJson('/api/v1/search?q=zorbo')->assertJsonPath('status', 'pending')->assertJsonMissingPath('saved');
        $this->assertSame(['amazon', 'flipkart'], $this->asked());
    }

    public function test_the_thing_itself_comes_before_things_that_mention_it(): void
    {
        $this->add('flipkart', 1, 'Nokia Keypad Phone, Without Zorbo', ['reviews' => 900000]);
        $this->add('flipkart', 1, 'Zorboy Jeans', ['reviews' => 800000]);
        $this->add('amazon', 1, 'Fast Zorbo 65W', ['reviews' => 3]);
        $titles = app(CatalogQuery::class)->search(['q' => 'zorbo'])['items']->pluck('title')->all();
        $this->assertSame(['Fast Zorbo 65W 1', 'Nokia Keypad Phone, Without Zorbo 1', 'Zorboy Jeans 1'], $titles);
    }

    public function test_same_search_in_other_words(): void
    {
        $this->assertSame(SearchWords::key('red dresses for women'), SearchWords::key('women red dress'));
        $this->assertSame(['watch', 'dress', 'shoe', 'bus', 'glass', 'jean'], array_map(SearchWords::singular(...), ['watches', 'dresses', 'shoes', 'bus', 'glasses', 'jeans']));
    }
}
