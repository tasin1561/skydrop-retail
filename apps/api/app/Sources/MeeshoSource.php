<?php

namespace App\Sources;

use App\Sources\Exceptions\ProductGoneException;
use App\Sources\Exceptions\SourceException;
use App\Sources\Parsers\MeeshoParser;
use App\Sources\Support\PageClient;
use App\Sources\Support\SearchPage;
use App\Sources\Support\SourceProduct;

/**
 * meesho.com through a page provider (PageClient) (tested Dec 2026).
 *
 * Meesho's search only works in a real browser (Zyte, then Scrapfly), while its category pages are plain pages any provider can read. So
 * everyday searches ("saree", "women kurti") are answered from the matching category page, the rest by the rendered search.
 * Both show 20 products and neither can be sorted or paged from outside; our own catalogue does the sorting.
 */
class MeeshoSource extends PageStoreSource
{
    /** Search words (see key()) => Meesho category page. Names are ours, codes are from meesho.com's own menu. */
    private const PAGES = [
        'women saree' => '3iy', 'cotton saree' => '3jh', 'silk saree' => '3j4', 'georgette saree' => '3m1', 'women kurti' => '3j0', 'women kurta set' => '3k9',
        'dress material' => '3on', 'pakistani suit' => '52u', 'lehenga' => '3l6', 'women dress' => '4ah', 'gown' => '3l9', 'women top' => '3ja', 'women t shirt' => '1le4',
        'women jean' => '3ant', 'legging' => '3mt', 'palazzo' => '3jb', 'night dress' => '3nm', 'women night suit' => '3jw', 'women jacket' => '3tcy', 'women sweater' => '8jb',
        'women sweatshirt' => '3sl', 'dupatta' => '3lz', 'hijab' => '3z3', 'abaya' => '3yr', 'women flat' => '3o1', 'women heel' => '68ly', 'women sandal' => '68ly', 'women slipper' => '3k6',
        'women boot' => '9tz', 'women footwear' => '460', 'handbag' => '3k2', 'women handbag' => '3k2', 'sling bag' => '3k4', 'women sling bag' => '3k4', 'clutch' => '3nd', 'women wallet' => '1l9t', 'women watch' => '3jx',
        'men t shirt' => '3k8', 'men shirt' => '3jq', 'men jean' => '3nw', 'men trouser' => '3rx', 'men kurta' => '3j2', 'men track pant' => '3kw', 'men short' => '6jm', 'men jacket' => '3oo',
        'men sport shoe' => '8i9', 'men casual shoe' => 'rsk', 'men sneaker' => 'rsk', 'men formal shoe' => '3o6', 'men sandal' => '3js', 'men footwear' => '9u0', 'men wallet' => '3o5', 'men belt' => '3nn', 'men watch' => '3k7',
        'boy clothing' => '1nbz', 'boy t shirt' => '3nt', 'girl frock' => '3le', 'girl clothing set' => '9tc', 'girl clothing' => '4079', 'kid ethnic wear' => '449', 'kid school bag' => '68ov', 'boy shoe' => '9u6', 'girl shoe' => '3i',
        'kid sandal' => '9u9', 'romper' => '3l4', 'baby clothing' => '9th', 'jewellery set' => '3jy', 'jewellery' => '40m1', 'earring' => '3n9', 'bracelet' => '9jl', 'anklet' => '3je',
        'backpack' => '3kr', 'trolley bag' => '9jh', 'women sunglass' => '3kd', 'men sunglass' => '8gq', 'bedsheet' => '3jm', 'blanket' => 'a46', 'curtain' => '3jn', 'cushion cover' => '3k3', 'towel' => '7gp', 'carpet' => '670y',
        'home decor' => '3tl', 'wall clock' => 'dmb', 'artificial flower' => '1hdk', 'kitchen storage' => '3tn', 'kitchen tool' => '9i2', 'cookware' => '3tm', 'water bottle' => '3ns', 'dinnerware' => '9ig',
        'eye makeup' => '3j1', 'face makeup' => '3j7', 'lip makeup' => '67cp', 'nail polish' => '3j9', 'skin care' => '5kw', 'toy' => '9tk',
    ];

