<?php

namespace App\Services\Catalog;

use App\Models\Product;

/** Which marketplace an id belongs to: the stored row, else its shape (itm... Flipkart, my123 Myntra, ny123 Nykaa, aj123_red AJIO, lk123 Lenskart, me-abc Meesho, ASIN Amazon). */
class MarketResolver
{
    public function forId(string $id): ?string
    {
        $stored = Product::query()->whereKey($id)->value('market');
        if ($stored) {
            return $stored;
        }

        return match (true) {
            (bool) preg_match('/^itm[a-z0-9]{6,}(-[a-z0-9]{8,20})?$/i', $id) => 'flipkart',
            (bool) preg_match('/^my\d{5,10}$/i', $id) => 'myntra',
            (bool) preg_match('/^ny\d{2,10}$/', $id) => 'nykaa', // lower case only: an ASIN is upper case
            (bool) preg_match('/^aj\d{6,12}(_[a-z0-9-]{1,24})?$/', $id) => 'ajio',
            (bool) preg_match('/^lk\d{3,9}$/', $id) => 'lenskart',
            (bool) preg_match('/^me-[a-z0-9]{3,12}$/', $id) => 'meesho',
            (bool) preg_match('/^[A-Z0-9]{10}$/', $id) => 'amazon',
            default => null,
        };
    }
}
