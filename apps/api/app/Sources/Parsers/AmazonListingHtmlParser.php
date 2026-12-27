<?php

namespace App\Sources\Parsers;

use App\Sources\Support\Text;
use DOMElement;
use DOMNode;

/**
 * Reads amazon.in search and bestseller pages (plain HTML) into the shape AmazonListingMapper maps, so rows are the
 * same whichever provider fetched the page.
 */
class AmazonListingHtmlParser
{
    /** @return array{results: array{organic: list<array<string, mixed>>}, total_results_count: int, last_visible_page: int} */
    public function search(string $html): array
    {
        $doc = new HtmlDocument($html);
        $rows = [];
        foreach ($doc->x->query('//div[@data-component-type="s-search-result" and string-length(@data-asin)=10]') ?: [] as $card) {
            /** @var DOMElement $card */
            $t = fn (string $q) => $doc->text($q, $card);
            $h2 = $doc->x->query('.//*[@data-cy="title-recipe"]//h2', $card);
            $n = $h2 ? $h2->length : 0;
            if ($n === 0) {
                continue;
            }
            $price = $this->price($doc, './/*[@data-cy="price-recipe"]//span[contains(concat(" ",@class," ")," a-price ") and not(contains(@class,"a-text-price"))]', $card);
            $priceText = $t('.//*[@data-cy="price-recipe"]');
            $mrp = preg_match('/M\.?R\.?P\.?:?\s*₹\s*([\d,]+(?:\.\d+)?)/u', $priceText, $m) ? (float) Text::money($m[1]) : 0.0;
            $pays = preg_match('/pay\s*₹\s*([\d,]+(?:\.\d+)?)/iu', $t('.//*[@data-component-type="s-coupon-component"]'), $m) ? (float) Text::money($m[1]) : 0.0;
            $badges = $t('.//*[@data-component-type="s-status-badge-component"]');
            $all = Text::clean($card->textContent);
            $rows[] = [
                'asin' => $card->getAttribute('data-asin'),
                'title' => Text::clean($h2->item($n - 1)->textContent),
                'brand' => $n > 1 ? Text::clean($h2->item(0)->textContent) : '',
                'price' => $price,
                'price_strikethrough' => $mrp,
                'rating' => (float) $t('.//*[@data-cy="reviews-ratings-slot"]'),
                'reviews_count' => Text::count($this->attr($doc, './/*[@data-cy="reviews-block"]//a[contains(@aria-label,"rating") and not(contains(@aria-label,"stars"))]/@aria-label', $card)),
                'url_image' => $this->attr($doc, './/img[contains(@class,"s-image")]/@src', $card) ?: null,
                'is_sponsored' => ($doc->x->query('.//*[contains(@class,"puis-sponsored-label")]', $card)?->length ?? 0) > 0,
                'is_prime' => ($doc->x->query('.//i[contains(@class,"a-icon-prime")]', $card)?->length ?? 0) > 0,
                'best_seller' => stripos($badges, 'best seller') !== false,
                'is_amazons_choice' => (bool) preg_match('/Amazon.s\s*Choice|Overall Pick/i', $badges),
                'sales_volume' => preg_match('/[\d.,]+[KkMm]?\+? bought in past \w+/', $all, $m) ? $m[0] : '',
                'shipping_information' => $t('.//*[@data-cy="delivery-recipe"]') ?: null,
                // "You pay ₹379.05 with coupon": the coupon is the difference.
                'coupon_discount' => $pays > 0 && $pays < $price ? round($price - $pays, 2) : null,
                'coupon_discount_type' => 'amount',
                'deals_discounts' => preg_match('/Limited time deal|Lightning deal|Deal of the Day|Great [\w ]{2,30}(?:Sale|Festival)/i', $priceText, $m) ? [['label' => $m[0]]] : [],
            ];
        }
        $pages = 1;
        foreach ($doc->x->query('//*[contains(@class,"s-pagination-item")]') ?: [] as $p) {
            $pages = max($pages, ctype_digit($v = Text::clean($p->textContent)) ? (int) $v : 1);
        }

        return ['results' => ['organic' => $rows], 'last_visible_page' => $pages,
            'total_results_count' => preg_match('/"totalResultCount"\s*:\s*(\d+)/', $html, $m) ? (int) $m[1] : count($rows)];
    }

    /** @return array{results: list<array<string, mixed>>, pages: int} */
    public function bestsellers(string $html): array
    {
        $doc = new HtmlDocument($html);
        $rows = [];
        foreach ($doc->x->query('//*[@id="gridItemRoot"]') ?: [] as $card) {
            $asin = $this->attr($doc, './/*[string-length(@data-asin)=10]/@data-asin', $card);
            // "5 offers from ₹336.00" is another seller's price, not this item's: such rows have no price and are skipped.
            $price = $this->price($doc, './/*[contains(@class,"p13n-sc-price")]', $card);
            $rating = $this->attr($doc, './/a[contains(@aria-label,"out of 5 stars")]/@aria-label', $card);
            $rows[] = [
                'pos' => Text::count($doc->text('.//*[contains(@class,"zg-bdg-text")]', $card)),
                'asin' => $asin ?: null,
                'title' => $doc->text('.//*[contains(@class,"line-clamp")]', $card) ?: $this->attr($doc, './/img/@alt', $card),
                'price' => $price,
                'rating' => (float) $rating,
                'ratings_count' => preg_match('/stars?,\s*([\d,]+)/', $rating, $m) ? Text::count($m[1]) : 0,
                'image_url' => $this->attr($doc, './/img/@src', $card) ?: null,
            ];
        }

        return ['results' => $rows, 'pages' => str_contains($html, 'pg=2') ? 2 : 1];
    }

    /**
     * Amazon sometimes writes ₹336.00 as "₹33600" in the hidden text (the point is only drawn), so the visible whole
     * and fraction parts are used when they are there.
     */
    private function price(HtmlDocument $doc, string $q, DOMNode $card): float
    {
        $el = $doc->x->query($q, $card)?->item(0);
        if (! $el) {
            return 0.0;
        }
        $whole = preg_replace('/\D/', '', $doc->text('.//*[contains(@class,"a-price-whole")]', $el));
        if ($whole !== '' && $whole !== null) {
            $fraction = preg_replace('/\D/', '', $doc->text('.//*[contains(@class,"a-price-fraction")]', $el));

            return (float) ($whole.'.'.($fraction ?: '0'));
        }

        return (float) Text::money($el->textContent);
    }

    private function attr(HtmlDocument $doc, string $q, DOMNode $ctx): string
    {
        return Text::clean($doc->x->query($q, $ctx)?->item(0)?->nodeValue ?? '');
    }
}
