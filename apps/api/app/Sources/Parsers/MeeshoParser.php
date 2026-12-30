<?php

namespace App\Sources\Parsers;

use App\Sources\Support\Offers;
use App\Sources\Support\SearchPage;
use App\Sources\Support\Text;

/**
 * meesho.com pages (checked Dec 2026):
 * - category pages carry their first 20 products in __NEXT_DATA__ (props.pageProps.initialState.plpListing)
 * - search pages are filled in by the browser, so they are fetched rendered and the cards are read from the page itself
 * - product pages carry initialState.product.details.data; a removed product answers 200 with no data in it
 *
 * Meesho sells unbranded goods from small suppliers, each size at its own price. Our ids are "me-" + the product code.
 */
class MeeshoParser
{
    public static function code(string $id): ?string
    {
        return preg_match('/^(?:me-)?([a-z0-9]{3,12})$/i', trim($id), $m) ? strtolower($m[1]) : null;
    }

    public static function idFromUrl(string $url): ?string
    {
        return preg_match('#/p/([a-z0-9]{3,12})/?$#i', (string) parse_url($url, PHP_URL_PATH), $m) ? 'me-'.strtolower($m[1]) : null;
    }

    public static function productUrl(string $id): string
    {
        return 'https://www.meesho.com/x/p/'.(self::code($id) ?? rawurlencode($id));
    }

    /** @return array<string, mixed>|null */
    public static function state(string $html): ?array
    {
        $s = LenskartParser::nextData($html)['props']['pageProps']['initialState'] ?? null;

        return is_array($s) ? $s : null;
    }

    public function listing(string $html): SearchPage
    {
        $rows = [];
        foreach ((array) (self::state($html)['plpListing']['listing']['products'] ?? []) as $page) {
            foreach ((array) ($page['products'] ?? []) as $n) {
                if (is_array($n) && ($row = $this->card($n))) {
                    $rows[$row['id']] = $row;
                }
            }
        }

        $rows = $rows ?: $this->cardsFromPage($html);

        return new SearchPage(array_values($rows), count($rows), 1);
    }

    /** @param array<string, mixed> $n @return array<string, mixed>|null */
    private function card(array $n): ?array
    {
        $reviews = (array) ($n['catalog_reviews_summary'] ?? []);

        return $this->row((string) ($n['product_id'] ?? ''), (string) ($n['hero_product_name'] ?? $n['name'] ?? ''), Text::money($n['min_product_price'] ?? null) ?? 0.0,
            (string) ($n['images'][0] ?? ''), (float) ($reviews['average_rating'] ?? 0), (int) ($reviews['rating_count'] ?? 0), (string) ($n['sub_sub_category_name'] ?? ''));
    }

