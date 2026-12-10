<?php

declare(strict_types=1);

// Copied from arabic-kit v0.1.0 (php/src/Currencies.php, MIT, by malik7mb7).
// arabic-kit is not published yet; when it is, this copy will be replaced by a Composer dependency.

namespace ArabicPdfKit\ArabicKit;

/** Currencies of Jordan, the Levant and the Gulf, plus the US dollar. Same data as js/currencies.js. */
final class Currencies
{
    /** @return array<string, string> */
    private static function noun(string $singular, string $dual, string $plural, string $accusative, string $gender = 'm'): array
    {
        return compact('singular', 'dual', 'plural', 'accusative', 'gender');
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        static $all = null;
        if ($all !== null) {
            return $all;
        }
        $dinar = self::noun('دينار', 'ديناران', 'دنانير', 'ديناراً');
        $fils = self::noun('فلس', 'فلسان', 'فلوس', 'فلساً');
        $riyal = self::noun('ريال', 'ريالان', 'ريالات', 'ريالاً');
        $dirham = self::noun('درهم', 'درهمان', 'دراهم', 'درهماً');
        $lira = self::noun('ليرة', 'ليرتان', 'ليرات', 'ليرة', 'f');
        $piastre = self::noun('قرش', 'قرشان', 'قروش', 'قرشاً');
        return $all = [
            'JOD' => ['name' => 'دينار أردني', 'decimals' => 3, 'unit' => $dinar, 'subunit' => $fils],
            'KWD' => ['name' => 'دينار كويتي', 'decimals' => 3, 'unit' => $dinar, 'subunit' => $fils],
            'BHD' => ['name' => 'دينار بحريني', 'decimals' => 3, 'unit' => $dinar, 'subunit' => $fils],
            'OMR' => ['name' => 'ريال عماني', 'decimals' => 3, 'unit' => $riyal, 'subunit' => self::noun('بيسة', 'بيستان', 'بيسات', 'بيسة', 'f')],
            'SAR' => ['name' => 'ريال سعودي', 'decimals' => 2, 'unit' => $riyal, 'subunit' => self::noun('هللة', 'هللتان', 'هللات', 'هللة', 'f')],
            'QAR' => ['name' => 'ريال قطري', 'decimals' => 2, 'unit' => $riyal, 'subunit' => $dirham],
            'AED' => ['name' => 'درهم إماراتي', 'decimals' => 2, 'unit' => $dirham, 'subunit' => $fils],
            'SYP' => ['name' => 'ليرة سورية', 'decimals' => 2, 'unit' => $lira, 'subunit' => $piastre],
            'LBP' => ['name' => 'ليرة لبنانية', 'decimals' => 2, 'unit' => $lira, 'subunit' => $piastre],
            'USD' => ['name' => 'دولار أمريكي', 'decimals' => 2, 'unit' => self::noun('دولار', 'دولاران', 'دولارات', 'دولاراً'), 'subunit' => self::noun('سنت', 'سنتان', 'سنتات', 'سنتاً')],
        ];
    }
}
