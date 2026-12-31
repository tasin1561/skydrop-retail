<?php

namespace App\Http\Middleware;

use App\Services\Security\ClientIdentity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Marks crawler requests (request attribute "crawler") so catalog reads never trigger provider fetches for bots. */
class DetectCrawler
{
    private const PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|facebot|embedly|preview|whatsapp|telegram|discord|semrush|ahrefs|mj12|bingpreview|headless|lighthouse|python-requests|curl\/|wget|go-http-client|scrapy|geedo|petalsearch|python|aiohttp|httpx|zgrab|libwww|java\/|phantomjs|puppeteer|playwright|selenium|inspectiontool|google-|apis-google|measurement|^mozilla\/5\.0(?: \(compatible\))?$/i';

    /**
     * Search engines also crawl with a normal browser name, to see pages as people do: Google 66.249.64.0/19, Bing
     * 157.55.0.0/16, 207.46.0.0/16 and 40.77.0.0/16.
     */
    public static function isCrawlerIp(?string $ip): bool
    {
        return $ip !== null && (bool) preg_match('/^(?:66\.249\.(?:6[4-9]|[78]\d|9[0-5])|157\.55\.\d+|207\.46\.\d+|40\.77\.\d+)\.\d+$/', $ip);
    }

    public static function isCrawler(?string $userAgent): bool
    {
        return $userAgent !== null && $userAgent !== '' && (bool) preg_match(self::PATTERN, $userAgent);
    }

    public function handle(Request $request, Closure $next): Response
    {
        // The Next.js storefront renders server-side and forwards the shopper's agent as X-Client-UA when it can.
        $ua = $request->header('X-Client-UA') ?: $request->userAgent();
        $shopperIp = ClientIdentity::forwardedShopperIp($request);
        // The website always passes on the browser's name; a visitor without one is a program.
        $nameless = $shopperIp !== null && ! $request->headers->has('X-Client-UA');
        $request->attributes->set('crawler', $nameless || self::isCrawler($ua) || self::isCrawlerIp($shopperIp ?? ClientIdentity::ip($request)));

        return $next($request);
    }
}
