# arabic-pdf-kit

Arabic invoices, quotes, receipts and certificates as PDF from plain PHP arrays, with joined right-to-left text, amounts in words and ZATCA QR codes.

![Arabic tax invoice with seller and buyer details, three line items, discount, 16% tax, a total of 1,334.000 Jordanian dinars written in words, and a QR code](docs/invoice.png)

## Why arabic-pdf-kit

dompdf does not shape Arabic. Letters come out disconnected and in reverse order. mPDF does shaping and bidirectional text, but you still have to set up the font, the layout, the money math and the wording yourself. arabic-pdf-kit does that part on top of mPDF.

- **Four ready templates.** Invoice, quote, receipt voucher and certificate.
- **Arabic, English or both** on the same document.
- **Exact money math.** Totals are computed in the smallest unit of the currency, so they do not drift.
- **Amount in words** with Arabic noun agreement, and optional Hijri dates.
- **Runs on shared hosting.** Pure PHP. No Chrome and no external binaries.

## Requirements

- PHP 8.1 or newer with the `gd`, `intl` and `mbstring` extensions
- Composer
- A writable folder for temporary files (see the `tempDir` option)

Version 0.1.1 (Git tag `v0.1.1`). CI runs the tests on Ubuntu with PHP 8.1 to 8.4 and on Windows with PHP 8.1 and 8.3. macOS is not tested.

## Quick start

The package is not on Packagist yet, so install it from GitHub:

```bash
composer config repositories.arabic-pdf-kit vcs https://github.com/malik7mb7/arabic-pdf-kit
composer require malik7mb7/arabic-pdf-kit:^0.1
```

Save this as `invoice.php` next to your `vendor` folder:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use ArabicPdfKit\ArabicPdf;

$pdf = ArabicPdf::invoice([
    'number'   => 'INV-1001',
    'date'     => '2026-12-10',
    'currency' => 'JOD',
    'taxRate'  => 16,
    'seller'   => ['name' => 'شركة النخبة للحلول التقنية'],
    'buyer'    => ['name' => 'مؤسسة الريادة للتجارة'],
    'items'    => [
        ['description' => 'تصميم موقع إلكتروني', 'price' => '850.000'],
        ['description' => 'ساعات دعم فني', 'quantity' => '12.5', 'price' => '15.000'],
    ],
]);

file_put_contents(__DIR__ . '/invoice.pdf', $pdf);
```

Run it with `php invoice.php`. You get `invoice.pdf` with the totals and the amount in words filled in.

## Usage

Every template method takes a data array and an optional options array, and returns the PDF as a string of bytes. The examples below assume the `require` and `use` lines from the quick start.

To send a PDF to the browser instead of saving it:

```php
$pdf = ArabicPdf::receipt([
    'number'       => 'R-1',
    'date'         => '2026-12-10',
    'currency'     => 'JOD',
    'amount'       => '75.500',
    'issuer'       => ['name' => 'جمعية الأمل الخيرية'],
    'receivedFrom' => 'السيد أحمد العلي',
]);

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="receipt.pdf"');
echo $pdf;
```

### Invoice

`ArabicPdf::invoice($data, $options)`

| Field | Required | What it is |
|---|---|---|
| `number` | yes | Invoice number. |
| `date` | yes | Issue date. |
| `currency` | yes | A [currency](#currencies) code or a custom currency array. |
| `seller` | yes | A [party](#parties). |
| `items` | yes | A list of 1 to 1000 [items](#items). |
| `buyer` | no | A [party](#parties). |
| `dueDate` | no | Due date. |
| `taxRate` | no | Tax percentage for all items. Default 0. |
| `notes`, `terms` | no | Free text, up to 5,000 characters each. New lines are kept. |

The heading is "فاتورة ضريبية" (tax invoice) when the tax total is above zero, and "فاتورة" (invoice) when it is not.

#### Items

| Field | Required | What it is |
|---|---|---|
| `description` | yes | Line text, up to 1,000 characters. |
| `price` | yes | Unit price before tax. Not negative. |
| `quantity` | no | Above zero, up to 1,000,000, up to 3 decimals. Default 1. |
| `unit` | no | Text after the quantity, such as `ساعة`. Up to 100 characters. |
| `discount` | no | An amount (not a percentage) taken off the line, from 0 to the line amount. |
| `taxRate` | no | Percentage from 0 to 100, up to 2 decimals. Replaces the invoice `taxRate` for this line. |

Tax is computed and rounded on each line, then added up. Rounding is half away from zero.

All item descriptions and units together can have at most 50,000 characters. A full table of 1,000 lines then fits in PHP's default `memory_limit` of 128 MB.

#### Parties

`seller`, `buyer` and `issuer` are arrays. `name` is required. `address`, `taxNumber`, `registration` (commercial registration), `phone` and `email` are optional and are printed under the name. The certificate prints only the issuer's name.

#### Dates

A date is `"2026-12-10"`, `"2026-12-10 14:30"`, an ISO 8601 string such as `"2026-12-10T09:15:00+03:00"`, or a `DateTimeInterface`. A date or time that does not exist is an error. The Hijri date covers Hijri years 1300 to 1600.

### Quote

`ArabicPdf::quote($data, $options)` takes the invoice fields, with `validUntil` in place of `dueDate`. The `zatca` option is not allowed.

```php
$pdf = ArabicPdf::quote([
    'number'     => 'Q-2026-031',
    'date'       => '2026-12-10',
    'validUntil' => '2027-01-09',
    'currency'   => 'SAR',
    'taxRate'    => 15,
    'seller'     => ['name' => 'مكتب الإتقان للاستشارات'],
    'buyer'      => ['name' => 'شركة المدار القابضة'],
    'items'      => [['description' => 'دراسة جدوى لمشروع تجاري', 'price' => '9500.00']],
    'terms'      => 'الأسعار تشمل الزيارات الميدانية.',
], ['digits' => 'arabic', 'color' => '#7c2d12']);

