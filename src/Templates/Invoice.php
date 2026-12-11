<?php

declare(strict_types=1);

namespace ArabicPdfKit\Templates;

use ArabicPdfKit\ArabicKit\Words;
use ArabicPdfKit\Html;
use ArabicPdfKit\Input;
use ArabicPdfKit\Money;
use ArabicPdfKit\Options;
use ArabicPdfKit\Zatca;

/** Invoice and quotation: line items, tax per line, totals, amount in words and an optional QR code. */
class Invoice extends Template
{
    /** Most characters in all item descriptions and units together, so a full invoice fits PHP's default 128 MB. */
    public const MAX_ITEMS_TEXT = 50_000;

    /** @var array{code: string, name: string, decimals: int, words: string|array<string, mixed>} */
    protected array $currency;
    /** @var list<array{description: string, unit: string, qty: int, price: int, gross: int, discount: int, net: int, rate: int, tax: int}> */
    protected array $lines = [];
    /** @var array{gross: int, discount: int, net: int, tax: int, total: int, byRate: array<int, int>} */
    protected array $totals;

    /** @param array<string, mixed> $data */
    public function __construct(array $data, Options $o)
    {
        parent::__construct($data, $o);
        Input::keys($data, $this->fields(), 'the document');
        $this->currency = Money::currency($data['currency'] ?? throw new \InvalidArgumentException('"currency" is required (JOD, SAR, ...)'));
        $this->compute();
    }

    /** @return list<string> */
    protected function fields(): array
    {
        return ['number', 'date', 'dueDate', 'currency', 'taxRate', 'seller', 'buyer', 'items', 'notes', 'terms'];
    }

    public function title(): string
    {
        return $this->titleText($this->titleKey()) . ' ' . $this->str('number');
    }

    protected function titleKey(): string
    {
        if ($this->o->zatca) {
            return 'simplifiedTaxInvoice';
        }
        return $this->totals['tax'] > 0 ? 'taxInvoice' : 'invoice';
    }

    /** Computed totals as plain decimal strings, for your own records and tests. */
    public function totals(): array
    {
        $d = $this->currency['decimals'];
        $byRate = [];
        foreach ($this->totals['byRate'] as $rate => $tax) {
            $byRate[Money::trimmed($rate, 2)] = Money::plain($tax, $d);
        }
        return [
            'currency' => $this->currency['code'],
            'subtotal' => Money::plain($this->totals['gross'], $d),
            'discount' => Money::plain($this->totals['discount'], $d),
            'net' => Money::plain($this->totals['net'], $d),
            'tax' => Money::plain($this->totals['tax'], $d),
            'total' => Money::plain($this->totals['total'], $d),
            'taxByRate' => $byRate,
        ];
    }

    /** The ZATCA QR text for this invoice (zatca option), or null. */
    public function zatcaQr(): ?string
    {
        if (!$this->o->zatca) {
            return null;
        }
        if ($this->currency['code'] !== 'SAR') {
            throw new \InvalidArgumentException('The zatca option needs currency "SAR"');
        }
        if ($this->currency['decimals'] !== 2) {
            throw new \InvalidArgumentException('The zatca option needs a currency with 2 decimals');
        }
        $raw = $this->data['date'] ?? null;
        if (is_string($raw) && strlen(trim($raw)) <= 10) {
            throw new \InvalidArgumentException('The zatca option needs "date" with a time, like "2026-12-10 09:15"');
        }
        $seller = $this->party('seller', true);
        $vat = $this->str('taxNumber', false, $seller);
        if ($vat === '') {
            throw new \InvalidArgumentException('The zatca option needs "seller.taxNumber"');
        }
        $issued = $this->date('date', true);
        return Zatca::qr(
            $this->str('name', true, $seller),
            $vat,
            $issued,
            Money::plain($this->totals['total'], 2),
            Money::plain($this->totals['tax'], 2)
        );
    }

