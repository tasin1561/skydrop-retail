<?php

namespace App\Sources\Parsers;

use App\Sources\Support\Offers;
use App\Sources\Support\SearchPage;
use App\Sources\Support\Text;

/**
 * ajio.com data (its own JSON, the same records the website is built from; checked Dec 2026):
 * - /api/search: products[], pagination {currentPage from 0, totalPages, totalResults}
 * - /api/p/{code}: one colour of a product: images[], variantOptions[] (sizes), baseOptions[0].options[] (colours),
 *   featureData[], mandatoryInfo[], ratingsResponse. A removed product answers {}.
 *
 * Our ids are "aj" + the colour's code ("aj443118489_offwhite"). Sizes have no page of their own: they are options, as on Myntra.
 */
class AjioParser
{
    private const CODE = '\d{6,12}(?:_[a-z0-9-]{1,24})?';

    public static function code(string $id): ?string
    {
        return preg_match('/^(?:aj)?('.self::CODE.')$/i', trim($id), $m) ? strtolower($m[1]) : null;
    }

    public static function idFromUrl(string $url): ?string
    {
        return preg_match('#/p/('.self::CODE.')/?$#i', (string) parse_url($url, PHP_URL_PATH), $m) ? 'aj'.strtolower($m[1]) : null;
    }

    public static function productUrl(string $id): string
    {
        return 'https://www.ajio.com/x/p/'.(self::code($id) ?? rawurlencode($id));
    }

    /** @param array<string, mixed> $d */
    public function listing(array $d): SearchPage
    {
        $rows = [];
        foreach ((array) ($d['products'] ?? []) as $n) {
            $row = is_array($n) ? $this->card($n) : null;
            if ($row) {
                $rows[$row['id']] = $row;
            }
        }
        $total = (int) ($d['pagination']['totalResults'] ?? count($rows));

        return new SearchPage(array_values($rows), $total, max(1, (int) ($d['pagination']['totalPages'] ?? 1)));
    }

    /**
     * @param  array<string, mixed>  $n
     * @return array<string, mixed>|null
     */
    public function card(array $n): ?array
    {
        $colour = (array) ($n['fnlColorVariantData'] ?? []);
        // the code on a card is one size; its link names the colour
        $id = self::idFromUrl('https://www.ajio.com'.($n['url'] ?? '')) ?? (($c = self::code((string) ($colour['colorGroup'] ?? ''))) ? 'aj'.$c : null);
        $price = Text::money($n['price']['value'] ?? null) ?? 0.0;
        if ($id === null || strlen($id) > 40 || $price <= 0) {
            return null;
        }
        $mrp = max($price, Text::money($n['wasPriceData']['value'] ?? null) ?? $price);
        $brand = Text::clean((string) ($colour['brandName'] ?? ''));
        $image = collect((array) ($n['images'] ?? []))->firstWhere('format', 'product')['url'] ?? $colour['outfitPictureURL'] ?? null;

        return [
            'id' => $id,
            'market' => 'ajio',
            'title' => MyntraParser::withBrand(Text::clean((string) ($n['name'] ?? '')), $brand),
            'brand' => $brand !== '' ? $brand : null,
            'price_inr' => $price,
            'mrp_inr' => $mrp,
            'rating' => round((float) ($n['averageRating'] ?? 0), 1),
            'reviews' => Text::count($n['ratingCount'] ?? 0),
            'image' => $image ? (string) $image : null,
            'in_stock' => true,
            'category_path' => array_values(array_filter(array_map(fn ($k) => Text::clean((string) ($n[$k] ?? '')), ['segmentNameText', 'verticalNameText', 'brickNameText']))),
            'offers' => $mrp > $price ? [Offers::make('deal', 'Sale price', null, $mrp - $price)] : [],
            'deal_badge' => self::badge($price, $mrp),
            'prime' => false, 'best_seller' => false, 'amazons_choice' => false, 'sales_volume' => '',
        ];
    }

