<?php

declare(strict_types=1);

namespace ArabicPdfKit;

/** Checked document options. Unknown keys are an error, so a typo never passes silently. */
final class Options
{
    private const KNOWN = ['lang', 'digits', 'color', 'logo', 'font', 'tempDir', 'qr', 'zatca', 'hijri', 'title', 'format', 'timeZone', 'dateFormat', 'footer'];

    public readonly string $lang;
    public readonly string $digits;
    public readonly string $color;
    public readonly ?string $logo;
    /** @var array{dir: string, regular: string, bold: string}|null */
    public readonly ?array $font;
    public readonly string $tempDir;
    /** True when the caller chose tempDir; the default folder gets extra ownership checks. */
    public readonly bool $ownTempDir;
    public readonly ?string $qr;
    public readonly bool $zatca;
    public readonly bool $hijri;
    public readonly ?string $title;
    public readonly string $format;
    public readonly \DateTimeZone $timeZone;
    public readonly string $dateFormat;
    public readonly ?string $footer;

    /** @param array<string, mixed> $o */
    public function __construct(array $o = [])
    {
        $unknown = array_diff(array_keys($o), self::KNOWN);
        if ($unknown) {
            throw new \InvalidArgumentException('Unknown option: ' . implode(', ', $unknown) . '. Known options: ' . implode(', ', self::KNOWN));
        }
        $this->lang = self::oneOf($o, 'lang', ['ar', 'en', 'both'], 'ar');
        $this->digits = self::oneOf($o, 'digits', ['latin', 'arabic'], 'latin');

        $color = $o['color'] ?? '#0f5e59';
        if (!is_string($color) || !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            throw new \InvalidArgumentException('color must look like "#0f5e59"');
        }
        $this->color = strtolower($color);

        $logo = $o['logo'] ?? null;
        if ($logo !== null) {
            if (!is_string($logo) || !is_file($logo) || !is_readable($logo)) {
                throw new \InvalidArgumentException('logo must be the path of a readable image file');
            }
            $ext = strtolower(pathinfo($logo, PATHINFO_EXTENSION));
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'svg'], true)) {
                throw new \InvalidArgumentException('logo must be a PNG, JPG, GIF or SVG file');
            }
            $ok = $ext === 'svg' ? str_contains((string) file_get_contents($logo), '<svg') : @getimagesize($logo) !== false;
            if (!$ok) {
                throw new \InvalidArgumentException('logo is not a readable image');
            }
        }
        $this->logo = $logo;

        $font = $o['font'] ?? null;
        if ($font !== null) {
            if (!is_array($font) || !isset($font['dir'], $font['regular']) || !is_string($font['dir']) || !is_dir($font['dir'])) {
                throw new \InvalidArgumentException('font must be ["dir" => folder, "regular" => "File.ttf", "bold" => "File-Bold.ttf"]');
            }
            $font['bold'] ??= $font['regular'];
            foreach (['regular', 'bold'] as $k) {
                if (!is_string($font[$k]) || basename($font[$k]) !== $font[$k] || !is_file($font['dir'] . '/' . $font[$k])) {
                    throw new \InvalidArgumentException("font $k must be a file name inside the font dir");
                }
            }
            $font = ['dir' => (string) $font['dir'], 'regular' => $font['regular'], 'bold' => $font['bold']];
        }
        $this->font = $font;

        $this->ownTempDir = isset($o['tempDir']);
        // One folder per system account, because mPDF trusts the font cache it finds here.
        $account = function_exists('posix_geteuid') ? (string) posix_geteuid() : substr(hash('sha256', get_current_user()), 0, 10);
        $tempDir = $o['tempDir'] ?? sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'arabic-pdf-kit-' . $account;
        if (!is_string($tempDir) || $tempDir === '') {
            throw new \InvalidArgumentException('tempDir must be a folder path');
        }
        $this->tempDir = $tempDir;

        $qr = $o['qr'] ?? null;
        if ($qr !== null && (!is_string($qr) || $qr === '' || strlen($qr) > 2000)) {
            throw new \InvalidArgumentException('qr must be a non-empty string of at most 2000 bytes');
        }
        // mPDF reads the code from an HTML attribute and collapses white space, which would change it.
        if ($qr !== null && preg_match('/[\x00-\x1F\x7F]|  |^ | $/', $qr)) {
            throw new \InvalidArgumentException('qr cannot contain line breaks, tabs, repeated spaces or outer spaces');
        }
        $this->qr = $qr;
        $this->zatca = self::bool($o, 'zatca', false);
        if ($this->zatca && $this->qr !== null) {
            throw new \InvalidArgumentException('Use either qr or zatca, not both');
        }
        $this->hijri = self::bool($o, 'hijri', false);

        $title = $o['title'] ?? null;
        if ($title !== null && (!is_string($title) || trim($title) === '')) {
            throw new \InvalidArgumentException('title must be a non-empty string');
        }
        if ($title !== null) {
            Input::text($title, 'title');
        }
        $this->title = $title;
        $this->format = self::oneOf($o, 'format', ['A4', 'A5', 'Letter'], 'A4');

        $tz = $o['timeZone'] ?? date_default_timezone_get();
        if (!is_string($tz) && !$tz instanceof \DateTimeZone) {
            throw new \InvalidArgumentException('timeZone must be a name such as "Asia/Amman"');
        }
        try {
            $this->timeZone = $tz instanceof \DateTimeZone ? $tz : new \DateTimeZone($tz);
        } catch (\Exception) {
            throw new \InvalidArgumentException("Unknown timeZone \"$tz\"");
        }
        $dateFormat = $o['dateFormat'] ?? 'd/m/Y';
        if (!is_string($dateFormat) || $dateFormat === '') {
            throw new \InvalidArgumentException('dateFormat must be a PHP date format like "d/m/Y"');
        }
        $this->dateFormat = $dateFormat;
        $footer = $o['footer'] ?? null;
        if ($footer !== null && !is_string($footer)) {
            throw new \InvalidArgumentException('footer must be a string');
        }
        if ($footer !== null) {
            // The footer is drawn on every page.
            Input::text($footer, 'footer', 2000);
        }
        $this->footer = $footer;
    }

    public function dir(): string
    {
        return $this->lang === 'en' ? 'ltr' : 'rtl';
    }

    /**
     * @param array<string, mixed> $o
     * @param list<string> $allowed
     */
    private static function oneOf(array $o, string $key, array $allowed, string $default): string
    {
        $v = $o[$key] ?? $default;
        if (!in_array($v, $allowed, true)) {
            throw new \InvalidArgumentException("$key must be one of: " . implode(', ', $allowed));
        }
        return $v;
    }

    /** @param array<string, mixed> $o */
    private static function bool(array $o, string $key, bool $default): bool
    {
        $v = $o[$key] ?? $default;
        if (!is_bool($v)) {
            throw new \InvalidArgumentException("$key must be true or false");
        }
        return $v;
    }
}
