<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Onlyoffice;

use RuntimeException;
use ZipArchive;

/**
 * Briefkopf und Logo eines Absenderprofils (Plan 2c.7) in eine Word-Datei setzen.
 *
 * briefkopf(): Kopf- und Fußzeilen der Briefkopf-Datei (mit ihren Bildern) ersetzen die der Vorlage – auch
 * „Erste Seite anders“. Die neuen Teile heißen header9…/footer9…, damit DocxMerge ihre Platzhalter füllt.
 * logo(): {{absender.logo}} in Text, Kopf- und Fußzeilen wird zum eingebetteten Bild (höchstens 2 cm hoch, 6 cm breit);
 * ohne Logo verschwindet der Platzhalter.
 */
class DocxBriefkopf
{
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const R_NS = 'xmlns:r="' . self::REL . '"';
    private const CT = 'application/vnd.openxmlformats-officedocument.wordprocessingml.';
    private const LOGO = '{{absender.logo}}';
    private const EMU_CM = 360000;
    private const MIME = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif'];

    public function briefkopf(string $docx, string $kopf): string
    {
        $k = $this->lesen($kopf);
        $d = $this->lesen($docx);
        $kopfRels = $k['word/_rels/document.xml.rels'] ?? '';
        preg_match_all('#<w:(header|footer)Reference\b[^>]*w:type="(\w+)"[^>]*r:id="([^"]+)"[^>]*/>#', $k['word/document.xml'] ?? '', $verweise, PREG_SET_ORDER);

        if (!$verweise) {
            return $docx;
        }

        // alte Kopf-/Fußzeilen der Vorlage lösen
        $d['word/_rels/document.xml.rels'] = (string) preg_replace('#<Relationship\b[^>]*Type="[^"]*/(header|footer)"[^>]*/>#', '',
            $d['word/_rels/document.xml.rels'] ?? '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>');
        $neueVerweise = '';
        $n = 0;

        foreach ($verweise as [, $art, $typ, $rid]) {
            if (!preg_match('#<Relationship\b[^>]*Id="' . preg_quote($rid, '#') . '"[^>]*Target="([^"]+)"#', $kopfRels, $m)
                && !preg_match('#<Relationship\b[^>]*Target="([^"]+)"[^>]*Id="' . preg_quote($rid, '#') . '"#', $kopfRels, $m)) {
                continue;
            }

            $quelle = 'word/' . ltrim($m[1], '/');
            $n++;
            $name = $art . '9' . $n . '.xml';
            $d['word/' . $name] = $k[$quelle] ?? '';
            $relsQuelle = 'word/_rels/' . basename($quelle) . '.rels';

            if (isset($k[$relsQuelle])) {
                $d['word/_rels/' . $name . '.rels'] = (string) preg_replace_callback('#Target="([^"]+)"#', function (array $t) use ($k, &$d, $n) {
                    $ziel = 'word/' . ltrim($t[1], '/');

                    if (!isset($k[$ziel])) {
                        return $t[0];
                    }

                    $neu = 'media/briefkopf' . $n . '_' . basename($ziel);
                    $d['word/' . $neu] = $k[$ziel];

                    return 'Target="' . $neu . '"';
                }, $k[$relsQuelle]);
            }

            $neuRid = 'rIdBriefkopf' . $n;
            $d['word/_rels/document.xml.rels'] = str_replace('</Relationships>', '<Relationship Id="' . $neuRid . '" Type="' . self::REL . '/' . $art
                . '" Target="' . $name . '"/></Relationships>', $d['word/_rels/document.xml.rels']);
            $neueVerweise .= '<w:' . $art . 'Reference w:type="' . $typ . '" r:id="' . $neuRid . '"/>';
            $d['[Content_Types].xml'] = $this->override($d['[Content_Types].xml'], '/word/' . $name, self::CT . $art . '+xml');
        }

        $erste = str_contains($k['word/document.xml'] ?? '', '<w:titlePg');
        $dok = $this->mitR($d['word/document.xml']);
        $d['word/document.xml'] = (string) preg_replace_callback('#<w:sectPr\b([^>]*)>(.*?)</w:sectPr>#s', function (array $s) use ($neueVerweise, $erste) {
            $innen = (string) preg_replace('#<w:(header|footer)Reference\b[^>]*/>|<w:titlePg\b[^>]*/>#', '', $s[2]);

            if ($erste) {
                // Schema-Reihenfolge: titlePg vor textDirection, bidi, rtlGutter, docGrid, printerSettings
                $innen = preg_match('#<w:(textDirection|bidi|rtlGutter|docGrid|printerSettings)\b#', $innen)
                    ? (string) preg_replace('#<w:(textDirection|bidi|rtlGutter|docGrid|printerSettings)\b#', '<w:titlePg/>$0', $innen, 1)
                    : $innen . '<w:titlePg/>';
            }

            return '<w:sectPr' . $s[1] . '>' . $neueVerweise . $innen . '</w:sectPr>';
        }, $dok);

        foreach ($d as $pfad => $inhalt) {
            preg_match('#^word/media/.+\.(\w+)$#', $pfad, $e) && isset(self::MIME[strtolower($e[1])])
                && $d['[Content_Types].xml'] = $this->standard($d['[Content_Types].xml'], strtolower($e[1]));
        }

        return $this->schreiben($d);
    }

