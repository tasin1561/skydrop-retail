<?php

namespace App\Sources\Support;

use Throwable;

/**
 * A company that fetches store pages for us. The marketplace sources describe the page they need with one payload
 * shape; each client turns it into its own API call and hands back ['content' => html, or the parsed listing array].
 */
interface PageClient
{
    /** Provider key used in api_logs, provider_health and products.source. */
    public function name(): string;

    public function isConfigured(): bool;

    /** True when billed against the Oxylabs budget (BudgetGuard). */
    public function isMetered(): bool;

    /** Amazon pages reflect the Kolkata receiving pincode. */
    public function supportsPincode(): bool;

    /** The client's own spending limit. $import = background loading that can wait (deals, bestsellers). */
    public function allows(bool $import): bool;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed> 'content' is a string for raw HTML, an array when parsed
     */
    public function query(array $payload, string $type, string $market, string $key, bool $hedge = false): array;

    /**
     * @param  array<string, array<string, mixed>>  $payloads
     * @return array<string, array<string, mixed>|Throwable>
     */
    public function pool(array $payloads, string $type, string $market, ?int $concurrency = null): array;
}