    /** Words that mean the same thing in a search. */
    private const SAME = ['saree' => 'women saree', 'kurti' => 'women kurti', 'kurta set' => 'women kurta set', 'top' => 'women top', 'women gown' => 'gown', 'women lehenga' => 'lehenga', 'women legging' => 'legging',
        'women palazzo' => 'palazzo', 'heel' => 'women heel', 'women bag' => 'handbag', 'nighty' => 'night dress', 'bed sheet' => 'bedsheet', 'women jewellery' => 'jewellery', 'women earring' => 'earring', 'frock' => 'girl frock',
        'women shoe' => 'women footwear', 'women dupatta' => 'dupatta', 'women abaya' => 'abaya', 'women clutch' => 'clutch', 'burka' => 'abaya', 'borka' => 'abaya'];

    public function __construct(PageClient $client, private MeeshoParser $parser)
    {
        parent::__construct($client);
    }

    public function market(): string
    {
        return 'meesho';
    }

    public function search(string $query, int $page = 1, string $sort = 'relevance', ?string $category = null): SearchPage
    {
        if ($page > 1 || in_array($sort, ['price_asc', 'price_desc', 'rating'], true)) {
            return (new SearchPage([]))->withProvider($this->name(), false); // the store would only repeat its first 20
        }
        $code = self::pageFor($query);
        $html = $this->fetch($code
            ? ['url' => "https://www.meesho.com/x/pl/$code"]
            : ['url' => 'https://www.meesho.com/search?'.$this->params(['q' => $query]), 'browser' => true, 'wait_for' => 'a[href*="/p/"]'], 'search', $query);
        $found = $this->parser->listing($html);
        if ($found->items === [] && $code) { // now and then a category page comes back empty: once more
            $html = $this->fetch(['url' => "https://www.meesho.com/x/pl/$code"], 'search', $query.'#2');
            $found = $this->parser->listing($html);
        }
        if ($found->items === [] && ! str_contains($html, '__NEXT_DATA__')) {
            throw new SourceException('Meesho listing without page data: '.$query);
        }

        return $found->withProvider($this->name(), false);
    }

    /** The category page that answers a search, if there is one. */
    public static function pageFor(string $query): ?string
    {
        $key = self::key($query);

        return self::PAGES[self::SAME[$key] ?? $key] ?? null;
    }

    protected function payload(string $id): array
    {
        return ['url' => MeeshoParser::productUrl($id)];
    }

    protected function toProduct(string $id, string $content): SourceProduct
    {
        $state = MeeshoParser::state($content);
        if (! isset($state['product'])) {
            throw new SourceException("Meesho page without data for $id");
        }
        if ($state['product']['details']['isToManyRequests'] ?? false) {
            throw new SourceException('Meesho is refusing requests for now');
        }
        $data = $this->parser->product($state, $content, $id) ?? throw new ProductGoneException("meesho $id not found");
        if ($data['price_inr'] <= 0) {
            throw new SourceException("Unreadable Meesho page for $id");
        }

        return new SourceProduct($data, $this->name(), false, $content);
    }

    /** "Women's Kurtis" and "kurtis for women" => "women kurti" */
    private static function key(string $query): string
    {
        $s = trim((string) preg_replace(["/['’]s\b/u", '/[^a-z0-9]+/', '/\b(for|and|ladies|online|latest|new)\b/'], ['', ' ', ' '], mb_strtolower($query)));
        // one simple plural rule is enough here, and keeps "jeans", "kurtas" and "shorts" predictable
        $words = array_map(fn ($w) => (string) preg_replace(['/(ss|sh|ch|x)es$/', '/(?<=[a-z]{2})(?<!s)s$/'], ['$1', ''], $w), preg_split('/\s+/', trim($s)) ?: []);
        $who = array_values(array_intersect($words, ['women', 'men', 'woman', 'man']));
        $rest = array_values(array_diff($words, ['women', 'men', 'woman', 'man']));

        return trim(($who ? strtr($who[0], ['woman' => 'women', 'man' => 'men']).' ' : '').implode(' ', $rest));
    }
}
