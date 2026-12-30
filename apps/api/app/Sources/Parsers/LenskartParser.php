<?php

namespace App\Sources\Parsers;

use App\Sources\Support\Offers;
use App\Sources\Support\SearchPage;
use App\Sources\Support\Text;

/**
 * lenskart.com data (checked Dec 2026):
 * - category JSON (api-gateway .../products/category/{id}): result.product_list[], num_of_products
 * - web pages: __NEXT_DATA__ props.pageProps.data: a listing has productListData[].data and the category id, a product
 *   page has productDetailData.result[] (a list of blocks, each with a widgetType)
 *
 * Only sunglasses are sold: glasses and contact lenses need the buyer's eye power. Our ids are "lk" + Lenskart's product id;
 * every colour is a product of its own.
 */
class LenskartParser
{
    /** Lenskart's frame shape => the shape our categories use */
    private const SHAPES = ['Aviator' => 'Aviator', 'Cat ?Eye' => 'Cat Eye', 'Wayfarer' => 'Wayfarer', 'Clubmaster' => 'Clubmaster', 'Hexagon(?:al)?' => 'Geometric',
        'Geometric(?:al)?' => 'Geometric', 'Rectang(?:le|ular)' => 'Rectangle', 'Square' => 'Square', 'Round' => 'Round', 'Oval' => 'Round', 'Sports?' => 'Sports'];

    public static function productId(string $id): ?string
    {
        return preg_match('/^(?:lk)?(\d{3,9})$/i', trim($id), $m) ? $m[1] : null;
    }

    /** Links that name the product: /product/200513 or ?productId=200513. The usual /model-name.html link does not (see LenskartSource). */
    public static function idFromUrl(string $url): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $id = is_string($q['productId'] ?? null) ? $q['productId'] : null;
        if ($id === null && preg_match('#^/product/(\d{3,9})/?$#', (string) parse_url($url, PHP_URL_PATH), $m)) {
            $id = $m[1];
        }

