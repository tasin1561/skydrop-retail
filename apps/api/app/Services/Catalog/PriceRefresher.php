<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Services\Categories\CategoryTree;
use App\Sources\Support\ScrapeDoClient;
use App\Sources\Support\UsageContext;
use App\Support\Limits;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Keeps saved products up to date for as few credits as possible. One result page of a store brings today's price of
 * about 48 products for the price of one product page, so whole categories are refreshed through lists. Each hourly run
 * spends its slice of the day's share, in this order:
 *  1. products in carts and wishlists, page by page (those prices matter most);
 *  2. the store categories with the most outdated products, through their lists;
 *  3. the most reviewed products the lists did not bring, page by page (this also finds the ones the store removed).
 * Everything else is refreshed when someone opens it, and checkout always checks the price. Products are never deleted.
 */
class PriceRefresher
{
    /** Credits per list page. Meesho's search cannot be loaded in the background: its products go page by page. */
    private const LIST_COST = ['amazon' => 1, 'flipkart' => 1, 'myntra' => 1, 'lenskart' => 1, 'ajio' => 1, 'nykaa' => 10];

    private const PAGE_COST = ['amazon' => 1, 'flipkart' => 1, 'myntra' => 1, 'lenskart' => 1, 'ajio' => 10, 'nykaa' => 10, 'meesho' => 10];

    private const STORE_PAGE = 48;

    private int $left = 0;

    private float $stopAt = 0;

    public function __construct(private CatalogService $catalog, private ProviderChain $chain, private CategoryTree $tree, private ScrapeDoClient $credits) {}

    /** Credits for a day: the set number, or a fifth of a 30th of the plan (nothing on the free plan). */
    public function dailyCredits(): int
    {
        $plan = $this->credits->plan();

        return Limits::int('catalog.refresh_daily') ?: ($plan >= 10_000 ? (int) round($plan / 30 * 0.2) : 0);
    }

    /** @return array{credits: int, wanted: int, lists: int, listed: int, top: int} */
    public function run(int $credits, int $seconds = 900): array
    {
        $this->left = $credits;
        $this->stopAt = microtime(true) + $seconds;

        return UsageContext::run('import', false, function () use ($credits) {
            $wanted = $this->pages($this->wantedIds(), 24 * 60);
            [$lists, $listed] = $this->lists();
            $top = $this->pages($this->topIds(), null);

            return ['credits' => $credits - $this->left, 'wanted' => $wanted, 'lists' => $lists, 'listed' => $listed, 'top' => $top];
        });
    }

    private function days(): int
    {
        return max(1, Limits::int('catalog.refresh_days'));
    }

    /** @return list<string> in someone's cart or wishlist, and not checked for a day */
    private function wantedIds(): array
    {
        $cart = DB::table('carts')->where('updated_at', '>', now()->subDays(30))->whereNull('converted_at')->latest('updated_at')->limit(500)->pluck('items')
            ->flatMap(fn ($items) => array_map(fn ($i) => $i['productId'] ?? $i['id'] ?? null, array_filter((array) json_decode((string) $items, true), 'is_array')));
        $ids = $cart->concat(DB::table('wishlist_items')->latest('id')->limit(1000)->pluck('product_id'))->filter()->unique()->take(1000)->all();

        return Product::query()->whereIn('id', $ids)->where('price_checked_at', '<', now()->subDay())->orderBy('price_checked_at')->pluck('id')->all();
    }

    /** @return list<string> the most reviewed products that stayed outdated for twice as long as they should */
    private function topIds(): array
    {
        return Product::query()->where('hidden', false)->where('price_checked_at', '<', now()->subDays($this->days() * 2))
            ->orderByDesc('reviews')->limit(min(500, $this->left))->pluck('id')->all();
    }

    /** @param list<string> $ids */
    private function pages(array $ids, ?int $ttl): int
    {
        $n = 0;
        foreach (Product::query()->whereIn('id', $ids)->pluck('market', 'id')->all() as $id => $market) {
            if (! $this->afford(self::PAGE_COST[$market] ?? 10, $market)) {
                continue;
            }
            $this->left -= self::PAGE_COST[$market] ?? 10;
            $this->catalog->refreshProduct((string) $id);
            $n++;
        }

        return $n;
    }

    /** @return array{0: int, 1: int} list pages loaded, products on them */
    private function lists(): array
    {
        $groups = Product::query()->where('hidden', false)->whereNotNull('category_id')->whereIn('market', array_keys(self::LIST_COST))
            ->where('price_checked_at', '<', now()->subDays($this->days()))->toBase()
            ->selectRaw('market, category_id, count(*) as n')->groupBy('market', 'category_id')->orderByDesc('n')->limit(2000)->get();
        $pages = $products = 0;
        foreach ($groups as $g) {
            $cost = self::LIST_COST[$g->market];
            $node = $this->tree->find((int) $g->category_id);
            $q = $node ? (string) ($node['sources'][$g->market]['query'] ?? $node['name']) : '';
            // A category is walked once per period; what its lists do not show is left for the last step.
            if ($q === '' || ! $this->afford($cost, $g->market) || ! Cache::add("catalog:refreshed:$g->market:$g->category_id", 1, now()->addDays($this->days()))) {
                continue;
            }
            for ($page = 1; $page <= min(5, (int) ceil($g->n / self::STORE_PAGE)) && $this->afford($cost, $g->market); $page++) {
                $this->left -= $cost;
                $row = $this->catalog->refreshSearch($g->market, $q, $page, 'relevance', null, 'background');
                if (! $row || $row->fetched_at->lt(now()->subMinutes(5))) {
                    break; // the store did not answer
                }
                $got = count((array) json_decode($row->product_ids, true));
                $pages++;
                $products += $got;
                if ($got < 20) {
                    break; // last page
                }
            }
        }

        return [$pages, $products];
    }

    private function afford(int $cost, string $market): bool
    {
        return $this->left >= $cost && microtime(true) < $this->stopAt && $this->catalog->isLive($market) && $this->chain->canRefresh($market);
    }
}
