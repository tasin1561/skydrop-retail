<?php

namespace App\Sources;

use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Exceptions\SourceException;
use App\Sources\Parsers\AjioParser;
use App\Sources\Support\PageClient;
use App\Sources\Support\SearchPage;
use App\Sources\Support\SourceProduct;

/**
 * ajio.com through a page provider (PageClient), reading the store's own JSON (tested Dec 2026).
 *
 * Scrape.do reads AJIO's search with a plain 1-credit call in about 3 s, but a product that way takes 20 s or more. With
 * its better addresses ("super", 10 credits) it takes 3 to 6 s, so products are asked that way.
 */
class AjioSource extends PageStoreSource
{
    private const PAGE_SIZE = 45;

    /** Our sort keys → AJIO's (the spelling "prce" is theirs). */
    private const SORTS = ['price_asc' => 'prce-asc', 'price_desc' => 'prce-desc', 'rating' => 'rating', 'newest' => 'newn', 'discount' => 'discount-desc'];

    public function __construct(PageClient $client, private AjioParser $parser)
    {
        parent::__construct($client);
    }

    public function market(): string
    {
        return 'ajio';
    }

    public function search(string $query, int $page = 1, string $sort = 'relevance', ?string $category = null): SearchPage
    {
        $by = self::SORTS[$sort] ?? 'relevance';
        $words = trim(str_replace(':', ' ', $query)); // ":" separates the sort in AJIO's own query
        $d = $this->json('https://www.ajio.com/api/search?'.$this->params(['fields' => 'SITE', 'currentPage' => max(0, $page - 1), 'pageSize' => self::PAGE_SIZE, 'format' => 'json',
            'query' => "$words:$by", 'sortBy' => $by, 'text' => $words, 'gridColumns' => 3, 'advfilter' => 'true', 'platform' => 'Desktop', 'displayRatings' => 'true']), 'search', "$query#$page#$sort");
        if (! array_key_exists('pagination', $d)) {
            throw new SourceException('AJIO search without results data');
        }

        return $this->parser->listing($d)->withProvider($this->name(), false);
    }

    protected function payload(string $id): array
    {
        return ['url' => 'https://www.ajio.com/api/p/'.(AjioParser::code($id) ?? rawurlencode($id)), 'super' => true];
    }

    protected function toProduct(string $id, string $content): SourceProduct
    {
        $d = self::decode($content) ?? throw new SourceException("AJIO answer without data for $id");
        if ($d === []) {
            throw new ProductGoneException("ajio $id not found");
        }
        $data = $this->parser->product($d, $id);
        if ($data['title'] === '' || $data['price_inr'] <= 0) {
            throw new SourceException("Unreadable AJIO product $id");
        }

        return new SourceProduct($data, $this->name(), false, $content);
    }

    /** @return array<string, mixed> */
    private function json(string $url, string $type, string $key): array
    {
        return self::decode($this->fetch(['url' => $url], $type, $key)) ?? throw new SourceException('AJIO answer without data: '.$key);
    }

    /** @return array<string, mixed>|null null for a block page */
    private static function decode(string $s): ?array
    {
        $d = json_decode($s, true);

        return is_array($d) ? $d : null;
    }
}
