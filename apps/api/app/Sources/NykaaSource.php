<?php

namespace App\Sources;

use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Exceptions\SourceException;
use App\Sources\Parsers\NykaaParser;
use App\Sources\Support\PageClient;
use App\Sources\Support\SearchPage;
use App\Sources\Support\SourceProduct;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * nykaa.com through a page provider (PageClient); plain page fetches carry all data (tested Dec 2026).
 *
 * Nykaa redirects common searches ("lipstick") to a category page and loses the sort and page number on the way. The
 * category behind a search is remembered, and sorted or later pages are then asked from the category itself.
 */
class NykaaSource extends AbstractSource
{
    /** Our sort keys → Nykaa's &sort= values. */
    private const SORTS = ['price_asc' => 'price_asc', 'price_desc' => 'price_desc', 'rating' => 'customer_top_rated',
        'newest' => 'new_arrival', 'discount' => 'discount', 'popular' => 'popularity'];

    public function __construct(private PageClient $client, private NykaaParser $parser) {}

    public function name(): string
    {
        return $this->client->name();
    }

    public function market(): string
    {
        return 'nykaa';
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function supportsPincode(): bool
    {
        return false;
    }

    public function isMetered(): bool
    {
        return $this->client->isMetered();
    }

    public function allows(bool $import): bool
    {
        return $this->client->allows($import);
    }

    public function hasDeals(): bool
    {
        return true;
    }

    public function search(string $query, int $page = 1, string $sort = 'relevance', ?string $category = null): SearchPage
    {
        $params = ['sort' => self::SORTS[$sort] ?? null, 'page_no' => $page > 1 ? $page : null];
        $key = "$query#$page#$sort";
        $memo = 'nykaa:search-category:'.md5(mb_strtolower(trim($query)));
        $known = Cache::get($memo);
        if ($known) {
            return $this->listing($this->categoryUrl($known, $params), 'search', $key);
        }
        $html = $this->page('https://www.nykaa.com/search/result/?'.$this->params(['q' => $query] + $params), 'search', $key);
        $found = NykaaParser::categoryId($html);
        if ($found) {
            Cache::put($memo, $found, now()->addDays(7));
            if (array_filter($params)) {
                return $this->listing($this->categoryUrl($found, $params), 'search', $key); // the redirect dropped them
            }
        }

        return $this->parser->listing($html)->withProvider($this->name(), false);
    }

    public function product(string $id): SourceProduct
    {
        return $this->toProduct($id, $this->client->query($this->payload($id), 'product', 'nykaa', $id));
    }

    public function products(array $ids): array
    {
        $payloads = [];
        foreach ($ids as $id) {
            $payloads[$id] = $this->payload((string) $id);
        }
        $out = [];
        foreach ($this->client->pool($payloads, 'product', 'nykaa') as $id => $r) {
            try {
                $out[$id] = $r instanceof Throwable ? $r : $this->toProduct((string) $id, $r);
            } catch (Throwable $e) {
                $out[$id] = $e;
            }
        }

        return $out;
    }

    /** A Nykaa category id ("249") or a search, most popular first. */
    public function bestsellers(string $categoryId, int $page = 1): SearchPage
    {
        return ctype_digit($categoryId)
            ? $this->listing($this->categoryUrl($categoryId, ['sort' => 'popularity', 'page_no' => $page > 1 ? $page : null]), 'bestsellers', "$categoryId#$page")
            : $this->search($categoryId, $page, 'popular');
    }

    public function deals(int $page = 1): SearchPage
    {
        $urls = array_values(array_filter((array) config('retail.offers.deal_urls.nykaa', [])));
        if ($urls === []) {
            return new SearchPage([]);
        }
        // One category per run, rotating, so each run costs one listing call.
        $slot = intdiv(time(), 3600 * max(1, (int) config('retail.offers.ingest_every_hours', 6)));
        $url = (string) $urls[($slot + $page - 1) % count($urls)];
        $deals = array_values(array_filter($this->listing($url, 'deals', md5($url))->items, fn ($r) => (float) $r['price_inr'] <= 0.9 * (float) $r['mrp_inr']));

        return (new SearchPage($deals, count($deals), 1))->withProvider($this->name(), false);
    }

    private function listing(string $url, string $type, string $key): SearchPage
    {
        return $this->parser->listing($this->page($url, $type, $key))->withProvider($this->name(), false);
    }

    /** A listing page's HTML; a page without Nykaa's data (block page) is an error, so the next provider is asked. */
    private function page(string $url, string $type, string $key): string
    {
        $html = (string) ($this->client->query(['source' => 'universal', 'url' => $url], $type, 'nykaa', $key)['content'] ?? '');
        if (! str_contains($html, '__PRELOADED_STATE__')) {
            throw new SourceException('Nykaa listing without page data: '.$url);
        }

        return $html;
    }

    /** @param array<string, mixed> $params */
    private function categoryUrl(string $id, array $params): string
    {
        return rtrim("https://www.nykaa.com/x/c/$id?".$this->params($params), '?');
    }

    /** @param array<string, mixed> $params */
    private function params(array $params): string
    {
        return http_build_query(array_filter($params, fn ($v) => $v !== null), '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array<string, mixed> */
    private function payload(string $id): array
    {
        return ['source' => 'universal', 'url' => NykaaParser::productUrl($id)];
    }

    /** @param array<string, mixed> $r */
    private function toProduct(string $id, array $r): SourceProduct
    {
        $html = (string) ($r['content'] ?? '');
        $state = NykaaParser::state($html);
        if ($state === null) {
            throw new SourceException("Nykaa page without data for $id");
        }
        if (empty($state['productPage']['product']['id'])) {
            throw new ProductGoneException("nykaa $id not found");
        }
        $data = $this->parser->product($html, $id);
        if ($data['title'] === '') {
            throw new SourceException("Unparseable Nykaa page for $id");
        }

        return new SourceProduct($data, $this->name(), false, $html);
    }
}