    private function compute(): void
    {
        $items = $this->data['items'] ?? null;
        if (!is_array($items) || $items === [] || !array_is_list($items)) {
            throw new \InvalidArgumentException('"items" must be a non-empty list');
        }
        if (count($items) > 1000) {
            throw new \InvalidArgumentException('"items" can have at most 1000 lines');
        }
        $d = $this->currency['decimals'];
        $defaultRate = Money::rate($this->data['taxRate'] ?? 0);
        $t = ['gross' => 0, 'discount' => 0, 'net' => 0, 'tax' => 0, 'total' => 0, 'byRate' => []];
        $chars = 0;
        foreach ($items as $i => $item) {
            $n = $i + 1;
            if (!is_array($item)) {
                throw new \InvalidArgumentException("items[$n] must be an array");
            }
            Input::keys($item, ['description', 'quantity', 'price', 'discount', 'taxRate', 'unit'], "items[$n]");
            $desc = Input::text($item['description'] ?? null, "items[$n].description", 1000);
            if ($desc === '') {
                throw new \InvalidArgumentException("items[$n].description is required");
            }
            $unit = Input::text($item['unit'] ?? null, "items[$n].unit", 100);
            // Memory grows with the text of the whole table: about 112 MB for 1,000 lines of 50 characters.
            $chars += mb_strlen($desc) + mb_strlen($unit);
            if ($chars > self::MAX_ITEMS_TEXT) {
                throw new \InvalidArgumentException('The item descriptions and units together can have at most ' . number_format(self::MAX_ITEMS_TEXT) . ' characters');
            }
            $qty = Money::quantity($item['quantity'] ?? 1, "items[$n].quantity");
            $price = Money::toMinor($item['price'] ?? throw new \InvalidArgumentException("items[$n].price is required"), $d, "items[$n].price");
            if ($price < 0) {
                throw new \InvalidArgumentException("items[$n].price cannot be negative; use discount");
            }
            $gross = Money::multiply($price, $qty);
            if ($gross > Money::MAX_AMOUNT * 10 ** $d) {
                throw new \InvalidArgumentException("items[$n]: the line amount is too large");
            }
            $discount = Money::toMinor($item['discount'] ?? 0, $d, "items[$n].discount");
            if ($discount < 0 || $discount > $gross) {
                throw new \InvalidArgumentException("items[$n].discount must be between 0 and the line amount");
            }
            $net = $gross - $discount;
            $rate = isset($item['taxRate']) ? Money::rate($item['taxRate'], "items[$n].taxRate") : $defaultRate;
            $tax = Money::tax($net, $rate);
            $this->lines[] = [
                'description' => $desc,
                'unit' => $unit,
                'qty' => $qty, 'price' => $price, 'gross' => $gross, 'discount' => $discount,
                'net' => $net, 'rate' => $rate, 'tax' => $tax,
            ];
            $t['gross'] += $gross;
            $t['discount'] += $discount;
            $t['net'] += $net;
            $t['tax'] += $tax;
            if ($rate > 0) {
                $t['byRate'][$rate] = ($t['byRate'][$rate] ?? 0) + $tax;
            }
        }
        ksort($t['byRate']);
        $t['total'] = $t['net'] + $t['tax'];
        // The largest amount that can be written in words.
        if (max($t['gross'], $t['total']) > Money::MAX_AMOUNT * 10 ** $d) {
            throw new \InvalidArgumentException('The invoice total is too large');
        }
        $this->totals = $t;
    }

    protected function money(int $minor): string
    {
        return Html::e(Money::format($minor, $this->currency['decimals'], $this->o->digits));
    }

    protected function metaRows(): string
    {
        $rows = $this->metaRow('number', Html::e($this->str('number', true)));
        $rows .= $this->dateRows('date', 'date', true);
        $rows .= $this->dateRows('dueDate', 'dueDate');
        return $rows;
    }

    protected function buyerKey(): string
    {
        return 'billTo';
    }

    public function html(): string
    {
        $seller = $this->party('seller', true);
        $buyer = $this->party('buyer', false);
        $body = $this->header($seller, $this->titleKey(), $this->metaRows());
        if ($buyer) {
            $body .= '<table width="100%" style="margin-top: 5mm;"><tr><td class="start">'
                . '<div class="section">' . $this->inline($this->buyerKey()) . '</div>'
                . $this->partyLines($buyer) . '</td></tr></table>';
        }
        $body .= $this->itemsTable();
        $body .= $this->totalsTable();
        $body .= $this->wordsBox();
        $body .= $this->bottom();
        return $this->document($body);
    }

