<?php

// Test runner with no framework. Usage: composer install && php tests/run.php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/helpers.php';

use ArabicPdfKit\ArabicKit\Hijri;
use ArabicPdfKit\ArabicKit\Words;
use ArabicPdfKit\ArabicPdf;
use ArabicPdfKit\Html;
use ArabicPdfKit\Money;
use ArabicPdfKit\Zatca;

error_reporting(E_ALL);
// A PHP warning from any code path (ours or mPDF's) is a test failure.
set_error_handler(static function (int $no, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    throw new \ErrorException($message, 0, $no, $file, $line);
});

$tests = [];
function test(string $name, callable $fn): void
{
    global $tests;
    $tests[$name] = $fn;
}

function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new \RuntimeException(($what ? "$what: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function has(string $needle, string $haystack): void
{
    if (!str_contains($haystack, $needle)) {
        throw new \RuntimeException("missing \"$needle\" in:\n$haystack");
    }
}

function lacks(string $needle, string $haystack): void
{
    if (str_contains($haystack, $needle)) {
        throw new \RuntimeException("unexpected \"$needle\" in:\n$haystack");
    }
}

function throws(callable $fn, string $messagePart): void
{
    try {
        $fn();
    } catch (\InvalidArgumentException $e) {
        has($messagePart, $e->getMessage());
        return;
    }
    throw new \RuntimeException("expected an InvalidArgumentException with \"$messagePart\"");
}

$samples = require __DIR__ . '/../examples/samples.php';
$tmp = sys_get_temp_dir() . '/arabic-pdf-kit-tests-' . getmypid();

function sample(string $name, array $data = [], array $options = []): string
{
    global $samples, $tmp;
    $s = $samples[$name];
    $type = $s['type'] ?? $name;
    return ArabicPdf::{$type}(array_replace($s['data'], $data), array_replace($s['options'], ['tempDir' => $tmp, 'timeZone' => 'Asia/Amman'], $options));
}

function pageCount(string $pdf): int
{
    return count((new \Smalot\PdfParser\Parser())->parseContent($pdf)->getPages());
}

// ---- Money ----

test('money: exact minor units from strings, ints and floats', function () {
    same(15500, Money::toMinor('15.5', 3));
    same(15000, Money::toMinor(15, 3));
    same(30, Money::toMinor(0.1 + 0.2, 2));
    same(-750, Money::toMinor('-7.50', 2));
    same(1234500, Money::toMinor('١٬٢٣٤٫٥', 3));
    same(100000, Money::toMinor('1,000.00', 2));
});

test('money: more decimals than the currency has is an error, not a silent rounding', function () {
    throws(fn () => Money::toMinor('1.005', 2), 'more than 2 decimal places');
    throws(fn () => Money::toMinor('abc', 2), 'must be a number');
    throws(fn () => Money::toMinor('1e3', 2), 'must be a number');
    throws(fn () => Money::toMinor(NAN, 2), 'finite');
    throws(fn () => Money::toMinor('1000000000000', 2), 'too large');
    throws(fn () => Money::quantity(0), 'greater than zero');
    throws(fn () => Money::rate('-1'), 'cannot be negative');
    throws(fn () => Money::rate('101'), 'too large');
});

test('money: multiply and tax round half away from zero', function () {
    same(3, Money::multiply(5, 500));
    same(187500, Money::multiply(15000, 12500));
    same(1, Money::tax(5, 1000));
    same(0, Money::tax(4, 1000));
    same(-1, Money::tax(-5, 1000));
});

test('money: formatting with Latin and Arabic digits', function () {
    same('1,234,567.500', Money::format(1234567500, 3));
    same('0.05', Money::format(5, 2));
    same('-7.500', Money::format(-7500, 3));
    same('١٬٢٣٤٫٥٠', Money::format(123450, 2, 'arabic'));
    same('12.5', Money::trimmed(12500, 3));
    same('16', Money::trimmed(1600, 2));
});

test('money: custom currency is checked', function () {
    throws(fn () => Money::currency('XYZ'), 'Unknown currency');
    throws(fn () => Money::currency(['code' => 'EGP']), 'needs "name"');
    same(2, Money::currency('sar')['decimals']);
});

// ---- Copied arabic-kit code ----

test('arabic-kit copy: amounts in words and Hijri dates', function () {
    same('فقط ألف ومائتان وخمسون ديناراً وسبعمائة وخمسون فلساً لا غير', Words::amountToWords('1250.750', 'JOD', ['only' => true]));
    same('1 رجب 1448 هـ', Hijri::formatHijri('2026-12-10', ['digits' => 'latin']));
});

// ---- ZATCA ----

// A widely published example of the five-tag code (it appears in open-source ZATCA libraries), kept here
// as a fixed vector. The byte layout follows ZATCA's Security Features Implementation Standards 4.1.
const ZATCA_VECTOR = 'AQxCb2JzIFJlY29yZHMCDzMxMDEyMjM5MzUwMDAwMwMUMjAyMi0wNC0yNVQxNTozMDowMFoEBzEwMDAuMDAFBjE1MC4wMA==';

test('zatca: known example', function () {
    same(ZATCA_VECTOR, Zatca::qr('Bobs Records', '310122393500003', '2022-04-25T15:30:00Z', '1000.00', '150.00'));
    same(ZATCA_VECTOR, Zatca::qr('Bobs Records', '310122393500003', new \DateTimeImmutable('2022-04-25 18:30:00', new \DateTimeZone('Asia/Riyadh')), 1000, 150));
});

test('zatca: byte layout is tag, UTF-8 byte length, value', function () {
    same("\x01\x08\xd8\xb4\xd8\xb1\xd9\x83\xd8\xa9", Zatca::tlv([1 => 'شركة']));
    $fields = Zatca::decode(Zatca::qr('مؤسسة الواحة', '310122393500003', '2026-12-10T09:15:00+03:00', '172.5', '22.5'));
    same([1 => 'مؤسسة الواحة', 2 => '310122393500003', 3 => '2026-12-10T09:15:00+03:00', 4 => '172.50', 5 => '22.50'], $fields);
});

test('zatca: bad values are rejected', function () {
    $q = fn (array $change) => fn () => Zatca::qr(...array_replace(['A', '310122393500003', '2022-04-25T15:30:00Z', '1.00', '0.15'], $change));
    throws($q([0 => ' ']), 'seller name');
    throws($q([1 => '123']), 'VAT number');
    throws($q([2 => '25/04/2022']), 'ISO 8601');
    throws($q([3 => '-1']), 'negative');
    throws($q([0 => str_repeat('ش', 128)]), '1-255 bytes');
    throws(fn () => Zatca::decode('AQxC'), 'longer than the data');
});

// ---- HTML escaping ----

test('html: user text is escaped and Latin runs are isolated', function () {
    $out = Html::e("<b>x</b> & \"y\"\nسطر INV-1024");
    lacks('<b>', $out);
    has('&lt;<span dir="ltr">b</span>&gt;', $out);
    has('<br>', $out);
    has('<span dir="ltr">INV-1024</span>', $out);
    throws(fn () => Html::e("\xff"), 'UTF-8');
});

// ---- Options and data checks ----

test('options: unknown keys and bad values are errors', function () use ($samples) {
    $run = fn (array $o) => fn () => ArabicPdf::html('invoice', $samples['invoice']['data'], $o);
    throws($run(['colour' => '#000000']), 'Unknown option: colour');
    throws($run(['color' => 'red']), 'color must');
    throws($run(['lang' => 'fr']), 'lang must');
    throws($run(['logo' => 'missing.png']), 'logo');
    throws($run(['timeZone' => 'Mars/Base']), 'timeZone');
    throws($run(['hijri' => 'yes']), 'true or false');
    throws($run(['qr' => 'x', 'zatca' => true]), 'not both');
    throws($run(['font' => ['dir' => __DIR__, 'regular' => '../x.ttf']]), 'font');
});

test('data: missing or wrong fields are errors that name the field', function () use ($samples) {
    $d = $samples['invoice']['data'];
    $run = fn (array $change) => fn () => ArabicPdf::html('invoice', array_replace($d, $change));
    throws($run(['items' => []]), 'items');
    throws($run(['items' => [['price' => 1]]]), 'items[1].description');
    throws($run(['items' => [['description' => 'x']]]), 'items[1].price');
    throws($run(['items' => [['description' => 'x', 'price' => '1', 'discount' => '2']]]), 'discount');
    throws($run(['items' => [['description' => 'x', 'price' => '-1']]]), 'cannot be negative');
    throws($run(['seller' => null]), 'seller');
    throws($run(['number' => '']), 'number');
    throws($run(['date' => '2026-02-30']), 'no such date');
    throws($run(['date' => 'tomorrow']), 'must be a date');
    throws(fn () => ArabicPdf::html('letter', $d), 'type must be');
});

test('zatca option: needs SAR, a seller VAT number and an invoice', function () use ($samples) {
    $d = $samples['invoice-zatca']['data'];
    throws(fn () => sample('invoice-zatca', ['currency' => 'JOD']), 'SAR');
    throws(fn () => sample('invoice-zatca', ['seller' => ['name' => 'x']]), 'seller.taxNumber');
    throws(fn () => ArabicPdf::html('quote', $d, ['zatca' => true]), 'invoices only');
    throws(fn () => ArabicPdf::html('receipt', $samples['receipt']['data'], ['zatca' => true]), 'invoices only');
});

// ---- Totals ----

test('totals: discount, tax per rate and exact sums', function () use ($samples) {
    same([
        'currency' => 'JOD', 'subtotal' => '1157.500', 'discount' => '7.500', 'net' => '1150.000',
        'tax' => '184.000', 'total' => '1334.000', 'taxByRate' => ['16' => '184.000'],
    ], ArabicPdf::totals($samples['invoice']['data']));
    $t = ArabicPdf::totals(['currency' => 'SAR', 'taxRate' => 15, 'items' => [
        ['description' => 'a', 'price' => '0.10', 'quantity' => 3],
        ['description' => 'b', 'price' => '100', 'taxRate' => 0],
        ['description' => 'c', 'price' => '10', 'taxRate' => '7.5'],
    ]]);
    same('110.30', $t['net']);
    same(['7.5' => '0.75', '15' => '0.05'], $t['taxByRate']);
    same('111.10', $t['total']);
});

// ---- Rendered PDFs ----

$expected = [
    'invoice' => ['فاتورة ضريبية', 'شركة النخبة للحلول التقنية', 'مؤسسة الريادة للتجارة', 'تصميم موقع إلكتروني متجاوب',
        'استضافة سنوية Cloud Pro', 'فقط ألف وثلاثمائة وأربعة وثلاثون ديناراً لا غير', '1,334.000', 'INV-2026-0147', 'رجب 1448', '24/12/2026'],
    'invoice-zatca' => ['فاتورة ضريبية مبسطة', 'Simplified Tax Invoice', 'مؤسسة الواحة للتجارة', 'قهوة عربية 500 غرام', '172.50', '310122393500003'],
    'quote' => ['عرض سعر', 'شركة المدار القابضة', 'دراسة جدوى لمشروع تجاري', '١٥٬٧٥٥٫٠٠', '١٠/١٢/٢٠٢٦', '٠٩/٠١/٢٠٢٧'],
    'receipt' => ['سند قبض', 'جمعية الأمل الخيرية', 'السيد أحمد محمود العلي', 'فقط ألف ومائتان وخمسون ديناراً وسبعمائة وخمسون فلساً لا غير',
        'تبرع لمشروع كسوة الشتاء', 'البنك العربي', '1,250.750', '004512'],
    'certificate' => ['شهادة إتمام دورة', 'ليلى عبد الرحمن', 'أكاديمية المستقبل للتدريب', 'مدير الأكاديمية', 'CERT-2026-118'],
];

foreach ($expected as $name => $phrases) {
    test("pdf $name: one page, Arabic in reading order", function () use ($name, $phrases) {
        $pdf = sample($name);
        same('%PDF-', substr($pdf, 0, 5));
        same(1, pageCount($pdf));
        // Tashkeel is removed on both sides: its position relative to the letter varies between readers.
        $text = preg_replace('/[\x{064B}-\x{0652}\t ]+/u', '', logical(rawText($pdf)));
        foreach ($phrases as $p) {
            has(preg_replace('/[\x{064B}-\x{0652}\t ]+/u', '', $p), $text);
        }
    });
    test("pdf $name: letters are joined and no private-use codes", function () use ($name) {
        $pdf = sample($name);
        same([], joiningErrors(pieces($pdf)));
        $raw = rawText($pdf);
        same(0, preg_match('/[\x{E000}-\x{F8FF}\x{FFFD}]/u', $raw), 'unreadable characters');
    });
}

test('joining check: it does catch unshaped and reversed text', function () {
    if (joiningErrors('ةروتاف') === []) {
        throw new \RuntimeException('unshaped letters passed');
    }
    // "فاتورة" shaped but drawn left to right, as a library without bidi support does.
    if (joiningErrors("\u{FED3}\u{FE8E}\u{FE97}\u{FEEE}\u{FEAD}\u{FE93}") === []) {
        throw new \RuntimeException('reversed word passed');
    }
    same([], joiningErrors("\u{FE93}\u{FEAD}\u{FEEE}\u{FE97}\u{FE8E}\u{FED3}"));
});

test('joining check: it fails on a PDF made without Arabic shaping', function () use ($tmp) {
    $fonts = (new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'];
    $fonts['dejavusans']['useOTL'] = 0;
    $mpdf = new \Mpdf\Mpdf(['tempDir' => $tmp, 'default_font' => 'dejavusans', 'fontdata' => $fonts]);
    $mpdf->WriteHTML('<p>فاتورة ضريبية مبسطة</p>');
    if (joiningErrors(pieces($mpdf->Output('', 'S'))) === []) {
        throw new \RuntimeException('a PDF without shaping passed the check');
    }
});

test('font: every Arabic letter pair is joined and can be copied', function () use ($tmp) {
    $letters = mb_str_split('ابتثجحخدذرزسشصضطظعغفقكلمنهويةىئؤأإآء');
    $words = [];
    foreach ($letters as $a) {
        foreach ($letters as $b) {
            $words[] = "$a$b س$a$b";
        }
    }
    $pdf = ArabicPdf::fromHtml('<p>' . implode(' . ', $words) . '</p>', ['tempDir' => $tmp]);
    $raw = rawText($pdf);
    same(0, preg_match('/[\x{E000}-\x{F8FF}\x{FFFD}]/u', $raw), 'unreadable characters');
    same([], array_slice(joiningErrors(pieces($pdf)), 0, 5));
});

test('font: a custom font does not reuse the cache of the bundled one', function () use ($tmp) {
    sample('invoice');
    $dir = __DIR__ . '/../fonts/tajawal';
    $pdf = sample('invoice', [], ['font' => ['dir' => $dir, 'regular' => 'Tajawal-Bold.ttf']]);
    same([], joiningErrors(pieces($pdf)));
});

test('pdf: English invoice is left-to-right with English labels', function () {
    $pdf = sample('invoice', [], ['lang' => 'en', 'hijri' => false]);
    $text = logical(rawText($pdf));
    $raw = rawText($pdf);
    has('Tax Invoice', $raw);
    has('Amount in words', $raw);
    has('JOD', $raw);
    has('شركة النخبة', $text);
});

test('pdf: a long invoice runs to more pages with a page number on each', function () {
    $items = [];
    for ($i = 1; $i <= 80; $i++) {
        $items[] = ['description' => "صنف رقم $i", 'price' => '1.250', 'quantity' => 2];
    }
    $pdf = sample('invoice', ['items' => $items]);
    $pages = pageCount($pdf);
    if ($pages < 2) {
        throw new \RuntimeException("expected at least 2 pages, got $pages");
    }
    has("2 / $pages", rawText($pdf));
});

test('pdf: logo, notes with markup and A5 paper', function () use ($tmp) {
    $logo = "$tmp/logo.png";
    $img = imagecreatetruecolor(120, 40);
    imagefill($img, 0, 0, imagecolorallocate($img, 15, 94, 89));
    imagepng($img, $logo);
    $pdf = sample('invoice', ['notes' => '<img src="x.png"> & <script>'], ['logo' => $logo, 'format' => 'A5']);
    has('/Subtype /Image', $pdf);
    has('<script>', rawText($pdf));
});

test('pdf: title option replaces the heading', function () {
    has('فاتورة مبيعات', logical(rawText(sample('invoice', [], ['title' => 'فاتورة مبيعات']))));
});

test('fromHtml: your own page, portrait or landscape', function () use ($tmp) {
    $pdf = ArabicPdf::fromHtml('<h1>' . Html::e('تقرير شهري') . '</h1>', ['tempDir' => $tmp], 'L');
    has('تقرير شهري', logical(rawText($pdf)));
    throws(fn () => ArabicPdf::fromHtml('x', [], 'X'), 'orientation');
});

test('pdftotext agrees on reading order (needs pdftotext)', function () use ($tmp) {
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    exec("pdftotext -v 2>$null", $out, $code);
    if ($code === 127 || $code === 9009 || $code === 1) {
        return 'skipped';
    }
    $file = "$tmp/receipt.pdf";
    file_put_contents($file, sample('receipt'));
    $text = (string) shell_exec('pdftotext -enc UTF-8 ' . escapeshellarg($file) . ' -');
    $text = \Normalizer::normalize(preg_replace('/[\x{202A}-\x{202E}\x{200E}\x{200F}\x{064B}-\x{0652}]/u', '', $text), \Normalizer::FORM_KC);
    has('السيد أحمد محمود العلي', $text);
    has('جمعية', $text);
});

// ---- Input from customers ----

/** @param array<string, mixed> $change */
function invoiceHtml(array $change = [], array $options = [], string $name = 'invoice'): string
{
    global $samples;
    $s = $samples[$name];
    return ArabicPdf::html('invoice', array_replace($s['data'], $change), array_replace($s['options'], $options));
}

/** The page content of a PDF made by mPDF, uncompressed, to count what is drawn. */
function drawnRectangles(string $pdf): int
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
    $n = 0;
    foreach ($streams[1] as $stream) {
        $n += preg_match_all('/\sre(?=\s)/', (string) @gzuncompress($stream));
    }
    return $n;
}

/** @return list<array{x: float, y: float, text: string}> every drawn piece on one page */
function placed(string $pdf, int $page = 0): array
{
    $out = [];
    foreach ((new \Smalot\PdfParser\Parser())->parseContent($pdf)->getPages()[$page]->getDataTm() as $item) {
        $out[] = ['x' => (float) $item[0][4], 'y' => (float) $item[0][5], 'text' => $item[1]];
    }
    return $out;
}

test('input: wrong types and impossible dates are InvalidArgumentException', function () use ($samples) {
    $line = fn (array $item) => fn () => invoiceHtml(['items' => [$item + ['description' => 'x', 'price' => '1']]]);
    throws($line(['price' => ['1']]), 'items[1].price');
    throws($line(['price' => true]), 'items[1].price');
    throws($line(['quantity' => []]), 'items[1].quantity');
    throws($line(['taxRate' => []]), 'items[1].taxRate');
    throws($line(['description' => ['x']]), 'items[1].description');
    throws($line(['unit' => new \stdClass()]), 'items[1].unit');
    throws(fn () => invoiceHtml(['currency' => 5]), 'currency');
    throws(fn () => invoiceHtml(['notes' => ['x']]), 'notes');
    throws(fn () => invoiceHtml(['seller' => ['name' => ['x']]]), 'seller.name');
    foreach (['2026-12-10 25:00', '2026-12-10 10:61', '2026-12-10 24:00'] as $date) {
        throws(fn () => invoiceHtml(['date' => $date]), 'must be a date');
    }
    throws(fn () => ArabicPdf::html('receipt', ['amount' => [1]] + $samples['receipt']['data']), 'amount');
    throws(fn () => ArabicPdf::html('certificate', ['signatures' => [['name' => ['x']]]] + $samples['certificate']['data']), 'name');
    throws(fn () => invoiceHtml([], ['font' => ['dir' => ['x'], 'regular' => 'a.ttf']]), 'font');
});

test('input: a misspelled field is an error, not silently ignored', function () use ($samples) {
    throws(fn () => invoiceHtml(['taxrate' => 16]), 'Unknown field in the document: taxrate');
    throws(fn () => invoiceHtml(['items' => [['description' => 'x', 'price' => 1, 'qty' => 2]]]), 'Unknown field in items[1]: qty');
    throws(fn () => invoiceHtml(['seller' => ['name' => 'x', 'vat' => '1']]), 'vat');
    throws(fn () => ArabicPdf::html('quote', ['dueDate' => '2026-12-10'] + $samples['quote']['data']), 'dueDate');
    throws(fn () => ArabicPdf::html('receipt', ['total' => 1] + $samples['receipt']['data']), 'total');
});

test('money: a decimal comma is refused instead of multiplying the amount by 100', function () {
    throws(fn () => Money::toMinor('12,50', 2), 'use a point');
    throws(fn () => Money::toMinor('12,,5,0', 2), 'use a point');
    throws(fn () => Money::toMinor('١٢٬٥', 3), 'use a point');
    same(123456750, Money::toMinor('1,234,567.50', 2));
});

test('money: amounts too large to compute or to write in words are refused', function () {
    $inv = fn (array $item, int $rate = 0) => fn () => ArabicPdf::totals(['currency' => 'JOD', 'taxRate' => $rate, 'items' => [['description' => 'x'] + $item]]);
    throws($inv(['price' => '999999999999', 'quantity' => 10]), 'too large');
    throws($inv(['price' => '999999999999', 'quantity' => 1000000]), 'too large');
    throws($inv(['price' => '10000000', 'quantity' => 1000000]), 'too large');
    throws($inv(['price' => '999999999999'], 100), 'too large');
    throws($inv(['price' => '999999999999'], 16), 'too large');
    same('999999999999.000', $inv(['price' => '999999999999'])()['total']);
});

test('money: a custom currency needs all its noun forms', function () {
    $noun = ['singular' => 'ريال', 'dual' => 'ريالان', 'plural' => 'ريالات', 'accusative' => 'ريالاً'];
    $c = ['code' => 'XXX', 'name' => 'x', 'decimals' => 2, 'unit' => $noun, 'subunit' => $noun];
    same('m', Money::currency($c)['words']['unit']['gender']);
    throws(fn () => Money::currency(['unit' => []] + $c), 'unit.singular');
    throws(fn () => Money::currency(['subunit' => array_diff_key($noun, ['dual' => 1])] + $c), 'subunit.dual');
    throws(fn () => Money::currency(['unit' => $noun + ['gender' => 'x']] + $c), 'gender');
});

test('zatca: the QR on a real invoice carries that invoice', function () {
    has('type="QR"', $html = invoiceHtml([], [], 'invoice-zatca'));
    preg_match('/<barcode code="([^"]+)"/', $html, $m);
    $f = Zatca::decode($m[1]);
    same('مؤسسة الواحة للتجارة', $f[1]);
    same('310122393500003', $f[2]);
    same(['172.50', '22.50'], [$f[4], $f[5]]);
});

test('zatca: impossible timestamps, a date without time and odd currencies are refused', function () use ($samples) {
    throws(fn () => Zatca::qr('A', '310122393500003', '2022-99-99T99:99:99Z', '1.00', '0.15'), 'ISO 8601');
    throws(fn () => Zatca::qr('A', '310122393500003', '2026-02-30T10:00:00Z', '1.00', '0.15'), 'ISO 8601');
    throws(fn () => invoiceHtml(['date' => '2026-12-10'], [], 'invoice-zatca'), 'with a time');
    $noun = ['singular' => 'ريال', 'dual' => 'ريالان', 'plural' => 'ريالات', 'accusative' => 'ريالاً'];
    foreach ([0, 3] as $decimals) {
        $c = ['code' => 'SAR', 'name' => 'x', 'decimals' => $decimals, 'unit' => $noun, 'subunit' => $noun];
        throws(fn () => invoiceHtml(['currency' => $c, 'items' => [['description' => 'x', 'price' => '5']]], [], 'invoice-zatca'), '2 decimals');
    }
});

test('qr: it is drawn, and text that mPDF would alter is refused', function () {
    $without = drawnRectangles(sample('invoice', [], ['qr' => null]));
    if (drawnRectangles(sample('invoice', [], ['qr' => 'https://example.com/pay'])) < $without + 50) {
        throw new \RuntimeException('the QR code was not drawn');
    }
    foreach (["a\nb", "a\tb", 'a  b', ' a', 'a '] as $text) {
        throws(fn () => invoiceHtml([], ['qr' => $text]), 'qr cannot');
    }
});

test('options: a corrupt logo is refused', function () use ($tmp) {
    is_dir($tmp) || mkdir($tmp);
    file_put_contents("$tmp/bad.png", 'not an image');
    throws(fn () => invoiceHtml([], ['logo' => "$tmp/bad.png"]), 'readable image');
});

test('options: the default temp folder is private to one system account', function () {
    $o = new \ArabicPdfKit\Options([]);
    same(false, $o->ownTempDir);
    same(1, preg_match('/arabic-pdf-kit-[0-9a-f]+$/', $o->tempDir));
});

test('hijri: offset time zones work, and out-of-range years are InvalidArgumentException', function () {
    has('رجب', invoiceHtml(['date' => '2026-12-10'], ['timeZone' => '+03:00', 'hijri' => true]));
    throws(fn () => invoiceHtml(['date' => '1800-01-01'], ['hijri' => true]), 'Hijri');
});

test('fromHtml: footer is printed, unused options are errors', function () use ($tmp) {
    $pdf = ArabicPdf::fromHtml('<p>x</p>', ['tempDir' => $tmp, 'footer' => 'FOOTMARK']);
    has('FOOTMARK', rawText($pdf));
    throws(fn () => ArabicPdf::fromHtml('x', ['color' => '#000000']), 'color');
    throws(fn () => ArabicPdf::fromHtml('x', ['qr' => 'x']), 'qr');
});

test('layout: a very long word wraps instead of shrinking the table', function () {
    $pdf = sample('invoice', ['items' => [['description' => str_repeat('X', 150), 'price' => '1']], 'notes' => str_repeat('Y', 190)]);
    $raw = pieces($pdf);
    lacks(str_repeat('X', 100), $raw);
    lacks(str_repeat('Y', 150), $raw);
    has('XXXXXXXXXX', $raw);
});

test('layout: a long footer never covers the item rows', function () {
    $items = array_fill(0, 60, ['description' => 'ROWMARK', 'price' => '1']);
    $pdf = sample('invoice', ['items' => $items], ['footer' => str_repeat('FOOTMARK ', 200)]);
    for ($page = 0, $n = pageCount($pdf); $page < $n; $page++) {
        $rows = $footer = [];
        foreach (placed($pdf, $page) as $p) {
            str_contains($p['text'], 'ROWMARK') && $rows[] = $p['y'];
            str_contains($p['text'], 'FOOTMARK') && $footer[] = $p['y'];
        }
        if ($rows && $footer && min($rows) <= max($footer)) {
            throw new \RuntimeException('footer overlaps the rows on page ' . ($page + 1));
        }
    }
});

test('layout: large amounts are never split across lines', function () {
    $items = [['description' => 'تصميم موقع', 'price' => '12500000', 'quantity' => 3, 'discount' => '1500000']];
    foreach (['A4', 'A5'] as $format) {
        $text = pieces(sample('invoice', ['items' => $items], ['format' => $format]));
        foreach (['12,500,000.000', '1,500,000.000', '36,000,000.000'] as $amount) {
            has($amount, $text);
        }
    }
});

test('layout: English table runs left to right, Arabic right to left', function () {
    $x = function (string $pdf, string $needle): float {
        foreach (placed($pdf) as $p) {
            if (str_contains(preg_replace('/[\x{064B}-\x{0652}]/u', '', logical($p['text'])), $needle)) {
                return $p['x'];
            }
        }
        throw new \RuntimeException("no \"$needle\" on the page");
    };
    $en = sample('invoice', [], ['lang' => 'en']);
    $ar = sample('invoice', [], ['lang' => 'ar']);
    same(true, $x($en, 'Description') < $x($en, 'Amount'), 'English column order');
    same(true, $x($ar, 'البيان') > $x($ar, 'المبلغ'), 'Arabic column order');
});

test('certificate: text that would not fit one page is refused, the maximum fits', function () use ($samples) {
    $d = $samples['certificate']['data'];
    $run = fn (array $change) => fn () => ArabicPdf::html('certificate', $change + $d);
    throws($run(['body' => str_repeat('تقدير ', 60)]), '350 characters');
    throws($run(['body' => str_repeat("سطر\n", 6)]), '5 lines');
    throws($run(['recipient' => str_repeat('ا', 61)]), '60 characters');
    throws($run(['signatures' => [['name' => str_repeat('ا', 31)]]]), 'signature');
    $long = fn (int $n) => mb_substr(str_repeat('تقدير وإتمام ', 40), 0, $n);
    global $tmp;
    $img = imagecreatetruecolor(200, 200);
    imagepng($img, "$tmp/tall.png");
    same(1, pageCount(sample('certificate', [
        'title' => $long(45), 'recipient' => $long(60), 'body' => $long(346), 'number' => $long(40),
        'signatures' => array_fill(0, 3, ['name' => $long(30), 'role' => $long(40)]),
    ], ['lang' => 'both', 'logo' => "$tmp/tall.png", 'hijri' => true, 'qr' => 'https://example.com/verify/CERT-2026-118'])));
});

test('certificate: always one page, with line breaks, on A5 and Letter', function () {
    $body = str_repeat("سطر قصير\n", 4) . mb_substr(str_repeat('تقدير وإتمام ', 40), 0, 300);
    foreach (['A4', 'A5', 'Letter'] as $format) {
        same(1, pageCount(sample('certificate', [], ['format' => $format])), "$format sample");
        $pdf = sample('certificate', ['body' => $body], ['format' => $format]);
        same(1, pageCount($pdf), "$format long body");
        same([], joiningErrors(pieces($pdf)));
    }
    throws(fn () => sample('certificate', ['title' => ''], ['title' => str_repeat('ا', 46)]), '45 characters');
});

test('options: a time zone that is not text is refused', function () {
    throws(fn () => invoiceHtml([], ['timeZone' => ['x']]), 'timeZone');
});

test('renderer: long documents are not stopped by the PCRE limit', function () {
    $before = ini_get('pcre.backtrack_limit');
    ini_set('pcre.backtrack_limit', '5000');
    try {
        same('%PDF-', substr(sample('invoice'), 0, 5));
        same('5000', ini_get('pcre.backtrack_limit'));
    } finally {
        ini_set('pcre.backtrack_limit', $before);
    }
});

// ---- Second review ----

test('money: limits apply to the whole value, not only the part before the point', function () {
    throws(fn () => Money::rate('100.5'), 'too large');
    same(10000, Money::rate('100'));
    throws(fn () => Money::quantity('1000000.5'), 'too large');
    same(1_000_000_000, Money::quantity('1000000'));
    throws(fn () => Money::toMinor('999999999999.99', 2), 'too large');
    same(99_999_999_999_900, Money::toMinor('999999999999', 2));
    throws(fn () => ArabicPdf::totals(['currency' => 'SAR', 'items' => [['description' => 'x', 'price' => '1', 'taxRate' => '100.01']]]), 'too large');
});

test('dates: a local time skipped by a clock change is an error, as the README says', function () use ($samples) {
    $d = $samples['invoice']['data'];
    throws(fn () => ArabicPdf::html('invoice', ['date' => '2026-03-29 02:30'] + $d, ['timeZone' => 'Europe/Berlin']), 'no such time');
    throws(fn () => ArabicPdf::html('invoice', ['date' => '2026-03-29T02:30:15'] + $d, ['timeZone' => 'Europe/Berlin']), 'no such time');
    // The hour before and after the change, a time with an offset, and a plain date all still work.
    foreach (['2026-03-29 01:59', '2026-03-29 03:00', '2026-03-29T02:30:00+01:00', '2026-03-29', '2026-10-25 02:30'] as $date) {
        has('<html', ArabicPdf::html('invoice', ['date' => $date] + $d, ['timeZone' => 'Europe/Berlin']));
    }
});

test('pdf: the document title in the metadata is plain text, not HTML entities', function () use ($tmp) {
    $pdf = sample('invoice', ['number' => 'A&B <1> "x"']);
    same('فاتورة ضريبية A&B <1> "x"', (new \Smalot\PdfParser\Parser())->parseContent($pdf)->getDetails()['Title']);
    $own = ArabicPdf::fromHtml('<html><head><title>R&amp;D</title></head><body>x</body></html>', ['tempDir' => $tmp]);
    same('R&D', (new \Smalot\PdfParser\Parser())->parseContent($own)->getDetails()['Title']);
});

test('html: Latin-only text keeps its closing punctuation at the end in an Arabic document', function () {
    same('<span dir="ltr">Q&amp;A session!</span>', Html::e('Q&A session!'));
    same('<span dir="ltr">a<br>b</span>', Html::e("a\nb"));
    // Mixed text still gets one span per Latin run; Arabic digits alone get none.
    has('<span dir="ltr">INV-1024</span>', Html::e('سطر INV-1024'));
    lacks('dir="ltr"', Html::e('١٬٢٣٤'));
    $runs = [];
    foreach (placed(sample('invoice', ['items' => [['description' => 'Q&A session!', 'price' => '1'], ['description' => 'size "XL"', 'price' => '1']]])) as $p) {
        $runs[] = $p['text'];
    }
    $all = implode("\n", $runs);
    has('Q&A session!', $all);
    has('size "XL"', $all);
});

test('input: very long text is refused quickly instead of exhausting memory or time', function () use ($samples) {
    $d = $samples['invoice']['data'];
    $item = ['description' => 'x', 'price' => '1'];
    $start = microtime(true);
    throws(fn () => ArabicPdf::html('invoice', ['notes' => str_repeat('ملاحظة ', 1000)] + $d), '"notes" can have at most 5000 characters');
    throws(fn () => ArabicPdf::html('invoice', ['items' => [['description' => str_repeat('ب', 1001)] + $item]] + $d), 'items[1].description can have at most 1000');
    throws(fn () => ArabicPdf::html('invoice', ['items' => array_fill(0, 1000, ['description' => str_repeat('ب', 51)] + $item)] + $d), 'at most 50,000 characters');
    throws(fn () => ArabicPdf::html('invoice', ['seller' => ['name' => str_repeat('ب', 501)]] + $d), '"seller.name" can have at most 500');
    throws(fn () => ArabicPdf::html('invoice', $d, ['footer' => str_repeat('x', 2001)]), 'footer can have at most 2000');
    throws(fn () => ArabicPdf::html('invoice', $d, ['title' => str_repeat('x', 501)]), 'title can have at most 500');
    throws(fn () => ArabicPdf::html('receipt', ['for' => str_repeat('x', 1001)] + $samples['receipt']['data']), '"for" can have at most 1000');
    same(true, microtime(true) - $start < 5, 'refused quickly');
    // The largest notes and a full table of 1,000 lines still render.
    $items = array_fill(0, 1000, ['description' => str_repeat('ب', 50)] + $item);
    same('%PDF-', substr(sample('invoice', ['items' => $items, 'notes' => mb_substr(str_repeat('ملاحظة ', 800), 0, 5000)]), 0, 5));
});

test('pdf: page-number and date placeholders in user text are printed as typed', function () {
    $tokens = 'a {nb} b {nbpg} c {PAGENO} d {DATE Y} e {colsum}';
    $pdf = sample('invoice', [
        'number' => 'INV-{nb}',
        'seller' => ['name' => 'Seller {nbpg} Co'],
        'notes' => $tokens,
        'items' => [['description' => 'بند {nb} سطر {PAGENO}', 'quantity' => 1, 'price' => '1.000']],
    ], ['footer' => 'footer ' . $tokens, 'lang' => 'en']);
    $text = rawText($pdf);
    has('INV-{nb}', $text);
    has('Seller {nbpg} Co', $text);
    has($tokens, $text);
    has('footer ' . $tokens, $text);
    // In Arabic text the braces are mirrored when read back, so check the words.
    $arabic = logical(rawText(sample('invoice', ['notes' => 'ملاحظة {PAGENO} و{nb}'])));
    has('PAGENO', $arabic);
    has('nb', $arabic);
    // The real page footer still counts pages.
    has('1 / 1', $text);
});

test('arabic-kit copy: every file is arabic-kit v0.1.2 except the namespace line', function () {
    // sha256 of php/src/<name>.php at tag v0.1.2 of https://github.com/malik7mb7/arabic-kit
    $upstream = [
        'Text' => '5946900e94d02faaccde2905b8d1df7d05bcf5d2131b2759f7d6d2a74e167067',
        'Words' => 'dda3d0167b0826449206936d513dc121dc084029fd340c9b6103152dd5ac4c7d',
        'Currencies' => 'd4f33df21aa9b14305cefb62d368e0a54b369a79d2d5ddbf8ecb6b1ccbd86c19',
        'Hijri' => '082224d6fe49c7af448537ec32d02d21ccc6b5fa33024e13c3f13c088327b380',
    ];
    $files = array_map(static fn (string $f): string => basename($f, '.php'), glob(__DIR__ . '/../src/ArabicKit/*.php'));
    sort($files);
    $names = array_keys($upstream);
    sort($names);
    same($names, $files, 'vendored files');
    foreach ($upstream as $name => $hash) {
        // A checkout with Windows line endings or a byte order mark is not an edit.
        $text = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . "/../src/ArabicKit/$name.php"));
        $text = str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;
        same(1, substr_count($text, "namespace ArabicPdfKit\\ArabicKit;\n"), "$name.php namespace line");
        same($hash, hash('sha256', str_replace("namespace ArabicPdfKit\\ArabicKit;\n", "namespace ArabicKit;\n", $text)), "$name.php");
    }
    has('v0.1.2', (string) file_get_contents(__DIR__ . '/../src/ArabicKit/README.md'));
});

// ---- Run ----

$pass = $fail = $skipped = 0;
foreach ($tests as $name => $fn) {
    try {
        if ($fn() === 'skipped') {
            $skipped++;
            echo "SKIP $name\n";
        } else {
            $pass++;
        }
    } catch (\Throwable $e) {
        $fail++;
        echo "FAIL $name\n  " . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}

foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tmp, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
    $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
}
rmdir($tmp);

echo "$pass passed, $fail failed" . ($skipped ? ", $skipped skipped" : '') . "\n";
exit($fail ? 1 : 0);
