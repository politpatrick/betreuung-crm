<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Formulare;

use Espo\Core\Exceptions\Error;
use Espo\Core\Utils\Config;

/**
 * Ausfüllbare PDF-Formulare (AcroForm) mit qpdf lesen und füllen (Plan 2c.8). qpdf (Apache-2.0) muss auf dem Server
 * liegen; Pfad in der Config „betreuungQpdf“, sonst üblicher Ort. Beim Füllen werden die Darstellungen der Felder
 * erzeugt und ein XFA-Teil entfernt, damit jedes Programm die Werte zeigt; Schreibschutz wird aufgehoben.
 */
class PdfFormular
{
    private const ORTE = ['/opt/homebrew/bin/qpdf', '/usr/local/bin/qpdf', '/usr/bin/qpdf'];
    private const NEIN = ['', 'nein', '0', 'off', 'false', '–'];

    public function __construct(private Config $config) {}

    public function qpdf(): ?string
    {
        foreach ([(string) $this->config->get('betreuungQpdf'), ...self::ORTE] as $pfad) {
            if ($pfad !== '' && is_executable($pfad)) {
                return $pfad;
            }
        }

        return null;
    }

    /**
     * Felder in Reihenfolge des Formulars: name, typ (text, kaestchen, optionen, auswahl), beschreibung, optionen, wert.
     *
     * @return list<array{name: string, typ: string, beschreibung: string, optionen: list<string>, wert: string, seite: int}>
     */
    public function felder(string $pdf): array
    {
        [$objekte, $felder] = $this->lesen($pdf);
        $liste = [];

        foreach ($felder as $f) {
            $name = (string) $f['fullname'];
            $typ = $f['istext'] ? 'text' : ($f['ischeckbox'] ? 'kaestchen' : ($f['isradiobutton'] ? 'optionen' : ($f['ischoice'] ? 'auswahl' : 'sonstiges')));

            if (isset($liste[$name])) {
                $typ === 'optionen' && $liste[$name]['optionen'] = array_values(array_unique([...$liste[$name]['optionen'], ...$this->zustaende($objekte, $f)]));
                continue;
            }

            $alt = (string) ($f['alternativename'] ?? '');
            $liste[$name] = ['name' => $name, 'typ' => $typ, 'beschreibung' => $alt !== $name ? $alt : '',
                'optionen' => $typ === 'auswahl' ? array_map(fn ($c) => self::text($c), (array) $f['choices'])
                    : ($typ === 'optionen' ? $this->zustaende($objekte, $f) : []),
                'wert' => self::text($f['value'] ?? ''), 'seite' => (int) ($f['pageposfrom1'] ?? 0)];
        }

        return array_values($liste);
    }

    /**
     * Felder füllen; unbekannte Namen werden übergangen. Kästchen: an, wenn der Wert nicht leer, „nein“ oder „0“ ist.
     *
     * @param array<string, string> $werte Feldname => Wert
     */
    public function fuellen(string $pdf, array $werte): string
    {
        [$objekte, $felder] = $this->lesen($pdf);
        $patch = [];
        $obj = function (string $ref) use (&$patch, $objekte): array {
            return $patch['obj:' . $ref]['value'] ?? $objekte['obj:' . $ref]['value'] ?? [];
        };
        $setze = function (string $ref, array $wert) use (&$patch) {
            $patch['obj:' . $ref] = ['value' => $wert];
        };

        foreach ($felder as $f) {
            $name = (string) $f['fullname'];

            if (!array_key_exists($name, $werte)) {
                continue;
            }

            $wert = trim((string) $werte[$name]);
            $feld = $obj($f['object']);
            $widget = (string) ($f['annotation']['object'] ?? $f['object']);

            if ($f['ischeckbox'] || $f['isradiobutton']) {
                $an = $this->zustaende($objekte, $f);
                $zustand = $f['ischeckbox']
                    ? (in_array(mb_strtolower($wert), self::NEIN, true) ? 'Off' : ($an[0] ?? 'Yes'))
                    : (array_values(array_filter($an, fn ($z) => mb_strtolower($z) === mb_strtolower($wert)))[0] ?? 'Off');

                if ($f['isradiobutton'] && $zustand === 'Off' && $wert !== '') {
                    continue;
                }

                $feld['/V'] = '/' . $zustand;
                $setze($f['object'], $feld);
                $w = $obj($widget);
                $w['/AS'] = in_array($zustand, $this->zustaende($objekte, $f), true) ? '/' . $zustand : '/Off';
                $setze($widget, $w);
            } else {
                $feld['/V'] = 'u:' . $wert;
                $setze($f['object'], $feld);
            }
        }

        // XFA entfernen: sonst zeigen manche Programme die (leeren) XFA-Daten statt der Felder
        $root = (string) ($objekte['trailer']['value']['/Root'] ?? '');
        $katalog = $obj($root);
        $af = $katalog['/AcroForm'] ?? null;

        if (is_string($af)) {
            $afo = $obj($af);
            unset($afo['/XFA']);
            $setze($af, $afo);
        } elseif (is_array($af)) {
            unset($katalog['/AcroForm']['/XFA']);
            $setze($root, $katalog);
        }

        return $this->qpdfLaufen($pdf, ['--generate-appearances', '--decrypt'], ['qpdf' => [
            ['jsonversion' => 2, 'pushedinheritedpageresources' => false, 'calledgetallpages' => false, 'maxobjectid' => 0], $patch ?: (object) []]]);
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} Objekte und Felder (qpdf-JSON) */
    private function lesen(string $pdf): array
    {
        $json = json_decode($this->qpdfLaufen($pdf, ['--json=2', '--json-key=acroform', '--json-key=qpdf'], null, true), true);

        if (!is_array($json)) {
            throw new Error('Das PDF-Formular ließ sich nicht lesen.');
        }

        return [(array) ($json['qpdf'][1] ?? []), (array) ($json['acroform']['fields'] ?? [])];
    }

