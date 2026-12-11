<?php

declare(strict_types=1);

namespace ArabicPdfKit\ArabicKit;

/** Numbers and money amounts in Arabic words (tafqeet). Same rules as js/words.js. */
final class Words
{
    public const MAX_NUMBER = 999_999_999_999;

    private const UNITS = [
        'm' => ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة', 'عشرة'],
        'f' => ['', 'واحدة', 'اثنتان', 'ثلاث', 'أربع', 'خمس', 'ست', 'سبع', 'ثماني', 'تسع', 'عشر'],
    ];
    private const COMPOUND_UNITS = [
        'm' => ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة'],
        'f' => ['', 'إحدى', 'اثنتان', 'ثلاث', 'أربع', 'خمس', 'ست', 'سبع', 'ثماني', 'تسع'],
    ];
    private const TEENS = [
        'm' => ['أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'],
        'f' => ['إحدى عشرة', 'اثنتا عشرة', 'ثلاث عشرة', 'أربع عشرة', 'خمس عشرة', 'ست عشرة', 'سبع عشرة', 'ثماني عشرة', 'تسع عشرة'],
    ];
    private const TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
    private const HUNDRED_PREFIX = ['', '', '', 'ثلاث', 'أربع', 'خمس', 'ست', 'سبع', 'ثمان', 'تسع'];
    private const SCALES = [
        1 => ['singular' => 'ألف', 'dual' => 'ألفان', 'plural' => 'آلاف', 'accusative' => 'ألفاً'],
        2 => ['singular' => 'مليون', 'dual' => 'مليونان', 'plural' => 'ملايين', 'accusative' => 'مليوناً'],
        3 => ['singular' => 'مليار', 'dual' => 'ملياران', 'plural' => 'مليارات', 'accusative' => 'ملياراً'],
    ];
    // Invisible direction marks that apps put around and inside a number written as text.
    private const MARKS = '/[' . Text::BIDI_MARKS . ']/u';
    private const EDGE_SPACES = '/^[' . Text::SPACE_CHARS . ']+|[' . Text::SPACE_CHARS . ']+$/u';
    // Thousands separators: , and ٬ and spaces. They are accepted only between groups of three digits.
    private const GROUP = '[,٬' . Text::SPACE_CHARS . ']';
    private const NOUN_FORMS = ['singular', 'dual', 'plural', 'accusative'];
    private const CONSTRUCT = [
        'مائتان' => 'مائتا', 'مئتان' => 'مئتا',
        'ألفان' => 'ألفا', 'مليونان' => 'مليونا', 'ملياران' => 'مليارا',
        'ألفاً' => 'ألف', 'مليوناً' => 'مليون', 'ملياراً' => 'مليار',
    ];

    private static function hundredsWord(int $h, string $hundred): string
    {
        if ($h === 0) {
            return '';
        }
        if ($h === 1) {
            return $hundred;
        }
        if ($h === 2) {
            return mb_substr($hundred, 0, -1) . 'تان';
        }
        return self::HUNDRED_PREFIX[$h] . $hundred;
    }

    private static function below1000(int $n, string $g, string $hundred): string
    {
        $parts = [];
        $h = intdiv($n, 100);
        $r = $n % 100;
        if ($h) {
            $parts[] = self::hundredsWord($h, $hundred);
        }
        if ($r >= 1 && $r <= 10) {
            $parts[] = self::UNITS[$g][$r];
        } elseif ($r >= 11 && $r <= 19) {
            $parts[] = self::TEENS[$g][$r - 11];
        } elseif ($r >= 20) {
            $u = $r % 10;
            $t = intdiv($r, 10);
            $parts[] = $u ? self::COMPOUND_UNITS[$g][$u] . ' و' . self::TENS[$t] : self::TENS[$t];
        }
        return implode(' و', $parts);
    }

    /** @param array<string, string> $scale */
    private static function scalePhrase(int $count, array $scale, string $hundred): string
    {
        if ($count === 1) {
            return $scale['singular'];
        }
        if ($count === 2) {
            return $scale['dual'];
        }
        $r = $count % 100;
        // 101 000 -> مائة ألف وألف, 102 000 -> مائة ألف وألفان (formal style, not «مائة وواحد ألف»).
        if ($r === 1 || $r === 2) {
            return self::scalePhrase($count - $r, $scale, $hundred) . ' و' . ($r === 1 ? $scale['singular'] : $scale['dual']);
        }
        $words = self::below1000($count, 'm', $hundred);
        if ($r >= 3 && $r <= 10) {
            return $words . ' ' . $scale['plural'];
        }
        if ($r >= 11) {
            return $words . ' ' . $scale['accusative'];
        }
        return self::construct($words) . ' ' . $scale['singular'];
    }

