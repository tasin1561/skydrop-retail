<?php

namespace App\Services\Catalog;

use App\Sources\LenskartSource;
use App\Sources\Parsers\AjioParser;
use App\Sources\Parsers\FlipkartHtmlParser;
use App\Sources\Parsers\LenskartParser;
use App\Sources\Parsers\MeeshoParser;
use App\Sources\Parsers\MyntraParser;
use App\Sources\Parsers\NykaaParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * "Paste any link": turns an amazon.in / flipkart.com / myntra.com / nykaa.com / ajio.com / lenskart.com / meesho.com URL (including amzn.in, amzn.to, a.co, myntr.it and
 * fkrt.it short links, which are followed without fetching the target page) into [market, our product id].
 */
class UrlResolver
{
    private const SHORT_HOSTS = ['amzn.in', 'amzn.to', 'a.co', 'amzn.eu', 'fkrt.it', 'fkrt.co', 'dl.flipkart.com', 'myntr.it'];

    /** @return array{market: string, id: string}|null */
    public function resolve(string $url): ?array
    {
        $url = trim($url);
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }
        for ($hop = 0; $hop < 4; $hop++) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $host = preg_replace('/^(www|m|smile)\./', '', $host) ?? $host;
            if ($found = $this->match($host, $url)) {
                return $found;
            }
            if (! in_array($host, self::SHORT_HOSTS, true) || ! ($url = $this->redirect($url))) {
                return null;
            }
        }

        return null;
    }

    public function isSupportedHost(string $url): bool
    {
        $host = strtolower((string) parse_url(preg_match('#^https?://#i', $url) ? $url : 'https://'.$url, PHP_URL_HOST));
        $host = preg_replace('/^(www|m|smile)\./', '', $host) ?? $host;

        return in_array($host, ['amazon.in', 'flipkart.com', 'myntra.com', 'nykaa.com', 'ajio.com', 'lenskart.com', 'meesho.com', ...self::SHORT_HOSTS], true);
    }

    /** @return array{market: string, id: string}|null */
    private function match(string $host, string $url): ?array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($host === 'amazon.in' && preg_match('#/(?:dp|gp/product|gp/aw/d|product|exec/obidos/asin|o/ASIN)/([A-Z0-9]{10})(?:[/?]|$)#i', $path.'/', $m)) {
            return ['market' => 'amazon', 'id' => strtoupper($m[1])];
        }
        if (in_array($host, ['flipkart.com', 'dl.flipkart.com'], true) && ($id = FlipkartHtmlParser::idFromUrl($url))) { // share links carry the path
            return ['market' => 'flipkart', 'id' => $id]; // keeps ?pid= so the shared variant opens
        }
        if ($host === 'myntra.com' && ($id = MyntraParser::idFromUrl($url))) {
            return ['market' => 'myntra', 'id' => $id];
        }
        if ($host === 'nykaa.com' && ($id = NykaaParser::idFromUrl($url))) {
            return ['market' => 'nykaa', 'id' => $id];
        }
        if ($host === 'ajio.com' && ($id = AjioParser::idFromUrl($url))) {
            return ['market' => 'ajio', 'id' => $id];
        }
        if ($host === 'lenskart.com' && ($id = LenskartParser::idFromUrl($url) ?? $this->lenskartId($path))) {
            return ['market' => 'lenskart', 'id' => $id];
        }
        if ($host === 'meesho.com' && ($id = MeeshoParser::idFromUrl($url))) {
            return ['market' => 'meesho', 'id' => $id];
        }

        return null;
    }

    /** "/vincent-chase-vc-s14459-c2-sunglasses.html" does not say which product it is: look at the page once and remember it. */
    private function lenskartId(string $path): ?string
    {
        if (! preg_match('#^/[a-z0-9-]{5,150}\.html$#i', $path)) {
            return null;
        }
        $id = Cache::remember('lenskart:link:'.md5(strtolower($path)), now()->addDays(30), function () use ($path) {
            foreach (app(ProviderChain::class)->sources('lenskart') as $source) {
                if ($source instanceof LenskartSource && $source->allows(false)) {
                    try {
                        return $source->idForPage('https://www.lenskart.com'.$path) ?? '';
                    } catch (Throwable) {
                        continue;
                    }
                }
            }

            return null; // nobody answered: ask again next time
        });

        return $id ?: null;
    }

    private function redirect(string $url): ?string
    {
        try {
            $r = Http::withoutRedirecting()->timeout(8)->withHeaders(['User-Agent' => 'Mozilla/5.0 (SkydropRetail link resolver)'])->get($url);
            $loc = $r->header('Location');
            if (! $loc) {
                return null;
            }

            return str_starts_with($loc, '/') ? preg_replace('#^(https?://[^/]+).*$#', '$1', $url).$loc : $loc;
        } catch (Throwable) {
            return null;
        }
    }
}
