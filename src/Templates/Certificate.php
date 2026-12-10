<?php

declare(strict_types=1);

namespace ArabicPdfKit\Templates;

use ArabicPdfKit\Html;
use ArabicPdfKit\Input;
use ArabicPdfKit\Labels;
use ArabicPdfKit\Options;

/** Certificate on a landscape page: a title, the recipient's name, a short text, signatures and an optional verification QR. */
final class Certificate extends Template
{
    /** @param array<string, mixed> $data */
    public function __construct(array $data, Options $o)
    {
        parent::__construct($data, $o);
        if ($o->zatca) {
            throw new \InvalidArgumentException('The zatca option is for invoices only');
        }
        Input::keys($data, ['title', 'recipient', 'body', 'date', 'number', 'issuer', 'signatures'], 'the document');
        // A certificate is one page of short fields; longer text would have to be drawn too small to read.
        foreach (['title' => 45, 'recipient' => 60, 'body' => 350, 'number' => 40] as $key => $max) {
            if (mb_strlen($this->str($key)) > $max) {
                throw new \InvalidArgumentException("\"$key\" can have at most $max characters on a certificate");
            }
        }
        if (mb_strlen($o->title ?? '') > 45) {
            throw new \InvalidArgumentException('"title" can have at most 45 characters on a certificate');
        }
        if (substr_count($this->str('body'), "\n") > 4) {
            throw new \InvalidArgumentException('"body" can have at most 5 lines on a certificate');
        }
        foreach ($this->signatures() as $s) {
            if (mb_strlen($s['name']) > 30 || mb_strlen($s['role']) > 40) {
                throw new \InvalidArgumentException('A signature name can have at most 30 characters and a role 40');
            }
        }
        if (mb_strlen($this->str('name', false, $this->party('issuer', false))) > 80) {
            throw new \InvalidArgumentException('"issuer.name" can have at most 80 characters on a certificate');
        }
    }

    public function orientation(): string
    {
        return 'L';
    }

    public function title(): string
    {
        $t = $this->str('title');
        return ($t !== '' ? $t : $this->titleText('certificate')) . ' - ' . $this->str('recipient', true);
    }

    public function footer(): string
    {
        return '';
    }

    /** @return list<array{name: string, role: string}> */
    private function signatures(): array
    {
        $list = $this->data['signatures'] ?? [];
        if (!is_array($list) || !array_is_list($list) || count($list) > 3) {
            throw new \InvalidArgumentException('"signatures" must be a list of up to 3 entries');
        }
        $out = [];
        foreach ($list as $i => $s) {
            $at = 'signatures[' . ($i + 1) . ']';
            if (!is_array($s) || Input::text($s['name'] ?? null, "$at.name") === '') {
                throw new \InvalidArgumentException("$at.name is required");
            }
            Input::keys($s, ['name', 'role'], $at);
            $out[] = ['name' => Input::text($s['name'], "$at.name"), 'role' => Input::text($s['role'] ?? null, "$at.role")];
        }
        return $out;
    }

    public function html(): string
    {
        $c = $this->o->color;
        $issuer = $this->party('issuer', false);
        $recipient = $this->str('recipient', true);

        $title = $this->str('title');
        if ($title === '' && $this->o->title !== null) {
            $title = $this->o->title;
        }
        if ($title !== '') {
            $titleHtml = '<div style="font-size: 30pt; font-weight: bold; color: ' . $c . ';">' . Html::e($title) . '</div>';
        } else {
            [$ar, $en] = Labels::ALL['certificate'];
            $titleHtml = '<div style="font-size: 30pt; font-weight: bold; color: ' . $c . ';">' . Html::e($this->o->lang === 'en' ? $en : $ar) . '</div>'
                . ($this->o->lang === 'both' ? '<div style="font-size: 14pt; color: ' . $c . ';">' . Html::e($en) . '</div>' : '');
        }

        $body = '<div style="border: 1.2mm solid ' . $c . '; padding: 2mm;"><div style="border: 0.3mm solid ' . $c . '; padding: 10mm 14mm; text-align: center;">';
        $body .= $this->logo() !== '' ? '<div>' . $this->logo() . '</div>' : '';
        if ($issuer) {
            $body .= '<div class="brand" style="margin-top: 2mm;">' . Html::e($this->str('name', true, $issuer)) . '</div>';
        }
        $body .= '<div style="margin-top: 6mm;">' . $titleHtml . '</div>';
        $body .= '<div class="muted" style="margin-top: 6mm; font-size: 12pt;">' . Labels::get('presentedTo', $this->o->lang) . '</div>';
        $body .= '<div style="margin-top: 3mm; font-size: 24pt; font-weight: bold;">' . Html::e($recipient) . '</div>';
        if (($text = $this->str('body')) !== '') {
            $body .= '<div style="margin-top: 5mm; font-size: 12.5pt; line-height: 1.7;">' . Html::e($text) . '</div>';
        }
        $date = $this->date('date');
        $meta = [];
        if ($date !== null) {
            $meta[] = $this->inline('date') . ': ' . $this->formatDate($date);
            if ($this->o->hijri) {
                $meta[] = $this->inline('hijriDate') . ': ' . $this->hijri($date);
            }
        }
        if (($num = $this->str('number')) !== '') {
            $meta[] = $this->inline('number') . ': ' . Html::e($num);
        }
        if ($meta) {
            $body .= '<div class="muted" style="margin-top: 5mm;">' . implode(' &nbsp; | &nbsp; ', $meta) . '</div>';
        }

        $sigs = $this->signatures();
        $cells = '';
        foreach ($sigs as $s) {
            $cells .= '<td width="30%" class="center" style="padding: 0 6mm;"><table width="100%"><tr><td style="height: 14mm;"></td></tr>'
                . '<tr><td class="center" style="border-top: 0.3mm solid #9aa5b1; padding-top: 2.5mm;"><b>' . Html::e($s['name']) . '</b>'
                . ($s['role'] !== '' ? '<br><span class="muted small">' . Html::e($s['role']) . '</span>' : '') . '</td></tr></table></td>';
        }
        $qr = $this->o->qr !== null ? '<td width="30mm" class="center" style="vertical-align: bottom;">' . $this->qr($this->o->qr, 0.7) . '</td>' : '';
        if ($cells !== '' || $qr !== '') {
            $body .= '<table width="100%" style="margin-top: 6mm;"><tr>' . $cells . $qr . '</tr></table>';
        }
        $body .= '</div></div>';
        return $this->document($body);
    }
}
