<?php

declare(strict_types=1);

namespace ArabicPdfKit;

use ArabicPdfKit\Templates\Certificate;
use ArabicPdfKit\Templates\Invoice;
use ArabicPdfKit\Templates\Quote;
use ArabicPdfKit\Templates\Receipt;
use ArabicPdfKit\Templates\Template;

/**
 * Arabic business documents as PDF. Every method returns the PDF as a string of bytes:
 * save it with file_put_contents() or send it with a Content-Type of application/pdf.
 */
final class ArabicPdf
{
    public const TYPES = ['invoice', 'quote', 'receipt', 'certificate'];

    /**
     * @param array<string, mixed> $data    see README: number, date, seller, buyer, items, currency, ...
     * @param array<string, mixed> $options lang, digits, color, logo, qr, zatca, hijri, ...
     */
    public static function invoice(array $data, array $options = []): string
    {
        return self::render('invoice', $data, $options);
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $options */
    public static function quote(array $data, array $options = []): string
    {
        return self::render('quote', $data, $options);
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $options */
    public static function receipt(array $data, array $options = []): string
    {
        return self::render('receipt', $data, $options);
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $options */
    public static function certificate(array $data, array $options = []): string
    {
        return self::render('certificate', $data, $options);
    }

    /**
     * The HTML a template would render, to inspect or adjust before calling fromHtml().
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $options
     */
    public static function html(string $type, array $data, array $options = []): string
    {
        return self::template($type, $data, new Options($options))->html();
    }

    /**
     * Your own HTML with the same Arabic font and direction. The HTML is used as given: escape any
     * user text in it with Html::e().
     *
     * @param array<string, mixed> $options lang, digits, format, font, tempDir, title (PDF title), footer
     */
    public static function fromHtml(string $html, array $options = [], string $orientation = 'P'): string
    {
        if (!in_array($orientation, ['P', 'L'], true)) {
            throw new \InvalidArgumentException('orientation must be "P" or "L"');
        }
        $unused = array_diff(array_keys($options), ['lang', 'digits', 'format', 'font', 'tempDir', 'title', 'footer']);
        if ($unused) {
            throw new \InvalidArgumentException('fromHtml() does not use these options: ' . implode(', ', $unused));
        }
        $o = new Options($options);
        $footer = $o->footer !== null ? '<div style="font-size: 7.5pt;">' . Html::e($o->footer) . '</div>' : '';
        return Renderer::pdf($html, $o, $orientation, $footer, $o->title ?? '');
    }

    /** Totals of an invoice or quote as decimal strings, without making a PDF. */
    public static function totals(array $data, string $type = 'invoice'): array
    {
        if ($type !== 'invoice' && $type !== 'quote') {
            throw new \InvalidArgumentException('totals() works for "invoice" and "quote"');
        }
        /** @var Invoice $t */
        $t = self::template($type, $data, new Options());
        return $t->totals();
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $options */
    private static function render(string $type, array $data, array $options): string
    {
        $o = new Options($options);
        $t = self::template($type, $data, $o);
        $html = $t->html();
        $draw = static function (string $html, ?int &$pages = null) use ($t, $o): string {
            return Renderer::pdf($html, $o, $t->orientation(), $t->footer(), trim($t->title()), $pages);
        };
        if (!$t instanceof Certificate) {
            return $draw($html);
        }
        // A certificate is one page: draw it smaller until it is (long text, line breaks, A5 paper).
        foreach ([1.0, 0.9, 0.8, 0.7, 0.62, 0.55, 0.48] as $scale) {
            $pdf = $draw(self::scaled($html, $scale), $pages);
            if ($pages === 1) {
                return $pdf;
            }
        }
        throw new \InvalidArgumentException('The certificate text does not fit on one page; shorten it');
    }

    /** Scale the sizes in a template's styles. Escaped user text can never contain a style attribute. */
    private static function scaled(string $html, float $scale): string
    {
        if ($scale === 1.0) {
            return $html;
        }
        $number = static fn (array $m): string => (string) round((float) $m[0] * $scale, 2);
        return preg_replace_callback(
            '~<style>.*?</style>|\b(?:style|size|width)="[^"]*(?:pt|mm)[^"]*"|\bsize="[\d.]+"~s',
            static fn (array $m): string => preg_replace_callback(
                str_starts_with($m[0], 'size="') ? '~[\d.]+~' : '~\d+(?:\.\d+)?(?=(?:pt|mm)\b)~',
                $number,
                $m[0]
            ),
            $html
        );
    }

    /** @param array<string, mixed> $data */
    private static function template(string $type, array $data, Options $o): Template
    {
        return match ($type) {
            'invoice' => new Invoice($data, $o),
            'quote' => new Quote($data, $o),
            'receipt' => new Receipt($data, $o),
            'certificate' => new Certificate($data, $o),
            default => throw new \InvalidArgumentException('type must be one of: ' . implode(', ', self::TYPES)),
        };
    }
}
