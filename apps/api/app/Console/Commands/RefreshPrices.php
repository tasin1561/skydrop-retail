<?php

namespace App\Console\Commands;

use App\Services\Catalog\PriceRefresher;
use Illuminate\Console\Command;

/** Hourly: today's prices for saved products, cheapest way first (see PriceRefresher). */
class RefreshPrices extends Command
{
    protected $signature = 'retail:refresh-prices {--credits= : Credits for this run (default: a 24th of the daily share)}';

    protected $description = 'Refresh saved prices: carts and wishlists, outdated categories through lists, then top products';

    public function handle(PriceRefresher $refresher): int
    {
        $credits = $this->option('credits') !== null ? max(0, (int) $this->option('credits')) : (int) ceil($refresher->dailyCredits() / 24);
        if ($credits < 1) {
            $this->info('No credits set aside for refreshing (free plan, or Limits → "Credits per day for keeping prices fresh").');

            return self::SUCCESS;
        }
        $r = $refresher->run($credits);
        $this->info("Used {$r['credits']} of $credits credits: {$r['wanted']} cart/wishlist products, {$r['lists']} lists with {$r['listed']} products, {$r['top']} top products.");

        return self::SUCCESS;
    }
}