    /** @return list<string> Ein-Zustände eines Kästchens/Optionsfelds aus /AP /N (ohne „/“, ohne Off) */
    private function zustaende(array $objekte, array $f): array
    {
        $w = $objekte['obj:' . ($f['annotation']['object'] ?? $f['object'])]['value'] ?? [];
        $n = $w['/AP']['/N'] ?? [];

        return is_array($n) ? array_values(array_filter(array_map(fn ($k) => ltrim((string) $k, '/'), array_keys($n)), fn ($k) => $k !== 'Off')) : [];
    }

    /**
     * Mehrere PDFs zu einem zusammenfügen (Sammel-PDF des Serienbriefs, Plan 13c).
     *
     * @param list<string> $pdfs Inhalte in Reihenfolge
     * @throws Error
     */
    public function zusammenfuegen(array $pdfs): string
    {
        $qpdf = $this->qpdf() ?? throw new Error('qpdf fehlt auf dem Server – bitte qpdf installieren oder den Pfad in der Config „betreuungQpdf“ eintragen.');
        $dateien = array_map(function (string $pdf) {
            $datei = tempnam(sys_get_temp_dir(), 'sb');
            file_put_contents($datei, $pdf);

            return $datei;
        }, $pdfs);
        $aus = tempnam(sys_get_temp_dir(), 'sb');
        $prozess = proc_open([$qpdf, '--empty', '--pages', ...$dateien, '--', $aus], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
        stream_get_contents($rohre[1]);
        $fehler = stream_get_contents($rohre[2]);
        fclose($rohre[1]);
        fclose($rohre[2]);
        $code = proc_close($prozess);
        $ergebnis = (string) file_get_contents($aus);
        array_map('unlink', [...$dateien, $aus]);

        if (!in_array($code, [0, 3], true) || $ergebnis === '') {
            throw new Error('qpdf: ' . trim((string) $fehler));
        }

        return $ergebnis;
    }

    /** @param ?array<string, mixed> $patch */
    private function qpdfLaufen(string $pdf, array $optionen, ?array $patch, bool $json = false): string
    {
        $qpdf = $this->qpdf() ?? throw new Error('qpdf fehlt auf dem Server – für PDF-Formulare bitte qpdf installieren '
            . '(z. B. „apt install qpdf“ bzw. „brew install qpdf“) oder den Pfad in der Config „betreuungQpdf“ eintragen.');
        $ein = tempnam(sys_get_temp_dir(), 'pf');
        $aus = tempnam(sys_get_temp_dir(), 'pf');
        $patchDatei = $patch !== null ? tempnam(sys_get_temp_dir(), 'pf') : null;
        file_put_contents($ein, $pdf);
        $patchDatei && file_put_contents($patchDatei, json_encode($patch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $befehl = array_merge([$qpdf, $ein], $patchDatei ? ['--update-from-json=' . $patchDatei] : [], $optionen, $json ? ['-'] : [$aus]);
        $prozess = proc_open($befehl, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $rohre);
        $ausgabe = stream_get_contents($rohre[1]);
        $fehler = stream_get_contents($rohre[2]);
        fclose($rohre[1]);
        fclose($rohre[2]);
        $code = proc_close($prozess);
        $ergebnis = $json ? (string) $ausgabe : (string) file_get_contents($aus);
        array_map('unlink', array_filter([$ein, $aus, $patchDatei]));

        // 3 = mit Warnungen erfolgreich
        if (!in_array($code, [0, 3], true) || $ergebnis === '') {
            throw new Error('qpdf: ' . trim((string) $fehler));
        }

        return $ergebnis;
    }

    private static function text(mixed $v): string
    {
        $s = (string) $v;

        return str_starts_with($s, 'u:') ? substr($s, 2) : (str_starts_with($s, '/') ? substr($s, 1) : $s);
    }
}
