<?php

namespace App\Sources;

use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Exceptions\SourceException;
use App\Sources\Parsers\LenskartParser;
use App\Sources\Support\PageClient;
use App\Sources\Support\SearchPage;
use App\Sources\Support\SourceProduct;
use Illuminate\Support\Facades\Cache;

/**
 * lenskart.com through a page provider (PageClient); plain fetches carry all data (tested Dec 2026).
 *
 * A search on Lenskart opens one of its category pages. The category behind a search is remembered; its products then come
 * from Lenskart's category JSON, which is smaller and faster and has pages and price sorting.
 */
class LenskartSource extends PageStoreSource
{
    private const PAGE_SIZE = 40;

    /** Our sort keys → Lenskart's. */
    private const SORTS = ['price_asc' => 'low_price', 'price_desc' => 'high_price'];

    /** Everyday words that need no lookup => Lenskart category. */
    private const KNOWN = ['sunglasses' => '4062', 'women sunglasses' => '2480', 'kids sunglasses' => '4025', 'john jacobs sunglasses' => '2840'];

    private const NONE = 'none';

    public function __construct(PageClient $client, private LenskartParser $parser)
    {
        parent::__construct($client);
    }

    public function market(): string
    {
        return 'lenskart';
    }

    public function search(string $query, int $page = 1, string $sort = 'relevance', ?string $category = null): SearchPage
    {
        $words = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $query)));
        $memo = 'lenskart:search-category:'.md5($words);
        $id = self::KNOWN[$words] ?? Cache::get($memo);
        if ($id === null) {
            $id = LenskartParser::categoryId($this->state('https://www.lenskart.com/search?'.$this->params(['q' => $query]), 'search', "$query#category")) ?? self::NONE;
            Cache::put($memo, $id, now()->addDays($id === self::NONE ? 1 : 14));
        }
        if ($id === self::NONE) {
            return (new SearchPage([]))->withProvider($this->name(), false);
        }
        $d = json_decode($this->fetch(['url' => "https://api-gateway.juno.lenskart.com/v2/products/category/$id?".$this->params(
            ['page' => max(0, $page - 1), 'page-size' => self::PAGE_SIZE, 'sort' => self::SORTS[$sort] ?? null])], 'search', "$query#$page#$sort"), true);
        if (! isset($d['result']['product_list'])) {
            throw new SourceException('Lenskart category without products: '.$id);
        }

        return $this->parser->listing($d, self::PAGE_SIZE)->withProvider($this->name(), false);
    }

    /** The product behind a "/model-name.html" link, which does not carry its number. */
    public function idForPage(string $url): ?string
    {
        $data = (array) ($this->state($url, 'product', md5($url))['productDetailData']['result'] ?? []);
        foreach ($data as $w) {
            $id = $w['data']['id'] ?? null;
            if (str_starts_with((string) ($w['widgetType'] ?? ''), 'TYPE_PRODUCT_') && is_scalar($id) && LenskartParser::productId((string) $id)) {
                return 'lk'.$id;
            }
        }

        return null;
    }

    protected function payload(string $id): array
    {
        return ['url' => LenskartParser::productUrl($id)];
    }

    protected function toProduct(string $id, string $content): SourceProduct
    {
        $state = LenskartParser::state($content) ?? throw new SourceException("Lenskart page without data for $id");
        if (empty($state['productDetailData']['result'])) {
            throw new SourceException("Lenskart page without a product for $id"); // a removed product answers 404
        }
        $data = $this->parser->product($state, $id) ?? throw new ProductGoneException("lenskart $id is not a pair of sunglasses");
        if ($data['price_inr'] <= 0) {
            throw new SourceException("Unreadable Lenskart page for $id");
        }

        return new SourceProduct($data, $this->name(), false, $content);
    }

    /** @return array<string, mixed> */
    private function state(string $url, string $type, string $key): array
    {
        return LenskartParser::state($this->fetch(['url' => $url], $type, $key)) ?? throw new SourceException('Lenskart page without data: '.$key);
    }
}