    /** @return array<string, array<string, mixed>> the cards of a rendered search page */
    private function cardsFromPage(string $html): array
    {
        preg_match_all('#<a href="/[^"/]+/p/([a-z0-9]{3,12})(?:\?[^"]*)?"#', $html, $links, PREG_OFFSET_CAPTURE);
        $out = [];
        foreach ($links[1] as $i => [$code, $at]) {
            $end = $links[1][$i + 1][1] ?? $at + 6000;
            $card = substr($html, $at, min(6000, $end - $at));
            if (! preg_match('#<h5[^>]*>\s*(?:<!-- -->)?₹\s*(?:<!-- -->)?\s*([\d,]+)#u', $card, $price) || ! preg_match('#https://images\.meesho\.com/images/products/\d+/\w+_512#', $card, $photo)) {
                continue;
            }
            preg_match('#<img alt="([^"]+)"#', $card, $name);
            preg_match('#label="(\d(?:\.\d)?)"#', $card, $rating);
            preg_match('#([\d,]+)\s*(?:<!-- -->)?\s*(?:Reviews|Ratings)#', $card, $count);
            if ($row = $this->row($code, $name[1] ?? '', Text::money($price[1]) ?? 0.0, $photo[0].'.jpg', (float) ($rating[1] ?? 0), Text::count($count[1] ?? 0), '')) {
                $out[$row['id']] = $row;
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function row(string $code, string $name, float $price, string $image, float $rating, int $reviews, string $type): ?array
    {
        $title = self::title($name);
        if (self::code($code) === null || $price <= 0 || $title === '') {
            return null;
        }

        return [
            'id' => 'me-'.strtolower($code), 'market' => 'meesho', 'title' => $title, 'brand' => null,
            'price_inr' => $price, 'mrp_inr' => $price, // the list price is only on the product page
            'rating' => round($rating, 1), 'reviews' => $reviews, 'image' => self::photo($image) ?: null, 'in_stock' => true,
            'category_path' => $type !== '' ? [Text::clean($type)] : [], 'offers' => [], 'deal_badge' => null,
            'prime' => false, 'best_seller' => false, 'amazons_choice' => false, 'sales_volume' => '',
        ];
    }

    /** @param array<string, mixed> $state @return array<string, mixed>|null null when the product is gone */
    public function product(array $state, string $html, string $id): ?array
    {
        $d = (array) ($state['product']['details']['data'] ?? []);
        if (empty($d['product_id']) || empty($d['name'])) {
            return null;
        }
        $seller = (array) ($d['suppliers'][0] ?? []);
        $sizes = [];
        foreach ((array) ($seller['inventory'] ?? []) as $v) {
            $label = Text::clean((string) ($v['variation']['name'] ?? ''));
            if ($label !== '') {
                $sizes[$label] = ['price' => (float) ($v['variation']['final_price'] ?? 0), 'open' => (bool) ($v['in_stock'] ?? false)];
            }
        }
        $order = array_flip(['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL', '4XL', '5XL', '6XL', '7XL', '8XL']);
        uksort($sizes, fn ($a, $b) => [$order[$a] ?? 99, $a] <=> [$order[$b] ?? 99, $b]); // Meesho lists them in no useful order
        $open = array_filter($sizes, fn ($s) => $s['open']);
        // Every size has its own price: the dearest one on sale, so no size is ever sold below what we pay.
        $base = Text::money($seller['price'] ?? $d['price'] ?? null) ?? 0.0;
        $price = max([$base, ...array_column($open, 'price')]);
        $mrp = max($price, Text::money($d['mrp_details']['mrp'] ?? null) ?? $price);
        $inStock = $price > 0 && ($d['in_stock'] ?? true) !== false && ($sizes === [] || $open !== []);
        $images = array_values(array_unique(array_filter(array_map(fn ($u) => self::photo((string) $u), array_filter((array) ($d['images'] ?? []), 'is_string')))));
        [$specs, $bullets] = $this->details($d);

        return [
            'id' => $id,
            'market' => 'meesho',
            'title' => self::title((string) $d['name']),
            'brand' => null,
            'price_inr' => $price,
            'mrp_inr' => $mrp,
            'rating' => round((float) ($seller['average_rating'] ?? 0), 1),
            'reviews' => Text::count($seller['rating_count'] ?? 0),
            'image' => $images[0] ?? null,
            'images' => array_slice($images, 0, 20),
            'prime' => false, 'best_seller' => false, 'amazons_choice' => false, 'sales_volume' => '',
            'in_stock' => $inStock,
            // Fetched without a delivery pincode; delivery to the Kolkata hub is confirmed when we buy.
            'deliverable' => true,
            'stock_text' => $inStock ? 'In stock' : 'Out of stock',
            'delivery_text' => null,
            'bullets' => $bullets,
            'specs' => $specs,
            'weight' => null, // not published: the pricing category's default weight is used
            'variants' => $this->variants($sizes),
            'videos' => [],
            'has_videos' => false,
            'aplus' => [],
            'review_list' => [],
            'star_breakdown' => [],
            'category_path' => $this->crumbs($d, $html),
            'offers' => $mrp > $price && $price > 0 ? [Offers::make('deal', 'Sale price', null, $mrp - $price)] : [],
            'deal_badge' => $mrp > $price && $price > 0 ? round(100 * (1 - $price / $mrp)).'% off' : null,
            'deal_ends_at' => null,
            'coupon_inr' => null,
            'effective_price_inr' => null,
        ];
    }

    /** @param array<string, array{price: float, open: bool}> $sizes @return list<array<string, mixed>> sizes are options without a page of their own */
    private function variants(array $sizes): array
    {
        if ($sizes === [] || (count($sizes) === 1 && preg_match('/^(free ?size|one ?size|na|default|standard|os)$/i', (string) array_key_first($sizes)))) {
            return [];
        }
        $first = array_key_first(array_filter($sizes, fn ($s) => $s['open']));
        $out = [];
        foreach ($sizes as $label => $s) {
            $out[] = ['id' => null, 'label' => (string) $label, 'dimensions' => ['Size' => (string) $label], 'swatch' => null, 'selected' => $label === $first, 'in_stock' => $s['open']];
        }

        return $out;
    }

    /** @param array<string, mixed> $d @return array{0: array<string, string>, 1: list<string>} */
    private function details(array $d): array
    {
        $specs = [];
        foreach (['product_highlights', 'additional_details'] as $part) {
            foreach ((array) ($d['product_details'][$part]['attributes'] ?? []) as $a) {
                $value = Text::clean((string) (is_scalar($a['value'] ?? null) ? $a['value'] : ''));
                if ($value !== '' && ! empty($a['display_name'])) {
                    $specs[Text::label((string) $a['display_name'])] = Text::truncate($value, 200);
                }
            }
        }
        $bullets = [];
        foreach (preg_split('/\n+/', (string) ($d['description'] ?? '')) ?: [] as $line) {
            $line = Text::clean($line);
            [$key, $value] = array_map('trim', explode(':', $line, 2) + [1 => '']);
            if ($value !== '' && mb_strlen($key) <= 40) {
                if (! preg_match('/^(name|sizes?|country of origin)$/i', $key)) {
                    $specs[Text::label($key)] ??= Text::truncate($value, 200);
                }
            } elseif (mb_strlen($line) > 12 && max(array_map(fn ($x) => mb_strlen(trim($x)), explode(',', $line))) > 12) {
                $bullets[] = Text::truncate($line, 400); // free text; the list of sizes and "Key: value" lines are specs
            }
        }

        return [array_slice($specs, 0, 24), array_slice(array_values(array_unique($bullets)), 0, 8)];
    }

    /** @param array<string, mixed> $d @return list<string> */
    private function crumbs(array $d, string $html): array
    {
        $out = [];
        preg_match_all('#<script[^>]*application/ld\+json[^>]*>(.*?)</script>#s', $html, $m);
        foreach ($m[1] as $json) {
            $x = json_decode($json, true);
            if (($x['@type'] ?? '') === 'BreadcrumbList') {
                foreach ((array) ($x['itemListElement'] ?? []) as $c) {
                    $out[] = Text::clean((string) ($c['name'] ?? $c['item']['name'] ?? ''));
                }
            }
        }
        $name = self::title((string) $d['name']);
        $out = array_values(array_filter($out, fn ($c) => $c !== '' && ! preg_match('/^(home|meesho)$/i', $c) && self::title($c) !== $name));

        return $out ?: array_values(array_filter([Text::clean((string) ($d['catalog']['sub_sub_category_name'] ?? ''))]));
    }

    /** Suppliers type names in any case ("kurti plaza women fashion", "BEDSHEET SET"): give them one look. */
    private static function title(string $s): string
    {
        $s = Text::truncate(Text::clean((string) preg_replace('/["“”|]+/u', ' ', $s)), 140);

        return $s === mb_strtolower($s) || $s === mb_strtoupper($s) ? mb_convert_case($s, MB_CASE_TITLE) : mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    private static function photo(string $u): string
    {
        return str_starts_with($u, 'https://images.meesho.com/images/products/') ? (string) preg_replace('/\?.*$/', '', $u) : '';
    }
}
