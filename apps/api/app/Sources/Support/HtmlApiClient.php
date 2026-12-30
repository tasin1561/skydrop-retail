<?php

namespace App\Sources\Support;

use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Exceptions\SourceException;
use App\Sources\Exceptions\UnsupportedPageException;
use App\Sources\Parsers\AmazonListingHtmlParser;
use App\Support\Limits;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Shared part of the providers that simply return a page's HTML (Scrape.do, Zyte): works out the page address,
 * makes the call, logs it, and reads Amazon listings with our own parser.
 */
abstract class HtmlApiClient implements PageClient
{
    private const AMAZON_SORTS = ['price_low_to_high' => 'price-asc-rank', 'price_high_to_low' => 'price-desc-rank',
        'average_review' => 'review-rank', 'most_recent' => 'date-desc-rank'];

    public function __construct(private ApiLogger $logger, private AmazonListingHtmlParser $listings) {}

    /**
     * Start the call for one page. Returns a Response, or a promise inside a pool.
     *
     * @param  array<string, mixed>  $payload  'browser' => true: the page only works in a real browser; 'super' => true: refused or slow from ordinary addresses
     */
    abstract protected function send(PendingRequest $http, string $url, string $market, array $payload = []): mixed;

    /**
     * @return array{status: int, html: string, cost: float, error: ?string} status is the store's own answer
     */
    abstract protected function read(Response $r, string $market): array;

    abstract protected function secret(): string;

    abstract protected function timeout(): int;

    abstract protected function concurrency(): int;

    public function isConfigured(): bool
    {
        return $this->secret() !== '';
    }

    public function isMetered(): bool
    {
        return false; // has its own limit, see allows()
    }

    public function query(array $payload, string $type, string $market, string $key, bool $hedge = false): array
    {
        // No duplicate request when slow: the next provider in the chain is the backup.
        for ($try = 0; ; $try++) {
            $t = microtime(true);
            try {
                $response = $this->send($this->http(Http::createPendingRequest()), $this->url($payload), $market, $payload);
            } catch (UnsupportedPageException $e) {
                throw $e;
            } catch (Throwable $e) {
                throw $this->failed($e, $type, $market, $key, $t);
            }
            if ($response->status() === 429 && $try === 0) {
                usleep(900_000); // too many at once: wait for a free slot

                continue;
            }

            return $this->interpret($response, $payload, $type, $market, $key, $t);
        }
    }

    public function pool(array $payloads, string $type, string $market, ?int $concurrency = null): array
    {
        if ($payloads === []) {
            return [];
        }
        $t = microtime(true);
        $responses = Http::pool(function (Pool $pool) use ($payloads, $market) {
            foreach ($payloads as $key => $payload) {
                $this->send($this->http($pool->as((string) $key)), $this->url($payload), $market, $payload);
            }
        }, max(1, min($this->concurrency(), Limits::int('catalog.max_concurrent_fetches'))));
        $out = [];
        foreach ($payloads as $key => $payload) {
            $r = $responses[$key] ?? null;
            try {
                $out[$key] = $r instanceof Response
                    ? $this->interpret($r, $payload, $type, $market, (string) $key, $t)
                    : throw $this->failed($r instanceof Throwable ? $r : null, $type, $market, (string) $key, $t);
            } catch (Throwable $e) {
                $out[$key] = $e;
            }
        }

        return $out;
    }

    /** The store page behind a payload. @param array<string, mixed> $p */
    protected function url(array $p): string
    {
        if (! empty($p['url'])) {
            return (string) $p['url'];
        }
        $q = (string) ($p['query'] ?? '');
        $page = (int) ($p['start_page'] ?? 1);
        $sort = collect((array) ($p['context'] ?? []))->firstWhere('key', 'sort_by')['value'] ?? null;
        $build = fn (string $base, array $params) => rtrim($base.'?'.http_build_query(array_filter($params, fn ($v) => $v !== null), '', '&', PHP_QUERY_RFC3986), '?');

        return match ($p['source'] ?? '') {
            'amazon_product' => 'https://www.amazon.in/dp/'.rawurlencode($q),
            'amazon_search' => $build('https://www.amazon.in/s', ['k' => $q, 'page' => $page > 1 ? $page : null, 's' => self::AMAZON_SORTS[$sort] ?? null]),
            'amazon_bestsellers' => $build('https://www.amazon.in/gp/bestsellers/'.(ctype_digit($q) ? '' : rawurlencode($q)),
                ['node' => ctype_digit($q) ? $q : null, 'pg' => $page > 1 ? $page : null]),
            'flipkart_search' => $build('https://www.flipkart.com/search', ['q' => $q, 'page' => $page > 1 ? $page : null]),
            default => throw new SourceException($this->name().' cannot fetch '.($p['source'] ?? 'this page')),
        };
    }

    private function http(PendingRequest $r): PendingRequest
    {
        return $r->timeout($this->timeout())->connectTimeout(8);
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    private function interpret(Response $response, array $payload, string $type, string $market, string $key, float $t): array
    {
        $r = $this->read($response, $market);
        $error = $r['error'] ? $this->clean($r['error']) : ($r['status'] >= 400 ? "target status {$r['status']}" : null);
        $this->logger->log($this->name(), $type, $market, $key, $r['status'], (int) ((microtime(true) - $t) * 1000), false, $r['cost'], $error);
        if ($r['error'] === null && in_array($r['status'], [404, 410], true)) {
            throw new ProductGoneException("$market $key not found");
        }
        if ($error !== null || $r['html'] === '') {
            throw new SourceException($this->name().': '.($error ?? 'empty page'));
        }
        $content = empty($payload['parse']) ? $r['html'] : match ($payload['source'] ?? '') {
            'amazon_search' => $this->listings->search($r['html']),
            'amazon_bestsellers' => $this->listings->bestsellers($r['html']),
            default => $r['html'],
        };

        return ['content' => $content, 'status_code' => $r['status']];
    }

    /** The original exception is not chained: its message can hold the request address, and with it the key. */
    private function failed(?Throwable $e, string $type, string $market, string $key, float $t): SourceException
    {
        $msg = $this->clean($e?->getMessage() ?? 'no response');
        $this->logger->log($this->name(), $type, $market, $key, 0, (int) ((microtime(true) - $t) * 1000), false, 0, $msg);

        return new SourceException($this->name().' request failed: '.$msg);
    }

    private function clean(string $s): string
    {
        $secret = $this->secret();

        return mb_substr($secret === '' ? $s : str_replace([$secret, rawurlencode($secret)], '***', $s), 0, 300);
    }
}