    private function itemsTable(): string
    {
        $hasDiscount = $this->totals['discount'] > 0;
        $hasTax = $this->totals['tax'] > 0 || $this->totals['byRate'] !== [];
        $money = fn (int $v): string => Money::format($v, $this->currency['decimals'], $this->o->digits);
        $figures = [
            'quantity' => array_map(fn (array $l) => Money::trimmed($l['qty'], 3, $this->o->digits), $this->lines),
            'unitPrice' => array_map(fn (array $l) => $money($l['price']), $this->lines),
        ] + ($hasDiscount ? ['discount' => array_map(fn (array $l) => $money($l['discount']), $this->lines)] : [])
          + ($hasTax ? ['taxRate' => array_map(fn (array $l) => Money::trimmed($l['rate'], 2, $this->o->digits), $this->lines)] : [])
          + ['lineTotal' => array_map(fn (array $l) => $money($l['net']), $this->lines)];
        [$widths, $size] = $this->columns($figures);
        $th = 'style="font-size: ' . min(8.5, $size) . 'pt;"';
        $head = '<th width="6%" class="center" ' . $th . '>' . $this->label('lineNo') . '</th>'
            . '<th class="start" ' . $th . '>' . $this->label('description') . '</th>';
        foreach ($widths as $key => $width) {
            $head .= '<th width="' . $width . '%" class="num" ' . $th . '>' . $this->label($key) . '</th>';
        }
        $rows = '';
        foreach ($this->lines as $i => $l) {
            $qty = Html::e(Money::trimmed($l['qty'], 3, $this->o->digits)) . ($l['unit'] !== '' ? ' <span class="muted small">' . Html::e($l['unit']) . '</span>' : '');
            $rows .= '<tr' . ($i % 2 ? ' class="alt"' : '') . '>'
                . '<td class="center">' . Html::e(Money::digits((string) ($i + 1), $this->o->digits)) . '</td>'
                . '<td class="start">' . Html::e($l['description']) . '</td>'
                . '<td class="num">' . $qty . '</td>'
                . '<td class="num">' . $this->money($l['price']) . '</td>'
                . ($hasDiscount ? '<td class="num">' . ($l['discount'] ? $this->money($l['discount']) : '') . '</td>' : '')
                . ($hasTax ? '<td class="num">' . Html::e(Money::trimmed($l['rate'], 2, $this->o->digits)) . '</td>' : '')
                . '<td class="num">' . $this->money($l['net']) . '</td>'
                . '</tr>';
        }
        return '<table class="items" width="100%" style="margin-top: 5mm; font-size: ' . $size . 'pt;"><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /**
     * mPDF breaks a long number in the middle rather than widening its column, so the numeric columns are
     * sized from their longest figure, and the font shrinks only when they would squeeze the description.
     *
     * @param array<string, list<string>> $figures
     * @return array{array<string, int>, float} column widths in percent, and the font size in points
     */
    private function columns(array $figures): array
    {
        $page = ['A4' => 182, 'A5' => 120, 'Letter' => 188][$this->o->format];
        // A5 is narrow, so its short columns need a larger share to keep their headings on one line.
        $base = ['quantity' => $page < 150 ? 12 : 9, 'unitPrice' => 14, 'discount' => 11, 'taxRate' => $page < 150 ? 13 : 10, 'lineTotal' => 16];
        for ($size = 10.0; ; $size -= 0.5) {
            $widths = [];
            foreach ($figures as $key => $values) {
                $mm = 0.0;
                foreach ($values as $v) {
                    // Approximate advance widths in Tajawal at 10pt: 2 mm a digit, 1 mm a separator.
                    $separators = preg_match_all('/[.,\x{066B}\x{066C}]/u', $v);
                    $mm = max($mm, (mb_strlen($v) - $separators) * 2.0 + $separators * 1.0);
                }
                $widths[$key] = max($base[$key], (int) ceil(($mm * $size / 10 + 5) / $page * 100));
            }
            // Leave at least a fifth of the table to the description.
            if (array_sum($widths) <= 76 || $size <= 5.0) {
                return [$widths, $size];
            }
        }
    }

    private function totalsTable(): string
    {
        $t = $this->totals;
        $code = $this->o->lang === 'en' ? $this->currency['code'] : $this->currency['name'];
        $rows = '<tr><td>' . $this->inline('subtotal') . '</td><td class="num">' . $this->money($t['gross']) . '</td></tr>';
        if ($t['discount'] > 0) {
            $rows .= '<tr><td>' . $this->inline('totalDiscount') . '</td><td class="num">' . $this->money(-$t['discount']) . '</td></tr>';
        }
        foreach ($t['byRate'] as $rate => $tax) {
            $pct = '<span dir="ltr">(' . Html::attr(Money::trimmed($rate, 2, $this->o->digits)) . '%)</span>';
            $rows .= '<tr><td>' . $this->inline('tax') . ' ' . $pct . '</td><td class="num">' . $this->money($tax) . '</td></tr>';
        }
        $rows .= '<tr class="grand"><td>' . $this->inline('total') . ' <span class="small">(' . Html::e($code) . ')</span></td><td class="num">' . $this->money($t['total']) . '</td></tr>';
        return '<table width="100%" style="margin-top: 3mm;"><tr><td width="50%"></td><td width="50%">'
            . '<table class="totals" width="100%">' . $rows . '</table></td></tr></table>';
    }

    private function wordsBox(): string
    {
        $words = Words::amountToWords(Money::plain($this->totals['total'], $this->currency['decimals']), $this->currency['words'], ['only' => true]);
        return '<div class="words" style="margin-top: 4mm;"><span class="muted small">' . $this->inline('amountInWords') . ':</span> '
            . '<span dir="rtl"><b>' . Html::e($words) . '</b></span></div>';
    }

    private function bottom(): string
    {
        $notes = '';
        foreach (['notes', 'terms'] as $k) {
            if (($v = $this->str($k)) !== '') {
                $notes .= '<div class="section" style="margin-top: 3mm;">' . $this->inline($k) . '</div><div class="small">' . Html::e($v) . '</div>';
            }
        }
        $qrText = $this->zatcaQr() ?? $this->o->qr;
        $qr = $qrText !== null ? $this->qr($qrText) : '';
        if ($notes === '' && $qr === '') {
            return '';
        }
        return '<table width="100%" style="margin-top: 4mm;"><tr><td class="start">' . $notes . '</td>'
            . '<td width="32mm" class="end">' . $qr . '</td></tr></table>';
    }
}
