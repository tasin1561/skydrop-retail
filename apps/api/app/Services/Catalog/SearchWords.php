<?php

namespace App\Services\Catalog;

/** What shoppers in Bangladesh type, turned into the words Indian stores use in product titles. */
class SearchWords
{
    private const SAME = [
        // Bangla
        'শাড়ি' => 'saree', 'শাড়ী' => 'saree', 'জামদানি' => 'jamdani', 'কুর্তি' => 'kurti', 'কুর্তা' => 'kurta', 'কামিজ' => 'kameez', 'সালোয়ার' => 'salwar',
        'লেহেঙ্গা' => 'lehenga', 'জামা' => 'dress', 'ড্রেস' => 'dress', 'টপস' => 'top', 'গাউন' => 'gown', 'বোরকা' => 'burqa', 'হিজাব' => 'hijab', 'ওড়না' => 'dupatta',
        'পাঞ্জাবি' => 'kurta', 'শার্ট' => 'shirt', 'টিশার্ট' => 'tshirt', 'প্যান্ট' => 'pant', 'জিন্স' => 'jeans', 'জ্যাকেট' => 'jacket', 'সোয়েটার' => 'sweater', 'হুডি' => 'hoodie', 'শাল' => 'shawl', 'লেগিংস' => 'leggings',
        'জুতা' => 'shoes', 'জুতো' => 'shoes', 'স্যান্ডেল' => 'sandal', 'হিল' => 'heel', 'স্নিকার' => 'sneaker', 'কেডস' => 'sneaker',
        'ব্যাগ' => 'bag', 'হ্যান্ডব্যাগ' => 'handbag', 'পার্স' => 'purse', 'ওয়ালেট' => 'wallet', 'মানিব্যাগ' => 'wallet', 'ঘড়ি' => 'watch', 'চশমা' => 'glasses', 'সানগ্লাস' => 'sunglasses', 'বেল্ট' => 'belt',
        'গহনা' => 'jewellery', 'গয়না' => 'jewellery', 'চুড়ি' => 'bangle', 'কানের' => 'earring', 'দুল' => 'earring', 'হার' => 'necklace', 'নেকলেস' => 'necklace', 'আংটি' => 'ring', 'ব্রেসলেট' => 'bracelet', 'নূপুর' => 'anklet', 'পায়েল' => 'anklet',
        'লিপস্টিক' => 'lipstick', 'মেকআপ' => 'makeup', 'কাজল' => 'kajal', 'ফাউন্ডেশন' => 'foundation', 'ক্রিম' => 'cream', 'সিরাম' => 'serum', 'সানস্ক্রিন' => 'sunscreen', 'শ্যাম্পু' => 'shampoo', 'তেল' => 'oil', 'পারফিউম' => 'perfume', 'সাবান' => 'soap', 'লোশন' => 'lotion', 'ফেসওয়াশ' => 'facewash',
        'মোবাইল' => 'mobile', 'ফোন' => 'phone', 'ল্যাপটপ' => 'laptop', 'হেডফোন' => 'headphone', 'ইয়ারফোন' => 'earphone', 'ইয়ারবাডস' => 'earbuds', 'স্পিকার' => 'speaker', 'চার্জার' => 'charger', 'ক্যামেরা' => 'camera', 'স্মার্টওয়াচ' => 'smartwatch', 'পাওয়ারব্যাংক' => 'powerbank',
        'খেলনা' => 'toy', 'পুতুল' => 'doll', 'বই' => 'book', 'বেডশিট' => 'bedsheet', 'চাদর' => 'bedsheet', 'পর্দা' => 'curtain', 'কম্বল' => 'blanket', 'মশলা' => 'masala', 'চা' => 'tea', 'কফি' => 'coffee',
        'মেয়েদের' => 'women', 'মহিলাদের' => 'women', 'নারী' => 'women', 'ছেলেদের' => 'men', 'পুরুষ' => 'men', 'বাচ্চাদের' => 'kids', 'শিশু' => 'baby', 'লাল' => 'red', 'নীল' => 'blue', 'কালো' => 'black', 'সাদা' => 'white', 'সবুজ' => 'green', 'হলুদ' => 'yellow', 'গোলাপি' => 'pink',
        // common spellings
        'sari' => 'saree', 'saris' => 'saree', 'sharee' => 'saree', 'shari' => 'saree', 'sarees' => 'saree', 'kurtis' => 'kurti', 'churi' => 'bangle', 'lahenga' => 'lehenga', 'lehnga' => 'lehenga', 'panjabi' => 'kurta', 'borka' => 'burqa', 'orna' => 'dupatta',
        'lipstik' => 'lipstick', 'lipistick' => 'lipstick', 'perfum' => 'perfume', 'sunscrean' => 'sunscreen', 'jewelry' => 'jewellery', 'jwellery' => 'jewellery', 'jewelery' => 'jewellery', 'earing' => 'earring', 'earings' => 'earring', 'neckless' => 'necklace', 'braclet' => 'bracelet',
        'sneekers' => 'sneaker', 'snikers' => 'sneaker', 'shoose' => 'shoes', 'sandel' => 'sandal', 'moblie' => 'mobile', 'mobail' => 'mobile', 'labtop' => 'laptop', 'hedphone' => 'headphone', 'airbuds' => 'earbuds', 'iphon' => 'iphone', 'samsang' => 'samsung', 'wach' => 'watch',
    ];

    /** MySQL's own ignored words: its text index never finds them. */
    private const IGNORED = ['about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    /** @param  list<string>  $words  lower-case words
     * @return list<string>
     */
    public static function normalise(array $words): array
    {
        // ড় ঢ় য় can be typed as one letter or as letter + dot; use the two-part form on both sides
        $two = fn (string $w) => strtr($w, ["\u{09DC}" => "\u{09A1}\u{09BC}", "\u{09DD}" => "\u{09A2}\u{09BC}", "\u{09DF}" => "\u{09AF}\u{09BC}"]);
        static $map = null;
        $map ??= array_combine(array_map($two, array_keys(self::SAME)), array_values(self::SAME));

        return array_values(array_unique(array_map(fn ($w) => $map[$two($w)] ?? $w, $words)));
    }

    /** "chargers" -> "charger", "watches" -> "watch": finds both forms, as matching is by the start of a word. */
    public static function singular(string $w): string
    {
        return (string) preg_replace(['/^([a-z]{2,}(?:ch|sh|ss|x))es$/', '/^([a-z]{2,}[^su\W])s$/'], '$1', $w);
    }

    /** What makes two searches the same: "red dresses for women" = "women red dress". */
    public static function key(string $q): string
    {
        $words = array_diff(array_map(self::singular(...), explode(' ', $q)), ['for', 'and', 'the', 'of', 'with', 'in']);
        sort($words);

        return implode(' ', $words) ?: $q;
    }

    /** The part of a search the text index can answer ("+red* +saree*"), or null when it cannot answer any word. */
    public static function indexed(array $words): ?string
    {
        $ok = array_filter($words, fn ($w) => self::isIndexed($w));

        return $ok ? implode(' ', array_map(fn ($w) => "+$w*", $ok)) : null;
    }

    public static function isIndexed(string $word): bool
    {
        // a word that is part of a category name also matches by category, which the index does not hold
        return preg_match('/^[a-z0-9]{3,40}$/', $word) === 1 && ! in_array($word, self::IGNORED, true)
            && ! str_contains('fashion electronics home beauty grocery books other', $word);
    }
}
