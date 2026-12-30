<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Models\Marketplace;
use Illuminate\Http\JsonResponse;

class MarketplaceController extends CatalogController
{
    public function index(): JsonResponse
    {
        return response()->json(['items' => Marketplace::query()->orderByRaw("CASE id WHEN 'amazon' THEN 1 WHEN 'flipkart' THEN 2 WHEN 'myntra' THEN 3 WHEN 'nykaa' THEN 4 WHEN 'ajio' THEN 5 WHEN 'lenskart' THEN 6 WHEN 'meesho' THEN 7 ELSE 8 END")->get()
            ->map(fn (Marketplace $m) => ['id' => $m->id, 'name' => $m->name, 'source' => $m->source, 'enabled' => $m->enabled, 'liveFetch' => $m->live_fetch])]);
    }
}
