<?php

declare(strict_types=1);

namespace ArabicPdfKit\Templates;

use ArabicPdfKit\ArabicKit\Words;
use ArabicPdfKit\Html;
use ArabicPdfKit\Input;
use ArabicPdfKit\Labels;
use ArabicPdfKit\Money;
use ArabicPdfKit\Options;

/** Receipt voucher (سند قبض): who paid, how much in figures and words, for what, and how. */
final class Receipt extends Template
{
    private const METHODS = ['cash', 'cheque', 'transfer', 'card'];

    /** @var array{code: string, name: string, decimals: int, words: string|array<string, mixed>} */
    private array $currency;
    private int $amount;

    /** @param array<string, mixed> $data */
    public function __construct(array $data, Options $o)
    {
        parent::__construct($data, $o);
        if ($o->zatca) {
            throw new \InvalidArgumentException('The zatca option is for invoices only');
        }
        Input::keys($data, ['number', 'date', 'currency', 'amount', 'issuer', 'receivedFrom', 'for', 'method', 'chequeNumber', 'bank', 'receivedBy'], 'the document');
        $this->currency = Money::currency($data['currency'] ?? throw new \InvalidArgumentException('"currency" is required (JOD, SAR, ...)'));
        $this->amount = Money::toMinor($data['amount'] ?? throw new \InvalidArgumentException('"amount" is required'), $this->currency['decimals']);
        if ($this->amount <= 0) {
            throw new \InvalidArgumentException('"amount" must be greater than zero');
        }
    }

    public function title(): string
    {
        return $this->titleText('receipt') . ' ' . $this->str('number');
    }

    private function method(): string
    {
        $m = $this->str('method');
        if ($m === '') {
            return '';
        }
        return in_array($m, self::METHODS, true) ? Labels::inline($m, $this->o->lang) : Html::e($m);
    }

    private function line(string $labelKey, string $valueHtml): string
    {
        return '<tr class="line"><td width="28%" class="muted">' . $this->inline($labelKey) . '</td><td><b>' . $valueHtml . '</b></td></tr>';
    }

    public function html(): string
    {
        $issuer = $this->party('issuer', true);
        $meta = $this->metaRow('number', Html::e($this->str('number', true))) . $this->dateRows('date', 'date', true);
        $body = $this->header($issuer, 'receipt', $meta);

        $code = $this->o->lang === 'en' ? $this->currency['code'] : $this->currency['name'];
        $figure = Html::e(Money::format($this->amount, $this->currency['decimals'], $this->o->digits));
        $body .= '<table width="100%" style="margin-top: 6mm;"><tr><td width="50%"></td><td width="50%">'
            . '<table width="100%"><tr><td class="amount-box">' . $figure . ' <span class="small">' . Html::e($code) . '</span></td></tr></table></td></tr></table>';

        $words = Words::amountToWords(Money::plain($this->amount, $this->currency['decimals']), $this->currency['words'], ['only' => true]);
        $rows = $this->line('receivedFrom', Html::e($this->str('receivedFrom', true)));
        $rows .= $this->line('theSumOf', '<span dir="rtl">' . Html::e($words) . '</span>');
        if (($for = $this->str('for')) !== '') {
            $rows .= $this->line('for', Html::e($for));
        }
        if (($m = $this->method()) !== '') {
            $rows .= $this->line('paymentMethod', $m);
        }
        foreach (['chequeNumber', 'bank'] as $k) {
            if (($v = $this->str($k)) !== '') {
                $rows .= $this->line($k, Html::e($v));
            }
        }
        $body .= '<table width="100%" style="margin-top: 6mm;">' . $rows . '</table>';

        $receiver = $this->str('receivedBy');
        $body .= '<table class="sign" width="100%" style="margin-top: 8mm;"><tr>'
            . '<td width="40%" class="center"><div class="rule">' . $this->inline('receivedBy') . ($receiver !== '' ? '<br>' . Html::e($receiver) : '') . '</div></td>'
            . '<td width="20%"></td>'
            . '<td width="40%" class="center"><div class="rule">' . $this->inline('payerSignature') . '</div></td>'
            . '</tr></table>';

        if ($this->o->qr !== null) {
            $body .= '<div class="end" style="margin-top: 6mm;">' . $this->qr($this->o->qr) . '</div>';
        }
        return $this->document($body);
    }
}
