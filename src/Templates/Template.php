<?php

declare(strict_types=1);

namespace ArabicPdfKit\Templates;

use ArabicPdfKit\ArabicKit\Hijri;
use ArabicPdfKit\Html;
use ArabicPdfKit\Input;
use ArabicPdfKit\Labels;
use ArabicPdfKit\Money;
use ArabicPdfKit\Options;

/** Shared parts of every document: styles, dates, parties, logo, QR code and footer. */
abstract class Template
{
    /** Fields that may be longer than Input::MAX_TEXT characters. */
    protected const LONG_TEXT = ['notes' => 5000, 'terms' => 5000, 'for' => 1000];

    /** @param array<string, mixed> $data */
    public function __construct(protected array $data, protected Options $o)
    {
    }

    /** The full HTML document. */
    abstract public function html(): string;

    /** "P" (portrait) or "L" (landscape). */
    public function orientation(): string
    {
        return 'P';
    }

    /** The document title used for PDF metadata. */
    abstract public function title(): string;

    public function footer(): string
    {
        $text = $this->o->footer ?? '';
        $page = Labels::inline('page', $this->o->lang) . ' <span dir="ltr">{PAGENO} / {nbpg}</span>';
        return '<table class="footer" width="100%"><tr>'
            . '<td>' . Html::e($text) . '</td>'
            . '<td class="end" width="30%">' . $page . '</td>'
            . '</tr></table>';
    }

    protected function label(string $key): string
    {
        return Labels::get($key, $this->o->lang);
    }

    protected function inline(string $key): string
    {
        return Labels::inline($key, $this->o->lang);
    }

    protected function start(): string
    {
        // In a right-to-left document the "end" side is the left.
        return $this->o->dir() === 'rtl' ? 'right' : 'left';
    }

    protected function end(): string
    {
        return $this->o->dir() === 'rtl' ? 'left' : 'right';
    }

