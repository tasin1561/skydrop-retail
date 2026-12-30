<?php

namespace App\Sources\Parsers;

use App\Sources\Support\Offers;
use App\Sources\Support\SearchPage;
use App\Sources\Support\Text;

/**
 * nykaa.com pages. Every page carries its data in `window.__PRELOADED_STATE__ = {...}`:
 * - search: searchListingPage.listingData, category: categoryListing.listingData {products[], totalFound}. Many searches
 *   ("lipstick") are redirected to a category page, which drops the sort and page number (see categoryId()).
 * - product: productPage.product {id, name, mrp, offerPrice, quantity, variants[], parentCarousel, primaryCategories ...}.
 *   A page opened with a shade's own id still describes the whole product, so the shade is picked from variants[].
 *
 * Our ids are "ny" + the Nykaa product id. Shades and sizes have ids and prices of their own.
 */
class NykaaParser
{
    public static function productId(string $id): ?string
    {
        return preg_match('/^(?:ny)?(\d{2,10})$/i', trim($id), $m) ? $m[1] : null;
    }

    public static function idFromUrl(string $url): ?string
    {
        // a shared shade: /name/p/123?skuId=456
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (! preg_match('#/p/(\d{2,10})/?$#', $path, $m)) {
            return null;
        }
        $sku = $q['skuId'] ?? null;

        return 'ny'.(is_string($sku) && preg_match('/^\d{2,10}$/', $sku) ? $sku : $m[1]);
    }

    public static function productUrl(string $id): string
    {
        return 'https://www.nykaa.com/x/p/'.(self::productId($id) ?? rawurlencode($id));
    }

    /** @return array<string, mixed>|null */
    public static function state(string $html): ?array
    {
        $i = strpos($html, '__PRELOADED_STATE__');
        $start = $i === false ? false : strpos($html, '{', $i);
        if ($start === false) {
            return null;
        }
        // Skip from quote to quote and brace to brace to the object's closing brace (more script follows it).
        $depth = 0;
        $k = $start;
        $len = strlen($html);
        while ($k < $len) {
            $k += strcspn($html, '{}"', $k);
            $c = $html[$k] ?? '';
            if ($c === '"') {
                for ($k++; $k < $len; $k++) {
                    $k += strcspn($html, '"\\', $k);
                    if (($html[$k] ?? '') === '"') {
                        break;
                    }
                    $k++; // escaped character
                }
            } elseif ($c === '{') {
                $depth++;
            } elseif ($c === '}' && --$depth === 0) {
                $d = json_decode(substr($html, $start, $k - $start + 1), true);

                return is_array($d) ? $d : null;
            }
            $k++;
        }

        return null;
    }

    /** The category a search was redirected to, from the page's own address; null for a real search page. */
    public static function categoryId(string $html): ?string
    {
        return preg_match('#rel="canonical"\s+href="https://www\.nykaa\.com/[^"]*?/c/(\d+)#', $html, $m) ? $m[1] : null;
    }

    public function listing(string $html): SearchPage
    {
        $state = self::state($html) ?? [];
        $list = [];
        foreach (['searchListingPage', 'categoryListing'] as $key) {
            $list = (array) ($state[$key]['listingData'] ?? []);
            if (! empty($list['products'])) {
                break;
            }
        }
        $rows = [];
        foreach ((array) ($list['products'] ?? []) as $n) {
            $row = is_array($n) ? $this->card($n) : null;
            if ($row && $row['price_inr'] > 0) {
                $rows[$row['id']] = $row;
            }
        }
        $total = (int) ($list['totalFound'] ?? count($rows));

        return new SearchPage(array_values($rows), $total, max(1, (int) ceil($total / 20)));
    }

