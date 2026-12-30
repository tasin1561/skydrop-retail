<?php

namespace App\Sources\Support;

use App\Sources\Exceptions\UnsupportedPageException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Scrape.do: the main provider for Amazon, Flipkart, Myntra and Lenskart (1 credit per page, plain HTML, 1-3 s; tested
 * Dec 2026). Nykaa and Meesho pages and AJIO products cost 10.
 * Credits are prepaid per month and requests simply stop when they run out, so there is no bill to cap. The credits
 * left come back with every answer; background loading stops early so the last ones are kept for shoppers.
 */
class ScrapeDoClient extends HtmlApiClient
{
    private const LEFT = 'scrapedo:credits-left';

    public function name(): string
    {
        return 'scrapedo';
    }

    public function supportsPincode(): bool
    {
        return true;
    }

    public function allows(bool $import): bool
    {
        $left = $this->creditsLeft();

        return $left === null || $left > ($import ? (int) config('retail.scrapedo.reserve', 3000) : 0);
    }

    public function creditsLeft(): ?int
    {
        $left = Cache::get(self::LEFT);

        return $left === null ? null : (int) $left;
    }

    /** Credits left and the plan's monthly total, from the account itself. @return array{left: int, total: int}|null */
    public function account(): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }
        $r = rescue(fn () => Http::timeout(15)->get('https://api.scrape.do/info', ['token' => $this->secret()]), null, false);
        if (! $r?->successful() || $r->json('RemainingMonthlyRequest') === null) {
            return null;
        }
        $this->remember((int) $r->json('RemainingMonthlyRequest'));

        return ['left' => (int) $r->json('RemainingMonthlyRequest'), 'total' => (int) $r->json('MaxMonthlyRequest')];
    }

    protected function secret(): string
    {
        return (string) config('retail.scrapedo.token');
    }

    protected function timeout(): int
    {
        return (int) config('retail.scrapedo.timeout', 25);
    }

    protected function concurrency(): int
    {
        return (int) config('retail.scrapedo.concurrency', 4);
    }

    protected function send(PendingRequest $http, string $url, string $market, array $payload = []): mixed
    {
        if (! empty($payload['browser'])) {
            throw new UnsupportedPageException('scrapedo cannot render this page'); // Meesho's search stays empty there
        }

        return $market === 'amazon'
            ? $http->get('https://api.scrape.do/plugin/amazon/', ['token' => $this->secret(), 'url' => $url, 'geocode' => 'IN',
                'zipcode' => (string) config('retail.pincode', '700001'), 'output' => 'html'])
            : $http->get('https://api.scrape.do/', ['token' => $this->secret(), 'url' => $url, 'geoCode' => 'in'] + (empty($payload['super']) ? [] : ['super' => 'true']));
    }

    protected function read(Response $r, string $market): array
    {
        if ($r->header('Scrape.do-Remaining-Credits') !== '') {
            $this->remember((int) $r->header('Scrape.do-Remaining-Credits'));
        }
        $body = $r->body();
        $own = str_starts_with(ltrim($body), '{') ? $r->json() : null; // its own errors are JSON, store pages are HTML
        $error = is_array($own) && (isset($own['Message']) || isset($own['StatusCode']) || isset($own['error']))
            ? json_encode($own['Message'] ?? $own['error'] ?? $own) : null;

        return ['status' => $r->status(), 'html' => $body, 'error' => $error,
            'cost' => (int) $r->header('Scrape.do-Request-Cost') * (float) config('retail.scrapedo.usd_per_1000', 0.116) / 1000];
    }

    private function remember(int $left): void
    {
        // At zero, look again soon: the plan may have renewed or been upgraded.
        Cache::put(self::LEFT, $left, $left > 0 ? now()->addDays(2) : now()->addMinutes(15));
    }
}
