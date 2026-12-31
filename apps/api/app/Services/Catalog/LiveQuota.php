<?php

namespace App\Services\Catalog;

use App\Services\Alerts;
use App\Services\Security\AppSignature;
use App\Services\Security\ClientIdentity;
use App\Sources\Support\ScrapeDoClient;
use App\Support\Limits;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * May this visitor have a page fetched from a store right now? Only paid fetches are limited; saved pages are free and
 * open to everyone. Crawlers never get here (DetectCrawler). In this order:
 *  1. the browser check: the website vouches for the visitor (X-Client-Pass) once a real browser asked for a pass.
 *     Programs that only download pages never get one, so they cost nothing;
 *  2. speed and hourly limits per visitor;
 *  3. a looser hourly limit per address (many phones in Bangladesh share one);
 *  4. a ceiling per hour for all visitors together, so a crowd of bots cannot use up a day.
 * All numbers are in System → Limits. Checkout price checks and our own timed jobs are not limited here.
 */
class LiveQuota
{
    public const CHECK = 'check'; // the browser check first

    public const LIMIT = 'limit'; // too many new pages: saved products only for now

    private const PASS = '/^[a-f0-9]{32}$/';

    private ?string $denied = null;

    public function __construct(private Alerts $alerts, private ScrapeDoClient $credits) {}

    /** Why the last fetches of this request were refused, or null. */
    public function denied(): ?string
    {
        return $this->denied;
    }

    public function reset(): void
    {
        $this->denied = null;
    }

    /** Counts one fetch and says whether it may be made. */
    public function take(): bool
    {
        $why = $this->decide();
        $this->denied = $why ?? $this->denied;

        return $why === null;
    }

    private function decide(): ?string
    {
        $request = request();
        if (! $request->route()) {
            return null; // queue, console
        }
        $visitor = null;
        if (AppSignature::isInternal($request)) {
            $ip = ClientIdentity::forwardedShopperIp($request);
            if (! $ip) {
                return null; // our own server warming pages
            }
            $pass = (string) $request->header('X-Client-Pass');
            $visitor = preg_match(self::PASS, $pass) ? $pass : null;
            if (! $visitor && Limits::int('catalog.browser_check') > 0) {
                return self::CHECK;
            }
        } else {
            $ip = ClientIdentity::ip($request); // the phone app (signed) and direct callers
        }

        $limits = ["ip:h:$ip" => [Limits::int('catalog.live_per_ip_hour'), 3600]];
        if ($visitor) {
            $limits["v:m:$visitor"] = [Limits::int('catalog.live_per_visitor_min'), 60];
            $limits["v:h:$visitor"] = [Limits::int('catalog.live_per_visitor_hour'), 3600];
        }
        $limits['all:'.now()->format('YmdH')] = [$this->hourCap(), 3600];
        $limits = array_filter($limits, fn ($l) => $l[0] > 0); // 0 = no limit

        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts("live:$key", $max)) {
                if (str_starts_with($key, 'all:') && Cache::add("live-alert:$key", 1, 3600)) {
                    $this->alerts->send("All visitors together opened $max new store pages this hour. Until the hour ends they see saved products only (checkout still works). If these are real customers, raise the number in System → Limits.", 'warning');
                }

                return self::LIMIT;
            }
        }
        foreach ($limits as $key => [, $seconds]) {
            RateLimiter::hit("live:$key", $seconds);
        }

        return null;
    }

    /** All visitors together, per hour: the set number, or a fifth of the day's credits. */
    private function hourCap(): int
    {
        return Limits::int('catalog.live_all_hour') ?: (int) ceil($this->credits->dailyCap() / 5);
    }
}
