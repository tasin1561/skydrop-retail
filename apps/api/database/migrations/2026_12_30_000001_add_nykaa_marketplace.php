<?php

use App\Services\Categories\CategoryTree;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Nykaa (nykaa.com), beauty, as a fourth store. Existing installs get the marketplace row (hidden until an admin
// switches the store on) and the "nykaa" search query on the categories Nykaa sells (from database/data/category_tree.json).
// Only categories without a Nykaa entry are touched, so admin edits are kept.
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('marketplaces')->where('id', 'nykaa')->exists()) {
            DB::table('marketplaces')->insert([
                'id' => 'nykaa', 'name' => 'Nykaa', 'source' => 'nykaa.com', 'enabled' => false, 'live_fetch' => false,
                'pincode' => config('retail.pincode', '700001'), 'budget_share' => 100, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $file = database_path('data/category_tree.json');
        if (! is_file($file)) {
            return;
        }
        $wanted = [];
        $walk = function (array $nodes) use (&$walk, &$wanted) {
            foreach ($nodes as $n) {
                if (isset($n['sources']['nykaa'])) {
                    $wanted[$n['path']] = $n['sources']['nykaa'];
                }
                $walk($n['children'] ?? []);
            }
        };
        $walk(json_decode((string) file_get_contents($file), true)['tree'] ?? []);

        foreach (DB::table('categories')->where('market', 'all')->whereIn('path', array_keys($wanted))->get(['id', 'path', 'sources']) as $row) {
            $sources = json_decode((string) $row->sources, true) ?: [];
            if (! isset($sources['nykaa'])) {
                $sources['nykaa'] = $wanted[$row->path];
                DB::table('categories')->where('id', $row->id)->update(['sources' => json_encode($sources)]);
            }
        }
        CategoryTree::flush(); // the cached tree does not know the new store yet
    }

    public function down(): void
    {
        foreach (DB::table('categories')->where('market', 'all')->whereNotNull('sources')->get(['id', 'sources']) as $row) {
            $sources = json_decode((string) $row->sources, true) ?: [];
            if (isset($sources['nykaa'])) {
                unset($sources['nykaa']);
                DB::table('categories')->where('id', $row->id)->update(['sources' => json_encode($sources)]);
            }
        }
        DB::table('marketplaces')->where('id', 'nykaa')->delete();
    }
};
