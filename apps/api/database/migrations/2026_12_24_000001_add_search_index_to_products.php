<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Typed searches read every title without this. SQLite (tests) has no such index and keeps the plain search.
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('products', fn (Blueprint $t) => $t->fullText(['title', 'brand'], 'products_search_text'));
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::table('products', fn (Blueprint $t) => $t->dropFullText('products_search_text'));
        }
    }
};
