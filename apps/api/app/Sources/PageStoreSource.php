<?php

namespace App\Sources;

use App\Sources\Support\PageClient;
use App\Sources\Support\SearchPage;
use App\Sources\Support\SourceProduct;
use Throwable;

/** What AJIO, Lenskart and Meesho share: pages come from a PageClient, products of a batch are fetched side by side, deals rotate. */
abstract class PageStoreSource extends AbstractSource
{
    public function __construct(protected PageClient $client) {}

    /** The request for one product's page. @return array<string, mixed> */
    abstract protected function payload(string $id): array;

    /** Reads one product from the page's text. */
    abstract protected function toProduct(string $id, string $content): SourceProduct;

    public function name(): string
    {
        return $this->client->name();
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

    public function product(string $id): SourceProduct
    {
        return $this->toProduct($id, $this->fetch($this->payload($id), 'product', $id));
    }

    public function products(array $ids): array
    {
        $payloads = [];
        foreach ($ids as $id) {
            $payloads[$id] = ['source' => 'universal'] + $this->payload((string) $id);
        }
        $out = [];
        foreach ($this->client->pool($payloads, 'product', $this->market()) as $id => $r) {
            try {
                $out[$id] = $r instanceof Throwable ? $r : $this->toProduct((string) $id, (string) ($r['content'] ?? ''));
            } catch (Throwable $e) {
                $out[$id] = $e;
            }
        }

        return $out;
    }

    public function bestsellers(string $categoryId, int $page = 1): SearchPage
    {
        return $this->search($categoryId, $page, 'popular');
    }

    /** One search per run, rotating through config retail.offers.deal_searches.<store>, so each run costs one page. */
    public function deals(int $page = 1): SearchPage
    {
        $words = array_values(array_filter((array) config('retail.offers.deal_searches.'.$this->market(), [])));
        if ($words === []) {
            return new SearchPage([]);
        }
        $slot = intdiv(time(), 3600 * max(1, (int) config('retail.offers.ingest_every_hours', 6)));
        $items = $this->search((string) $words[($slot + $page - 1) % count($words)], 1, 'discount')->items;
        $deals = array_values(array_filter($items, fn ($r) => (float) $r['price_inr'] <= 0.9 * (float) $r['mrp_inr']));

        return (new SearchPage($deals, count($deals), 1))->withProvider($this->name(), false);
    }

    /** @param array<string, mixed> $payload */
    protected function fetch(array $payload, string $type, string $key): string
    {
        return (string) ($this->client->query(['source' => 'universal'] + $payload, $type, $this->market(), $key)['content'] ?? '');
    }

    /** @param array<string, mixed> $params */
    protected function params(array $params): string
    {
        return http_build_query(array_filter($params, fn ($v) => $v !== null), '', '&', PHP_QUERY_RFC3986);
    }
}