    private static function construct(string $words): string
    {
        $i = mb_strrpos($words, ' ');
        $head = $i === false ? '' : mb_substr($words, 0, $i + 1);
        $last = $i === false ? $words : mb_substr($words, $i + 1);
        // The last word may carry the conjunction: "ألف ومائتان" -> "ألف ومائتا".
        if (str_starts_with($last, 'و') && isset(self::CONSTRUCT[mb_substr($last, 1)])) {
            $head .= 'و';
            $last = mb_substr($last, 1);
        }
        return isset(self::CONSTRUCT[$last]) ? $head . self::CONSTRUCT[$last] : $words;
    }

    /**
     * A number written as text, with Latin digits and without thousands separators.
     * "1,250.5" -> "1250.5", "١٬٢٥٠٫٥" -> "1250.5". A separator anywhere else is an error,
     * so a decimal comma ("1,5") is never read as a thousands separator (15).
     */
    private static function plainNumberText(string $text, string $error): string
    {
        $s = (string) preg_replace(self::EDGE_SPACES, '', (string) preg_replace(self::MARKS, '', Text::toLatinDigits($text)));
        $s = str_replace('٫', '.', $s);
        $dot = strpos($s, '.');
        $whole = $dot === false ? $s : substr($s, 0, $dot);
        $rest = $dot === false ? '' : substr($s, $dot);
        if (!preg_match('/' . self::GROUP . '/u', $whole)) {
            return $whole . $rest;
        }
        if (!preg_match('/^-?\d{1,3}(?:' . self::GROUP . '\d{3})+$/u', $whole)) {
            throw new \TypeError("$error: $text");
        }
        return preg_replace('/' . self::GROUP . '/u', '', $whole) . $rest;
    }

    private static function checkInteger(mixed $n): int
    {
        if (is_string($n)) {
            $s = self::plainNumberText($n, 'Not a whole number');
            if (!preg_match('/^\d+$/', $s)) {
                throw new \TypeError("Not a whole number: $n");
            }
            if (strlen(ltrim($s, '0')) > 13) {
                throw new \ValueError('Number must be from 0 to ' . self::MAX_NUMBER . ": $n");
            }
            $n = (int) $s;
        }
        if (is_float($n) && is_finite($n) && floor($n) === $n && abs($n) <= self::MAX_NUMBER + 1) {
            $n = (int) $n;
        }
        if (!is_int($n)) {
            throw new \TypeError('Not a whole number: ' . var_export($n, true));
        }
        if ($n < 0 || $n > self::MAX_NUMBER) {
            throw new \ValueError('Number must be from 0 to ' . self::MAX_NUMBER . ": $n");
        }
        return $n;
    }

    /** @param array<string, mixed> $o */
    private static function hundredOption(array $o): string
    {
        $h = $o['hundred'] ?? 'مائة';
        if ($h !== 'مائة' && $h !== 'مئة') {
            throw new \TypeError('hundred must be "مائة" or "مئة"');
        }
        return $h;
    }

    /** @param array<string, mixed> $o */
    private static function genderOption(array $o): string
    {
        $g = $o['gender'] ?? 'm';
        if ($g !== 'm' && $g !== 'f') {
            throw new \TypeError('gender must be "m" or "f"');
        }
        return $g;
    }

    /** @param array<string, mixed> $options gender ("m"|"f"), hundred ("مائة"|"مئة") */
    public static function numberToWords(int|string|float $n, array $options = []): string
    {
        $n = self::checkInteger($n);
        $g = self::genderOption($options);
        $hundred = self::hundredOption($options);
        if ($n === 0) {
            return 'صفر';
        }
        $parts = [];
        $rest = $n;
        for ($i = 3; $i >= 1; $i--) {
            $size = 1000 ** $i;
            $count = intdiv($rest, $size);
            $rest %= $size;
            if ($count) {
                $parts[] = self::scalePhrase($count, self::SCALES[$i], $hundred);
            }
        }
        if ($rest) {
            $parts[] = self::below1000($rest, $g, $hundred);
        }
        return implode(' و', $parts);
    }

    /** @param array<string, string> $noun */
    private static function countNoun(int $n, array $noun, string $hundred): string
    {
        if ($n === 0) {
            return 'صفر ' . $noun['singular'];
        }
        if ($n === 1) {
            return $noun['singular'] . ' ' . ($noun['gender'] === 'f' ? 'واحدة' : 'واحد');
        }
        if ($n === 2) {
            return $noun['dual'];
        }
        $words = self::numberToWords($n, ['gender' => $noun['gender'], 'hundred' => $hundred]);
        $r = $n % 100;
        if ($r >= 3 && $r <= 10) {
            return $words . ' ' . $noun['plural'];
        }
        if ($r >= 11) {
            return $words . ' ' . $noun['accusative'];
        }
        return self::construct($words) . ' ' . $noun['singular'];
    }

    /** A custom currency noun needs every form as text, and gender "m" or "f". */
    private static function checkNoun(mixed $noun, string $name): void
    {
        if (!is_array($noun)) {
            throw new \TypeError("$name must be an array");
        }
        foreach (self::NOUN_FORMS as $form) {
            if (!isset($noun[$form]) || !is_string($noun[$form]) || $noun[$form] === '') {
                throw new \TypeError("$name.$form must be a non-empty string");
            }
        }
        if (($noun['gender'] ?? null) !== 'm' && ($noun['gender'] ?? null) !== 'f') {
            throw new \TypeError("$name.gender must be \"m\" or \"f\"");
        }
    }