        return $id !== null && preg_match('/^\d{3,9}$/', $id) ? 'lk'.$id : null;
    }

    public static function productUrl(string $id): string
    {
        return 'https://www.lenskart.com/product/'.(self::productId($id) ?? rawurlencode($id));
    }

    /** @return array<string, mixed>|null pageProps.data of a web page; null when the page carries no data (block page) */
    public static function state(string $html): ?array
    {
        $d = self::nextData($html)['props']['pageProps']['data'] ?? null;

        return is_array($d) ? $d : null;
    }

    /** @return array<string, mixed>|null */
    public static function nextData(string $html): ?array
    {
        $i = strpos($html, 'id="__NEXT_DATA__"');
        $a = $i === false ? false : strpos($html, '>', $i);
        $b = $a === false ? false : strpos($html, '</script>', $a);
        $d = $b === false ? null : json_decode(substr($html, $a + 1, $b - $a - 1), true);

        return is_array($d) ? $d : null;
    }

    /** The category behind a search ("aviator" opens Lenskart's aviator page); null when nothing was found. @param array<string, mixed> $state */
    public static function categoryId(array $state): ?string
    {
        $id = $state['id'] ?? $state['data']['id'] ?? null;

        return is_scalar($id) && preg_match('/^\d{2,9}$/', (string) $id) ? (string) $id : null;
    }

    /** @param array<string, mixed> $state a web listing page */
    public function page(array $state): SearchPage
    {
        $rows = $this->rows(array_map(fn ($w) => is_array($w['data'] ?? null) ? $w['data'] : [], array_filter((array) ($state['productListData'] ?? []), 'is_array')));

        return new SearchPage($rows, count($rows), 1);
    }

    /** @param array<string, mixed> $d the category JSON */
    public function listing(array $d, int $pageSize): SearchPage
    {
        $rows = $this->rows(array_filter((array) ($d['result']['product_list'] ?? []), 'is_array'));
        $total = (int) ($d['result']['num_of_products'] ?? count($rows));

        return new SearchPage($rows, $total, max(1, (int) ceil($total / $pageSize)));
    }

    /** @param array<int, array<string, mixed>> $list @return list<array<string, mixed>> */
    private function rows(array $list): array
    {
        $out = [];
        foreach ($list as $n) {
            if ($row = $this->card($n)) {
                $out[$row['id']] = $row;
            }
        }

        return array_values($out);
    }

    /**
     * @param  array<string, mixed>  $n  a product from the category JSON (brand_name …) or from a web page (brandName …)
     * @return array<string, mixed>|null
     */
    public function card(array $n): ?array
    {
        $id = (string) ($n['id'] ?? '');
        [$price, $mrp] = self::prices((array) ($n['prices'] ?? []));
        if (! preg_match('/^\d{3,9}$/', $id) || $price <= 0 || ($n['classification'] ?? '') !== 'sunglasses') {
            return null;
        }
        $brand = Text::clean((string) ($n['brand_name'] ?? $n['brandName'] ?? ''));
        $brand = strtoupper($brand) === 'BRANDED' ? '' : $brand; // Lenskart's word for "no brand given"
        $shape = collect((array) ($n['hashtagList'] ?? []))->firstWhere('property', 'frame_shape_id')['name'] ?? null;
        $shape = self::shape((string) ($shape ?? $n['searchProductName'] ?? ''));

        return [
            'id' => 'lk'.$id,
            'market' => 'lenskart',
            'title' => self::title($brand, (string) ($n['model_name'] ?? $n['modelName'] ?? ''), $shape, (string) ($n['frameColor'] ?? $n['color'] ?? ''), (string) ($n['searchProductName'] ?? '')),
            'brand' => $brand !== '' ? $brand : null,
            'price_inr' => $price,
            'mrp_inr' => $mrp,
            'rating' => round((float) ($n['avgRating'] ?? $n['review']['rating'] ?? 0), 1),
            'reviews' => Text::count($n['totalNoOfRatings'] ?? $n['review']['ratingCount'] ?? 0),
            'image' => self::photo((string) ($n['image_url'] ?? $n['imageUrl'] ?? '')) ?: null,
            'in_stock' => true, // the stock number in listings is often 0 for glasses on sale; the product page has the real one
            'category_path' => self::path($shape),
            'offers' => $mrp > $price ? [Offers::make('deal', 'Sale price', null, $mrp - $price)] : [],
            'deal_badge' => self::badge($price, $mrp),
            'prime' => false, 'best_seller' => false, 'amazons_choice' => false, 'sales_volume' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>|null null when the page is not a pair of sunglasses
     */
    public function product(array $state, string $id): ?array
    {
        $w = [];
        foreach ((array) ($state['productDetailData']['result'] ?? []) as $b) {
            foreach (['GALLERY' => 'gallery', 'SUMMARY' => 'summary', 'DETAIL' => 'detail', 'RATING' => 'rating'] as $kind => $key) {
                if (preg_match("/^TYPE_PRODUCT_{$kind}(_EYE_SUN)?_CLARITY/", (string) ($b['widgetType'] ?? '')) && is_array($b['data'] ?? null)) {
                    $w[$key] ??= $b['data'];
                }
            }
        }
        $s = $w['summary'] ?? [];
        if (($s['classification'] ?? '') !== 'sunglasses') {
            return null;
        }
        $specs = [];
        foreach ((array) ($w['detail']['specifications'] ?? []) as $group) {
            foreach ((array) ($group['items'] ?? []) as $i) {
                $specs[Text::clean((string) ($i['name'] ?? $i['label'] ?? ''))] = Text::clean((string) (is_scalar($i['value'] ?? null) ? $i['value'] : ''));
            }
        }
        $r = $w['rating'] ?? [];
        [$price, $mrp] = self::prices([...(array) ($s['prices'] ?? []), ...(array) ($s['pricesV2'] ?? [])]);
        $brand = Text::clean((string) ($s['brandName'] ?? $specs['Brand Name'] ?? ''));
        $shape = self::shape($specs['Frame Shape'] ?? '') ?? self::shape((string) ($s['description'] ?? ''));
        $inStock = $price > 0 && (int) ($w['detail']['qty'] ?? $w['gallery']['qty'] ?? 1) > 0;
        $images = [];
        foreach ((array) ($w['gallery']['galleryWidget']['data'] ?? []) as $i) {
            if (($i['type'] ?? '') === 'IMAGE' && ($u = self::photo((string) ($i['imageUrl'] ?? ''))) !== '') {
                $images[] = $u;
            }
        }
        $images = array_slice(array_values(array_unique($images)), 0, 20);
        $stars = [];
        foreach ((array) ($r['reviewGraph'] ?? []) as $g) {
            $stars[(int) ($g['stars'] ?? 0)] = ['rating' => (int) ($g['stars'] ?? 0), 'percentage' => (int) round((float) ($g['percentage'] ?? 0))];
        }
        krsort($stars);
        $reviews = [];
        foreach (array_slice((array) ($r['reviews'] ?? []), 0, 10) as $x) {
            $ts = strtotime((string) ($x['reviewDate'] ?? ''));
            $reviews[] = ['author' => Text::clean((string) ($x['reviewee'] ?? '')), 'rating' => (int) ($x['noOfStars'] ?? 0), 'title' => Text::clean((string) ($x['reviewTitle'] ?? '')),
                'content' => Text::truncate(Text::clean((string) ($x['reviewDetail'] ?? '')), 600), 'date' => $ts ? date('j M Y', $ts) : ''];
        }

        return [
            'id' => $id,
            'market' => 'lenskart',
            'title' => self::title($brand, (string) ($s['modelName'] ?? $specs['Model No.'] ?? ''), $shape, $specs['Frame colour'] ?? '', $specs['About the Product'] ?? ''),
            'brand' => $brand !== '' ? $brand : null,
            'price_inr' => $price,
            'mrp_inr' => $mrp,
            'rating' => round((float) ($r['rating'] ?? 0), 1),
            'reviews' => Text::count($r['ratingCount'] ?? 0),
            'image' => $images[0] ?? null,
            'images' => $images,
            'prime' => false, 'best_seller' => false, 'amazons_choice' => false, 'sales_volume' => '',
            'in_stock' => $inStock,
            // Fetched without a delivery pincode; delivery to the Kolkata hub is confirmed when we buy.
            'deliverable' => true,
            'stock_text' => $inStock ? 'In stock' : 'Out of stock',
            'delivery_text' => null,
            'bullets' => $this->bullets($specs, $shape),
            'specs' => $this->specs($specs),
            'weight' => null, // the frame alone is about 20 g; the pricing category's default covers the case and box
            'variants' => [],
            'videos' => [],
            'has_videos' => false,
            'aplus' => [],
            'review_list' => array_values(array_filter($reviews, fn ($x) => $x['content'] !== '')),
            'star_breakdown' => array_values($stars),
            'category_path' => self::path($shape),
            'offers' => $mrp > $price && $price > 0 ? [Offers::make('deal', 'Sale price', null, $mrp - $price)] : [],
            'deal_badge' => self::badge($price, $mrp),
            'deal_ends_at' => null,
            'coupon_inr' => null,
            'effective_price_inr' => null,
        ];
    }

    /** "Vincent Chase VC S14459 Square Sunglasses, Demi" */
    private static function title(string $brand, string $model, ?string $shape, string $colour, string $about): string
    {
        $polarized = stripos($about, 'polarized') !== false ? 'Polarized' : '';
        $title = Text::clean(implode(' ', [$brand, $model, $polarized, $shape ?? '', 'Sunglasses']));
        $colour = Text::clean($colour);

        return $colour !== '' ? $title.', '.$colour : $title;
    }

    private static function shape(string $text): ?string
    {
        foreach (self::SHAPES as $re => $shape) {
            if (preg_match("/\b$re\b/i", $text)) {
                return $shape;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function path(?string $shape): array
    {
        return ['Eyewear', 'Sunglasses', ...($shape ? ["$shape Sunglasses"] : [])];
    }

    /** What Lenskart charges now (its "Sales Price" when there is one) and the list price. @param array<int, mixed> $list @return array{0: float, 1: float} */
    private static function prices(array $list): array
    {
        $by = [];
        foreach ($list as $p) {
            if (is_array($p) && ($v = Text::money($p['price'] ?? null)) > 0) {
                $by[(string) ($p['name'] ?? '')] = $v;
            }
        }
        $price = $by['Sales Price'] ?? $by['Lenskart Price'] ?? $by['Market Price'] ?? 0.0;

        return [$price, max($price, $by['Market Price'] ?? $price)];
    }

    /** @param array<string, string> $s @return list<string> */
    private function bullets(array $s, ?string $shape): array
    {
        return array_values(array_filter([
            $s['About the Product'] ?? '',
            $shape ? trim($shape.' '.mb_strtolower($s['Frame Type'] ?? '')).' frame'.(($s['Frame Material'] ?? '') !== '' ? ' in '.mb_strtolower($s['Frame Material']) : '') : '',
            $s['Lens Technology'] ?? '',
            ($s['Frame Width'] ?? '') !== '' ? 'Frame width '.$s['Frame Width'].(($s['Frame Size'] ?? '') !== '' ? ' ('.mb_strtolower($s['Frame Size']).' fit)' : '') : '',
            'Sunglasses without eye power',
        ]));
    }

    /** @param array<string, string> $s @return array<string, string> */
    private function specs(array $s): array
    {
        $out = [];
        foreach (['Brand Name' => 'Brand', 'Model No.' => 'Model', 'Frame Size' => 'Frame size', 'Frame Width' => 'Frame width', 'Frame Dimensions' => 'Frame dimensions', 'Frame colour' => 'Frame colour',
            'Glass Color' => 'Lens colour', 'Frame Type' => 'Frame type', 'Frame Shape' => 'Frame shape', 'Frame Material' => 'Frame material', 'Lens Material' => 'Lens material',
            'Lens Technology' => 'Lens technology', 'Weight' => 'Frame weight', 'Gender' => 'For', 'Collection' => 'Collection', 'Country of Origin' => 'Country of origin'] as $from => $to) {
            if (($s[$from] ?? '') !== '') {
                $out[$to] = Text::truncate($s[$from], 200);
            }
        }

        return $out;
    }

    private static function badge(float $price, float $mrp): ?string
    {
        $off = $mrp > 0 && $price > 0 ? (int) round(100 * (1 - $price / $mrp)) : 0;

        return $off >= 1 ? $off.'% off' : null;
    }

    /** The large photo; the website asks for a smaller one where it needs it. */
    private static function photo(string $u): string
    {
        return str_starts_with($u, 'https://static') && str_contains($u, '.lenskart.com/') ? (string) preg_replace('#/thumbnail/\d+x\d+/#', '/thumbnail/1080x1080/', $u) : '';
    }
}