    public function logo(string $docx, ?string $bild, ?string $endung): string
    {
        $d = $this->lesen($docx);
        $endung = strtolower((string) $endung) === 'jpeg' ? 'jpg' : strtolower((string) $endung);
        $groesse = $bild !== null ? @getimagesizefromstring($bild) : false;
        $mitBild = $bild !== null && $groesse && isset(self::MIME[$endung]);
        $geaendert = false;

        if ($mitBild) {
            [$b, $h] = [$groesse[0] ?: 1, $groesse[1] ?: 1];
            $faktor = min(2 * self::EMU_CM / $h, 6 * self::EMU_CM / $b);
            [$cx, $cy] = [(int) round($b * $faktor), (int) round($h * $faktor)];
        }

        foreach (array_keys($d) as $pfad) {
            if (!preg_match('#^word/((document|header\d*|footer\d*)\.xml)$#', $pfad, $teil)) {
                continue;
            }

            // Platzhalter, den Word in Runs zerlegt hat, zusammenführen
            $xml = (string) preg_replace_callback('/\{(?:<[^>]+>)*\{((?:[^{}<]|<[^>]+>)*?)\}(?:<[^>]+>)*\}/u',
                fn ($m) => trim(strip_tags($m[1])) === 'absender.logo' ? self::LOGO : $m[0], $d[$pfad]);

            if (!str_contains($xml, self::LOGO)) {
                continue;
            }

            if (!$mitBild) {
                $d[$pfad] = str_replace(self::LOGO, '', $xml);
                $geaendert = true;
                continue;
            }

            $rels = 'word/_rels/' . $teil[1] . '.rels';
            $d[$rels] ??= '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>';
            $d[$rels] = str_replace('</Relationships>', '<Relationship Id="rIdLogo" Type="' . self::REL . '/image" Target="media/logo.' . $endung . '"/></Relationships>',
                (string) preg_replace('#<Relationship\b[^>]*Id="rIdLogo"[^>]*/>#', '', $d[$rels]));
            $zeichnung = '</w:t><w:drawing><wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0">'
                . '<wp:extent cx="' . $cx . '" cy="' . $cy . '"/><wp:docPr id="' . random_int(9000, 99999) . '" name="Logo"/>'
                . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
                . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="0" name="Logo"/><pic:cNvPicPr/></pic:nvPicPr>'
                . '<pic:blipFill><a:blip ' . self::R_NS . ' r:embed="rIdLogo"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
                . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
                . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing><w:t xml:space="preserve">';
            $d[$pfad] = str_replace(self::LOGO, $zeichnung, $xml);
            $geaendert = true;
        }

        if ($mitBild && $geaendert) {
            $d['word/media/logo.' . $endung] = $bild;
            $d['[Content_Types].xml'] = $this->standard($d['[Content_Types].xml'], $endung);
        }

        return $geaendert ? $this->schreiben($d) : $docx;
    }

    private function mitR(string $xml): string
    {
        return str_contains($xml, 'xmlns:r=') ? $xml : (string) preg_replace('#<w:document\b#', '<w:document ' . self::R_NS, $xml, 1);
    }

    private function override(string $ct, string $teil, string $typ): string
    {
        return str_contains($ct, 'PartName="' . $teil . '"') ? $ct
            : str_replace('</Types>', '<Override PartName="' . $teil . '" ContentType="' . $typ . '"/></Types>', $ct);
    }

    private function standard(string $ct, string $endung): string
    {
        return preg_match('#<Default\b[^>]*Extension="' . $endung . '"#i', $ct) ? $ct
            : str_replace('</Types>', '<Default Extension="' . $endung . '" ContentType="' . self::MIME[$endung] . '"/></Types>', $ct);
    }

    /** @return array<string, string> */
    private function lesen(string $docx): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bk');
        file_put_contents($tmp, $docx);
        $z = new ZipArchive();

        if ($z->open($tmp) !== true) {
            unlink($tmp);
            throw new RuntimeException('Die Word-Datei lässt sich nicht öffnen.');
        }

        $teile = [];

        for ($i = 0; $i < $z->numFiles; $i++) {
            $teile[(string) $z->getNameIndex($i)] = (string) $z->getFromIndex($i);
        }

        $z->close();
        unlink($tmp);

        return $teile;
    }

    /** @param array<string, string> $teile */
    private function schreiben(array $teile): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bk');
        $z = new ZipArchive();
        $z->open($tmp, ZipArchive::OVERWRITE);

        foreach ($teile as $pfad => $inhalt) {
            $z->addFromString($pfad, $inhalt);
        }

        $z->close();
        $inhalt = (string) file_get_contents($tmp);
        unlink($tmp);

        return $inhalt;
    }
}
