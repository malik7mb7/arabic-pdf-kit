<?php

declare(strict_types=1);

namespace ArabicPdfKit;

use ArabicPdfKit\ArabicKit\Currencies;
use ArabicPdfKit\ArabicKit\Text;

/**
 * Exact money math in minor units (fils, halalas, cents), so totals never drift.
 * Pass amounts as strings ("15.500") for exact values; floats are rounded to the currency's decimals.
 */
final class Money
{
    /** Largest amount accepted, in major units. Keeps every product inside a 64-bit integer. */
    public const MAX_AMOUNT = 999_999_999_999;

    /**
     * Resolve a currency code (JOD, SAR, ...) or a custom currency array.
     *
     * @param string|array<string, mixed> $currency
     * @return array{code: string, name: string, decimals: int, words: string|array<string, mixed>}
     */
    public static function currency(mixed $currency): array
    {
        if (!is_string($currency) && !is_array($currency)) {
            throw new \InvalidArgumentException('currency must be a code such as "JOD" or a custom currency array');
        }
        if (is_array($currency)) {
            foreach (['code', 'name', 'decimals', 'unit', 'subunit'] as $key) {
                if (!isset($currency[$key])) {
                    throw new \InvalidArgumentException("A custom currency needs \"$key\"");
                }
            }
            $decimals = $currency['decimals'];
            if (!is_int($decimals) || $decimals < 0 || $decimals > 3) {
                throw new \InvalidArgumentException('Currency decimals must be an integer from 0 to 3');
            }
            foreach (['unit', 'subunit'] as $part) {
                $noun = $currency[$part];
                foreach (['singular', 'dual', 'plural', 'accusative'] as $form) {
                    if (!is_array($noun) || Input::text($noun[$form] ?? null, "currency.$part.$form") === '') {
                        throw new \InvalidArgumentException("A custom currency needs \"$part.$form\"");
                    }
                }
                $currency[$part]['gender'] ??= 'm';
                if (!in_array($currency[$part]['gender'], ['m', 'f'], true)) {
                    throw new \InvalidArgumentException("currency.$part.gender must be \"m\" or \"f\"");
                }
            }
            return ['code' => Input::text($currency['code'], 'currency.code'), 'name' => Input::text($currency['name'], 'currency.name'), 'decimals' => $decimals, 'words' => $currency];
        }
        $code = strtoupper(trim($currency));
        $all = Currencies::all();
        if (!isset($all[$code])) {
            throw new \InvalidArgumentException("Unknown currency \"$currency\". Use one of " . implode(', ', array_keys($all)) . ', or pass a custom currency array');
        }
        return ['code' => $code, 'name' => $all[$code]['name'], 'decimals' => $all[$code]['decimals'], 'words' => $code];
    }

    /** "15.5" with 3 decimals -> 15500. Rejects more decimals than the currency has, instead of rounding them away. */
    public static function toMinor(mixed $amount, int $decimals, string $field = 'amount'): int
    {
        return self::parseScaled($amount, $decimals, $field, self::MAX_AMOUNT);
    }

    /** A quantity with up to 3 decimals, in thousandths: "1.5" -> 1500. */
    public static function quantity(mixed $qty, string $field = 'quantity'): int
    {
        $milli = self::parseScaled($qty, 3, $field, 1_000_000);
        if ($milli <= 0) {
            throw new \InvalidArgumentException("$field must be greater than zero");
        }
        return $milli;
    }

    /** A percentage with up to 2 decimals, in hundredths: "16" -> 1600, "7.5" -> 750. */
    public static function rate(mixed $rate, string $field = 'taxRate'): int
    {
        $r = self::parseScaled($rate, 2, $field, 100);
        if ($r < 0) {
            throw new \InvalidArgumentException("$field cannot be negative");
        }
        return $r;
    }

    /** Price (minor units) x quantity (thousandths), rounded half away from zero. */
    public static function multiply(int $minor, int $milli): int
    {
        if ($milli !== 0 && abs($minor) > intdiv(PHP_INT_MAX, abs($milli))) {
            throw new \InvalidArgumentException('The line amount is too large');
        }
        return self::divRound($minor * $milli, 1000);
    }

