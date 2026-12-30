<?php

namespace Database\Seeders;

use App\Models\Marketplace;
use Illuminate\Database\Seeder;

/** The connected Indian stores. live_fetch stays false until provider credentials are configured. */
class MarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['id' => 'amazon', 'name' => 'Amazon', 'source' => 'amazon.in'],
            ['id' => 'flipkart', 'name' => 'Flipkart', 'source' => 'flipkart.com'],
            ['id' => 'myntra', 'name' => 'Myntra', 'source' => 'myntra.com'],
            ['id' => 'nykaa', 'name' => 'Nykaa', 'source' => 'nykaa.com'],
        ] as $m) {
            Marketplace::query()->updateOrCreate(['id' => $m['id']], $m + [
                'enabled' => true, 'live_fetch' => false, 'pincode' => config('retail.pincode', '700001'),
            ]);
        }
    }
}