    /** @return array<string, mixed> */
    private static function resolveCurrency(string|array $currency): array
    {
        if (is_string($currency)) {
            $all = Currencies::all();
            $code = strtoupper($currency);
            if (!isset($all[$code])) {
                throw new \ValueError("Unknown currency: $currency. Known: " . implode(', ', array_keys($all)));
            }
            return $all[$code];
        }
        if (isset($currency['unit'])) {
            $c = $currency + ['decimals' => 0];
            if (!is_int($c['decimals']) || $c['decimals'] < 0 || $c['decimals'] > 6) {
                throw new \TypeError('decimals must be a whole number from 0 to 6');
            }
            if ($c['decimals'] > 0 && !isset($c['subunit'])) {
                throw new \TypeError('A currency with decimals needs a subunit');
            }
            self::checkNoun($c['unit'], 'unit');
            if ($c['decimals'] > 0) {
                self::checkNoun($c['subunit'], 'subunit');
            }
            return $c;
        }
        throw new \TypeError('currency must be a code such as "JOD" or a currency array');
    }

    private static function incrementDigits(string $digits): string
    {
        $i = strlen($digits) - 1;
        while ($i >= 0 && $digits[$i] === '9') {
            $digits[$i--] = '0';
        }
        if ($i < 0) {
            return '1' . $digits;
        }
        $digits[$i] = (string) ((int) $digits[$i] + 1);
        return $digits;
    }

    /** A float as plain decimal text, using its shortest exact form (1.005 -> "1.005"). */
    private static function floatText(float $amount): string
    {
        if (!is_finite($amount)) {
            throw new \TypeError("Not a number: $amount");
        }
        if (abs($amount) > self::MAX_NUMBER) {
            throw new \ValueError('Amount must be from 0 to ' . self::MAX_NUMBER . ": $amount");
        }
        // var_export follows serialize_precision; -1 gives the shortest exact form on every server.
        $old = ini_set('serialize_precision', '-1');
        try {
            $s = var_export($amount, true);
        } finally {
            if ($old !== false) {
                ini_set('serialize_precision', $old);
            }
        }
        return stripos($s, 'e') !== false ? sprintf('%.20F', $amount) : $s;
    }

    /**
     * Floats are rounded half up to the currency's decimals; strings must not have extra non-zero decimals.
     * @return array{int, int}
     */
    private static function splitAmount(int|float|string $amount, int $decimals): array
    {
        $isFloat = is_float($amount);
        if ($isFloat) {
            $s = self::floatText($amount);
        } elseif (is_int($amount)) {
            $s = (string) $amount;
        } else {
            $s = self::plainNumberText($amount, 'Not an amount');
        }
        if (!preg_match('/^(-?)(\d+)(?:\.(\d*))?$/', $s, $m)) {
            throw new \TypeError("Not an amount: $amount");
        }
        if ($m[1] !== '' && preg_match('/[1-9]/', $m[2] . ($m[3] ?? ''))) {
            throw new \ValueError("Amount cannot be negative: $amount");
        }
        $int = $m[2];
        $frac = $m[3] ?? '';
        if (strlen($frac) > $decimals) {
            $extra = substr($frac, $decimals);
            $frac = substr($frac, 0, $decimals);
            if ($isFloat) {
                if ($extra[0] >= '5') {
                    $up = self::incrementDigits($int . $frac);
                    $int = substr($up, 0, strlen($up) - $decimals);
                    $frac = $decimals ? substr($up, -$decimals) : '';
                    if ($int === '') {
                        $int = '0';
                    }
                }
            } elseif (preg_match('/[^0]/', $extra)) {
                throw new \ValueError("This currency has $decimals decimal places: $amount");
            }
        }
        $whole = self::checkInteger($int);
        $sub = $decimals ? (int) str_pad($frac, $decimals, '0') : 0;
        return [$whole, $sub];
    }

    /**
     * @param string|array<string, mixed> $currency code (JOD, SAR, ...) or a currency array
     * @param array<string, mixed> $options only (bool), hundred ("مائة"|"مئة")
     */
    public static function amountToWords(int|float|string $amount, string|array $currency, array $options = []): string
    {
        $c = self::resolveCurrency($currency);
        $hundred = self::hundredOption($options);
        [$whole, $sub] = self::splitAmount($amount, $c['decimals']);
        if ($whole === 0 && $sub > 0) {
            $text = self::countNoun($sub, $c['subunit'], $hundred);
        } else {
            $text = self::countNoun($whole, $c['unit'], $hundred);
            if ($sub > 0) {
                $text .= ' و' . self::countNoun($sub, $c['subunit'], $hundred);
            }
        }
        return ($options['only'] ?? false) === true ? "فقط $text لا غير" : $text;
    }
}
