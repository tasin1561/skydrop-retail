<?php

namespace App\Providers;

use App\Sources\AjioSource;
use App\Sources\LenskartSource;
use App\Sources\MeeshoSource;
use App\Sources\NykaaSource;
use App\Sources\OxylabsAmazonSource;
use App\Sources\OxylabsFlipkartSource;
use App\Sources\OxylabsMyntraSource;
use App\Sources\Support\OxylabsClient;
use App\Sources\Support\PageClient;
use App\Sources\Support\ScrapeDoClient;
use App\Sources\Support\ScrapflyClient;
use App\Sources\Support\ZyteClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The store readers are the same for every provider; only the client that fetches the page differs.
        $this->app->bind(PageClient::class, OxylabsClient::class);
        $sources = ['amazon' => OxylabsAmazonSource::class, 'flipkart' => OxylabsFlipkartSource::class, 'myntra' => OxylabsMyntraSource::class, 'nykaa' => NykaaSource::class,
            'ajio' => AjioSource::class, 'lenskart' => LenskartSource::class, 'meesho' => MeeshoSource::class];
        foreach (['scrapedo' => ScrapeDoClient::class, 'zyte' => ZyteClient::class, 'scrapfly' => ScrapflyClient::class] as $name => $client) {
            foreach ($sources as $market => $source) {
                $this->app->bind("$name.$market", fn ($app) => $app->make($source, ['client' => $app->make($client)]));
            }
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
