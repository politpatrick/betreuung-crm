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
 * Setzt Platzhalter wie {{betreuter.name}} in eine Word-Datei (.docx) ein – im Text, in Kopf- und Fußzeilen.
 *
 * Word zerlegt Text beim Bearbeiten oft in mehrere „Runs“, sodass ein Platzhalter im XML z. B. als
 * „{{betreu“ + „ter.name}}“ in zwei Elementen steht. Deshalb werden XML-Tags innerhalb eines Platzhalters
 * zuerst entfernt (der Text landet im ersten Run), dann ersetzt. Zeilenumbrüche im Wert werden zu <w:br/>.
 * Unbekannte Platzhalter bleiben stehen, damit sie im Dokument auffallen.
 *
 * Listen: Ist ein Wert eine Liste von Einträgen (z. B. 'einnahmen' => [['name' => …, 'betrag' => …], …]), wird jede
 * Tabellenzeile, die {{einnahmen.feld}} enthält, je Eintrag wiederholt; bei leerer Liste entfällt sie. Andere
 * Platzhalter in der Zeile (auch in Feldfunktionen wie =SUM(B2:B{{einnahmen.letzteZeile}})) werden wie üblich ersetzt.
 *
 * Bedingte Textbausteine: {{#wenn name}}…{{/wenn}}, {{#wennnicht name}}…{{/wennnicht}}, Alternative mit {{sonst}},
 * Vergleiche {{#wenn name >= 3}}, {{#wenn name = "Text"}} (=, !=, <, >, <=, >=; Zahlen auch im deutschen Format).
 * Falsch sind leere Werte, „nein“, „0“, unbekannte Platzhalter und leere Listen. Stehen die Marken allein in einem
 * Absatz, entfallen ganze Absätze; sonst nur der Text dazwischen. Unvollständige Blöcke bleiben sichtbar stehen.
 *
 * Vorlagen dürfen auch .docm, .dotx oder .dotm sein; das Ergebnis ist immer eine .docx ohne Makros
 * (ONLYOFFICE führt VBA ohnehin nicht aus, und Briefe mit Makros gehören nicht ins Archiv).
 */
class DocxMerge
{
    private const TEILE = '#^word/(document|header\d*|footer\d*)\.xml$#';
    private const PLATZHALTER = '/\{(?:<[^>]+>)*\{((?:[^{}<]|<[^>]+>)*?)\}(?:<[^>]+>)*\}/u';
    public const ENDUNGEN = ['docx', 'docm', 'dotx', 'dotm'];
    private const MAKROTEILE = '#^word/(vbaProject\.bin|vbaData\.xml|_rels/vbaProject\.bin\.rels)$#i';
    private const HAUPTTEIL = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml';
    private const ANDERE_HAUPTTEILE = [
        'application/vnd.ms-word.document.macroEnabled.main+xml',
        'application/vnd.ms-word.template.macroEnabledTemplate.main+xml',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.template.main+xml',
    ];

    /**
     * @param array<string, scalar|null|list<array<string, scalar|null>>> $werte
     */
    public function merge(string $docx, array $werte): string
    {
        $datei = tempnam(sys_get_temp_dir(), 'bt-docx');
        file_put_contents($datei, $docx);

        $zip = new ZipArchive();

        if ($zip->open($datei) !== true) {
            @unlink($datei);
            throw new RuntimeException('Die Vorlage ist keine gültige Word-Datei (.docx, .docm, .dotx, .dotm).');
        }

        $namen = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $namen[] = (string) $zip->getNameIndex($i);
        }

        foreach ($namen as $name) {
            if (preg_match(self::MAKROTEILE, $name)) {
                $zip->deleteName($name);
            } elseif (preg_match(self::TEILE, $name)) {
                $zip->addFromString($name, $this->ersetze((string) $zip->getFromName($name), $werte));
            }
        }

        $this->alsDocx($zip);

        $zip->close();
        $ergebnis = (string) file_get_contents($datei);
        @unlink($datei);

        return $ergebnis;
    }

    /**
     * Macht aus .docm/.dotx/.dotm eine normale .docx: Haupttyp umstellen, Verweise auf Makros entfernen.
     */
    private function alsDocx(ZipArchive $zip): void
    {
        $typen = $zip->getFromName('[Content_Types].xml');

        if ($typen !== false) {
            $typen = str_replace(self::ANDERE_HAUPTTEILE, self::HAUPTTEIL, $typen);
            $typen = (string) preg_replace('#<Override[^>]+PartName="/word/(vbaProject\.bin|vbaData\.xml)"[^>]*/>#i', '', $typen);
            $typen = (string) preg_replace('#<Default[^>]+ContentType="application/vnd\.ms-office\.vbaProject"[^>]*/>#i', '', $typen);
            $zip->addFromString('[Content_Types].xml', $typen);
        }

        $bezuege = $zip->getFromName('word/_rels/document.xml.rels');

        if ($bezuege !== false) {
            $bezuege = (string) preg_replace('#<Relationship[^>]+Type="[^"]*/vbaProject"[^>]*/>#i', '', $bezuege);
            $zip->addFromString('word/_rels/document.xml.rels', $bezuege);
        }
    }

    /**
     * @param array<string, scalar|null|list<array<string, scalar|null>>> $werte
     */
    public function ersetze(string $xml, array $werte): string
    {
        $listen = array_filter($werte, 'is_array');

        if ($listen) {
            $xml = (string) preg_replace_callback('#<w:tr\b[^>]*>.*?</w:tr>#s', function (array $z) use ($listen, $werte) {
                // Listenzeile: enthält {{liste.feld}}, das kein eigener Wert ist (z. B. {{einnahmen.summe}} in der Summenzeile);
                // der Listenname reicht bis zum letzten Punkt ({{merkmale.wohnen.istStand}})
                preg_match_all('/\{\{\s*([\w.]+)\.(\w+)\s*\}\}/u', strip_tags($z[0]), $treffer, PREG_SET_ORDER);
                $liste = null;

                foreach ($treffer as [$ganz, $name, $feld]) {
                    if (isset($listen[$name]) && !array_key_exists("$name.$feld", $werte)) {
                        $liste = $name;
                        break;
                    }
                }

                if ($liste === null) {
                    return $z[0];
                }

                $skalare = array_filter($werte, fn ($w) => !is_array($w));
                $zeilen = '';

                foreach ($listen[$liste] as $eintrag) {
                    $felder = [];

                    foreach ($eintrag as $feld => $wert) {
                        $felder["$liste.$feld"] = $wert;
                    }

                    $zeilen .= $this->ersetze($z[0], $felder + $skalare);
                }

                return $zeilen;
            }, $xml);
        }

        $xml = $this->bedingungen($xml, $werte);

        return (string) preg_replace_callback(self::PLATZHALTER, function (array $m) use ($werte) {
            $schluessel = trim(strip_tags($m[1]));

            if (!array_key_exists($schluessel, $werte) || is_array($werte[$schluessel])) {
                return '{{' . $schluessel . '}}';
            }

            $text = htmlspecialchars((string) $werte[$schluessel], ENT_XML1 | ENT_QUOTES, 'UTF-8');

            return str_replace("\n", '</w:t><w:br/><w:t xml:space="preserve">', $text);
        }, $xml);
    }

    /**
     * Bedingte Blöcke auswerten (innerste zuerst).
     *
     * @param array<string, mixed> $werte
     */
    private function bedingungen(string $xml, array $werte): string
    {
        if (!str_contains(strip_tags($xml), '{{#') && !preg_match('/\{(?:<[^>]+>)*\{(?:<[^>]+>)*#/', $xml)) {
            return $xml;
        }

        // Marken, die Word in Runs zerlegt hat, zusammenführen
        $xml = (string) preg_replace_callback(self::PLATZHALTER, function (array $m) {
            $innen = trim(strip_tags($m[1]));

            return preg_match('#^(\#wenn|\#wennnicht|/wenn|/wennnicht|sonst)\b#u', $innen) ? '{{' . $innen . '}}' : $m[0];
        }, $xml);
        // Absatz, der nur aus einer Marke besteht: der ganze Absatz wird zur Marke (Blöcke entfernen dann ganze Absätze)
        $xml = (string) preg_replace_callback('#<w:p\b[^>]*>(?:(?!</w:p>).)*</w:p>#s', function (array $m) {
            $text = trim(strip_tags($m[0]));

            return preg_match('#^\{\{(\#wenn|\#wennnicht|/wenn|/wennnicht|sonst)\b[^}]*\}\}$#u', $text) ? "\u{E000}" . $text . "\u{E001}" : $m[0];
        }, $xml);

        $block = '#(\x{E000}?)\{\{\#(wenn|wennnicht)\s+([^}]*)\}\}(\x{E001}?)((?:(?!\{\{\#(?:wenn|wennnicht)\s).)*?)(\x{E000}?)\{\{/\2\}\}(\x{E001}?)#su';

        while (preg_match($block, $xml)) {
            $xml = (string) preg_replace_callback($block, function (array $m) use ($werte) {
                $teile = preg_split('#\x{E000}?\{\{sonst\}\}\x{E001}?#u', $m[5], 2);
                $wahr = $this->wahr(trim(html_entity_decode($m[3], ENT_QUOTES | ENT_XML1, 'UTF-8')), $werte) === ($m[2] === 'wenn');

                return $wahr ? $teile[0] : ($teile[1] ?? '');
            }, $xml);
        }

        // übrig gebliebene Absatz-Marken (unvollständige Blöcke) wieder sichtbar machen
        return (string) preg_replace('#\x{E000}(.*?)\x{E001}#u', '<w:p><w:r><w:t>$1</w:t></w:r></w:p>', $xml);
    }

    /** @param array<string, mixed> $werte */
    private function wahr(string $ausdruck, array $werte): bool
    {
        if (!preg_match('#^([\w.]+)\s*(?:(=|!=|<=|>=|<|>)\s*(?:"([^"]*)"|(\S+)))?$#u', $ausdruck, $m)) {
            return false;
        }

        $wert = $werte[$m[1]] ?? '';

        if (is_array($wert)) {
            $wert = (string) count($wert);
        }

        $wert = trim((string) $wert);

        if (($m[2] ?? '') === '') {
            return !in_array(mb_strtolower($wert), ['', 'nein', '0', '–'], true);
        }

        $soll = ($m[3] ?? '') !== '' || !isset($m[4]) ? (string) ($m[3] ?? '') : (string) $m[4];
        $zahl = fn (string $x) => preg_match('/^-?[\d.]*,?\d+$|^-?\d+(\.\d+)?$/', $x)
            ? (float) (str_contains($x, ',') ? str_replace(['.', ','], ['', '.'], $x) : $x) : null;
        [$a, $b] = [$zahl($wert), $zahl($soll)];
        $vergleich = $a !== null && $b !== null ? $a <=> $b : strcmp(mb_strtolower($wert), mb_strtolower($soll));

        return match ($m[2]) {
            '=' => $vergleich === 0,
            '!=' => $vergleich !== 0,
            '<' => $vergleich < 0,
            '>' => $vergleich > 0,
            '<=' => $vergleich <= 0,
            default => $vergleich >= 0,
        };
    }
}
