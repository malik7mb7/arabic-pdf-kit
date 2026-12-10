<?php

declare(strict_types=1);

namespace ArabicPdfKit;

/** Safe text for the templates. */
final class Html
{
    /**
     * Latin words and numbers inside Arabic text. They get their own left-to-right span, which keeps
     * them in order and lets PDF readers copy the digits (mPDF otherwise maps them to private codes).
     */
    private const LTR_RUN = '/[-+#]?[A-Za-z0-9](?:[A-Za-z0-9 .,:\/\-+#@_&%]*[A-Za-z0-9%])?/';

    /** Escape user text for HTML, keep Latin runs left-to-right, and turn new lines into <br>. */
    public static function e(string|int|float|null $text): string
    {
        $text = (string) $text;
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new \InvalidArgumentException('Text must be valid UTF-8');
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $out = '';
        $pos = 0;
        preg_match_all(self::LTR_RUN, $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$run, $offset]) {
            $out .= self::escape(substr($text, $pos, $offset - $pos));
            $out .= '<span dir="ltr">' . self::escape($run) . '</span>';
            $pos = $offset + strlen($run);
        }
        $out .= self::escape(substr($text, $pos));
        return str_replace("\n", '<br>', $out);
    }

    /** Escape for an HTML attribute value. */
    public static function attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function escape(string $s): string
    {
        // The bundled font has no Arabic decimal or thousands separator, so those two characters are
        // drawn with DejaVu, which ships with mPDF.
        return str_replace(
            ['٫', '٬'],
            ['<span style="font-family: dejavusanscondensed">٫</span>', '<span style="font-family: dejavusanscondensed">٬</span>'],
            htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        );
    }
}
