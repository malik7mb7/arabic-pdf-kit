<?php

declare(strict_types=1);

namespace ArabicPdfKit;

/** Checks for values that come from your database or from your customers. */
final class Input
{
    /**
     * Most characters in one text field. mPDF's time and memory grow faster than the text: a note of
     * 50,000 characters takes half a minute, and a longer one can stop PHP with a fatal memory error.
     */
    public const MAX_TEXT = 500;

    /** Text or a number as trimmed UTF-8 text. null becomes "". Arrays, objects and booleans are errors. */
    public static function text(mixed $value, string $field, int $max = self::MAX_TEXT): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new \InvalidArgumentException("$field must be text, got " . get_debug_type($value));
        }
        $value = trim((string) $value);
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new \InvalidArgumentException("$field must be valid UTF-8");
        }
        if (strlen($value) > $max && mb_strlen($value) > $max) {
            throw new \InvalidArgumentException("$field can have at most $max characters");
        }
        return $value;
    }

    /**
     * Unknown keys are an error, so "taxrate" or "qty" never passes silently.
     *
     * @param array<array-key, mixed> $data
     * @param list<string> $allowed
     */
    public static function keys(array $data, array $allowed, string $where): void
    {
        $unknown = array_diff(array_map('strval', array_keys($data)), $allowed);
        if ($unknown) {
            throw new \InvalidArgumentException("Unknown field in $where: " . implode(', ', $unknown) . '. Known fields: ' . implode(', ', $allowed));
        }
    }
}
