<?php

namespace App\Sources\Support;

use App\Models\ApiLog;
use App\Sources\Exceptions\UnsupportedPageException;
use App\Support\Limits;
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

    private const PLAN = 'scrapedo:plan';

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
        if (UsageContext::purpose() !== 'verify' && $this->dailyStop()) {
            return false; // today's share is used up: what is left is for checkout price checks
        }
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
        Cache::put(self::PLAN, (int) $r->json('MaxMonthlyRequest'), now()->addDays(2));

        return ['left' => (int) $r->json('RemainingMonthlyRequest'), 'total' => (int) $r->json('MaxMonthlyRequest')];
    }

    /** The plan's monthly credits (0 = not known yet). */
    public function plan(): int
    {
        return (int) Cache::get(self::PLAN, 0);
    }

    /** Credits this provider may use today; 0 = no daily stop. One bad day (a bot, a bug) can then never empty the month. */
    public function dailyCap(): int
    {
        $set = Limits::int('catalog.credits_daily');
        $plan = (int) Cache::get(self::PLAN, 0); // refreshed hourly by BudgetGuard
        if ($set > 0 || $plan < 10_000) {
            return max(0, $set);
        }
        // A share of what today started with, so the plan is spread over the month; a quiet month still gets its 30th.
        $start = ($this->creditsLeft() ?? $plan) + $this->usedToday();

        return (int) round(max($plan / 30, $start * 0.12));
    }

    public function usedToday(): int
    {
        return (int) Cache::remember('scrapedo:used-today:'.now()->toDateString(), 60, fn () => (int) round(
            ApiLog::query()->where('provider', 'scrapedo')->where('created_at', '>=', now()->startOfDay())->sum('cost_usd') * 1000 / max(0.001, (float) config('retail.scrapedo.usd_per_1000', 0.116))));
    }

    public function dailyStop(): bool
    {
        $cap = $this->dailyCap();

        return $cap > 0 && $this->usedToday() >= $cap;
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
