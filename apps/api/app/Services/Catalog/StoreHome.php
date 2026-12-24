<?php

namespace App\Services\Catalog;

use App\Models\Marketplace;
use App\Models\Product;
use App\Services\Categories\CategoryTree;
use App\Services\Cms\RestrictionService;
use App\Services\PricingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * What a store's own home page shows: its strongest departments with real photos, categories with a starting price, a
 * few honest deals and varied rows of products. The choice is remembered for an hour (and refreshed behind the
 * scenes); prices are always read fresh.
 */
class StoreHome
{
    private const CACHE = 'store-home:v4:';

    /** lead = the photo wall, groups = department cards (Amazon), tiles = photo categories, rails = product rows */
    private const PAGES = [
        'all' => [
            'lead' => ['fashion/women/clothing/sarees', 'fashion/women/clothing/kurtas-kurtis', 'fashion/women/bags'],
            'groups' => [
                'fashion/women' => ['fashion/women/clothing/dresses', 'fashion/women/clothing/tops-t-shirts', 'fashion/women/footwear', 'fashion/jewellery'],
                'beauty-personal-care' => ['beauty-personal-care/makeup', 'beauty-personal-care/skin-care', 'beauty-personal-care/hair-care', 'beauty-personal-care/fragrances'],
                'home-kitchen' => ['home-kitchen/kitchen-dining', 'home-kitchen/home-decor', 'home-kitchen/furnishing', 'home-kitchen/lighting'],
                'mobiles-electronics' => ['mobiles-electronics/headphones-audio', 'mobiles-electronics/wearables', 'mobiles-electronics/mobile-accessories', 'mobiles-electronics/cameras'],
            ],
            'tiles' => [],
            'rails' => ['fashion/women/clothing', 'beauty-personal-care', 'fashion/women/footwear', 'mobiles-electronics', 'home-kitchen/kitchen-dining'],
            'stores' => ['amazon', 'flipkart', 'myntra'],
        ],
        'myntra' => [
            'lead' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/sarees', 'fashion/women/clothing/dresses', 'fashion/women/clothing/lehengas', 'fashion/men/clothing/shirts'],
            'tiles' => ['fashion/women/clothing/tops-t-shirts', 'fashion/women/clothing/jeans-jeggings', 'fashion/women/clothing/leggings-palazzos', 'fashion/women/footwear/heels', 'fashion/women/footwear/casual-shoes', 'fashion/women/bags/handbags',
                'beauty-personal-care/makeup', 'beauty-personal-care/skin-care', 'fashion/watches/womens-watches', 'fashion/jewellery', 'fashion/men/clothing/t-shirts-polos', 'fashion/kids'],
            'rails' => ['fashion/women/clothing', 'fashion/women/footwear', 'beauty-personal-care/makeup', 'fashion/women/bags', 'fashion/men/clothing'],
        ],
        'flipkart' => [
            'lead' => ['fashion/women/clothing/sarees', 'beauty-personal-care/makeup', 'fashion/women/footwear', 'home-kitchen/kitchen-dining', 'mobiles-electronics/headphones-audio'],
            'tiles' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/dresses', 'fashion/women/bags', 'fashion/jewellery', 'beauty-personal-care/skin-care', 'beauty-personal-care/fragrances',
                'fashion/watches', 'fashion/bags-luggage', 'home-kitchen/furnishing', 'fashion/men/clothing', 'baby-kids', 'toys-games'],
            'rails' => ['fashion/women/clothing', 'beauty-personal-care', 'fashion/women/footwear', 'home-kitchen/kitchen-dining', 'mobiles-electronics/headphones-audio'],
        ],
        'amazon' => [
            'groups' => [
                'beauty-personal-care' => ['beauty-personal-care/makeup', 'beauty-personal-care/skin-care', 'beauty-personal-care/hair-care', 'beauty-personal-care/fragrances'],
                'mobiles-electronics' => ['mobiles-electronics/headphones-audio', 'mobiles-electronics/wearables', 'mobiles-electronics/mobile-accessories', 'mobiles-electronics/cameras'],
                'home-kitchen' => ['home-kitchen/kitchen-dining', 'home-kitchen/home-decor', 'home-kitchen/furnishing', 'home-kitchen/lighting'],
                'baby-kids' => ['baby-kids/baby-bath-skin', 'baby-kids/feeding', 'baby-kids/baby-clothing', 'baby-kids/baby-gear'],
            ],
            'tiles' => ['fashion/women/bags', 'fashion/women/footwear', 'fashion/watches', 'fashion/jewellery', 'beauty-personal-care/skin-care/sunscreen', 'beauty-personal-care/skin-care/serums',
                'beauty-personal-care/beauty-appliances', 'computers', 'appliances/kitchen-appliances', 'toys-games', 'health-wellness', 'grocery-gourmet'],
            'rails' => ['beauty-personal-care/skin-care', 'mobiles-electronics/headphones-audio', 'fashion/women/bags', 'beauty-personal-care/hair-care', 'home-kitchen/kitchen-dining'],
        ],
    ];

    /** Fine to sell, not to put on the front page. */
    private const NOT_IN_FRONT = '/feminine-hygiene|adult-diapers|sexual|innerwear|lingerie|sleepwear|shaving|pest|toilet/';

    /** products in a row; a few spares are remembered for those that sell out or cannot be sent */
    private const ROW = 14;

    private const COLUMNS = ['id', 'market', 'category', 'brand', 'image', 'rating', 'reviews', 'category_id', 'price_inr', 'mrp_inr'];

    public function __construct(private CategoryTree $tree, private PricingService $pricing, private RestrictionService $rules) {}

    /** @return array{lead: list<array>, groups: list<array>, tiles: list<array>, deals: Collection<int, Product>, rails: list<array>}|null */
    public function page(string $market): ?array
    {
        if (! isset(self::PAGES[$market])) {
            return null;
        }
        $plan = Cache::flexible(self::CACHE.$market, [3600, 172800], fn () => $this->plan($market));
        $ids = array_merge($plan['deals'], ...array_column($plan['rails'], 'ids'));
        $rows = Product::query()->with('details')->whereIn('id', $ids)->where('hidden', false)->get()->keyBy('id');
        // nothing on a front page that cannot be sent to Bangladesh
        $rows = $rows->reject(fn (Product $p) => ($this->rules->forProduct($p)['action'] ?? null) === 'block');
        $take = fn (array $ids) => collect($ids)->map(fn ($id) => $rows->get($id))->filter()->take(self::ROW)->values();

        return [
            'lead' => $plan['lead'], 'groups' => $plan['groups'], 'tiles' => $plan['tiles'],
            'deals' => $take($plan['deals']),
            'rails' => array_map(fn ($r) => ['path' => $r['path'], 'store' => $r['store'] ?? null, 'name' => $r['name'], 'nameBn' => $r['nameBn'], 'items' => $take($r['ids'])], $plan['rails']),
        ];
    }

    private function plan(string $market): array
    {
        $page = self::PAGES[$market];
        $photos = []; // a photo appears once on the page
        $tiles = function (array $paths) use ($market, &$photos): array {
            $out = [];
            foreach ($paths as $path) {
                if ($t = $this->tile($market, $path, $photos)) {
                    $out[] = $t;
                }
            }

            return $out;
        };
        $lead = $tiles($page['lead'] ?? []);
        $groups = [];
        foreach ($page['groups'] ?? [] as $path => $children) {
            $node = $this->tree->byPath($path);
            $items = $node ? $tiles($children) : [];
            if (count($items) >= 2) {
                $groups[] = ['path' => $path, 'name' => $node['name'], 'nameBn' => $node['name_bn'], 'items' => $items];
            }
        }
        $categories = $tiles($page['tiles']);
        $deals = $this->deals($market);
        $shown = array_flip($deals);
        $rails = [];
        foreach ($page['rails'] as $path) {
            $node = $this->tree->byPath($path);
            $ids = $node ? $this->varied($this->best($market, $path, 150), self::ROW + 6, $shown) : [];
            if (count($ids) >= 4) {
                $shown += array_flip($ids);
                $rails[] = ['path' => $path, 'name' => $node['name'], 'nameBn' => $node['name_bn'], 'ids' => $ids];
            }
        }

        // the main home page also gets one row per store
        foreach (array_intersect($page['stores'] ?? [], Marketplace::enabledIds()) as $store) {
            $ids = $this->varied($this->best($store, null, 300), self::ROW + 6, $shown, 1, 2);
            if (count($ids) >= 4) {
                $shown += array_flip($ids);
                $rails[] = ['path' => null, 'store' => $store, 'name' => $store, 'nameBn' => null, 'ids' => $ids];
            }
        }

        return ['lead' => $lead, 'groups' => $groups, 'tiles' => $categories, 'deals' => $deals, 'rails' => $rails];
    }

    /** A category with its best product's photo and the lowest price in it. */
    private function tile(string $market, string $path, array &$photos): ?array
    {
        $node = $this->tree->byPath($path);
        $best = $node ? $this->best($market, $path, 60) : collect();
        $p = $best->first(fn ($p) => ! isset($photos[$p->image])) ?? $best->first();
        if (! $p) {
            return null;
        }
        $photos[$p->image] = true;
        $low = $this->visible($market, $path)->where('price_inr', '>', 0)->orderBy('price_inr')->first();

        return ['path' => $path, 'name' => $node['name'], 'nameBn' => $node['name_bn'], 'image' => (string) $p->image,
            'fromBdt' => $low ? $this->pricing->productBdt($low) : null];
    }

    /** Best rated by many shoppers first. */
    private function best(string $market, ?string $path, int $limit): Collection
    {
        return $this->visible($market, $path)->whereNotNull('image')->where('image', '!=', '')
            ->orderByDesc('reviews')->limit($limit)->get(self::COLUMNS)
            ->sortByDesc(fn ($p) => ((float) $p->rating >= 3.8 ? 1 : 0.3) * ($market === 'all' && $p->market !== 'amazon' && str_starts_with((string) $path, 'fashion/') ? 1.6 : 1)
                * (float) $p->rating * log10((int) $p->reviews + 10))->values();
    }

    private function visible(string $market, ?string $path)
    {
        $ids = $path === null ? array_keys($this->tree->nodes()) : ($this->tree->filterIds($path) ?? []);

        return Product::query()->whereIn('market', $this->markets($market))->where('hidden', false)->where('in_stock', true)
            ->whereIn('category_id', $this->frontIds($ids));
    }

    /** @return list<string> */
    private function markets(string $market): array
    {
        return $market === 'all' ? Marketplace::enabledIds() : [$market];
    }

    /** Real reductions on things people rate well: 20 to 80% off, at least 4 stars from enough shoppers, one per brand. */
    private function deals(string $market): array
    {
        $rows = $this->visible($market, null)
            ->where('rating', '>=', 4)->where('reviews', '>=', $market === 'myntra' ? 20 : 100)
            ->whereRaw('mrp_inr >= price_inr * 1.25')->whereRaw('mrp_inr <= price_inr * 5')->whereNotNull('image')
            ->orderByRaw('mrp_inr / price_inr DESC')->limit(600)->get(self::COLUMNS)
            ->sortByDesc(fn ($p) => (1 - $p->price_inr / $p->mrp_inr) * log10((int) $p->reviews + 10) * (in_array($p->category, ['fashion', 'beauty'], true) ? 1.5 : 1))->values();

        return $this->varied($rows, self::ROW + 6, [], 1, 2);
    }

    /**
     * Different brands and kinds of product side by side, so a row is not one shoe in five colours.
     *
     * @return list<string>
     */
    private function varied(Collection $rows, int $limit, array $skip, int $perBrand = 1, int $perCategory = 4): array
    {
        $out = [];
        $brands = [];
        $cats = [];
        $photos = [];
        foreach ([$perBrand, $perBrand + 1] as $most) {
            foreach ($rows as $p) {
                $brand = mb_strtolower(trim((string) $p->brand)) ?: $p->id;
                if (count($out) >= $limit) {
                    break 2;
                }
                if (isset($skip[$p->id]) || isset($out[$p->id]) || isset($photos[$p->image]) || ($brands[$brand] ?? 0) >= $most || ($cats[$p->category_id] ?? 0) >= $perCategory) {
                    continue;
                }
                $out[$p->id] = true;
                $photos[$p->image] = true;
                $brands[$brand] = ($brands[$brand] ?? 0) + 1;
                $cats[$p->category_id] = ($cats[$p->category_id] ?? 0) + 1;
            }
        }

        return array_map('strval', array_keys($out));
    }

    /** @param  list<int>  $ids
     * @return list<int>
     */
    private function frontIds(array $ids): array
    {
        $nodes = $this->tree->nodes();

        return array_values(array_filter($ids, fn ($id) => ! preg_match(self::NOT_IN_FRONT, (string) ($nodes[$id]['path'] ?? ''))));
    }
}
