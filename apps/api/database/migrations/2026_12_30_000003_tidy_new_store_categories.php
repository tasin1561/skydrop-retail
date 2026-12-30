<?php

use App\Services\Categories\CategoryTree;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Lenskart sells no sunglasses under "wayfarer" or "sports" shapes, and AJIO finds nothing for plain "rings".
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('categories')->where('market', 'all')->whereIn('path', ['fashion/eyewear/sunglasses/wayfarer-sunglasses', 'fashion/eyewear/sunglasses/sports-sunglasses'])->pluck('id');
        $used = DB::table('products')->whereIn('category_id', $ids)->pluck('category_id');
        DB::table('categories')->whereIn('id', $ids->diff($used))->delete();
        $rings = DB::table('categories')->where('market', 'all')->where('path', 'fashion/jewellery/rings')->first();
        $sources = json_decode((string) ($rings->sources ?? ''), true) ?: [];
        if (($sources['ajio']['query'] ?? null) === 'rings') {
            $sources['ajio']['query'] = 'finger rings';
            DB::table('categories')->where('id', $rings->id)->update(['sources' => json_encode($sources)]);
        }
        CategoryTree::flush();
    }

    public function down(): void {}
};