file_put_contents('quote.pdf', $pdf);
```

![Arabic quotation with Arabic digits and a dark red theme, listing two services with 15% tax and the total in words](docs/quote.png)

### Receipt voucher

`ArabicPdf::receipt($data, $options)`

| Field | Required | What it is |
|---|---|---|
| `number` | yes | Receipt number. |
| `date` | yes | Date of payment. |
| `currency` | yes | A [currency](#currencies) code or a custom currency array. |
| `amount` | yes | The sum received. Above zero. |
| `issuer` | yes | A [party](#parties). |
| `receivedFrom` | yes | Name of the payer. |
| `for` | no | What the payment is for. Up to 1,000 characters. |
| `method` | no | `cash`, `cheque`, `transfer` or `card` (translated), or any other text (printed as given). |
| `chequeNumber`, `bank` | no | Printed when present. |
| `receivedBy` | no | Name under the receiver's signature line. |

```php
$pdf = ArabicPdf::receipt([
    'number'       => 'R-5521',
    'date'         => '2026-12-10',
    'currency'     => 'JOD',
    'amount'       => '1250.750',
    'issuer'       => ['name' => 'جمعية الأمل الخيرية', 'address' => 'الزرقاء، الأردن'],
    'receivedFrom' => 'السيد أحمد محمود العلي',
    'for'          => 'تبرع لمشروع كسوة الشتاء',
    'method'       => 'cheque',
    'chequeNumber' => '004512',
    'bank'         => 'البنك العربي',
    'receivedBy'   => 'سارة خالد',
], ['hijri' => true, 'color' => '#1d4ed8']);

file_put_contents('receipt.pdf', $pdf);
```

![Arabic receipt voucher for 1,250.750 Jordanian dinars with the amount in words, payment by cheque, and signature places for receiver and payer](docs/receipt.png)

### Certificate

`ArabicPdf::certificate($data, $options)` makes a landscape page.

| Field | Required | Limit | What it is |
|---|---|---|---|
| `recipient` | yes | 60 characters | Name of the person. |
| `title` | no | 45 characters | Heading. Default "شهادة" (certificate). |
| `body` | no | 350 characters, 5 lines | Text under the name. |
| `date` | no | | Printed under the text. |
| `number` | no | 40 characters | Printed next to the date. |
| `issuer` | no | name of 80 characters | A [party](#parties). Only the name is printed. |
| `signatures` | no | 3 entries | Each is `['name' => ..., 'role' => ...]`. `name` is required, up to 30 characters. `role` takes up to 40. |

A certificate is always one page. When the text is long or the paper is A5, the whole design is drawn smaller until it fits, so open the PDF to check that it is still comfortable to read. The `title` option has the same 45-character limit as the `title` field.

```php
$pdf = ArabicPdf::certificate([
    'title'      => 'شهادة إتمام دورة',
    'recipient'  => 'ليلى عبد الرحمن',
    'body'       => 'تقديراً لإتمامها دورة تطوير تطبيقات الويب بنجاح.',
    'date'       => '2026-12-10',
    'number'     => 'CERT-2026-118',
    'issuer'     => ['name' => 'أكاديمية المستقبل للتدريب'],
    'signatures' => [
        ['name' => 'د. سامي الحسن', 'role' => 'مدير الأكاديمية'],
        ['name' => 'م. هالة يوسف', 'role' => 'المدربة'],
    ],
], ['qr' => 'https://example.com/verify/CERT-2026-118', 'color' => '#7a5c12']);

