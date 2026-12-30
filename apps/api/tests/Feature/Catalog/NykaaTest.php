<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\CategoryGuesser;
use App\Services\Catalog\MarketResolver;
use App\Services\Catalog\UrlResolver;
use App\Services\Categories\CategoryMatcher;
use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Exceptions\SourceException;
use App\Sources\Parsers\NykaaParser;
use Database\Seeders\CategoryTreeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Real nykaa.com pages (30 Dec 2026). */
class NykaaTest extends TestCase
{
    use RefreshDatabase;

    private function html(string $file): string
    {
        return (string) gzdecode((string) file_get_contents(__DIR__.'/../../Fixtures/'.$file));
    }

    public function test_search_and_category_cards(): void
    {
        $page = (new NykaaParser)->listing($this->html('nykaa_search_serum.html.gz'));
        $this->assertGreaterThanOrEqual(18, count($page->items));
        $this->assertGreaterThan(100, $page->pages);
        $first = $page->items[0];
        $this->assertSame('ny6654413', $first['id']);
        $this->assertSame('nykaa', $first['market']);
        $this->assertSame('Murad Rapid Dark Spot Correcting Serum', $first['title']);
        $this->assertSame([9200.0, 9200.0], [$first['price_inr'], $first['mrp_inr']]);
        $this->assertSame([4.2, 220], [$first['rating'], $first['reviews']]);
        $this->assertSame(['Beauty', 'Skin', 'Serums', 'Serums & Essence'], $first['category_path']);
        $this->assertStringStartsWith('https://images-static.nykaa.com/media/catalog/product/3/6/', $first['image']);

        $lipstick = (new NykaaParser)->listing($this->html('nykaa_category_lipstick.html.gz'));
        $this->assertCount(20, $lipstick->items);
        $this->assertSame(34, $lipstick->pages);
        $prices = array_column($lipstick->items, 'price_inr');
        $this->assertSame(39.0, $prices[0], 'sorted by price');
        $this->assertTrue(collect([...$page->items, ...$lipstick->items])->every(fn ($r) => $r['price_inr'] > 0 && $r['price_inr'] <= $r['mrp_inr'] && $r['image'] && $r['brand']));
    }

    public function test_product_page_and_its_sizes(): void
    {
        $html = $this->html('nykaa_product_6654413.html.gz');
        $p = (new NykaaParser)->product($html, 'ny6654413');
        $this->assertSame('Murad Rapid Dark Spot Correcting Serum, 30ml', $p['title']);
        $this->assertSame(9200.0, $p['price_inr']);
        $this->assertTrue($p['in_stock']);
        $this->assertGreaterThan(4, count($p['images']));
        $this->assertStringEndsWith('.mp4', $p['videos'][0]['hls']);
        $this->assertCount(5, $p['star_breakdown']);
        $this->assertSame(5, $p['review_list'][0]['rating']);
        $this->assertSame('15 August 2027', $p['specs']['Best before']);
        $this->assertSame('United States of America', $p['specs']['Country of origin']);
        $this->assertNotEmpty($p['bullets']);
        $this->assertSame(['ny6654410', 'ny6654413'], array_column($p['variants'], 'id'));
        $this->assertSame([false, true], array_column($p['variants'], 'selected'));

        // The page opened with the small size's own id has that size's price and name.
        $small = (new NykaaParser)->product($html, 'ny6654410');
        $this->assertSame('Murad Rapid Dark Spot Correcting Serum, 10ml', $small['title']);
        $this->assertSame(3200.0, $small['price_inr']);
        $this->assertSame([true, false], array_column($small['variants'], 'selected'));
        $this->assertSame(['ny6654410', 'ny6654403'], array_column($small['variants'], 'id'));

        $soldOut = preg_replace('/("childId":"6654410".*?"inStock":)true/s', '$1false', $html, 1);
        $this->assertFalse((new NykaaParser)->product($soldOut, 'ny6654410')['in_stock']);
        $this->assertTrue((new NykaaParser)->product($soldOut, 'ny6654413')['in_stock']);
    }

    public function test_ids_links_and_categories(): void
    {
        $this->assertSame('https://www.nykaa.com/x/p/6654413', NykaaParser::productUrl('ny6654413'));
        $links = new UrlResolver;
        $this->assertSame(['market' => 'nykaa', 'id' => 'ny22050679'], $links->resolve('https://www.nykaa.com/minimalist-niacinamide-05percent-face-serum/p/22050679?productId=22050679&pps=3'));
        $this->assertSame('ny1068001', $links->resolve('nykaa.com/minimalist/p/22050679?skuId=1068001')['id']);
        $this->assertNull($links->resolve('https://www.nykaa.com/makeup/lips/lipstick/c/249'));
        $this->assertSame('nykaa', app(MarketResolver::class)->forId('ny6654413'));
        $this->assertSame('amazon', app(MarketResolver::class)->forId('NY66544130'));
        $this->assertSame('beauty', (new CategoryGuesser)->guess('nykaa', 'Murad Serum', ['Beauty', 'Skin', 'Serums']));

        $this->seed(CategoryTreeSeeder::class);
        $match = fn (string $title, array $crumbs) => app(CategoryMatcher::class)->match('nykaa', $title, $crumbs)['path'] ?? null;
        $this->assertSame('beauty-personal-care/skin-care/serums', $match('Murad Rapid Dark Spot Correcting Serum', ['Beauty', 'Skin', 'Serums', 'Serums & Essence']));
        $this->assertSame('beauty-personal-care/makeup/lip-makeup', $match('Maybelline Superstay Matte Ink', ['Beauty', 'Makeup', 'Lips', 'Liquid Lipstick']));
        // titles only, as on a search page: never outside beauty
        foreach (['MARS Ink Black Eyeliner', 'The Face Shop Rice & Ceramide Moisturizing Emulsion', 'Winston 2-in-1 Hair Styling Blow Brush', 'Medicube Zero Pore Pad 2.0 - 70 Pads', 'Tom Ford Ombre Leather Parfum'] as $title) {
            $this->assertStringStartsWith('beauty-personal-care', (string) $match($title, []), $title);
        }
    }

    public function test_sorted_pages_of_a_redirected_search_come_from_its_category(): void
    {
        config(['retail.scrapedo.token' => 'test-token']);
        $urls = [];
        Http::fake(function (Request $r) use (&$urls) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $urls[] = $q['url'];

            return Http::response($this->html('nykaa_category_lipstick.html.gz'), 200, ['Scrape.do-Request-Cost' => '10']);
        });
        $source = app('scrapedo.nykaa');
        $this->assertCount(20, $source->search('lipstick', 1, 'price_asc')->items);
        $this->assertCount(20, $source->search('Lipstick', 2, 'popular')->items);
        $this->assertSame([
            'https://www.nykaa.com/search/result/?q=lipstick&sort=price_asc',
            'https://www.nykaa.com/x/c/249?sort=price_asc',
            'https://www.nykaa.com/x/c/249?sort=popularity&page_no=2', // remembered: no second search
        ], $urls);
    }

    public function test_removed_products_and_block_pages(): void
    {
        config(['retail.scrapedo.token' => 'test-token']);
        Http::fake(['*ny-block*' => Http::response('<html>Access Denied</html>'), '*99999999*' => Http::response('<html></html>', 404), '*' => Http::response('<html>Access Denied</html>')]);
        try {
            app('scrapedo.nykaa')->product('ny99999999');
            $this->fail('expected gone');
        } catch (ProductGoneException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(SourceException::class);
        app('scrapedo.nykaa')->search('ny-block');
    }
}
