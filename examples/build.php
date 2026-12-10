<?php

// Build a PDF of every sample into out/ (or the folder given as the first argument).
// Usage: php examples/build.php [folder]

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use ArabicPdfKit\ArabicPdf;

$dir = $argv[1] ?? __DIR__ . '/../out';
if (!is_dir($dir)) {
    mkdir($dir, 0775, true);
}
foreach (require __DIR__ . '/samples.php' as $name => $sample) {
    $type = $sample['type'] ?? $name;
    $pdf = ArabicPdf::{$type}($sample['data'], $sample['options'] ?? []);
    file_put_contents("$dir/$name.pdf", $pdf);
    echo "$dir/$name.pdf (" . strlen($pdf) . " bytes)\n";
}
