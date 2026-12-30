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
    private const CACHE = 'store-home:v7:';

    /** slides = moving banners, lead = the photo wall, groups = department cards, spots = wide pairs, tiles = photo categories, rails = product rows */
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
            'stores' => ['amazon', 'flipkart', 'myntra', 'nykaa', 'ajio', 'lenskart', 'meesho'],
        ],
        'myntra' => [
            'slides' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/dresses', 'fashion/women/footwear', 'fashion/women/clothing/sarees', 'fashion/men/clothing'],
            'groups' => [
                'fashion/men' => ['fashion/men/clothing/t-shirts-polos', 'fashion/men/clothing/jeans', 'fashion/men/footwear/casual-shoes-sneakers', 'fashion/watches/mens-watches'],
                'beauty-personal-care' => ['beauty-personal-care/makeup/lip-makeup', 'beauty-personal-care/skin-care/sunscreen', 'beauty-personal-care/hair-care', 'beauty-personal-care/fragrances'],
                'fashion/kids' => ['fashion/kids/girls-clothing', 'fashion/kids/boys-clothing', 'fashion/kids/kids-footwear', 'fashion/watches/kids-watches'],
                'home-kitchen/furnishing' => ['home-kitchen/furnishing/bedsheets', 'home-kitchen/furnishing/curtains', 'home-kitchen/furnishing/towels', 'home-kitchen/home-decor'],
            ],
            'spots' => ['fashion/women/bags', 'fashion/bags-luggage'],
            'lead' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/sarees', 'fashion/women/clothing/dresses', 'fashion/women/clothing/lehengas', 'fashion/men/clothing/shirts'],
            'tiles' => ['fashion/women/clothing/tops-t-shirts', 'fashion/women/clothing/jeans-jeggings', 'fashion/women/clothing/leggings-palazzos', 'fashion/women/footwear/heels', 'fashion/women/footwear/casual-shoes', 'fashion/women/bags/handbags',
                'beauty-personal-care/makeup', 'beauty-personal-care/skin-care', 'fashion/watches/womens-watches', 'fashion/jewellery', 'fashion/men/clothing/t-shirts-polos', 'fashion/kids'],
            'rails' => ['fashion/women/clothing', 'fashion/women/footwear', 'beauty-personal-care/makeup', 'fashion/women/bags', 'fashion/men/clothing'],
        ],
        'nykaa' => [
            'slides' => ['beauty-personal-care/makeup/lip-makeup', 'beauty-personal-care/skin-care/serums', 'beauty-personal-care/makeup/face-makeup', 'beauty-personal-care/hair-care', 'beauty-personal-care/fragrances'],
            'groups' => [
                'beauty-personal-care/makeup' => ['beauty-personal-care/makeup/lip-makeup', 'beauty-personal-care/makeup/face-makeup', 'beauty-personal-care/makeup/eye-makeup', 'beauty-personal-care/makeup/nail-polish'],
                'beauty-personal-care/skin-care' => ['beauty-personal-care/skin-care/serums', 'beauty-personal-care/skin-care/moisturisers-creams', 'beauty-personal-care/skin-care/sunscreen', 'beauty-personal-care/skin-care/face-wash-cleansers'],
                'beauty-personal-care/hair-care' => ['beauty-personal-care/hair-care/shampoo', 'beauty-personal-care/hair-care/conditioner', 'beauty-personal-care/hair-care/hair-serums-masks', 'beauty-personal-care/hair-care/hair-oil'],
                'beauty-personal-care/bath-body' => ['beauty-personal-care/bath-body/body-wash-shower-gel', 'beauty-personal-care/skin-care/body-lotion', 'beauty-personal-care/bath-body/soaps', 'beauty-personal-care/skin-care/lip-care'],
            ],
            'spots' => ['beauty-personal-care/makeup/eye-makeup', 'beauty-personal-care/skin-care/sunscreen'],
            'lead' => [],
            'tiles' => ['beauty-personal-care/makeup/lip-makeup', 'beauty-personal-care/makeup/face-makeup', 'beauty-personal-care/makeup/eye-makeup', 'beauty-personal-care/skin-care/serums', 'beauty-personal-care/skin-care/sunscreen',
                'beauty-personal-care/skin-care/moisturisers-creams', 'beauty-personal-care/skin-care/face-wash-cleansers', 'beauty-personal-care/hair-care/shampoo', 'beauty-personal-care/hair-care/hair-serums-masks',
                'beauty-personal-care/fragrances/perfumes', 'beauty-personal-care/makeup/makeup-brushes-tools', 'beauty-personal-care/beauty-appliances'],
            'rails' => ['beauty-personal-care/makeup', 'beauty-personal-care/skin-care', 'beauty-personal-care/hair-care', 'beauty-personal-care/fragrances', 'beauty-personal-care/bath-body'],
        ],
        'ajio' => [
            'slides' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/dresses', 'fashion/women/bags', 'fashion/men/footwear', 'fashion/women/clothing/tops-t-shirts'],
            'groups' => [
                'fashion/women' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/tops-t-shirts', 'fashion/women/clothing/jeans-jeggings', 'fashion/women/clothing/dresses'],
                'fashion/women/footwear' => ['fashion/women/footwear/heels', 'fashion/women/footwear/flats', 'fashion/women/footwear/casual-shoes', 'fashion/women/footwear/slippers-flip-flops'],
                'fashion/men' => ['fashion/men/clothing/shirts', 'fashion/men/clothing/t-shirts-polos', 'fashion/men/clothing/jeans', 'fashion/men/footwear/casual-shoes-sneakers'],
                'fashion/kids' => ['fashion/kids/girls-clothing', 'fashion/kids/boys-clothing', 'fashion/kids/kids-footwear', 'fashion/watches'],
            ],
            'spots' => ['fashion/women/clothing/sarees', 'fashion/jewellery'],
            'lead' => ['fashion/women/clothing/sarees', 'fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/dresses', 'fashion/women/bags/handbags', 'fashion/men/clothing/shirts'],
            'tiles' => ['fashion/women/clothing/tops-t-shirts', 'fashion/women/clothing/salwar-suits-dress-materials', 'fashion/women/clothing/leggings-palazzos', 'fashion/women/clothing/lehengas', 'fashion/women/footwear/heels', 'fashion/women/footwear/flats', 'fashion/women/bags/handbags', 'fashion/women/bags/sling-bags', 'fashion/jewellery', 'fashion/watches', 'fashion/men/clothing', 'fashion/kids'],
            'rails' => ['fashion/women/clothing', 'fashion/women/footwear', 'fashion/women/bags', 'fashion/men/clothing', 'fashion/kids'],
        ],
        'lenskart' => [
            'slides' => ['fashion/eyewear/sunglasses/square-sunglasses', 'fashion/eyewear/sunglasses/aviator-sunglasses', 'fashion/eyewear/sunglasses/cat-eye-sunglasses', 'fashion/eyewear/sunglasses/round-sunglasses', 'fashion/eyewear/sunglasses/rectangle-sunglasses'],
            'groups' => [
                'fashion/eyewear/sunglasses' => ['fashion/eyewear/sunglasses/aviator-sunglasses', 'fashion/eyewear/sunglasses/square-sunglasses', 'fashion/eyewear/sunglasses/round-sunglasses', 'fashion/eyewear/sunglasses/cat-eye-sunglasses'],
            ],
            'spots' => ['fashion/eyewear/sunglasses/geometric-sunglasses', 'fashion/eyewear/sunglasses/wayfarer-sunglasses'],
            'lead' => [],
            'tiles' => ['fashion/eyewear/sunglasses/aviator-sunglasses', 'fashion/eyewear/sunglasses/square-sunglasses', 'fashion/eyewear/sunglasses/round-sunglasses', 'fashion/eyewear/sunglasses/cat-eye-sunglasses', 'fashion/eyewear/sunglasses/rectangle-sunglasses', 'fashion/eyewear/sunglasses/wayfarer-sunglasses', 'fashion/eyewear/sunglasses/geometric-sunglasses', 'fashion/eyewear/sunglasses/clubmaster-sunglasses', 'fashion/eyewear/sunglasses/sports-sunglasses'],
            'rails' => ['fashion/eyewear/sunglasses/aviator-sunglasses', 'fashion/eyewear/sunglasses/cat-eye-sunglasses', 'fashion/eyewear/sunglasses/square-sunglasses', 'fashion/eyewear/sunglasses/round-sunglasses', 'fashion/eyewear/sunglasses/rectangle-sunglasses'],
        ],
        'meesho' => [
            'slides' => ['fashion/women/clothing/sarees', 'fashion/women/clothing/kurtas-kurtis', 'home-kitchen/furnishing', 'fashion/jewellery', 'fashion/women/bags'],
            'groups' => [
                'fashion/women/clothing' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/sarees', 'fashion/women/clothing/salwar-suits-dress-materials', 'fashion/women/clothing/tops-t-shirts'],
                'home-kitchen/furnishing' => ['home-kitchen/furnishing/bedsheets', 'home-kitchen/furnishing/curtains', 'home-kitchen/furnishing/blankets-quilts', 'home-kitchen/furnishing/pillows-cushions'],
                'fashion/kids' => ['fashion/kids/girls-clothing', 'fashion/kids/boys-clothing', 'fashion/kids/kids-footwear', 'fashion/kids/school-bags'],
                'fashion/men' => ['fashion/men/clothing/t-shirts-polos', 'fashion/men/clothing/shirts', 'fashion/men/clothing/kurtas-ethnic-wear', 'fashion/men/footwear'],
            ],
            'spots' => ['fashion/women/footwear', 'home-kitchen/home-decor'],
            'lead' => ['fashion/women/clothing/sarees', 'fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/lehengas', 'fashion/women/bags', 'fashion/jewellery'],
            'tiles' => ['fashion/women/clothing/dresses', 'fashion/women/clothing/leggings-palazzos', 'fashion/women/clothing/salwar-suits-dress-materials', 'fashion/women/bags/handbags', 'fashion/women/bags/sling-bags', 'fashion/women/footwear/heels', 'fashion/women/footwear/flats', 'fashion/jewellery', 'home-kitchen/furnishing/bedsheets', 'home-kitchen/home-decor', 'fashion/men/clothing', 'fashion/kids'],
            'rails' => ['fashion/women/clothing', 'fashion/jewellery', 'home-kitchen/furnishing', 'fashion/women/bags', 'fashion/men/clothing', 'fashion/kids'],
        ],
        'flipkart' => [
            'slides' => ['fashion/women/clothing', 'mobiles-electronics/headphones-audio', 'beauty-personal-care/skin-care', 'home-kitchen/kitchen-dining', 'fashion/women/footwear'],
            'groups' => [
                'fashion/women' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/tops-t-shirts', 'fashion/women/clothing/jeans-jeggings', 'fashion/women/bags/handbags'],
                'beauty-personal-care' => ['beauty-personal-care/makeup/face-makeup', 'beauty-personal-care/skin-care/serums', 'beauty-personal-care/hair-care/shampoo', 'beauty-personal-care/beauty-appliances/hair-dryers'],
                'home-kitchen' => ['home-kitchen/furnishing/bedsheets', 'home-kitchen/kitchen-dining/cookware', 'home-kitchen/home-decor', 'home-kitchen/kitchen-dining/water-bottles-flasks'],
                'mobiles-electronics' => ['mobiles-electronics/wearables', 'mobiles-electronics/mobile-accessories', 'mobiles-electronics/batteries-power', 'mobiles-electronics/smart-home'],
            ],
            'spots' => ['fashion/men/clothing', 'fashion/men/footwear'],
            'lead' => ['fashion/women/clothing/sarees', 'beauty-personal-care/makeup', 'fashion/women/footwear', 'home-kitchen/kitchen-dining', 'mobiles-electronics/headphones-audio'],
            'tiles' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/dresses', 'fashion/women/bags', 'fashion/jewellery', 'beauty-personal-care/skin-care', 'beauty-personal-care/fragrances',
                'fashion/watches', 'fashion/bags-luggage', 'home-kitchen/furnishing', 'fashion/men/clothing', 'baby-kids', 'toys-games'],
            'rails' => ['fashion/women/clothing', 'beauty-personal-care', 'fashion/women/footwear', 'home-kitchen/kitchen-dining', 'mobiles-electronics/headphones-audio'],
        ],
        'amazon' => [
            'slides' => ['beauty-personal-care/skin-care', 'mobiles-electronics/headphones-audio', 'fashion/women/bags', 'home-kitchen/kitchen-dining', 'beauty-personal-care/makeup'],
            'spots' => ['fashion/women/footwear', 'beauty-personal-care/fragrances'],
            'groups' => [
                'beauty-personal-care' => ['beauty-personal-care/makeup', 'beauty-personal-care/skin-care', 'beauty-personal-care/hair-care', 'beauty-personal-care/fragrances'],
                'mobiles-electronics' => ['mobiles-electronics/headphones-audio', 'mobiles-electronics/wearables', 'mobiles-electronics/mobile-accessories', 'mobiles-electronics/cameras'],
                'home-kitchen' => ['home-kitchen/kitchen-dining', 'home-kitchen/home-decor', 'home-kitchen/furnishing', 'home-kitchen/lighting'],
                'baby-kids' => ['baby-kids/baby-bath-skin', 'baby-kids/feeding', 'baby-kids/baby-clothing', 'baby-kids/baby-gear'],
                'fashion/women' => ['fashion/women/clothing/kurtas-kurtis', 'fashion/women/clothing/tops-t-shirts', 'fashion/women/clothing/dresses', 'fashion/women/clothing/sarees'],
                'fashion/men' => ['fashion/men/clothing/shirts', 'fashion/men/footwear/sports-shoes', 'fashion/men/accessories/wallets', 'fashion/men/clothing/jeans'],
                'toys-games' => ['toys-games/learning-toys', 'toys-games/dolls-soft-toys', 'toys-games/action-vehicles', 'toys-games/outdoor-play'],
                'grocery-gourmet' => ['grocery-gourmet/beverages', 'grocery-gourmet/chocolates-sweets', 'grocery-gourmet/masalas-spices', 'grocery-gourmet/snacks-packaged'],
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

    /** how many products of one brand may share a row; stores not listed: one (Lenskart mostly sells its own few brands) */
    private const PER_BRAND = ['lenskart' => 5];

    /** products in the "most rated" chart */
    private const CHART = 10;

    private const COLUMNS = ['id', 'market', 'category', 'brand', 'image', 'rating', 'reviews', 'category_id', 'price_inr', 'mrp_inr'];

    public function __construct(private CategoryTree $tree, private PricingService $pricing, private RestrictionService $rules) {}

    /** @return array{lead: list<array>, groups: list<array>, tiles: list<array>, deals: Collection<int, Product>, rails: list<array>}|null */
    public function page(string $market): ?array
    {
        if (! isset(self::PAGES[$market])) {
            return null;
        }
        $plan = Cache::flexible(self::CACHE.$market, [3600, 172800], fn () => $this->plan($market));
        $ids = array_merge($plan['deals'], $plan['chart'], ...array_column($plan['rails'], 'ids'));
        $rows = Product::query()->with('details')->whereIn('id', $ids)->where('hidden', false)->get()->keyBy('id');
        // nothing on a front page that cannot be sent to Bangladesh
        $rows = $rows->reject(fn (Product $p) => ($this->rules->forProduct($p)['action'] ?? null) === 'block');
        $take = fn (array $ids) => collect($ids)->map(fn ($id) => $rows->get($id))->filter()->take(self::ROW)->values();

        return [
            'slides' => $plan['slides'], 'lead' => $plan['lead'], 'groups' => $plan['groups'], 'spots' => $plan['spots'], 'brands' => $plan['brands'], 'tiles' => $plan['tiles'],
            'chart' => $take($plan['chart'])->take(self::CHART)->values(),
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
        $slides = $this->banners($market, $page['slides'] ?? [], $photos);
        $lead = $tiles($page['lead'] ?? []);
        $groups = [];
        foreach ($page['groups'] ?? [] as $path => $children) {
            $node = $this->tree->byPath($path);
            $items = $node ? $tiles($children) : [];
            if (count($items) >= 2) {
                $groups[] = ['path' => $path, 'name' => $node['name'], 'nameBn' => $node['name_bn'], 'items' => $items];
            }
        }
        $spots = $this->banners($market, $page['spots'] ?? [], $photos);
        $categories = $tiles($page['tiles']);
        $deals = $this->deals($market);
        $shown = array_flip($deals);
        $few = self::PER_BRAND[$market] ?? 1;
        $chart = $market === 'all' ? [] : $this->varied($this->best($market, null, 400), self::CHART + 5, $shown, $few, $few);
        $shown += array_flip($chart);
        $rails = [];
        foreach ($page['rails'] as $path) {
            $node = $this->tree->byPath($path);
            $ids = $node ? $this->varied($this->best($market, $path, 150), self::ROW + 6, $shown, $few, max(4, 4 * $few)) : [];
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

        return ['slides' => $slides, 'lead' => $lead, 'groups' => $groups, 'spots' => $spots, 'tiles' => $categories, 'deals' => $deals, 'chart' => $chart, 'rails' => $rails,
            'brands' => $market === 'all' ? [] : $this->brands($market)];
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

    /**
     * A category for a wide banner: up to four photos of different brands, the lowest price and the biggest believable discount.
     *
     * @param  list<string>  $paths
     * @return list<array<string, mixed>>
     */
    private function banners(string $market, array $paths, array &$photos): array
    {
        $out = [];
        foreach ($paths as $path) {
            $t = $this->tile($market, $path, $photos);
            if (! $t) {
                continue;
            }
            $images = [$t['image']];
            $brands = [];
            foreach ($this->best($market, $path, 80) as $p) {
                $brand = mb_strtolower(trim((string) $p->brand));
                if (count($images) >= 4 || isset($photos[$p->image]) || isset($brands[$brand])) {
                    continue;
                }
                $images[] = (string) $p->image;
                $photos[$p->image] = true;
                $brands[$brand] = true;
            }
            if (count($images) >= 3) {
                $out[] = ['images' => $images, 'offPct' => $this->off($this->visible($market, $path))] + $t;
            }
        }

        return $out;
    }

    /** The biggest discount shoppers can trust: well rated, and not from an inflated list price. */
    private function off($query): ?int
    {
        $share = $query->where('rating', '>=', 4)->where('reviews', '>=', 20)->where('price_inr', '>', 0)
            ->whereRaw('mrp_inr <= price_inr * 5')->selectRaw('max(1 - price_inr * 1.0 / mrp_inr) as v')->value('v');

        return $share && $share >= 0.1 ? (int) floor($share * 100) : null;
    }

    /** The store's best known fashion and beauty brands, with a photo of a favourite product. */
    private function brands(string $market): array
    {
        $rows = $this->visible($market, null)->whereIn('category', ['fashion', 'beauty'])->whereNotNull('image')->where('brand', '!=', '')
            ->where('rating', '>=', 4)->get([...self::COLUMNS]);
        $out = [];
        foreach ($rows->groupBy(fn ($p) => mb_strtolower(trim((string) $p->brand))) as $key => $group) {
            if ($group->count() < 4 || in_array($key, ['generic', 'unbranded', 'na', 'none'], true)) {
                continue;
            }
            $top = $group->sortByDesc('reviews')->first();
            $off = $group->filter(fn ($p) => $p->price_inr > 0 && $p->mrp_inr <= $p->price_inr * 5)->max(fn ($p) => 1 - $p->price_inr / max($p->mrp_inr, 1));
            $out[] = ['name' => trim((string) $top->brand), 'image' => (string) $top->image, 'fashion' => $top->category === 'fashion',
                'offPct' => $off >= 0.1 ? (int) floor($off * 100) : null, 'score' => (int) $group->sum('reviews') * ($top->category === 'fashion' ? 2 : 1)];
        }
        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);
        // clothes and beauty side by side, whichever sells more reviews
        $pick = fn (bool $fashion) => array_slice(array_values(array_filter($out, fn ($b) => $b['fashion'] === $fashion)), 0, 12);
        [$a, $b] = [$pick(true), $pick(false)];
        $mixed = [];
        for ($i = 0; count($mixed) < 12 && ($i < count($a) || $i < count($b)); $i++) {
            foreach ([$a[$i] ?? null, $b[$i] ?? null] as $x) {
                if ($x && count($mixed) < 12) {
                    unset($x['score']);
                    $mixed[] = $x;
                }
            }
        }

        return $mixed;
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
            ->where('rating', '>=', 4)->where('reviews', '>=', in_array($market, ['myntra', 'ajio', 'lenskart', 'meesho'], true) ? 20 : 100)
            ->whereRaw('mrp_inr >= price_inr * 1.25')->whereRaw('mrp_inr <= price_inr * 5')->whereNotNull('image')
            ->orderByRaw('mrp_inr / price_inr DESC')->limit(600)->get(self::COLUMNS)
            ->sortByDesc(fn ($p) => (1 - $p->price_inr / $p->mrp_inr) * log10((int) $p->reviews + 10) * (in_array($p->category, ['fashion', 'beauty'], true) ? 1.5 : 1))->values();

        return $this->varied($rows, self::ROW + 6, [], self::PER_BRAND[$market] ?? 1, 2 * (self::PER_BRAND[$market] ?? 1));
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
