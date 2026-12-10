<?php

declare(strict_types=1);

namespace ArabicPdfKit;

/** Fixed words printed on the documents, in formal Arabic and English. */
final class Labels
{
    /** @var array<string, array{0: string, 1: string}> key => [Arabic, English] */
    public const ALL = [
        'invoice' => ['فاتورة', 'Invoice'],
        'taxInvoice' => ['فاتورة ضريبية', 'Tax Invoice'],
        'simplifiedTaxInvoice' => ['فاتورة ضريبية مبسطة', 'Simplified Tax Invoice'],
        'quote' => ['عرض سعر', 'Quotation'],
        'receipt' => ['سند قبض', 'Receipt Voucher'],
        'certificate' => ['شهادة', 'Certificate'],
        'number' => ['الرقم', 'Number'],
        'date' => ['التاريخ', 'Date'],
        'hijriDate' => ['التاريخ الهجري', 'Hijri date'],
        'dueDate' => ['تاريخ الاستحقاق', 'Due date'],
        'validUntil' => ['صالح حتى', 'Valid until'],
        'from' => ['من', 'From'],
        'billTo' => ['إلى', 'Bill to'],
        'quoteTo' => ['مقدَّم إلى', 'Prepared for'],
        'taxNumber' => ['الرقم الضريبي', 'Tax number'],
        'registration' => ['السجل التجاري', 'Commercial reg.'],
        'phone' => ['الهاتف', 'Phone'],
        'email' => ['البريد الإلكتروني', 'Email'],
        'lineNo' => ['#', '#'],
        'description' => ['البيان', 'Description'],
        'quantity' => ['الكمية', 'Qty'],
        'unitPrice' => ['سعر الوحدة', 'Unit price'],
        'discount' => ['الخصم', 'Discount'],
        'taxRate' => ['الضريبة %', 'Tax %'],
        'lineTotal' => ['المبلغ', 'Amount'],
        'subtotal' => ['المجموع الفرعي', 'Subtotal'],
        'totalDiscount' => ['مجموع الخصم', 'Total discount'],
        'tax' => ['الضريبة', 'Tax'],
        'total' => ['الإجمالي', 'Total'],
        'amountInWords' => ['المبلغ كتابةً', 'Amount in words'],
        'notes' => ['ملاحظات', 'Notes'],
        'terms' => ['الشروط', 'Terms'],
        'receivedFrom' => ['استلمنا من', 'Received from'],
        'theSumOf' => ['مبلغاً وقدره', 'The sum of'],
        'for' => ['وذلك عن', 'For'],
        'paymentMethod' => ['طريقة الدفع', 'Payment method'],
        'cash' => ['نقداً', 'Cash'],
        'cheque' => ['شيك', 'Cheque'],
        'transfer' => ['حوالة بنكية', 'Bank transfer'],
        'card' => ['بطاقة', 'Card'],
        'chequeNumber' => ['رقم الشيك', 'Cheque no.'],
        'bank' => ['البنك', 'Bank'],
        'receivedBy' => ['المستلم', 'Received by'],
        'payerSignature' => ['توقيع الدافع', 'Payer signature'],
        'signature' => ['التوقيع', 'Signature'],
        'presentedTo' => ['تُمنح هذه الشهادة إلى', 'This certificate is presented to'],
        'page' => ['صفحة', 'Page'],
    ];

    /** One label in the document language. "both" puts Arabic first and English under it. */
    public static function get(string $key, string $lang): string
    {
        if (!isset(self::ALL[$key])) {
            throw new \LogicException("No label \"$key\"");
        }
        [$ar, $en] = self::ALL[$key];
        return match ($lang) {
            'ar' => Html::e($ar),
            'en' => Html::e($en),
            default => Html::e($ar) . '<br><span class="en">' . Html::e($en) . '</span>',
        };
    }

    /** Same as get(), but on one line: "الرقم · No.". */
    public static function inline(string $key, string $lang): string
    {
        [$ar, $en] = self::ALL[$key] ?? throw new \LogicException("No label \"$key\"");
        return match ($lang) {
            'ar' => Html::e($ar),
            'en' => Html::e($en),
            default => Html::e($ar) . ' <span class="en">' . Html::e($en) . '</span>',
        };
    }
}