    /** @param array<string, mixed> $p @return array<string, mixed> */
    public function product(array $p, string $id): array
    {
        $sizes = array_values(array_filter((array) ($p['variantOptions'] ?? []), fn ($v) => is_array($v) && ($v['scDisplaySize'] ?? '') !== ''));
        $open = array_values(array_filter($sizes, self::available(...)));
        // Sizes can differ in price: the dearest one on sale, so no size is ever sold below what we pay.
        $prices = array_filter(array_map(fn ($v) => (float) ($v['priceData']['value'] ?? 0), $open));
        $price = max([Text::money($p['price']['value'] ?? null) ?? 0.0, ...$prices]);
        $mrp = max($price, Text::money($p['wasPriceData']['value'] ?? null) ?? $price);
        $colour = (array) ($p['fnlColorVariantData'] ?? []);
        $brand = Text::clean((string) ($p['brandName'] ?? $colour['brandName'] ?? ''));
        $inStock = $price > 0 && ($p['purchasable'] ?? true) !== false && ($sizes === [] ? self::available($p) : $open !== []);
        $rating = (array) ($p['ratingsResponse']['aggregateRating'] ?? []);
        $images = [];
        foreach ((array) ($p['images'] ?? []) as $i) {
            if (($i['format'] ?? '') === 'superZoomPdp' && str_starts_with((string) ($i['url'] ?? ''), 'https://')) {
                $images[] = (string) $i['url'];
            }
        }
        $images = array_slice(array_values(array_unique($images)), 0, 20);
        $stars = [];
        foreach ([5, 4, 3, 2, 1] as $n) {
            if (isset($rating["percentage{$n}StarRatings"])) {
                $stars[] = ['rating' => $n, 'percentage' => (int) round((float) $rating["percentage{$n}StarRatings"])];
            }
        }
        $crumbs = [];
        foreach ((array) ($p['rilfnlBreadCrumbList']['rilfnlBreadCrumb'] ?? []) as $c) {
            if (! empty($c['categoryCode'])) { // the last crumb is the product itself
                $crumbs[] = Text::clean((string) ($c['name'] ?? ''));
            }
        }

        return [
            'id' => $id,
            'market' => 'ajio',
            'title' => MyntraParser::withBrand(Text::clean((string) ($p['name'] ?? '')), $brand),
            'brand' => $brand !== '' ? $brand : null,
            'price_inr' => $price,
            'mrp_inr' => $mrp,
            'rating' => round((float) ($rating['averageRating'] ?? 0), 1),
            'reviews' => Text::count($rating['numUserRatings'] ?? 0),
            'image' => $images[0] ?? null,
            'images' => $images,
            'prime' => false, 'best_seller' => false, 'amazons_choice' => false, 'sales_volume' => '',
            'in_stock' => $inStock,
            // Fetched without a delivery pincode; delivery to the Kolkata hub is confirmed when we buy.
            'deliverable' => true,
            'stock_text' => $inStock ? 'In stock' : 'Out of stock',
            'delivery_text' => null,
            'bullets' => $this->bullets($p, $colour),
            'specs' => $this->specs($p, $brand, $colour),
            'weight' => null, // not published: the pricing category's default weight is used
            'variants' => $this->variants($p, $sizes, $id, Text::clean((string) ($colour['color'] ?? ''))),
            'videos' => [],
            'has_videos' => false,
            'aplus' => [],
            'review_list' => $this->reviews($p),
            'star_breakdown' => $stars,
            'category_path' => $crumbs,
            'offers' => $this->offers($p, $price, $mrp),
            'deal_badge' => self::badge($price, $mrp),
            'deal_ends_at' => null,
            'coupon_inr' => null,
            'effective_price_inr' => null,
        ];
    }

    /**
     * Other colours (products of their own) and this colour's sizes (options without an id).
     *
     * @param  array<string, mixed>  $p
     * @param  list<array<string, mixed>>  $sizes
     * @return list<array<string, mixed>>
     */
    private function variants(array $p, array $sizes, string $id, string $colour): array
    {
        $mine = strtolower((string) ($p['code'] ?? ''));
        $out = [];
        $used = [];
        $label = function (string $base) use (&$used): string {
            for ($l = $base, $n = 2; isset($used[$l]); $n++) {
                $l = "$base ($n)";
            }
            $used[$l] = true;

            return $l;
        };
        $colour = $colour !== '' ? $label($colour) : '';
        foreach ((array) ($p['baseOptions'][0]['options'] ?? []) as $o) {
            $code = self::code((string) ($o['code'] ?? ''));
            if ($colour === '' || $code === null || $code === $mine || 'aj'.$code === $id || strlen($code) > 38) {
                continue;
            }
            $l = $label(Text::clean((string) ($o['color'] ?? '')) ?: 'Colour '.(count($out) + 2));
            $out[] = ['id' => 'aj'.$code, 'label' => $l, 'dimensions' => ['Colour' => $l], 'swatch' => $o['modelImage']['url'] ?? null,
                'selected' => false, 'in_stock' => self::available($o)];
        }
        $one = count($sizes) === 1 && preg_match('/^(one ?size|free ?size|fs|os|na|std|standard)$/i', (string) $sizes[0]['scDisplaySize']);
        if ($sizes === [] || $one) {
            return $out === [] ? [] : [['id' => $id, 'label' => $colour, 'dimensions' => ['Colour' => $colour], 'swatch' => null, 'selected' => true, 'in_stock' => true], ...$out];
        }
        $first = collect($sizes)->search(self::available(...));
        foreach ($sizes as $i => $s) {
            $size = Text::clean((string) $s['scDisplaySize']);
            $dims = $out !== [] && $colour !== '' ? ['Colour' => $colour, 'Size' => $size] : ['Size' => $size];
            $out[] = ['id' => null, 'label' => implode(' / ', $dims), 'dimensions' => $dims, 'swatch' => null, 'selected' => $i === $first, 'in_stock' => self::available($s)];
        }

        return $out;
    }

