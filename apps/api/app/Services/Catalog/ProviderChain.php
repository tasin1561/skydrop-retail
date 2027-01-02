<?php

namespace App\Services\Catalog;

use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Exceptions\UnsupportedPageException;
use App\Sources\MarketplaceSource;
use App\Sources\Support\ApiLogger;
use App\Sources\Support\SearchPage;
use App\Sources\Support\SourceProduct;
use App\Sources\Support\UsageContext;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tries a marketplace's providers in order (config retail.sources: Scrape.do -> Zyte -> Oxylabs, then the Amazon
 * fallbacks) behind circuit breakers, each provider's own limit and the budget guard. Returns null when every provider failed, so the caller serves stale cache.
 * Records from providers without pincode support come back with pincodeVerified=false.
 * Every attempt runs inside UsageContext: the purpose (search / product / variant / verify / import, unless a caller
 * set one) and a retry flag on every attempt after the first, so the usage page can show retries separately.
 */
class ProviderChain
{
    public function __construct(private CircuitBreaker $breaker, private BudgetGuard $budget) {}

    /** @return list<MarketplaceSource> */
    public function sources(string $market): array
    {
        return array_values(array_filter(
            array_map(fn (string $class) => app($class), (array) config("retail.sources.$market", [])),
            fn (MarketplaceSource $s) => $s->isConfigured(),
        ));
    }

    /** @param 'browse'|'verify'|'background' $purpose */
    public function product(string $market, string $id, string $purpose = 'browse', bool $interactive = false): ?SourceProduct
    {
        return $this->attempt($market, $purpose, fn (MarketplaceSource $s) => ($interactive ? $s->withHedging() : $s)->product($id),
            usage: $purpose === 'verify' ? 'verify' : 'product');
    }

    public function search(string $market, string $query, int $page, string $sort, ?string $category = null, string $purpose = 'browse'): ?SearchPage
    {
        return $this->attempt($market, $purpose, fn (MarketplaceSource $s) => $s->search($query, $page, $sort, $category), usage: 'search');
    }

    public function bestsellers(string $market, string $categoryId, int $page = 1): ?SearchPage
    {
        return $this->attempt($market, 'background', fn (MarketplaceSource $s) => $s->bestsellers($categoryId, $page), usage: 'import');
    }

    public function deals(string $market): ?SearchPage
    {
        return $this->attempt($market, 'background', fn (MarketplaceSource $s) => $s->deals(), deals: true, usage: 'import');
    }

    /**
     * Concurrent product fetches from the first usable provider; failures are retried one by one down the chain.
     *
     * @param  list<string>  $ids
     * @return array<string, SourceProduct|false|null> false = the store says the product is gone
     */
    public function products(string $market, array $ids, string $purpose = 'background'): array
    {
        return UsageContext::run('variant', false, fn () => $this->productsBatch($market, $ids, $purpose));
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, SourceProduct|false|null>
     */
    private function productsBatch(string $market, array $ids, string $purpose): array
    {
        $out = array_fill_keys($ids, null);
        $first = $this->usable($market, $purpose)[0] ?? null;
        $tried = [];
        if ($first && $ids) {
            foreach ($first->products($ids) as $id => $r) {
                $tried[$id] = true;
                if ($r instanceof SourceProduct) {
                    $out[$id] = $r;
                    $this->breaker->success($this->key($first));
                } elseif ($r instanceof ProductGoneException) {
                    $out[$id] = false;
                } else {
                    $this->breaker->failure($this->key($first));
                }
            }
        }
        foreach ($out as $id => $r) {
            if ($r === null) {
                try {
                    // A product the batch already asked for and did not get is a retry.
                    $out[$id] = UsageContext::run(null, isset($tried[$id]), fn () => $this->product($market, (string) $id, $purpose));
                } catch (ProductGoneException) {
                    $out[$id] = false;
                }
            }
        }

        return $out;
    }

    /** May background loading (deals, bestsellers) call any provider for this store now? */
    public function canImport(string $market): bool
    {
        foreach ($this->sources($market) as $s) {
            if ($s->hasDeals() && $s->allows(true) && (! $s->isMetered() || $this->budget->allowsBackground())) {
                return true;
            }
        }

        return false;
    }

    /** May background refreshing of saved prices call a provider for this store now? */
    public function canRefresh(string $market): bool
    {
        foreach ($this->sources($market) as $s) {
            if ($s->allows(true) && (! $s->isMetered() || $this->budget->allowsBackground())) {
                return true;
            }
        }

        return false;
    }

    /** Could any provider fetch a page of this store for a shopper now (credits, daily share and budgets)? */
    public function canBrowse(string $market): bool
    {
        if (! $this->budget->allowsStore($market, 'browse')) {
            return false;
        }
        foreach ($this->sources($market) as $s) {
            if ($s->allows(false) && (! $s->isMetered() || $this->budget->allowsMetered('browse'))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<MarketplaceSource> */
    private function usable(string $market, string $purpose, bool $deals = false): array
    {
        $out = [];
        if (! $this->budget->allowsStore($market, $purpose)) {
            return []; // System → Limits: per-store daily live-fetch cap reached → cached data only
        }
        // Colour and size siblings of a page someone opened are for the shopper; other background work can wait.
        $import = UsageContext::purpose() === 'import' || ($purpose === 'background' && UsageContext::purpose() !== 'variant');
        foreach ($this->sources($market) as $s) {
            if (($deals && ! $s->hasDeals()) || ! $s->allows($import)) {
                continue;
            }
            if ($s->isMetered() && ! ($purpose === 'background' ? $this->budget->allowsBackground() : $this->budget->allowsMetered($purpose))) {
                continue;
            }
            if (! $this->breaker->allows($this->key($s))) {
                continue;
            }
            $out[] = $s;
        }

        return $out;
    }

    /**
     * @template T
     *
     * @param  Closure(MarketplaceSource): T  $call
     * @return T|null
     */
    private function attempt(string $market, string $purpose, Closure $call, bool $deals = false, string $usage = 'product'): mixed
    {
        foreach ($this->usable($market, $purpose, $deals) as $i => $source) {
            try {
                // Checkout price checks are always logged as such; otherwise a caller's purpose wins over this default.
                $result = UsageContext::run($usage, $i > 0, fn () => $call($source), force: $usage === 'verify');
                $this->breaker->success($this->key($source));
                if ($purpose === 'verify' && $source->isMetered() && $result !== null) {
                    $this->budget->recordVerifySpend(ApiLogger::oxylabsCost($market, false)); // daily price-check ceiling
                }

                return $result;
            } catch (ProductGoneException $e) {
                $this->breaker->success($this->key($source));
                throw $e;
            } catch (UnsupportedPageException) {
                continue;
            } catch (Throwable $e) {
                $this->breaker->failure($this->key($source));
                Log::warning("catalog: {$source->name()} failed for $market: {$e->getMessage()}");
            }
        }

        return null;
    }

    private function key(MarketplaceSource $s): string
    {
        return $s->name().':'.$s->market();
    }
}
