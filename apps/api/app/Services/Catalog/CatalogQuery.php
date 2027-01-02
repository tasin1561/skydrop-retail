<?php

namespace App\Services\Catalog;

use App\Models\Marketplace;
use App\Models\Product;
use App\Services\Categories\CategoryMatcher;
use App\Services\Categories\CategoryTree;
use App\Services\PricingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Read side of the catalog over the local DB. Search scoring, filters and sorts mirror apps/web/src/lib/catalog.ts
 * so the API and the bundled demo catalog rank products identically.
 */
class CatalogQuery
{
    public const PER_PAGE = 24;

    /** Safety ceiling on ranked rows. Rows are light (no models, no JSON), so the whole catalog can be ranked. */
    private const SCAN_LIMIT = 60000;

    /** What ranking, filters and facets read. Titles and prices are added only when the request needs them. */
    private const SCAN_COLUMNS = ['id', 'market', 'brand', 'category', 'category_id', 'price_inr', 'mrp_inr', 'rating', 'reviews'];

    /** Brand filter limits (GET /search?brand=a,b and /products/popular). */
    public const MAX_BRANDS = 10;

    public const BRAND_MAX_LEN = 60;

    /** Brand facets: the top N brands of a result set, each count capped, cached per filter set (anti-enumeration). */
    public const BRAND_FACETS = 20;

    public const BRAND_COUNT_CAP = 500;

    private const BRAND_FACET_TTL = 600;

    private const STRONG = 20;

    public function __construct(private PricingService $pricing) {}

    /** @return list<string> enabled marketplaces within the requested store scope */
    public function markets(?string $store): array
    {
        $enabled = Marketplace::enabledIds();

        return $store && $store !== 'all' ? array_values(array_intersect($enabled, [$store])) : $enabled;
    }

    public function visible(?string $store): Builder
    {
        return Product::query()->where('hidden', false)->whereIn('market', $this->markets($store));
    }

