<?php

declare(strict_types=1);

namespace ArabicPdfKit\Templates;

use ArabicPdfKit\Html;

/** Quotation: the invoice layout with "valid until" instead of a due date and no ZATCA QR. */
final class Quote extends Invoice
{
    /** @return list<string> */
    protected function fields(): array
    {
        return ['number', 'date', 'validUntil', 'currency', 'taxRate', 'seller', 'buyer', 'items', 'notes', 'terms'];
    }

    protected function titleKey(): string
    {
        return 'quote';
    }

    protected function buyerKey(): string
    {
        return 'quoteTo';
    }

    public function zatcaQr(): ?string
    {
        if ($this->o->zatca) {
            throw new \InvalidArgumentException('The zatca option is for invoices only');
        }
        return null;
    }

    protected function metaRows(): string
    {
        $rows = $this->metaRow('number', Html::e($this->str('number', true)));
        $rows .= $this->dateRows('date', 'date', true);
        $rows .= $this->dateRows('validUntil', 'validUntil');
        return $rows;
    }
}