    /**
     * @param  array<string, mixed>  $n
     * @return array<string, mixed>|null
     */
    public function card(array $n): ?array
    {
        $id = (string) ($n['productId'] ?? $n['id'] ?? '');
        if (! preg_match('/^\d{2,10}$/', $id) || ($n['isFreeSample'] ?? false)) {
            return null;
        }
        $price = Text::money($n['price'] ?? null) ?? 0.0;
        $mrp = Text::money($n['mrp'] ?? null) ?? $price;
        $brand = Text::clean((string) (((array) ($n['brandName'] ?? []))[0] ?? ''));
        $image = self::photo((string) ($n['imageUrl'] ?? ''));

        return [
            'id' => 'ny'.$id,
            'market' => 'nykaa',
            'title' => MyntraParser::withBrand(Text::clean((string) ($n['name'] ?? $n['title'] ?? '')), $brand),
            'brand' => $brand !== '' ? $brand : null,
            'price_inr' => $price,
            'mrp_inr' => max($mrp, $price),
            'rating' => round((float) ($n['rating'] ?? 0), 1),
            'reviews' => (int) ($n['ratingCount'] ?? 0),
            'image' => $image !== '' ? $image : null,
            'in_stock' => (bool) ($n['inStock'] ?? true) && ! ($n['onlyWishlistButton'] ?? false),
            'category_path' => self::path($n['primaryCategories'] ?? null),
            'offers' => $mrp > $price && $price > 0 ? [Offers::make('deal', 'Sale price', null, $mrp - $price)] : [],
            'deal_badge' => self::badge($price, $mrp),
            'prime' => false, 'best_seller' => false, 'amazons_choice' => false, 'sales_volume' => '',
        ];
    }

    /** @return array<string, mixed> */
    public function product(string $html, string $id): array
    {
        $p = (array) (self::state($html)['productPage']['product'] ?? []);
        $all = array_values(array_filter((array) ($p['variants'] ?? []), fn ($v) => is_array($v) && ! empty($v['childId'])));
        $mine = $this->chosen($p, $all, (string) self::productId($id));
        $v = $mine ?? $p; // the shade or size being shown; a plain product describes itself
        $price = Text::money($v['offerPrice'] ?? null) ?? 0.0;
        $mrp = Text::money($v['mrp'] ?? null) ?? $price;
        $brand = Text::clean((string) ($p['brandName'] ?? ''));
        $option = Text::clean((string) ($mine['variantName'] ?? ''));
        $title = MyntraParser::withBrand(Text::clean((string) ($p['name'] ?? '')), $brand);
        if ($option !== '' && ! str_contains(mb_strtolower($title), mb_strtolower($option))) {
            $title .= ', '.$option; // the order has to say which shade or size to buy
        }
        $inStock = $price > 0 && $this->available($v);
        [$images, $videos] = $this->media($p, $v);
        $stars = [];
        foreach ((array) ($p['reviewSplitUp'] ?? []) as $r) {
            $star = (int) ($r['id'] ?? 0);
            if ($star >= 1 && $star <= 5) {
                $stars[$star] = ['rating' => $star, 'percentage' => (int) round((float) ($r['per'] ?? 0))];
            }
        }
        krsort($stars);

        return [
            'id' => $id,
            'market' => 'nykaa',
            'title' => $title,
            'brand' => $brand !== '' ? $brand : null,
            'price_inr' => $price,
            'mrp_inr' => max($mrp, $price),
            'rating' => round((float) ($p['rating'] ?? 0), 1),
            'reviews' => (int) ($p['ratingCount'] ?? 0),
            'image' => $images[0] ?? null,
            'images' => $images,
            'prime' => false, 'best_seller' => (bool) ($v['isBestSeller'] ?? false), 'amazons_choice' => false, 'sales_volume' => '',
            'in_stock' => $inStock,
            // Fetched without a delivery pincode; delivery to the Kolkata hub is confirmed when we buy.
            'deliverable' => true,
            'stock_text' => $inStock ? 'In stock' : 'Out of stock',
            'delivery_text' => null,
            'bullets' => $this->bullets($p),
            'specs' => $this->specs($p, $v, $brand, $option),
            'weight' => null, // not published: the pricing category's default weight is used
            'variants' => $this->variants($p, $all, $mine, $id),
            'videos' => $videos,
            'has_videos' => $videos !== [],
            'aplus' => [],
            'review_list' => $this->reviews($p),
            'star_breakdown' => array_values($stars),
            'category_path' => self::path($p['primaryCategories'] ?? null),
            'offers' => $mrp > $price && $price > 0 ? [Offers::make('deal', 'Sale price', null, $mrp - $price)] : [],
            'deal_badge' => self::badge($price, $mrp),
            'deal_ends_at' => null,
            'coupon_inr' => null,
            'effective_price_inr' => null,
        ];
    }