    /** @return list<string> */
    public static function words(?string $q): array
    {
        return SearchWords::normalise(array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim((string) $q))) ?: [], fn ($w) => mb_strlen($w) > 1)));
    }

    /** Same as catalog.ts score(): every word must appear; +3 when the title starts with it, else +1. */
    public static function score(object $p, array $words): int
    {
        if (! $words) {
            return 1;
        }
        $title = mb_strtolower((string) $p->title);
        $hay = $title.' '.mb_strtolower((string) $p->brand).' '.mb_strtolower((string) $p->category);
        $s = 0;
        foreach ($words as $w) {
            if (! str_contains($hay, $w)) {
                return 0;
            }
            $s += str_starts_with($title, $w) ? 3 : 1;
        }

        return $s;
    }

    /**
     * Parses "Nike,adidas , nike" into a de-duplicated list (original spelling of the first occurrence kept).
     * Returns null when the value breaks the limits (more than MAX_BRANDS, or a name longer than BRAND_MAX_LEN).
     *
     * @return list<string>|null
     */
    public static function parseBrands(string|array|null $raw): ?array
    {
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        $out = [];
        foreach ($parts as $b) {
            $b = trim(preg_replace('/\s+/u', ' ', (string) $b) ?? '');
            if ($b === '') {
                continue;
            }
            if (mb_strlen($b) > self::BRAND_MAX_LEN) {
                return null;
            }
            $out[mb_strtolower($b)] ??= $b;
        }

        return count($out) > self::MAX_BRANDS ? null : array_values($out);
    }

    /** Case-insensitive exact match on products.brand (index-friendly on MySQL, whose default collation ignores case). */
    public static function whereBrands(Builder $q, array $brands): Builder
    {
        if (! $brands) {
            return $q;
        }
        $driver = $q->getConnection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return $q->whereIn('brand', $brands);
        }
        $lower = array_map('mb_strtolower', $brands);

        return $q->whereRaw('LOWER(brand) IN ('.implode(',', array_fill(0, count($lower), '?')).')', $lower);
    }

    /**
     * @param  array{q?: ?string, store?: ?string, category?: ?string, brand?: string|list<string>|null, sort?: ?string, min?: ?int, max?: ?int, rating?: ?float, fast?: bool, page?: int, perPage?: int}  $sp
     * @param  array<string, int>  $boost  product id => position in a cached store result page (included even when words do not match)
     * @return array{total: int, page: int, pages: int, items: Collection<int, Product>, facets: array{categories: list<array<string, mixed>>, brands: list<array{name: string, count: int}>}}
     */
    public function search(array $sp, array $boost = []): array
    {
        $words = array_map(SearchWords::singular(...), self::words($sp['q'] ?? null));
        $brands = self::parseBrands($sp['brand'] ?? null) ?? [];
        $list = $this->scan($sp, $words, $boost, $brands);

        $disc = fn (object $p) => $p->mrp_inr > $p->price_inr ? 1 - $p->price_inr / $p->mrp_inr : 0;
        usort($list, match ($sp['sort'] ?? 'relevance') {
            'price_asc' => fn ($a, $b) => $a['p']->price_inr <=> $b['p']->price_inr,
            'price_desc' => fn ($a, $b) => $b['p']->price_inr <=> $a['p']->price_inr,
            'rating' => fn ($a, $b) => [$b['p']->rating, $b['p']->reviews] <=> [$a['p']->rating, $a['p']->reviews],
            'discount' => fn ($a, $b) => $disc($b['p']) <=> $disc($a['p']),
            default => fn ($a, $b) => [$b['rank'], $a['pos'], $b['p']->reviews] <=> [$a['rank'], $b['pos'], $a['p']->reviews],
        });

        $perPage = max(1, (int) ($sp['perPage'] ?? self::PER_PAGE));
        $page = max(1, (int) ($sp['page'] ?? 1));
        $total = count($list);

        return [
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'items' => $this->hydrate(array_map(fn ($x) => $x['p']->id, array_slice($list, ($page - 1) * $perPage, $perPage))),
            'facets' => [
                // child-category counts of the whole result (top-level nodes when no tree path was given)
                ...app(CategoryTree::class)->facets(array_map(fn ($x) => $x['p']->category_id, $list), $sp['category'] ?? null),
                // top brands of the result ignoring the brand filter itself, so shoppers can switch brands
                'brands' => $this->brandFacets($sp, $words, $boost, $brands ? null : $list),
            ],
        ];
    }

    /**
     * Full products for one page of ranked ids, in that order.
     *
     * @param  list<string>  $ids
     * @return Collection<int, Product>
     */
    private function hydrate(array $ids): Collection
    {
        $rows = $ids ? Product::query()->whereIn('id', $ids)->get()->keyBy('id') : collect();

        return collect($ids)->map(fn ($id) => $rows->get($id))->filter()->values();
    }

    /**
     * Matching products (every filter but sort/paging), unsorted, as light rows.
     *
     * @param  list<string>  $words
     * @param  array<string, int>  $boost
     * @param  list<string>  $brands
     * @return list<array{p: object, s: int, pos: int, rank: int}>
     */
    private function scan(array $sp, array $words, array $boost, array $brands): array
    {
        $q = $this->visible($sp['store'] ?? null);
        if (! empty($sp['category'])) {
            // A tree path (fashion/men/clothing) includes its descendants; the five pricing groups keep the legacy filter.
            $nodeIds = app(CategoryTree::class)->filterIds((string) $sp['category']);
            $nodeIds === null ? $q->where('category', $sp['category']) : $q->whereIn('category_id', $nodeIds);
        }
        self::whereBrands($q, $brands);
        if ($words) {
            $listed = $boost ? (clone $q)->whereIn('id', array_keys($boost)) : null; // rows the store itself returned for this search
            $index = in_array($q->getConnection()->getDriverName(), ['mysql', 'mariadb'], true) ? SearchWords::indexed($words) : null;
            if ($index) {
                $q->whereRaw('match(title, brand) against (? in boolean mode)', [$index]);
            }
            foreach ($words as $word) {
                if ($index && SearchWords::isIndexed($word)) {
                    continue;
                }
                $like = '%'.addcslashes($word, '%_\\').'%';
                $q->where(fn (Builder $o) => $o->where('title', 'like', $like)->orWhere('brand', 'like', $like)->orWhere('category', 'like', $like));
            }
        }
        $filters = function (Builder $q) use ($sp): Builder {
            if (! empty($sp['rating'])) {
                $q->where('rating', '>=', (float) $sp['rating']);
            }
            if (! empty($sp['fast'])) {
                $q->where('prime', true);
            }

            return $q;
        };

        $rank = $this->ranker($words);
        $wanted = $brands ? array_flip(array_map('mb_strtolower', $brands)) : null;
        $list = [];
        $priced = ! empty($sp['min']) || ! empty($sp['max']);
        $columns = [...self::SCAN_COLUMNS, ...($words || $priced ? ['title'] : []), ...($priced ? ['effective_price_inr', 'deal_ends_at'] : [])];
        $read = fn (Builder $q) => $filters($q)->orderBy('created_at')->orderBy('id')->limit(self::SCAN_LIMIT)->toBase()->get($columns);
        $rows = $read($q);
        if (isset($listed)) {
            $rows = $rows->concat($read($listed))->unique('id');
        }
        foreach ($rows as $p) {
            if ($wanted !== null && ! isset($wanted[mb_strtolower(trim((string) $p->brand))])) {
                continue; // brand filtered in SQL too; this keeps trimmed/odd values exact on every driver
            }
            $s = self::score($p, $words);
            if (isset($boost[$p->id])) {
                $s = max($s, 1) + 1; // the store itself ranked it for this query
            }
            if ($s <= 0) {
                continue;
            }
            if ($priced) {
                $bdt = $this->pricing->productBdt($p);
                if ((! empty($sp['min']) && $bdt < (int) $sp['min']) || (! empty($sp['max']) && $bdt > (int) $sp['max'])) {
                    continue;
                }
            }
            // The store's own answer to this search leads, in the store's order; then our saved products by how well they fit.
            $list[] = ['p' => $p, 's' => $s, 'pos' => $boost[$p->id] ?? PHP_INT_MAX, 'rank' => isset($boost[$p->id]) ? 1000 : $rank($p)];
        }

        return $list;
    }

    /**
     * How well a saved product fits what was typed. "Charger" means the thing itself, not a phone sold without one, and
     * "bag" is not "baggy": whole words count, more in the product's name (before "for", "with" or a comma) than in the
     * rest of the title, and the department the search is about counts too. STRONG and above = surely what was meant.
     *
     * @param  list<string>  $words
     * @return callable(object): int
     */
    private function ranker(array $words): callable
    {
        if (! $words) {
            return fn () => 0;
        }
        $hit = app(CategoryMatcher::class)->match(null, implode(' ', $words));
        $nodes = $hit ? array_flip(app(CategoryTree::class)->subtree($hit['id'])) : null;
        $patterns = array_map(fn ($w) => '/(?<![\p{L}\p{N}])'.preg_quote($w, '/').'(?:s|es)?(?![\p{L}\p{N}])/iu', $words);

        return function (object $p) use ($words, $patterns, $nodes): int {
            $title = (string) ($p->title ?? '');
            [$name] = CategoryMatcher::splitTitle($title);
            $inName = $inTitle = $begun = 0;
            foreach ($patterns as $i => $re) {
                if (preg_match($re, $name)) {
                    $inName++;
                } elseif (preg_match($re, $title)) {
                    $inTitle++;
                } elseif (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($words[$i], '/').'/iu', $title)) {
                    $begun++; // "one" in "OnePlus": someone still typing, or a brand
                }
            }
            $n = count($patterns);
            $rightPlace = $nodes === null || isset($nodes[$p->category_id]);

            return ($inName === $n && $rightPlace ? self::STRONG : 0) + ($rightPlace && $nodes !== null ? 3 : 0)
                + (int) round((6 * $inName + 4 * $inTitle + 2 * $begun) / $n);
        };
    }

    /**
     * Saved products that are surely what was searched for and whose price is not too old, per store. Decides whether a
     * search needs to go to the stores at all. Remembered for six hours (the catalogue grows slowly).
     *
     * @return array<string, int>
     */
    public function strongMatches(?string $q, ?string $store, int $maxDays): array
    {
        $words = array_map(SearchWords::singular(...), self::words($q));
        if (! $words) {
            return [];
        }

        return Cache::remember('catalog:strong:'.md5(json_encode([$words, $store, $maxDays])), 21600, function () use ($words, $store, $maxDays) {
            $ids = [];
            foreach ($this->scan(['store' => $store], $words, [], []) as $x) {
                if ($x['rank'] >= self::STRONG) {
                    $ids[] = $x['p']->id;
                }
            }
            $out = [];
            foreach (array_chunk($ids, 1000) as $chunk) {
                $rows = Product::query()->whereIn('id', $chunk)->where('price_checked_at', '>', now()->subDays($maxDays))
                    ->toBase()->selectRaw('market, count(*) as n')->groupBy('market')->pluck('n', 'market');
                foreach ($rows as $market => $n) {
                    $out[$market] = ($out[$market] ?? 0) + (int) $n;
                }
            }

            return $out;
        });
    }

    /**
     * Top brands (name + capped count) of the result set without the brand filter. Cached per filter set, so paging
     * or switching brands never re-scans, and only the top BRAND_FACETS names are ever exposed for a query.
     *
     * @param  list<array{p: object, s: int, pos: int}>|null  $unbranded  the scan without a brand filter, when already done
     * @return list<array{name: string, count: int}>
     */
    private function brandFacets(array $sp, array $words, array $boost, ?array $unbranded): array
    {
        $key = 'catalog:brand-facets:'.md5(json_encode([
            $words, $sp['store'] ?? null, $sp['category'] ?? null, (int) ($sp['min'] ?? 0), (int) ($sp['max'] ?? 0),
            (float) ($sp['rating'] ?? 0), (bool) ($sp['fast'] ?? false), Marketplace::enabledIds(), array_keys($boost),
        ]));

        return Cache::remember($key, self::BRAND_FACET_TTL, function () use ($sp, $words, $boost, $unbranded) {
            $counts = [];
            $names = [];
            foreach ($unbranded ?? $this->scan($sp, $words, $boost, []) as $x) {
                $name = trim((string) $x['p']->brand);
                if ($name === '' || mb_strlen($name) > self::BRAND_MAX_LEN) {
                    continue;
                }
                $k = mb_strtolower($name);
                $counts[$k] = ($counts[$k] ?? 0) + 1;
                $names[$k] ??= $name;
            }
            uksort($counts, fn ($a, $b) => [$counts[$b], $a] <=> [$counts[$a], $b]);

            return array_map(fn ($k) => ['name' => $names[$k], 'count' => min($counts[$k], self::BRAND_COUNT_CAP)],
                array_slice(array_keys($counts), 0, self::BRAND_FACETS));
        });
    }

    /** @return list<array{id: string, title: string, market: string}> */
    public function suggest(string $q, ?string $store, int $limit = 6): array
    {
        return $this->search(['q' => $q, 'store' => $store, 'perPage' => $limit])['items']
            ->map(fn (Product $p) => ['id' => $p->id, 'title' => $p->title, 'market' => $p->market])->all();
    }

    /** @return Collection<int, Product> */
    public function popular(?string $store, int $limit = 12, ?string $category = null, array $brands = []): Collection
    {
        $nodeIds = $category ? app(CategoryTree::class)->filterIds($category) : null;

        return self::whereBrands($this->visible($store), $brands)
            ->when($category, fn ($q) => $nodeIds === null ? $q->where('category', $category) : $q->whereIn('category_id', $nodeIds))
            ->orderByDesc('reviews')->limit($limit)->get();
    }

    /** Biggest MRP-to-price ratio first, like catalog.ts deals(); offers are loaded for the cards. */
    public function deals(?string $store, int $limit = 12): Collection
    {
        // Over 90% off is a seller's inflated list price, not a deal: it does not lead the page.
        return $this->visible($store)->whereColumn('mrp_inr', '>', 'price_inr')->where('price_inr', '>', 0)
            ->whereRaw('price_inr * 10 >= mrp_inr')
            ->with('details')->orderByRaw('mrp_inr / price_inr DESC')->limit($limit)->get();
    }

    /** @return Collection<int, Product> */
    public function related(Product $p, int $limit = 8): Collection
    {
        return Product::query()->where('hidden', false)->where('market', $p->market)->where('category', $p->category)
            ->where('id', '!=', $p->id)->when($p->parent_id, fn ($q) => $q->where(fn ($w) => $w->whereNull('parent_id')->orWhere('parent_id', '!=', $p->parent_id)))
            ->when($p->category_id, fn ($q) => $q->orderByRaw('CASE WHEN category_id = ? THEN 0 ELSE 1 END', [$p->category_id]))
            ->orderByDesc('reviews')->limit($limit)->get();
    }

    /**
     * Live deals: active coupons / deal prices, biggest saving first. $type filters on the offer type.
     *
     * @return Collection<int, Product>
     */
    public function offers(?string $store, ?string $type, int $limit = 24): Collection
    {
        $rows = $this->visible($store)
            ->where(fn ($q) => $q->whereNotNull('deal_badge')->orWhereNotNull('coupon_inr')->orWhereColumn('effective_price_inr', '<', 'price_inr'))
            ->where(fn ($q) => $q->whereNull('deal_ends_at')->orWhere('deal_ends_at', '>', now()))
            // well-rated products with a believable discount first; by share saved, so laptops do not fill the page
            ->with('details')->orderByRaw('CASE WHEN rating >= 4 AND reviews >= 50 AND mrp_inr <= price_inr * 5 THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN mrp_inr > 0 THEN saving_inr / mrp_inr ELSE 0 END DESC')->orderByDesc('reviews')
            ->limit($type ? $limit * 10 : $limit)->get();
        if ($type) {
            $rows = $rows->filter(fn (Product $p) => match ($type) {
                'coupon' => $p->coupon_inr > 0 || $this->hasOffer($p, 'coupon'),
                'deal' => $p->deal_badge !== null || $this->hasOffer($p, 'deal'),
                default => $this->hasOffer($p, $type),
            })->take($limit)->values();
        }

        return $rows;
    }

    private function hasOffer(Product $p, string $type): bool
    {
        return collect($p->details?->offers ?? [])->contains(fn ($o) => ($o['type'] ?? null) === $type);
    }
}
