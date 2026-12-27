<?php

namespace App\Sources\Support;

use App\Models\ApiLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Zyte: the backup for all three stores. Paid per page with no monthly fee, so it only serves shoppers (never
 * background loading) and stops at its own monthly budget.
 */
class ZyteClient extends HtmlApiClient
{
    public function name(): string
    {
        return 'zyte';
    }

    public function supportsPincode(): bool
    {
        return false; // country only
    }

    public function allows(bool $import): bool
    {
        return ! $import && $this->spent() < (float) config('retail.zyte.monthly_budget_usd', 5);
    }

    public function spent(): float
    {
        return (float) ApiLog::query()->where('provider', 'zyte')->where('created_at', '>=', now()->startOfMonth())->sum('cost_usd');
    }

    protected function secret(): string
    {
        return (string) config('retail.zyte.key');
    }

    protected function timeout(): int
    {
        return (int) config('retail.zyte.timeout', 30);
    }

    protected function concurrency(): int
    {
        return 5;
    }

    protected function send(PendingRequest $http, string $url, string $market): mixed
    {
        return $http->withBasicAuth($this->secret(), '')->acceptJson()->asJson()
            ->post('https://api.zyte.com/v1/extract', ['url' => $url, 'httpResponseBody' => true, 'geolocation' => 'IN']);
    }

    protected function read(Response $r, string $market): array
    {
        $html = $r->successful() ? (string) base64_decode((string) $r->json('httpResponseBody')) : '';
        $error = $r->successful() ? null : 'HTTP '.$r->status().' '.($r->json('title') ?? '').' '.(is_string($r->json('detail')) ? $r->json('detail') : '');
        $rate = (float) (config('retail.zyte.rates')[$market] ?? 1.27);

        return ['status' => (int) ($r->json('statusCode') ?? $r->status()), 'html' => $html, 'error' => $error,
            'cost' => $r->successful() ? $rate / 1000 : 0.0];
    }
}