    /** Tax on a net amount for a rate in hundredths of a percent, rounded half away from zero. */
    public static function tax(int $netMinor, int $rateHundredths): int
    {
        // Split so that net x rate cannot overflow a 64-bit integer.
        return intdiv($netMinor, 10000) * $rateHundredths + self::divRound(($netMinor % 10000) * $rateHundredths, 10000);
    }

    /** 1234500 with 3 decimals -> "1234.500" (no grouping; for amounts in words and QR codes). */
    public static function plain(int $minor, int $decimals): string
    {
        $sign = $minor < 0 ? '-' : '';
        $abs = abs($minor);
        if ($decimals === 0) {
            return $sign . $abs;
        }
        $base = 10 ** $decimals;
        return $sign . intdiv($abs, $base) . '.' . str_pad((string) ($abs % $base), $decimals, '0', STR_PAD_LEFT);
    }

    /** 1234500 with 3 decimals -> "1,234.500", or "١٬٢٣٤٫٥٠٠" with Arabic digits. */
    public static function format(int $minor, int $decimals, string $digits = 'latin'): string
    {
        $plain = self::plain($minor, $decimals);
        $sign = str_starts_with($plain, '-') ? '-' : '';
        $plain = ltrim($plain, '-');
        [$int, $frac] = array_pad(explode('.', $plain, 2), 2, '');
        $grouped = strrev(implode(',', str_split(strrev($int), 3)));
        $s = $sign . $grouped . ($frac !== '' ? '.' . $frac : '');
        return self::digits($s, $digits);
    }

    /** Format a scaled value without trailing zeros: quantity 1500 (scale 3) -> "1.5". */
    public static function trimmed(int $scaled, int $scale, string $digits = 'latin'): string
    {
        $s = rtrim(rtrim(self::plain($scaled, $scale), '0'), '.');
        return self::digits($s, $digits);
    }

    /** Swap Latin digits and separators for Arabic ones when asked. */
    public static function digits(string $s, string $digits): string
    {
        if ($digits !== 'arabic') {
            return $s;
        }
        return Text::toArabicDigits(strtr($s, ['.' => '٫', ',' => '٬']));
    }

    private static function parseScaled(mixed $value, int $scale, string $field, int $maxWhole): int
    {
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw new \InvalidArgumentException("$field must be a number, got " . get_debug_type($value));
        }
        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new \InvalidArgumentException("$field must be a finite number");
            }
            $value = number_format($value, $scale, '.', '');
        }
        $s = trim(Text::toLatinDigits((string) $value));
        $s = str_replace(['٫', '٬'], ['.', ','], $s);
        // A comma is accepted only between groups of three digits: "12,50" is not silently read as 1250.
        if (str_contains($s, ',')) {
            if (!preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
                throw new \InvalidArgumentException("$field \"$value\": use a point for decimals; commas only group thousands");
            }
            $s = str_replace(',', '', $s);
        }
        if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $s, $m)) {
            throw new \InvalidArgumentException("$field must be a number, got \"$value\"");
        }
        $frac = rtrim($m[3] ?? '', '0');
        if (strlen($frac) > $scale) {
            throw new \InvalidArgumentException("$field \"$value\" has more than $scale decimal places");
        }
        $whole = ltrim($m[2], '0');
        if (strlen($whole) > strlen((string) $maxWhole) || (int) $whole > $maxWhole) {
            throw new \InvalidArgumentException("$field \"$value\" is too large");
        }
        $n = (int) $whole * (10 ** $scale) + (int) str_pad($frac, $scale, '0');
        // The limit is on the whole value: a rate of "100.5" or a quantity of "1000000.5" is above it.
        if ($n > $maxWhole * (10 ** $scale)) {
            throw new \InvalidArgumentException("$field \"$value\" is too large");
        }
        return $m[1] === '-' ? -$n : $n;
    }

    private static function divRound(int $value, int $divisor): int
    {
        $q = intdiv(abs($value), $divisor);
        if ((abs($value) % $divisor) * 2 >= $divisor) {
            $q++;
        }
        return $value < 0 ? -$q : $q;
    }
}
