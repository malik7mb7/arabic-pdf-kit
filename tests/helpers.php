<?php

// Reading Arabic back out of a PDF.
//
// A PDF stores glyphs in the order they are drawn (left to right), so Arabic comes out reversed and as
// "presentation forms": a different code point for the initial, middle, final and isolated shape of each
// letter. That makes it possible to check both things that break in a PDF: the order and the joining.

declare(strict_types=1);

/** The raw text of a PDF as smalot/pdfparser reads it: visual order, presentation forms. */
function rawText(string $pdf): string
{
    return (new \Smalot\PdfParser\Parser())->parseContent($pdf)->getText();
}

/**
 * Every separately drawn piece of text, one per line. rawText() can put the words of two table cells
 * next to each other without a space, which would look like one word to the joining check.
 */
function pieces(string $pdf): string
{
    $out = [];
    foreach ((new \Smalot\PdfParser\Parser())->parseContent($pdf)->getPages() as $page) {
        foreach ($page->getDataTm() as $item) {
            $out[] = $item[1];
        }
    }
    return implode("\n", $out);
}

/** Put visual-order lines back into reading order and fold presentation forms to plain letters. */
function logical(string $visual): string
{
    $lines = [];
    foreach (preg_split('/\R/u', $visual) as $line) {
        $line = implode('', array_reverse(mb_str_split($line)));
        // Latin words and digits were drawn left to right already, so the reversal has to be undone.
        // U+FB00-FB06 are Latin ligatures such as "fi".
        $ltr = 'A-Za-z0-9\x{0660}-\x{0669}\x{FB00}-\x{FB06}';
        $line = preg_replace_callback(
            "/[$ltr](?:[$ltr.,:\\/\\-+@_\\x{066B}\\x{066C} ]*[$ltr])?/u",
            static fn (array $m): string => implode('', array_reverse(mb_str_split($m[0]))),
            $line
        );
        // Fold forms and ligatures last, so a ligature such as lam-alef expands in reading order.
        $lines[] = preg_replace_callback(
            '/[\x{FB00}-\x{FDFF}\x{FE70}-\x{FEFC}]/u',
            static fn (array $m): string => \Normalizer::normalize($m[0], \Normalizer::FORM_KC),
            $line
        );
    }
    return implode("\n", $lines);
}

/** Letters that connect to the letter after them. */
const DUAL_JOINING = 'بتثجحخسشصضطظعغفقكلمنهىيئ';
/** Letters that connect to the letter before them (all dual-joining ones plus these). */
const RIGHT_JOINING = 'آأؤإاةدذرزو';

/**
 * Words in visual-order text whose letters are not shaped for their neighbours.
 *
 * @return list<string> one message per broken joint
 */
function joiningErrors(string $visual): array
{
    $errors = [];
    $mark = '\x{064B}-\x{065F}\x{0670}\x{FC5E}-\x{FC63}';
    preg_match_all('/[\x{0621}-\x{064A}\x{064B}-\x{065F}\x{0670}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}]+/u', $visual, $words);
    foreach ($words[0] as $word) {
        $glyphs = [];
        foreach (array_reverse(mb_str_split($word)) as $c) {
            $plain = \Normalizer::normalize($c, \Normalizer::FORM_KC);
            $letters = preg_replace('/[ \x{0640}' . $mark . ']/u', '', $plain);
            if ($letters === '' || preg_match('/^[' . $mark . ']$/u', $c)) {
                continue;
            }
            $name = (string) \IntlChar::charName($c);
            $form = match (true) {
                str_contains($name, 'INITIAL FORM') => 'initial',
                str_contains($name, 'MEDIAL FORM') => 'medial',
                str_contains($name, 'FINAL FORM') => 'final',
                default => 'isolated',
            };
            $glyphs[] = [$letters, $form];
        }
        for ($i = 0; $i + 1 < count($glyphs); $i++) {
            [$a, $aForm] = $glyphs[$i];
            [$b, $bForm] = $glyphs[$i + 1];
            $mustJoin = mb_strpos(DUAL_JOINING, mb_substr($a, -1)) !== false
                && mb_strpos(DUAL_JOINING . RIGHT_JOINING, mb_substr($b, 0, 1)) !== false;
            $aJoins = $aForm === 'initial' || $aForm === 'medial';
            $bJoins = $bForm === 'medial' || $bForm === 'final';
            if ($aJoins !== $mustJoin || $bJoins !== $mustJoin) {
                $errors[] = implode('', array_column($glyphs, 0)) . ": $a ($aForm) + $b ($bForm)";
            }
        }
    }
    return $errors;
}
