<?php

declare(strict_types=1);

namespace ArabicPdfKit\ArabicKit;

/** Gregorian to Hijri dates (Umm al-Qura calendar, from ICU through the intl extension). */
final class Hijri
{
    public const MONTHS = [
        'محرم', 'صفر', 'ربيع الأول', 'ربيع الآخر', 'جمادى الأولى', 'جمادى الآخرة',
        'رجب', 'شعبان', 'رمضان', 'شوال', 'ذو القعدة', 'ذو الحجة',
    ];

    private const MIN_YEAR = 1300;
    private const MAX_YEAR = 1600;

    /** @return array{\DateTimeInterface, string} */
    private static function toMoment(string|int|\DateTimeInterface $date, ?string $timeZone): array
    {
        if (is_string($date)) {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
                throw new \TypeError("Date must be \"YYYY-MM-DD\": $date");
            }
            if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new \ValueError("No such date: $date");
            }
            return [new \DateTimeImmutable("$date 00:00:00", new \DateTimeZone('UTC')), 'UTC'];
        }
        if (is_int($date)) {
            // Milliseconds since 1970, like JavaScript timestamps (floor, so dates before 1970 stay right).
            $seconds = intdiv($date, 1000) - (($date % 1000) < 0 ? 1 : 0);
            return [new \DateTimeImmutable('@' . $seconds), $timeZone ?? 'UTC'];
        }
        // A DateTime carries its own time zone; use it unless another one is asked for.
        return [$date, $timeZone ?? $date->getTimezone()->getName()];
    }

    /**
     * @param array<string, mixed> $options timeZone: for timestamps (default "UTC") and DateTime values (default: their own zone)
     * @return array{year: int, month: int, day: int, monthName: string}
     */
    public static function toHijri(string|int|\DateTimeInterface $date, array $options = []): array
    {
        [$d, $tz] = self::toMoment($date, $options['timeZone'] ?? null);
        try {
            $zone = new \DateTimeZone($tz);
        } catch (\Exception $e) {
            throw new \ValueError("Invalid time zone: $tz");
        }
        // Find the calendar day in that time zone with PHP's own time-zone data, then give ICU that day at
        // midnight UTC. ICU does not know every PHP zone name (offsets such as "+03:00", abbreviations).
        $local = \DateTimeImmutable::createFromInterface($d)->setTimezone($zone);
        $d = (new \DateTimeImmutable('1970-01-01 00:00:00', new \DateTimeZone('UTC')))
            ->setDate((int) $local->format('Y'), (int) $local->format('n'), (int) $local->format('j'));
        $f = new \IntlDateFormatter(
            'en@calendar=islamic-umalqura;numbers=latn',
            \IntlDateFormatter::NONE,
            \IntlDateFormatter::NONE,
            'UTC',
            \IntlDateFormatter::TRADITIONAL,
            'y-M-d'
        );
        if (!preg_match('/^(-?\d+)-(\d+)-(\d+)$/', (string) $f->format($d), $m)) {
            throw new \ValueError('Could not convert this date');
        }
        [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) {
            throw new \ValueError('Umm al-Qura data covers Hijri years ' . self::MIN_YEAR . '-' . self::MAX_YEAR . ' only');
        }
        return ['year' => $year, 'month' => $month, 'day' => $day, 'monthName' => self::MONTHS[$month - 1]];
    }

    /** @param array<string, mixed> $options digits ("arabic"|"latin"), suffix (bool), timeZone */
    public static function formatHijri(string|int|\DateTimeInterface $date, array $options = []): string
    {
        $h = self::toHijri($date, $options);
        $s = "{$h['day']} {$h['monthName']} {$h['year']}";
        if ($options['suffix'] ?? true) {
            $s .= ' هـ';
        }
        return ($options['digits'] ?? 'arabic') === 'arabic' ? Text::toArabicDigits($s) : $s;
    }
}