    /** @param array<string, mixed> $v a size, a colour or the product itself */
    private static function available(array $v): bool
    {
        $s = (array) ($v['stock'] ?? []);

        return ($s['stockLevelStatus'] ?? 'inStock') !== 'outOfStock' && (int) ($s['stockLevel'] ?? 1) > 0;
    }

    /** @param array<string, mixed> $p @param array<string, mixed> $colour @return list<string> */
    private function bullets(array $p, array $colour): array
    {
        $html = (string) ($colour['catDescription'] ?? $p['description'] ?? '');
        $text = html_entity_decode(strip_tags((string) preg_replace('#<\s*(br|/li|/p|/div)\s*/?>#i', "\n", $html)), ENT_QUOTES | ENT_HTML5);
        $out = array_filter(array_map(fn ($l) => Text::truncate(Text::clean($l), 400), preg_split('/\n+/', $text) ?: []), fn ($l) => mb_strlen($l) > 2);

        return array_slice(array_values(array_unique($out)), 0, 12);
    }

    /** @param array<string, mixed> $p @param array<string, mixed> $colour @return array<string, string> */
    private function specs(array $p, string $brand, array $colour): array
    {
        $out = ['Brand' => $brand, 'Colour' => Text::clean((string) ($colour['color'] ?? ''))];
        foreach ((array) ($p['featureData'] ?? []) as $f) {
            $value = implode(', ', array_filter(array_map(fn ($v) => Text::clean((string) ($v['value'] ?? '')), (array) ($f['featureValues'] ?? []))));
            $out[Text::label((string) ($f['name'] ?? ''))] = Text::truncate($value, 200);
        }
        foreach ((array) ($p['mandatoryInfo'] ?? []) as $m) {
            $key = Text::label((string) ($m['key'] ?? ''));
            if (in_array($key, ['Country of origin', 'Net qty'], true)) {
                $out[$key] = Text::clean((string) ($m['title'] ?? ''));
            }
        }

        return array_slice(array_filter($out, fn ($v, $k) => $k !== '' && $v !== '', ARRAY_FILTER_USE_BOTH), 0, 24);
    }

    /** @param array<string, mixed> $p @return list<array<string, mixed>> */
    private function reviews(array $p): array
    {
        $out = [];
        foreach ((array) ($p['ratingsResponse']['textReview']['productReviews'] ?? []) as $r) {
            $text = Text::clean((string) ($r['reviewText'] ?? ''));
            if ($text !== '') {
                $ts = (int) ((int) ($r['createdDate'] ?? 0) / 1000);
                $out[] = ['author' => Text::clean((string) ($r['reviewerName'] ?? '')), 'rating' => (int) round((float) ($r['rating'] ?? 0)), 'title' => '',
                    'content' => Text::truncate($text, 600), 'date' => $ts ? date('j M Y', $ts) : ''];
            }
        }

        return array_slice($out, 0, 10);
    }

    /** Coupon codes need a minimum basket or a first order, so they are shown but never counted in our price. @param array<string, mixed> $p @return list<array<string, mixed>> */
    private function offers(array $p, float $price, float $mrp): array
    {
        $out = $mrp > $price && $price > 0 ? [Offers::make('deal', 'Sale price', null, $mrp - $price)] : [];
        foreach (array_slice((array) ($p['potentialPromotions'] ?? []), 0, 3) as $o) {
            $title = Text::clean(strip_tags(str_replace('<br>', ' ', (string) ($o['title'] ?? ''))));
            if ($title !== '') {
                $out[] = Offers::make('coupon', $title, (string) preg_replace('/\s*View All.*$/i', '', strip_tags((string) ($o['description'] ?? ''))), applies: false);
            }
        }

        return $out;
    }

    private static function badge(float $price, float $mrp): ?string
    {
        $off = $mrp > 0 && $price > 0 ? (int) round(100 * (1 - $price / $mrp)) : 0;

        return $off >= 1 ? $off.'% off' : null;
    }
}