file_put_contents('certificate.pdf', $pdf);
```

![Landscape Arabic course completion certificate with a double gold border, the recipient's name, two signature lines and a verification QR code](docs/certificate.png)

### Options

| Option | Values | Default | What it does |
|---|---|---|---|
| `lang` | `ar`, `en`, `both` | `ar` | Language of the fixed labels. `ar` and `both` are right-to-left, `en` is left-to-right. The amount in words is always Arabic. |
| `digits` | `latin`, `arabic` | `latin` | Digits of amounts, quantities, dates and page numbers. Your own text is not changed. |
| `color` | `#rrggbb` | `#0f5e59` | Theme colour. |
| `logo` | path to a readable PNG, JPG, GIF or SVG image | none | Logo above the issuer. |
| `qr` | text, up to 2000 bytes | none | Adds a QR code with this text. No line breaks, tabs, repeated spaces or outer spaces. |
| `zatca` | `true`, `false` | `false` | Adds the [ZATCA QR](#zatca-qr). Invoices only. Cannot be used with `qr`. |
| `hijri` | `true`, `false` | `false` | Adds the Hijri date under `date`. |
| `title` | text, up to 500 characters | by document type | Replaces the heading. On a certificate, the `title` data field wins. |
| `footer` | text, up to 2,000 characters | none | Footer text next to the page number. Certificates have no footer. [`fromHtml()`](#your-own-html) prints the text without a page number. |
| `format` | `A4`, `A5`, `Letter` | `A4` | Paper size. |
| `timeZone` | an IANA name or a `DateTimeZone` | PHP default time zone | Time zone used to read and print dates. |
| `dateFormat` | a PHP date format | `d/m/Y` | How dates are printed. |
| `font` | `['dir' => ..., 'regular' => ..., 'bold' => ...]` | Tajawal | Your own TTF font. `regular` and `bold` are file names inside `dir`. `bold` defaults to `regular`. |
| `tempDir` | folder path | `arabic-pdf-kit-<id>` in the system temp folder | Where mPDF writes its cache. Must be writable. |

In the default folder name, `<id>` stands for the system account, so each account gets its own folder. On some hosts all sites run as one system user, and then they would share that folder. mPDF trusts the font cache it finds there. On shared hosting, set `tempDir` to a folder inside your own account. This also helps when the system temp folder is closed to your script.

An unknown option name is an error, so a typo does not pass silently:

```php
try {
    ArabicPdf::invoice([], ['colour' => '#000000']);
} catch (InvalidArgumentException $e) {
    echo $e->getMessage();
}
```

```text
Unknown option: colour. Known options: lang, digits, color, logo, font, tempDir, qr, zatca, hijri, title, format, timeZone, dateFormat, footer
```

Unknown data fields are errors too, in the document, in items, in parties and in signatures:

```php
try {
    ArabicPdf::totals(['currency' => 'SAR', 'items' => [['description' => 'x', 'qty' => 2, 'price' => '10']]]);
} catch (InvalidArgumentException $e) {
    echo $e->getMessage();
}
```

```text
Unknown field in items[1]: qty. Known fields: description, quantity, price, discount, taxRate, unit
```

Any other text field can have up to 500 characters. Longer text is an error rather than a slow render: mPDF needs more time and memory than the text grows, and running out of memory stops PHP with an error that cannot be caught.

Missing fields, values of the wrong type and impossible dates also throw `InvalidArgumentException`. A `tempDir` that cannot be used throws `RuntimeException`.

### Amounts

Pass money as strings, such as `'15.500'`. Strings are exact.

- More decimals than the currency has is an error. Nothing is rounded away.
- Floats are accepted and are rounded to the currency's decimals.
- Use a point for decimals. A comma is accepted only between groups of three digits: `'1,500'` is one thousand five hundred, and `'12,50'` is an error.
- Arabic digits and separators are accepted.
- The largest amount is 999,999,999,999. This applies to prices, line amounts and totals.

```php
try {
    ArabicPdf::totals(['currency' => 'SAR', 'items' => [['description' => 'x', 'price' => '1.005']]]);
} catch (InvalidArgumentException $e) {
    echo $e->getMessage();
}
```

```text
items[1].price "1.005" has more than 2 decimal places
```

### Totals without a PDF

`ArabicPdf::totals($data)` returns the computed totals of an invoice as decimal strings. Pass `'quote'` as the second argument for a quote. It needs only `currency`, `items` and, if you use it, `taxRate`.

```php
$totals = ArabicPdf::totals([
    'currency' => 'JOD',
    'taxRate'  => 16,
    'items'    => [
        ['description' => 'تصميم موقع', 'price' => '850.000'],
        ['description' => 'دعم فني', 'quantity' => '12.5', 'price' => '15.000', 'discount' => '7.500'],
    ],
]);

echo json_encode($totals, JSON_PRETTY_PRINT);
```

```json
{
    "currency": "JOD",
    "subtotal": "1037.500",
    "discount": "7.500",
    "net": "1030.000",
    "tax": "164.800",
    "total": "1194.800",
    "taxByRate": {
        "16": "164.800"
    }
}
```

### Currencies

| Code | Currency | Decimals |
|---|---|---|
| `JOD` | دينار أردني | 3 |
| `KWD` | دينار كويتي | 3 |
| `BHD` | دينار بحريني | 3 |
| `OMR` | ريال عماني | 3 |
| `SAR` | ريال سعودي | 2 |
| `QAR` | ريال قطري | 2 |
| `AED` | درهم إماراتي | 2 |
| `SYP` | ليرة سورية | 2 |
| `LBP` | ليرة لبنانية | 2 |
| `USD` | دولار أمريكي | 2 |

For any other currency, pass an array. `code`, `name`, `decimals` (0 to 3), `unit` and `subunit` are all required. `unit` and `subunit` each need four forms: `singular`, `dual`, `plural` and `accusative`. `gender` is `m` or `f`, and the default is `m`.

```php
$egp = [
    'code'     => 'EGP',
    'name'     => 'جنيه مصري',
    'decimals' => 2,
    'unit'     => ['singular' => 'جنيه', 'dual' => 'جنيهان', 'plural' => 'جنيهات', 'accusative' => 'جنيهاً', 'gender' => 'm'],
    'subunit'  => ['singular' => 'قرش', 'dual' => 'قرشان', 'plural' => 'قروش', 'accusative' => 'قرشاً', 'gender' => 'm'],
];

$pdf = ArabicPdf::invoice([
    'number'   => 'INV-7',
    'date'     => '2026-12-10',
    'currency' => $egp,
    'seller'   => ['name' => 'متجر النيل'],
    'items'    => [['description' => 'كتاب', 'quantity' => 3, 'price' => '120.50']],
]);

file_put_contents('invoice-egp.pdf', $pdf);
```

### ZATCA QR

This covers one thing: the five-field QR code of the Saudi simplified tax invoice (tags 1 to 5, from the ZATCA Security Features Implementation Standards v1.1, section 4.1).

**It is not a ZATCA-compliant e-invoicing solution.** It creates no XML, does not sign anything, has no hash or signature tags 6 to 9, and sends nothing to ZATCA.

With `'zatca' => true`, the invoice gets the heading "فاتورة ضريبية مبسطة" (simplified tax invoice) and the QR code. It needs `currency` `SAR` with 2 decimals, `seller.taxNumber`, and a `date` with a time.

```php
$pdf = ArabicPdf::invoice([
    'number'   => 'SIM-000981',
    'date'     => '2026-12-10T09:15:00+03:00',
    'currency' => 'SAR',
    'taxRate'  => 15,
    'seller'   => ['name' => 'مؤسسة الواحة للتجارة', 'taxNumber' => '310122393500003'],
    'items'    => [['description' => 'قهوة عربية 500 غرام', 'quantity' => 2, 'price' => '45.00']],
], ['zatca' => true, 'lang' => 'both', 'timeZone' => 'Asia/Riyadh']);

file_put_contents('invoice-zatca.pdf', $pdf);
```

![Simplified tax invoice in Arabic and English with two items, 15% VAT, a total of 172.50 Saudi riyals and a ZATCA QR code](docs/invoice-zatca.png)

A `date` string without a time is an error. The QR time is written in UTC. A time without an offset is read in `timeZone`.

You can also build the QR text yourself with `Zatca::qr($sellerName, $vatNumber, $timestamp, $totalWithVat, $vatTotal)`, and read it back with `Zatca::decode()`:

```php
use ArabicPdfKit\Zatca;

$qr = Zatca::qr('مؤسسة الواحة للتجارة', '310122393500003', '2026-12-10T09:15:00+03:00', '172.50', '22.50');

echo $qr, "\n";
print_r(Zatca::decode($qr));
```

```text
ASbZhdik2LPYs9ipINin2YTZiNin2K3YqSDZhNmE2KrYrNin2LHYqQIPMzEwMTIyMzkzNTAwMDAzAxkyMDI2LTEyLTEwVDA5OjE1OjAwKzAzOjAwBAYxNzIuNTAFBTIyLjUw
Array
(
    [1] => مؤسسة الواحة للتجارة
    [2] => 310122393500003
    [3] => 2026-12-10T09:15:00+03:00
    [4] => 172.50
    [5] => 22.50
)
```

The VAT number must be 15 digits that start and end with 3. The Base64 text can be at most 700 characters.

### Your own HTML

`ArabicPdf::fromHtml($html, $options, $orientation)` renders your HTML with the same font and direction. `$orientation` is `P` (default) or `L`.

It accepts only the `lang`, `digits`, `format`, `font`, `tempDir`, `title` and `footer` options. Any other option is an error. `title` is the PDF document title, and a `<title>` tag in your HTML wins over it. `footer` is printed on every page.

The HTML is used as given. Escape user text with `Html::e()`, which also keeps Latin words and numbers in the right order.

```php
use ArabicPdfKit\Html;

$name = 'سارة <Sales>';

$pdf = ArabicPdf::fromHtml(
    '<h1>تقرير شهري</h1><p>' . Html::e($name) . '</p>',
    ['format' => 'A5', 'title' => 'تقرير شهري', 'footer' => 'قسم المبيعات'],
    'L'
);

file_put_contents('report.pdf', $pdf);
```

To start from a template, `ArabicPdf::html($type, $data, $options)` returns its HTML. `$type` is `invoice`, `quote`, `receipt` or `certificate`. `fromHtml()` does not add the template's page-number footer, and you set the orientation yourself (`L` for a certificate).

## Known limits

- The bundled font has no Saudi riyal sign ﷼ (U+FDFC). Write the currency name.
- Copy and search of Arabic text were tested with the bundled Tajawal font, not with a custom `font`. Some fonts draw letter pairs that cannot be copied from the PDF.
- The PDFs are not PDF/A.
- Quantities have up to 3 decimals.
- One currency per document.

## Development

```bash
git clone https://github.com/malik7mb7/arabic-pdf-kit.git
cd arabic-pdf-kit
composer install
composer test
php examples/build.php
```

`php examples/build.php` writes a sample of every template to `out/`. See [CONTRIBUTING.md](CONTRIBUTING.md), [CHANGELOG.md](CHANGELOG.md) and, for security problems, [SECURITY.md](SECURITY.md).

## Credits

The amount in words, Hijri date and Arabic digit code comes from [arabic-kit](https://github.com/malik7mb7/arabic-kit) v0.1.2, by the same author. The copy is in [src/ArabicKit](src/ArabicKit/README.md).

## License

The code of arabic-pdf-kit is MIT. See [LICENSE](LICENSE).

The parts it uses have their own licenses:

| Part | License |
|---|---|
| mPDF (`mpdf/mpdf` 8.3.x) | GPL-2.0-only |
| `mpdf/qrcode` | LGPL |
| Tajawal font, bundled in [fonts/](fonts/README.md) | [SIL Open Font License 1.1](fonts/tajawal/OFL.txt) |

If you distribute an application bundled with mPDF, GPL terms apply to that distribution. Running it on your own server is not distribution. This is a summary, not legal advice.

Made by [malik7mb7](https://malik7mb7.com/en/).