    /**
     * The variant shown for an id: its own, or for the product's main id the one Nykaa preselects (same price and stock).
     *
     * @param  array<string, mixed>  $p
     * @param  list<array<string, mixed>>  $all
     * @return array<string, mixed>|null
     */
    private function chosen(array $p, array $all, string $nykaaId): ?array
    {
        $list = collect($all);

        return $list->first(fn ($v) => (string) $v['childId'] === $nykaaId)
            ?? $list->first(fn ($v) => ($v['offerPrice'] ?? null) == ($p['offerPrice'] ?? null) && ($v['quantity'] ?? null) == ($p['quantity'] ?? null))
            ?? $list->first(fn ($v) => $this->available($v))
            ?? $list->first();
    }

    /** @param array<string, mixed> $v */
    private function available(array $v): bool
    {
        return ($v['inStock'] ?? false) && (int) ($v['quantity'] ?? 1) > 0 && ! ($v['onlyWishlistButton'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  list<array<string, mixed>>  $all
     * @param  array<string, mixed>|null  $mine
     * @return list<array<string, mixed>>
     */
    private function variants(array $p, array $all, ?array $mine, string $id): array
    {
        if (count($all) < 2) {
            return [];
        }
        $dim = preg_match('/shade|colou?r/i', (string) ($p['variantType'] ?? '')) ? 'Shade' : 'Size';
        $out = [];
        foreach ($all as $v) {
            $base = $label = Text::clean((string) ($v['variantName'] ?? '')) ?: 'Option '.(count($out) + 1);
            for ($n = 2; in_array($label, array_column($out, 'label'), true); $n++) {
                $label = "$base ($n)";
            }
            $selected = $mine !== null && $v['childId'] === $mine['childId'];
            $image = self::photo((string) ($v['imageUrl'] ?? ''));
            $out[] = [
                'id' => $selected ? $id : 'ny'.$v['childId'], // this page's own id, so the picker shows it as chosen
                'label' => $label, 'dimensions' => [$dim => $label],
                'swatch' => $dim === 'Shade' && $image !== '' ? $image : null,
                'selected' => $selected, 'in_stock' => $this->available($v),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>  $v
     * @return array{0: list<string>, 1: list<array<string, mixed>>}
     */
    private function media(array $p, array $v): array
    {
        $images = [];
        $videos = [];
        $main = self::photo((string) ($v['imageUrl'] ?? ''));
        if ($main !== '') {
            $images[] = $main;
        }
        $media = array_merge((array) ($v['media'] ?? []) ?: (array) ($p['parentMedia'] ?? []), (array) ($v['carousel'] ?? $p['parentCarousel'] ?? []),
            (array) ($v['relatedVideo'] ?? []) ?: (array) ($p['parentRelatedVideo'] ?? []));
        foreach ($media as $m) {
            $type = is_array($m) ? ($m['mediaType'] ?? '') : '';
            $url = is_array($m) ? (string) ($m['url'] ?? '') : '';
            if ($type === 'image' && ($u = self::photo($url)) !== '') {
                $images[] = $u;
            } elseif ($type === 'video' && str_starts_with($url, 'https://') && str_ends_with((string) parse_url($url, PHP_URL_PATH), '.mp4')) {
                $videos[$url] = ['hls' => $url, // the player takes a stream or a plain mp4
                    'thumb' => $m['thumbnailUrl'] ?? null];
            }
        }

        return [array_values(array_unique(array_slice(array_values(array_unique($images)), 0, 20))), array_slice(array_values($videos), 0, 6)];
    }

    /** @param array<string, mixed> $p @return list<string> */
    private function bullets(array $p): array
    {
        $out = [];
        foreach (['description' => '', 'ingredients' => '', 'howToUse' => 'How to use: '] as $key => $prefix) {
            $n = 0;
            foreach (self::lines((string) ($p[$key] ?? '')) as $line) {
                if (preg_match('/^(key )?(ingredients|features|benefits|how to use|directions?)\s*:?$/i', $line) || str_starts_with(mb_strtolower($line), 'explore the entire range')) {
                    continue;
                }
                if (++$n > 6) {
                    break;
                }
                $out[] = Text::truncate(($n === 1 ? $prefix : '').$line, 400);
            }
        }

        return array_values(array_unique(array_slice($out, 0, 14)));
    }

    /** @return list<string> the text lines of an HTML snippet */
    private static function lines(string $html): array
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('#<\s*(br|/li|/p|/div|/h\d)\s*/?>#i', "\n", $html)), ENT_QUOTES | ENT_HTML5);

        return array_values(array_filter(array_map(fn ($l) => Text::clean($l), preg_split('/\n+/', $text) ?: []), fn ($l) => mb_strlen($l) > 2));
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>  $v
     * @return array<string, string>
     */
    private function specs(array $p, array $v, string $brand, string $option): array
    {
        $specs = [
            'Brand' => $brand,
            preg_match('/shade|colou?r/i', (string) ($p['variantType'] ?? '')) ? 'Shade' : 'Size' => $option,
            'Pack size' => Text::clean((string) ($v['packSize'] ?? '')),
            'Country of origin' => Text::clean((string) preg_replace('/\s*\(the\)$/i', '', (string) ($p['originOfCountryName'] ?? ''))),
            'Best before' => Text::clean((string) ($v['expiry'] ?? '')),
        ];
        if ($specs['Pack size'] === $option) {
            unset($specs['Pack size']);
        }

        return array_filter($specs, fn ($x) => $x !== '');
    }

    /** @param array<string, mixed> $p @return list<array<string, mixed>> */
    private function reviews(array $p): array
    {
        $out = [];
        foreach ((array) ($p['latestReviews'] ?? []) as $r) {
            $content = is_array($r) ? Text::clean((string) ($r['description'] ?? '')) : '';
            if ($content === '') {
                continue;
            }
            $ts = strtotime((string) ($r['createdOn'] ?? ''));
            $out[] = [
                'author' => Text::clean((string) ($r['name'] ?? '')),
                'rating' => (int) round((float) ($r['rating'] ?? $r['ratings'] ?? 0)),
                'title' => Text::clean((string) ($r['title'] ?? '')),
                'content' => Text::truncate($content, 600),
                'date' => $ts ? date('j M Y', $ts) : '',
            ];
        }

        return array_slice($out, 0, 10);
    }

    /** @return list<string> "Beauty" first (so it is priced and filed as beauty), then Nykaa's own three levels */
    public static function path(mixed $levels): array
    {
        $out = ['Beauty'];
        foreach (['l1', 'l2', 'l3'] as $l) {
            $name = is_array($levels) ? Text::clean((string) ($levels[$l]['name'] ?? '')) : '';
            if ($name !== '' && ! in_array($name, $out, true)) {
                $out[] = $name;
            }
        }

        return $out;
    }

    private static function badge(float $price, float $mrp): ?string
    {
        $off = $mrp > 0 && $price > 0 ? (int) round(100 * (1 - $price / $mrp)) : 0;

        return $off >= 1 ? $off.'% off' : null;
    }

    /** The full photo without Nykaa's resize step ("tr:h-800,w-800,cm-pad_resize/"); the website asks for the size it needs. */
    private static function photo(string $u): string
    {
        return str_starts_with($u, 'https://images-static.nykaa.com/') ? (string) preg_replace('#/tr:[^/]+/#', '/', $u) : '';
    }
}
