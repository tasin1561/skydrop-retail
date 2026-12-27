<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Services\Catalog\StoreHome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StoreHomeController extends CatalogController
{
    /** GET /stores/{market}/home : photos, categories, deals and product rows of one store's home page. */
    public function show(Request $request, string $market, StoreHome $home): JsonResponse
    {
        $page = $home->page($market);
        abort_if($page === null, 404, 'Store not found');
        $page['deals'] = $this->cards($page['deals'], $request);
        $page['chart'] = $this->cards($page['chart'], $request);
        foreach ($page['rails'] as $i => $rail) {
            $page['rails'][$i]['items'] = $this->cards($rail['items'], $request);
        }

        return response()->json($page);
    }
}
