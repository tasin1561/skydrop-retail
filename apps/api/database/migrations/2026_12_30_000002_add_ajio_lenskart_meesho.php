<?php

use App\Services\Categories\CategoryTree;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// AJIO (ajio.com), Lenskart (lenskart.com, sunglasses only) and Meesho (meesho.com) as stores five to seven. Existing
// installs get the marketplace rows (hidden until an admin switches the store on), the search words on the categories each
// store sells, and the sunglasses shapes (from database/data/category_tree.json). Entries an admin made are kept.
return new class extends Migration
{
    private const STORES = ['ajio' => 'AJIO', 'lenskart' => 'Lenskart', 'meesho' => 'Meesho'];

    public function up(): void
    {
        foreach (self::STORES as $id => $name) {
            if (! DB::table('marketplaces')->where('id', $id)->exists()) {
                DB::table('marketplaces')->insert([
                    'id' => $id, 'name' => $name, 'source' => "$id.com", 'enabled' => false, 'live_fetch' => false,
                    'pincode' => config('retail.pincode', '700001'), 'budget_share' => 100, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        $file = database_path('data/category_tree.json');
        if (is_file($file) && DB::table('categories')->where('market', 'all')->exists()) {
            $this->walk(json_decode((string) file_get_contents($file), true)['tree'] ?? [], null);
        }
        CategoryTree::flush(); // the cached tree does not know the new stores yet
    }

    /** @param list<array<string, mixed>> $nodes */
    private function walk(array $nodes, ?object $parent): void
    {
        foreach ($nodes as $n) {
            $wanted = array_intersect_key((array) ($n['sources'] ?? []), self::STORES);
            $row = DB::table('categories')->where('market', 'all')->where('path', $n['path'])->first();
            if ($row && $wanted) {
                $sources = json_decode((string) $row->sources, true) ?: [];
                if (array_diff_key($wanted, $sources)) {
                    DB::table('categories')->where('id', $row->id)->update(['sources' => json_encode($sources + $wanted)]);
                }
            } elseif (! $row && $parent && $wanted) {
                $sort = (int) ($n['sort'] ?? 0);
                DB::table('categories')->insert([
                    'market' => 'all', 'slug' => $n['slug'], 'path' => $n['path'], 'name' => $n['name'], 'name_bn' => $n['name_bn'] ?? null, 'icon' => $n['icon'] ?? null,
                    'sort' => $sort, 'parent_id' => $parent->id, 'depth' => $parent->depth + 1, 'sort_key' => $parent->sort_key.'.'.sprintf('%04d', $sort),
                    'sources' => json_encode($n['sources']), 'keywords' => json_encode($n['keywords'] ?? []), 'featured' => false, 'active' => true, 'seed_pages' => 2,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $row = DB::table('categories')->where('market', 'all')->where('path', $n['path'])->first();
            }
            if ($row) {
                $this->walk($n['children'] ?? [], $row);
            }
        }
    }

    public function down(): void
    {
        DB::table('categories')->where('market', 'all')->where('path', 'like', 'fashion/eyewear/sunglasses/%')->delete();
        foreach (DB::table('categories')->where('market', 'all')->whereNotNull('sources')->get(['id', 'sources']) as $row) {
            $sources = json_decode((string) $row->sources, true) ?: [];
            $kept = array_diff_key($sources, self::STORES);
            if ($kept !== $sources) {
                DB::table('categories')->where('id', $row->id)->update(['sources' => json_encode($kept)]);
            }
        }
        DB::table('marketplaces')->whereIn('id', array_keys(self::STORES))->delete();
        CategoryTree::flush();
    }
};
