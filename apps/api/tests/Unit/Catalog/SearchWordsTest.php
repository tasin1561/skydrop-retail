<?php

namespace Tests\Unit\Catalog;

use App\Services\Catalog\CatalogQuery;
use App\Services\Catalog\SearchWords;
use PHPUnit\Framework\TestCase;

class SearchWordsTest extends TestCase
{
    public function test_bangla_and_common_spellings_become_store_words(): void
    {
        $this->assertSame(['red', 'saree'], CatalogQuery::words('লাল শাড়ি'));
        $this->assertSame(['saree'], CatalogQuery::words("শা\u{09DC}ি"));
        $this->assertSame(['saree'], CatalogQuery::words('Sari'));
        $this->assertSame(['matte', 'lipstick'], CatalogQuery::words('matte lipstik'));
        $this->assertSame(['nike', 'shoes'], CatalogQuery::words('nike shoes'));
    }

    public function test_only_plain_words_go_to_the_text_index(): void
    {
        $this->assertSame('+red* +saree*', SearchWords::indexed(['red', 'saree']));
        $this->assertSame('+bag*', SearchWords::indexed(['bag', 'for', 't-shirt', 'xl', '%', 'home']));
        $this->assertNull(SearchWords::indexed(["'", '--', '"+*']));
    }
}
