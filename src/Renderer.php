<?php

declare(strict_types=1);

namespace ArabicPdfKit;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/** Turns template HTML into PDF bytes with mPDF, set up for Arabic shaping and right-to-left text. */
final class Renderer
{
    /** Folder of the bundled font (Tajawal, SIL Open Font License 1.1). */
    public static function fontDir(): string
    {
        return dirname(__DIR__) . '/fonts/tajawal';
    }

    public static function pdf(string $html, Options $o, string $orientation = 'P', string $footer = '', string $title = '', ?int &$pages = null): string
    {
        // A page without a footer does not need the room kept for one.
        $mpdf = self::mpdf($o, $orientation, $footer === '' ? 12 : 18);
        if ($title !== '') {
            $mpdf->SetTitle($title);
        }
        if ($footer !== '') {
            $mpdf->SetHTMLFooter($footer);
        }
        // mPDF parses the HTML with regular expressions; long documents need a higher PCRE limit.
        $limit = (int) ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', (string) max($limit, strlen($html) * 2));
        try {
            $mpdf->WriteHTML($html);
            // mPDF copies the <title> tag into the PDF metadata as it is, so "&amp;" would stay "&amp;".
            $mpdf->SetTitle(html_entity_decode((string) $mpdf->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $pages = $mpdf->page;
            return $mpdf->Output('', 'S');
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limit);
        }
    }

    /**
     * The mPDF family name of a font. mPDF caches font data in tempDir under this name, so it must
     * change with the font files: otherwise one font would be drawn with another font's tables.
     */
    private static function familyName(array $font): string
    {
        $key = '';
        foreach (['regular', 'bold'] as $style) {
            $path = $font['dir'] . '/' . $font[$style];
            $key .= $path . '|' . filesize($path) . '|' . filemtime($path) . '|';
        }
        return 'apk' . substr(hash('sha256', $key), 0, 12);
    }

    public static function mpdf(Options $o, string $orientation = 'P', int $marginBottom = 18): Mpdf
    {
        if (!is_dir($o->tempDir) && !@mkdir($o->tempDir, $o->ownTempDir ? 0775 : 0700, true) && !is_dir($o->tempDir)) {
            throw new \RuntimeException("Cannot create tempDir \"{$o->tempDir}\"; pass a writable folder in the tempDir option");
        }
        if (!is_writable($o->tempDir)) {
            throw new \RuntimeException("tempDir \"{$o->tempDir}\" is not writable; pass a writable folder in the tempDir option");
        }
        if (!$o->ownTempDir && function_exists('posix_geteuid') && (is_link($o->tempDir) || fileowner($o->tempDir) !== posix_geteuid())) {
            throw new \RuntimeException("The folder \"{$o->tempDir}\" belongs to another account; set the tempDir option to a folder of your own");
        }
        $font = $o->font ?? ['dir' => self::fontDir(), 'regular' => 'Tajawal-Regular.ttf', 'bold' => 'Tajawal-Bold.ttf'];
        $defaults = (new ConfigVariables())->getDefaults();
        $fonts = (new FontVariables())->getDefaults();
        $family = self::familyName($font);
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $o->format,
            'orientation' => $orientation,
            'tempDir' => $o->tempDir,
            'fontDir' => array_merge($defaults['fontDir'], [$font['dir']]),
            'fontdata' => $fonts['fontdata'] + [
                $family => [
                    'R' => $font['regular'],
                    'B' => $font['bold'],
                    // Full OpenType layout: Arabic joining, ligatures and mark positioning.
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'default_font' => $family,
            // Language-specific lookups make mPDF warn with many fonts; the default Arabic shaping is right.
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'defaultPageNumStyle' => $o->digits === 'arabic' ? 'arabic-indic' : '1',
            'margin_left' => 14,
            'margin_right' => 14,
            'margin_top' => 14,
            'margin_bottom' => $marginBottom,
            'margin_footer' => 8,
            // Grow the bottom margin for a long footer instead of printing it over the content.
            'setAutoBottomMargin' => 'stretch',
            // Keep the font size and wrap long words, instead of shrinking the whole table.
            'shrink_tables_to_fit' => 1,
        ]);
        $mpdf->SetDirectionality($o->dir());
        $mpdf->SetCreator('arabic-pdf-kit');
        return $mpdf;
    }
}
