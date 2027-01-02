<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\SearchCache;
use App\Models\User;
use App\Services\Catalog\CatalogService;
use App\Services\Catalog\PriceRefresher;
use App\Services\Catalog\ProductWriter;
use App\Services\Categories\CategoryTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

/** Saved products stay, and stay up to date for as few credits as possible. */
class PriceRefresherTest extends TestCase
{
    use CatalogTestHelpers, RefreshDatabase;

    /** @var list<string> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        $this->goLive('amazon');
        $fake = Mockery::mock(app(CatalogService::class))->makePartial();
        $fake->shouldReceive('refreshProduct')->andReturnUsing(function (string $id) {
            $this->calls[] = "page $id";

            return null;
        });
        $fake->shouldReceive('refreshSearch')->andReturnUsing(function (string $market, string $q, int $page) {
            $this->calls[] = "list $market $q $page";

            return new SearchCache(['market' => $market, 'product_ids' => json_encode(range(1, 48)), 'fetched_at' => now()]);
        });
        $this->app->instance(CatalogService::class, $fake);
        Product::query()->update(['price_checked_at' => now()]);
    }

    public function test_carts_and_wishlists_then_lists_then_top_products_within_the_credits(): void
    {
        foreach (['lamps', 'mugs'] as $slug) {
            (new Category)->forceFill(['market' => 'all', 'slug' => $slug, 'name' => ucfirst($slug), 'path' => $slug, 'depth' => 1, 'active' => true, 'icon' => 'package',
                'sort_key' => $slug, 'pricing_group' => 'home', 'sources' => ['amazon' => ['query' => "$slug for home"]]])->save();
        }
        CategoryTree::flush();
        [$a, $b] = array_values(app(CategoryTree::class)->nodes());
        $amazon = Product::query()->where('market', 'amazon')->where('hidden', false)->orderBy('id')->pluck('id');
        Product::query()->whereIn('id', $amazon->take(5))->toBase()->update(['category_id' => $a['id']]);
        Product::query()->whereIn('id', $amazon->slice(5))->toBase()->update(['category_id' => $b['id']]);
        $group = Product::query()->findOrFail($amazon[0]);
        Product::query()->where('market', 'amazon')->where('category_id', $group->category_id)->update(['price_checked_at' => now()->subDays(9)]);
        $wished = Product::query()->where('market', 'amazon')->where('hidden', false)->where('category_id', '!=', $group->category_id)->firstOrFail();
        $top = Product::query()->where('market', 'amazon')->where('hidden', false)->where('category_id', '!=', $group->category_id)->whereKeyNot($wished->id)->firstOrFail();
        $wished->update(['price_checked_at' => now()->subDays(2)]);
        $top->update(['price_checked_at' => now()->subDays(20), 'reviews' => 9_999_999]);
        DB::table('wishlist_items')->insert(['user_id' => User::factory()->create()->id, 'product_id' => $wished->id, 'created_at' => now(), 'updated_at' => now()]);

        $r = app(PriceRefresher::class)->run(50);
        $this->assertSame("page $wished->id", $this->calls[0]);
        $this->assertSame('list amazon lamps for home 1', $this->calls[1]);
        $this->assertContains("page $top->id", $this->calls);
        $this->assertSame(count($this->calls), $r['credits']);

        $this->calls = [];
        Cache::flush();
        $this->assertSame(2, app(PriceRefresher::class)->run(2)['credits'], 'never more than it was given');
        $this->assertCount(2, $this->calls);
    }

    public function test_daily_share_follows_the_plan(): void
    {
        $this->assertSame(0, app(PriceRefresher::class)->dailyCredits(), 'free plan: shoppers only');
        Cache::put('scrapedo:plan', 250000, 600);
        $this->assertSame(1667, app(PriceRefresher::class)->dailyCredits());
    }

    public function test_products_are_hidden_never_deleted_and_come_back(): void
    {
        $p = Product::query()->where('market', 'amazon')->where('hidden', false)->firstOrFail();
        $this->assertFalse($p->delete());
        $this->assertTrue(Product::query()->whereKey($p->id)->exists());

        $writer = app(ProductWriter::class);
        $writer->gone($p->id);
        $row = ['id' => $p->id, 'market' => 'amazon', 'title' => $p->title, 'price_inr' => 777, 'mrp_inr' => 999, 'rating' => 4, 'reviews' => 10];
        $this->assertTrue($writer->listing($row, 'test', true)->hidden, 'its own page just said it is gone');
        $this->travel(4)->days();
        $back = $writer->listing($row, 'test', true);
        $this->assertFalse($back->hidden);
        $this->assertTrue($back->in_stock);
        $this->assertSame(777.0, $back->price_inr);
    }
}
