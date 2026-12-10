<?php

declare(strict_types=1);

namespace ArabicPdfKit;

/**
 * QR code content for Saudi simplified tax invoices (ZATCA / Fatoora), tags 1 to 5.
 *
 * Source: ZATCA "Security Features Implementation Standards" v1.1 (2022-06-24), section 4.1, Table 3.
 * Each field is Tag (1 byte), Length (1 byte, number of UTF-8 bytes), Value (UTF-8). The byte string is
 * Base64-encoded. Tags 6 to 9 (hash and signatures) come from a signing e-invoicing solution in the
 * integration phase; this class does not make them.
 */
final class Zatca
{
    public const SELLER_NAME = 1;
    public const VAT_NUMBER = 2;
    public const TIMESTAMP = 3;
    public const INVOICE_TOTAL = 4;
    public const VAT_TOTAL = 5;

    /** ZATCA limits the Base64 text to 700 characters. */
    public const MAX_LENGTH = 700;

    /**
     * Build the Base64 TLV text for the QR code.
     *
     * @param string $sellerName   tag 1
     * @param string $vatNumber    tag 2: 15 digits, starting and ending with 3
     * @param string|\DateTimeInterface $timestamp tag 3: ISO 8601; a DateTime is written in UTC, like 2022-02-21T12:13:57Z
     * @param int|float|string $invoiceTotal tag 4: total with VAT, written with 2 decimals
     * @param int|float|string $vatTotal     tag 5: VAT total, written with 2 decimals
     */
    public static function qr(string $sellerName, string $vatNumber, string|\DateTimeInterface $timestamp, int|float|string $invoiceTotal, int|float|string $vatTotal): string
    {
        $sellerName = trim($sellerName);
        if ($sellerName === '') {
            throw new \InvalidArgumentException('ZATCA QR: seller name is required');
        }
        $vatNumber = trim($vatNumber);
        if (!preg_match('/^3\d{13}3$/', $vatNumber)) {
            throw new \InvalidArgumentException("ZATCA QR: VAT number must be 15 digits starting and ending with 3, got \"$vatNumber\"");
        }
        $fields = [
            self::SELLER_NAME => $sellerName,
            self::VAT_NUMBER => $vatNumber,
            self::TIMESTAMP => self::timestamp($timestamp),
            self::INVOICE_TOTAL => self::amount($invoiceTotal, 'invoice total'),
            self::VAT_TOTAL => self::amount($vatTotal, 'VAT total'),
        ];
        $text = base64_encode(self::tlv($fields));
        if (strlen($text) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException('ZATCA QR: the encoded text is longer than ' . self::MAX_LENGTH . ' characters; shorten the seller name');
        }
        return $text;
    }

    /**
     * Encode fields as Tag-Length-Value bytes.
     *
     * @param array<int, string> $fields tag => value
     */
    public static function tlv(array $fields): string
    {
        $out = '';
        foreach ($fields as $tag => $value) {
            if (!is_int($tag) || $tag < 1 || $tag > 255) {
                throw new \InvalidArgumentException("ZATCA QR: tag must be 1-255, got $tag");
            }
            if (!mb_check_encoding($value, 'UTF-8')) {
                throw new \InvalidArgumentException("ZATCA QR: tag $tag is not valid UTF-8");
            }
            $len = strlen($value);
            if ($len === 0 || $len > 255) {
                throw new \InvalidArgumentException("ZATCA QR: tag $tag must be 1-255 bytes in UTF-8, got $len");
            }
            $out .= chr($tag) . chr($len) . $value;
        }
        return $out;
    }

    /**
     * Read a Base64 TLV text back into tag => value. Useful in tests and for checking a printed code.
     *
     * @return array<int, string>
     */
    public static function decode(string $base64): array
    {
        $bytes = base64_decode($base64, true);
        if ($bytes === false) {
            throw new \InvalidArgumentException('ZATCA QR: not valid Base64');
        }
        $fields = [];
        $i = 0;
        $n = strlen($bytes);
        while ($i < $n) {
            if ($i + 2 > $n) {
                throw new \InvalidArgumentException('ZATCA QR: truncated TLV data');
            }
            $tag = ord($bytes[$i]);
            $len = ord($bytes[$i + 1]);
            if ($i + 2 + $len > $n) {
                throw new \InvalidArgumentException("ZATCA QR: tag $tag is longer than the data");
            }
            $fields[$tag] = substr($bytes, $i + 2, $len);
            $i += 2 + $len;
        }
        return $fields;
    }

    private static function timestamp(string|\DateTimeInterface $t): string
    {
        if ($t instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($t)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }
        $t = trim($t);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d:[0-5]\d(\.\d+)?(Z|[+-]\d{2}:?\d{2})?$/', $t, $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new \InvalidArgumentException("ZATCA QR: timestamp must be ISO 8601 like 2022-02-21T12:13:57Z, got \"$t\"");
        }
        return $t;
    }

    private static function amount(int|float|string $value, string $field): string
    {
        $minor = Money::toMinor($value, 2, "ZATCA QR: $field");
        if ($minor < 0) {
            throw new \InvalidArgumentException("ZATCA QR: $field cannot be negative");
        }
        return Money::plain($minor, 2);
    }
}
