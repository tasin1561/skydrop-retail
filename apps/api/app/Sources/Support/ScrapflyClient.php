<?php

namespace App\Sources\Support;

use App\Sources\Exceptions\UnsupportedPageException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Scrapfly: the backup for pages that need a real browser (Meesho's search; 20 of 20 products in 6-9 s, tested Dec 2026).
 * Its free plan renews monthly with 1,000 credits and such a page costs 6, so ordinary pages are left to the others.
 */
class ScrapflyClient extends HtmlApiClient
{
    public function name(): string
    {
        return 'scrapfly';
    }

    public function supportsPincode(): bool
    {
        return false; // country only
    }

    public function allows(bool $import): bool
    {
        return ! $import;
    }

    protected function secret(): string
    {
        return (string) config('retail.scrapfly.key');
    }

    protected function timeout(): int
    {
        return (int) config('retail.scrapfly.timeout', 40);
    }

    protected function concurrency(): int
    {
        return 3;
    }

    protected function send(PendingRequest $http, string $url, string $market, array $payload = []): mixed
    {
        if (empty($payload['browser'])) {
            throw new UnsupportedPageException('scrapfly is kept for rendered pages');
        }

        return $http->get('https://api.scrapfly.io/scrape', array_filter(['key' => $this->secret(), 'url' => $url, 'country' => 'in', 'asp' => 'true',
            'render_js' => 'true', 'wait_for_selector' => $payload['wait_for'] ?? null]));
    }

    protected function read(Response $r, string $market): array
    {
        $ok = $r->successful() && is_string($r->json('result.content'));
        $error = $ok ? null : 'HTTP '.$r->status().' '.($r->json('result.error.code') ?? $r->json('code') ?? $r->json('message') ?? '');

        return ['status' => (int) ($r->json('result.status_code') ?? $r->status()), 'html' => $ok ? (string) $r->json('result.content') : '', 'error' => $error, 'cost' => 0.0];
    }
}
