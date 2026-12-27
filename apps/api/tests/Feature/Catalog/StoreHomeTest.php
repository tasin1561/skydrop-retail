<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Services\Categories\CategoryTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreHomeTest extends TestCase
{
    use CatalogTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCatalog();
        Http::preventStrayRequests();
        foreach (['fashion', 'fashion/women', 'fashion/women/clothing', 'fashion/women/clothing/sarees'] as $depth => $path) {
            $c = new Category;
            $c->forceFill(['market' => 'all', 'slug' => basename($path), 'name' => ucfirst(basename($path)), 'path' => $path, 'depth' => $depth + 1, 'active' => true, 'icon' => 'saree',
                'sort_key' => $path, 'pricing_group' => 'fashion', 'parent_id' => $depth ? Category::query()->where('path', dirname($path))->value('id') : null])->save();
        }
        CategoryTree::flush();
    }

    private function saree(int $n, array $over = []): void
    {
        $p = new Product;
        $p->forceFill($over + [
            'id' => "my9000$n", 'market' => 'myntra', 'category' => 'fashion', 'title' => "Saree $n", 'brand' => "Brand $n", 'price_inr' => 500 + $n, 'mrp_inr' => 1500,
            'rating' => 4.4, 'reviews' => 500, 'image' => "https://assets.myntassets.com/assets/images/$n.jpg", 'in_stock' => true, 'hidden' => false,
            'category_id' => Category::query()->where('path', 'fashion/women/clothing/sarees')->value('id'),
        ])->save();
    }

    public function test_store_home_has_photo_categories_varied_rows_and_honest_deals(): void
    {
        foreach (range(1, 8) as $n) {
            $this->saree($n);
        }
        $this->saree(20, ['brand' => 'Fake', 'price_inr' => 100, 'mrp_inr' => 9000]);           // 99% off: an inflated list price
        $this->saree(21, ['brand' => 'Bad', 'rating' => 2.7, 'price_inr' => 400]);              // badly rated
        foreach ([30, 31, 32, 33] as $n) {
            $this->saree($n, ['brand' => 'Same shoe', 'reviews' => 9000]);                       // one brand in many colours
        }
        Cache::flush();

        $r = $this->getJson('/api/v1/stores/myntra/home')->assertOk();
        $lead = collect($r->json('lead'))->firstWhere('path', 'fashion/women/clothing/sarees');
        $this->assertStringContainsString('myntassets', $lead['image']);
        $this->assertGreaterThan(0, $lead['fromBdt']);

        $this->assertCount(4, $r->json('slides.0.images'));
        $this->assertLessThanOrEqual(80, $r->json('slides.0.offPct'));
        $this->assertContains('Same shoe', array_column($r->json('brands'), 'name'));
        $this->assertNotEmpty($r->json('chart'));

        $deals = collect($r->json('deals'));
        $this->assertNotContains('my900020', $deals->pluck('id'));
        $this->assertNotContains('my900021', $deals->pluck('id'));
        $this->assertSame(['myntra'], $deals->pluck('market')->unique()->values()->all());

        foreach ($r->json('rails') as $rail) {
            $this->assertLessThanOrEqual(2, collect($rail['items'])->countBy('brand')->max());
        }
        $this->getJson('/api/v1/stores/all/home')->assertOk()->assertJsonPath('lead.0.path', 'fashion/women/clothing/sarees');
        $this->getJson('/api/v1/stores/ebay/home')->assertNotFound();
    }
}