    protected function css(): string
    {
        $c = $this->o->color;
        $start = $this->start();
        $end = $this->end();
        return <<<CSS
            body { font-size: 10pt; color: #1f2933; }
            table { border-collapse: collapse; overflow: wrap; }
            td, th { vertical-align: top; }
            .en { font-size: 7.5pt; }
            .muted { color: #6b7280; }
            .small { font-size: 8.5pt; }
            .start { text-align: $start; }
            .end { text-align: $end; }
            .center { text-align: center; }
            .title { font-size: 22pt; font-weight: bold; color: $c; }
            .title-en { font-size: 11pt; color: $c; }
            .brand { font-size: 13pt; font-weight: bold; color: #111827; }
            .box { border: 0.3mm solid #d9dee5; }
            .box td { padding: 2mm 3mm; }
            .meta td { padding: 1mm 2.5mm; border-bottom: 0.2mm solid #eef1f4; }
            .meta .k { color: #6b7280; font-size: 8.5pt; }
            .section { color: $c; font-weight: bold; font-size: 9pt; padding-bottom: 1mm; }
            .items th { background-color: $c; color: #ffffff; font-weight: bold; padding: 2mm 2mm; }
            .items td { padding: 2mm 2mm; border-bottom: 0.2mm solid #e5e9ee; }
            .items tr.alt td { background-color: #f7f9fa; }
            .num { text-align: $end; white-space: nowrap; }
            .totals td { padding: 1.6mm 3mm; }
            .totals .grand td { background-color: $c; color: #ffffff; font-weight: bold; font-size: 11pt; }
            .words { background-color: #f3f7f7; border-$start: 1.2mm solid $c; padding: 2.5mm 3mm; }
            .amount-box { border: 0.6mm solid $c; padding: 3mm 5mm; font-size: 16pt; font-weight: bold; color: $c; text-align: center; }
            .line td { padding: 3mm 0; border-bottom: 0.2mm dotted #9aa5b1; }
            .sign td { padding-top: 14mm; }
            .sign .rule { border-top: 0.3mm solid #9aa5b1; padding-top: 1.5mm; }
            .footer { font-size: 7.5pt; color: #6b7280; border-top: 0.2mm solid #e5e9ee; }
            .footer td { padding-top: 1.5mm; }
            CSS;
    }

    protected function document(string $body): string
    {
        $lang = $this->o->lang === 'en' ? 'en' : 'ar';
        return '<!DOCTYPE html><html lang="' . $lang . '" dir="' . $this->o->dir() . '"><head><meta charset="utf-8"><title>'
            . Html::attr($this->title()) . '</title><style>' . $this->css() . '</style></head><body>' . $body . '</body></html>';
    }

    /** Title text in the document language, with the English line under the Arabic one for "both". */
    protected function titleBlock(string $key): string
    {
        $custom = $this->o->title;
        if ($custom !== null) {
            return '<div class="title">' . Html::e($custom) . '</div>';
        }
        [$ar, $en] = Labels::ALL[$key];
        return match ($this->o->lang) {
            'ar' => '<div class="title">' . Html::e($ar) . '</div>',
            'en' => '<div class="title">' . Html::e($en) . '</div>',
            default => '<div class="title">' . Html::e($ar) . '</div><div class="title-en">' . Html::e($en) . '</div>',
        };
    }

    protected function titleText(string $key): string
    {
        if ($this->o->title !== null) {
            return $this->o->title;
        }
        [$ar, $en] = Labels::ALL[$key];
        return match ($this->o->lang) {
            'ar' => $ar,
            'en' => $en,
            default => "$ar - $en",
        };
    }

    protected function logo(): string
    {
        if ($this->o->logo === null) {
            return '';
        }
        return '<img src="' . Html::attr($this->o->logo) . '" style="max-height: 18mm; max-width: 45mm;">';
    }

    /** A QR code of the given text. */
    protected function qr(string $text, float $size = 0.8): string
    {
        return '<barcode code="' . Html::attr($text) . '" type="QR" error="M" size="' . $size . '" disableborder="1" />';
    }

    protected function str(string $key, bool $required = false, ?array $from = null): string
    {
        $v = Input::text(($from ?? $this->data)[$key] ?? null, "\"$key\"", $from === null ? (self::LONG_TEXT[$key] ?? Input::MAX_TEXT) : Input::MAX_TEXT);
        if ($v === '' && $required) {
            throw new \InvalidArgumentException("\"$key\" is required");
        }
        return $v;
    }

    /** @return array<string, mixed> */
    protected function party(string $key, bool $required): array
    {
        $p = $this->data[$key] ?? null;
        if ($p === null) {
            if ($required) {
                throw new \InvalidArgumentException("\"$key\" is required");
            }
            return [];
        }
        if (!is_array($p)) {
            throw new \InvalidArgumentException("\"$key\" must be an array with at least \"name\"");
        }
        Input::keys($p, ['name', 'address', 'taxNumber', 'registration', 'phone', 'email'], "\"$key\"");
        if (Input::text($p['name'] ?? null, "\"$key.name\"") === '') {
            throw new \InvalidArgumentException("\"$key.name\" is required");
        }
        return $p;
    }

    /** Lines of a seller or buyer block. */
    protected function partyLines(array $p, bool $withName = true): string
    {
        if (!$p) {
            return '';
        }
        $out = $withName ? '<div class="brand">' . Html::e($this->str('name', true, $p)) . '</div>' : '';
        if (($a = $this->str('address', false, $p)) !== '') {
            $out .= '<div class="small">' . Html::e($a) . '</div>';
        }
        foreach (['taxNumber', 'registration', 'phone', 'email'] as $k) {
            if (($v = $this->str($k, false, $p)) !== '') {
                $out .= '<div class="small"><span class="muted">' . $this->inline($k) . ':</span> ' . Html::e($v) . '</div>';
            }
        }
        return $out;
    }

    /** Parse "YYYY-MM-DD", "YYYY-MM-DD HH:MM[:SS]", ISO 8601 or a DateTime, in the timeZone option. */
    protected function date(string $key, bool $required = false): ?\DateTimeImmutable
    {
        $v = $this->data[$key] ?? null;
        if ($v === null || $v === '') {
            if ($required) {
                throw new \InvalidArgumentException("\"$key\" is required");
            }
            return null;
        }
        if ($v instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($v);
        }
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}([T ]([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?(\.\d+)?(Z|[+-]([01]\d|2[0-3]):?[0-5]\d)?)?$/', trim($v))) {
            throw new \InvalidArgumentException("\"$key\" must be a date like \"2026-12-10\" or \"2026-12-10 14:30\"");
        }
        $v = trim($v);
        [$y, $m, $d] = array_map('intval', explode('-', substr($v, 0, 10)));
        if (!checkdate($m, $d, $y)) {
            throw new \InvalidArgumentException("\"$key\": no such date \"$v\"");
        }
        $date = new \DateTimeImmutable($v, $this->o->timeZone);
        // A local time skipped by a clock change (02:30 on a spring-forward night) does not exist.
        // PHP moves it an hour on without a word, so compare it with what was written.
        if (preg_match('/^.{10}[T ](\d\d:\d\d)(:\d\d)?(?:\.\d+)?$/', $v, $t)
            && $date->format('Y-m-d H:i:s') !== substr($v, 0, 10) . ' ' . $t[1] . ($t[2] ?? ':00')) {
            throw new \InvalidArgumentException("\"$key\": no such time \"$v\" in {$this->o->timeZone->getName()}");
        }
        return $date;
    }

    protected function formatDate(\DateTimeImmutable $d): string
    {
        $s = Money::digits($d->setTimezone($this->o->timeZone)->format($this->o->dateFormat), $this->o->digits);
        return Html::e($s);
    }

    protected function hijri(\DateTimeImmutable $d): string
    {
        // Pass the local calendar date as text: ICU rejects offset time zones such as "+03:00".
        try {
            return Html::e(Hijri::formatHijri($d->setTimezone($this->o->timeZone)->format('Y-m-d'), ['digits' => $this->o->digits]));
        } catch (\ValueError | \TypeError $e) {
            throw new \InvalidArgumentException('No Hijri date for this date: ' . $e->getMessage(), 0, $e);
        }
    }

    /** Rows for the key/value table next to the title: number, dates, Hijri date. */
    protected function metaRow(string $labelKey, string $valueHtml): string
    {
        return '<tr><td class="k">' . $this->inline($labelKey) . '</td><td class="end"><b>' . $valueHtml . '</b></td></tr>';
    }

    protected function dateRows(string $key, string $labelKey, bool $required = false): string
    {
        $d = $this->date($key, $required);
        if ($d === null) {
            return '';
        }
        $rows = $this->metaRow($labelKey, $this->formatDate($d));
        if ($this->o->hijri && $key === 'date') {
            $rows .= $this->metaRow('hijriDate', $this->hijri($d));
        }
        return $rows;
    }

    /** Header: logo and issuer on the start side, title and meta table on the end side. */
    protected function header(array $issuer, string $titleKey, string $metaRows): string
    {
        $left = $this->logo() . ($issuer ? $this->partyLines($issuer) : '');
        return '<table width="100%"><tr>'
            . '<td width="55%" class="start">' . $left . '</td>'
            . '<td width="45%" class="end">' . $this->titleBlock($titleKey)
            . '<table class="meta" width="100%" style="margin-top: 2mm;">' . $metaRows . '</table></td>'
            . '</tr></table>';
    }
}
