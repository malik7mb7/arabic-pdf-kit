<?php

declare(strict_types=1);

namespace ArabicPdfKit\ArabicKit;

/** Arabic text helpers: clean, normalize, compare and convert digits. */
final class Text
{
    private const DIACRITICS = '/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06DC}\x{06DF}-\x{06E8}\x{06EA}-\x{06ED}]/u';
    private const PRESENTATION_FORMS = '/[\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]+/u';
    /**
     * Whitespace: exactly the characters of JavaScript's \s (PCRE's \s with /u is a different set).
     * @internal For use inside a PCRE character class.
     */
    public const SPACE_CHARS = '\t\n\x{000B}\f\r \x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';
    /**
     * Invisible direction marks that Arabic apps put around numbers (ALM, LRM, RLM, embeddings, overrides, isolates).
     * @internal For use inside a PCRE character class.
     */
    public const BIDI_MARKS = '\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}';
    private const SPACES = '/[' . self::SPACE_CHARS . ']+/u';
    private const ARABIC_INDIC = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    private const PERSIAN = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    public const DEFAULTS = [
        'diacritics' => true,
        'tatweel' => true,
        'alef' => true,
        'yaa' => true,
        'taaMarbuta' => false,
        'hamza' => false,
        'persianLetters' => true,
        'presentationForms' => true,
        'digits' => false,
        'whitespace' => true,
    ];

    private static ?\Collator $collator = null;

    public static function removeDiacritics(string $text): string
    {
        return preg_replace(self::DIACRITICS, '', $text);
    }

    public static function removeTatweel(string $text): string
    {
        return str_replace("\u{0640}", '', $text);
    }

    public static function toLatinDigits(string $text): string
    {
        $digits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return str_replace(self::PERSIAN, $digits, str_replace(self::ARABIC_INDIC, $digits, $text));
    }

    public static function toArabicDigits(string $text): string
    {
        return str_replace(['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], self::ARABIC_INDIC, $text);
    }

    /** @param array<string, mixed> $options */
    public static function normalize(string $text, array $options = []): string
    {
        $o = array_merge(self::DEFAULTS, $options);
        $s = $text;
        if ($o['presentationForms']) {
            $s = preg_replace_callback(self::PRESENTATION_FORMS, static fn ($m) => \Normalizer::normalize($m[0], \Normalizer::FORM_KC), $s);
        }
        if ($o['diacritics']) {
            $s = self::removeDiacritics($s);
        }
        if ($o['tatweel']) {
            $s = self::removeTatweel($s);
        }
        if ($o['alef']) {
            $s = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $s);
        }
        if ($o['persianLetters']) {
            $s = str_replace(['ک', 'ی', 'ې'], ['ك', 'ي', 'ي'], $s);
        }
        if ($o['yaa']) {
            $s = str_replace('ى', 'ي', $s);
        }
        if ($o['taaMarbuta']) {
            $s = str_replace('ة', 'ه', $s);
        }
        if ($o['hamza']) {
            $s = str_replace(['ؤ', 'ئ'], ['و', 'ي'], $s);
        }
        if ($o['digits'] === 'latin') {
            $s = self::toLatinDigits($s);
        } elseif ($o['digits'] === 'arabic') {
            $s = self::toArabicDigits(self::toLatinDigits($s));
        }
        if ($o['whitespace']) {
            // Same set of spaces as JavaScript's \s.
            $s = trim(preg_replace(self::SPACES, ' ', $s), ' ');
        }
        return $s;
    }

    public static function searchKey(string $text): string
    {
        return mb_strtolower(self::normalize($text, ['taaMarbuta' => true, 'hamza' => true, 'digits' => 'latin']), 'UTF-8');
    }

    /** Compare in Arabic alphabetical order, ignoring diacritics and letter forms. For usort(). */
    public static function compare(string $a, string $b): int
    {
        if (self::$collator === null) {
            self::$collator = new \Collator('ar');
            self::$collator->setStrength(\Collator::PRIMARY);
            self::$collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
        }
        $primary = self::$collator->compare(self::searchKey($a), self::searchKey($b));
        if ($primary !== 0) {
            return $primary < 0 ? -1 : 1;
        }
        // Tie-break by code points (strcmp on UTF-8), like JavaScript. Not <=>, which compares "01" and "1" as numbers.
        return strcmp($a, $b) <=> 0;
    }
}
