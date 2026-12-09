<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Haushaltsbuch;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;

/**
 * Kontoauszugsdateien lesen (Plan 2c.14): CAMT.053 (XML), CSV der Sparkassen (CSV-CAMT) und der Volks-/Raiffeisenbanken,
 * sonst CSV mit Spaltenzuordnung. Ergebnis: Format, IBAN des Kontos, Umsätze (Betrag mit Vorzeichen) und – wenn die Datei
 * ihn enthält – der Endsaldo. Ohne Zuordnung bei unbekannter CSV: Spalten und Beispielzeilen, keine Umsätze.
 */
class Kontoauszug
{
    /** Zielfelder einer Zuordnung; datum und betrag sind Pflicht. */
    public const FELDER = ['datum', 'betrag', 'gegenseite', 'iban', 'zweck', 'valuta'];

    private const SPARKASSE = ['Auftragskonto', 'Buchungstag', 'Beguenstigter/Zahlungspflichtiger', 'Betrag'];
    private const VOLKSBANK = ['IBAN Auftragskonto', 'Buchungstag', 'Name Zahlungsbeteiligter', 'Betrag'];

    /**
     * @param array<string, string> $zuordnung Zielfeld => Spaltenüberschrift (nur für unbekannte CSV)
     * @return array{format: string, iban: string, zeilen: list<array{datum: string, valuta: ?string, betrag: float,
     *     gegenseite: string, iban: string, zweck: string, referenz: string}>, saldo: ?array{datum: string, betrag: float},
     *     spalten: list<string>, beispiel: list<list<string>>}
     */
    public function lesen(string $inhalt, array $zuordnung = []): array
    {
        $inhalt = preg_replace('/^\xEF\xBB\xBF/', '', $inhalt) ?? $inhalt;

        if (!mb_check_encoding($inhalt, 'UTF-8')) {
            $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
        }

        return str_starts_with(ltrim($inhalt), '<') ? $this->camt($inhalt) : $this->csv($inhalt, $zuordnung);
    }

    private function camt(string $xml): array
    {
        $dom = new DOMDocument();

        if (!@$dom->loadXML($xml, LIBXML_NONET) || !str_contains((string) $dom->documentElement?->namespaceURI, 'camt.05')) {
            throw new InvalidArgumentException('Die Datei ist kein CAMT-Kontoauszug (camt.052/053).');
        }

        $x = new DOMXPath($dom);
        $t = fn (string $pfad, $kontext = null) => trim((string) $x->evaluate("string($pfad)", $kontext));
        $n = fn (string $name) => "*[local-name()='$name']";
        $zeilen = [];
        $saldo = null;

        foreach ($x->query("//{$n('Stmt')}/{$n('Bal')} | //{$n('Rpt')}/{$n('Bal')}") as $bal) {
            if (in_array($t(".//{$n('Cd')}", $bal), ['CLBD', 'CLAV'], true) && !$saldo) {
                $b = (float) $t($n('Amt'), $bal);
                $saldo = ['datum' => substr($t("{$n('Dt')}/*", $bal), 0, 10),
                    'betrag' => round($t($n('CdtDbtInd'), $bal) === 'DBIT' ? -$b : $b, 2)];
            }
        }

        foreach ($x->query("//{$n('Ntry')}") as $e) {
            /** @var DOMElement $e */
            $status = $t("{$n('Sts')}/{$n('Cd')}", $e) ?: $t($n('Sts'), $e);

            if ($status !== '' && $status !== 'BOOK') {
                continue;
            }

            $haben = $t($n('CdtDbtInd'), $e) === 'CRDT';
            $seite = $haben ? 'Dbtr' : 'Cdtr';
            $tx = $x->query(".//{$n('TxDtls')}", $e)->item(0);
            $betrag = (float) $t($n('Amt'), $e);
            $zweck = $tx ? implode(' ', array_map(fn ($u) => trim($u->textContent),
                iterator_to_array($x->query(".//{$n('RmtInf')}/{$n('Ustrd')}", $tx)))) : '';
            $zeilen[] = [
                'datum' => substr($t("{$n('BookgDt')}/*", $e), 0, 10),
                'valuta' => substr($t("{$n('ValDt')}/*", $e), 0, 10) ?: null,
                'betrag' => round($haben ? $betrag : -$betrag, 2),
                'gegenseite' => $tx ? ($t(".//{$n('RltdPties')}/{$n($seite)}/{$n('Nm')}", $tx)
                    ?: $t(".//{$n('RltdPties')}/{$n($seite)}/{$n('Pty')}/{$n('Nm')}", $tx)) : '',
                'iban' => $tx ? $t(".//{$n('RltdPties')}/{$n($seite . 'Acct')}//{$n('IBAN')}", $tx) : '',
                'zweck' => $zweck !== '' ? $zweck : $t($n('AddtlNtryInf'), $e),
                'referenz' => $t($n('AcctSvcrRef'), $e) ?: $t($n('NtryRef'), $e),
            ];
        }

        return ['format' => 'camt053', 'iban' => $t("//{$n('Acct')}/{$n('Id')}/{$n('IBAN')}"), 'zeilen' => $zeilen, 'saldo' => $saldo,
            'spalten' => [], 'beispiel' => []];
    }

    private function csv(string $text, array $zuordnung): array
    {
        $zeilen = array_values(array_filter(preg_split('/\r\n|\n|\r/', $text) ?: [], fn ($z) => trim($z) !== ''));

        if (!$zeilen) {
            throw new InvalidArgumentException('Die Datei ist leer.');
        }

        // Kopfzeile: die erste Zeile mit einer Datumsspalte (manche Banken stellen Angaben zum Konto voran)
        $start = 0;

        foreach ($zeilen as $i => $z) {
            if (preg_match('/buchungstag|datum|date/i', $z)) {
                $start = $i;
                break;
            }
        }

        $trenner = substr_count($zeilen[$start], ';') >= substr_count($zeilen[$start], ',') ? ';' : ',';
        $kopf = array_map('trim', str_getcsv($zeilen[$start], $trenner, '"', ''));
        $daten = array_map(fn ($z) => array_map('trim', str_getcsv($z, $trenner, '"', '')), array_slice($zeilen, $start + 1));
        $hat = fn (array $spalten) => !array_diff($spalten, $kopf);

        [$format, $zuordnung] = match (true) {
            $hat(self::SPARKASSE) => ['sparkasse', ['datum' => 'Buchungstag', 'valuta' => 'Valutadatum', 'betrag' => 'Betrag',
                'gegenseite' => 'Beguenstigter/Zahlungspflichtiger', 'iban' => 'Kontonummer/IBAN', 'zweck' => 'Verwendungszweck',
                'buchungstext' => 'Buchungstext', 'konto' => 'Auftragskonto', 'info' => 'Info']],
            $hat(self::VOLKSBANK) => ['volksbank', ['datum' => 'Buchungstag', 'valuta' => 'Valutadatum', 'betrag' => 'Betrag',
                'gegenseite' => 'Name Zahlungsbeteiligter', 'iban' => 'IBAN Zahlungsbeteiligter', 'zweck' => 'Verwendungszweck',
                'konto' => 'IBAN Auftragskonto', 'saldo' => 'Saldo nach Buchung']],
            default => ['csv', $zuordnung],
        };

        $leer = ['format' => $format, 'iban' => '', 'zeilen' => [], 'saldo' => null, 'spalten' => $kopf, 'beispiel' => array_slice($daten, 0, 3)];

        if (!isset($zuordnung['datum'], $zuordnung['betrag'])) {
            return $leer;
        }

        $index = [];

        foreach ($zuordnung as $feld => $spalte) {
            $i = array_search($spalte, $kopf, true);

            if ($i === false) {
                throw new InvalidArgumentException("Spalte „{$spalte}“ fehlt in der Datei.");
            }

            $index[$feld] = $i;
        }

        $wert = fn (array $z, string $f) => isset($index[$f]) ? trim((string) ($z[$index[$f]] ?? '')) : '';
        $liste = [];
        $saldo = null;
        $iban = '';

        foreach ($daten as $z) {
            $datum = self::datum($wert($z, 'datum'));

            if (!$datum || $wert($z, 'betrag') === '' || ($format === 'sparkasse' && stripos($wert($z, 'info'), 'vorgemerkt') !== false)) {
                continue;
            }

            $zweck = $wert($z, 'zweck');
            $gegenseite = $wert($z, 'gegenseite');

            // Sparkasse: Bargeld und Entgelte haben keine Gegenseite – die Buchungsart gehört dann in den Zweck
            if ($format === 'sparkasse' && $gegenseite === '' && $wert($z, 'buchungstext') !== '') {
                $zweck = trim($wert($z, 'buchungstext') . ' ' . $zweck);
            }

            $iban = $iban ?: $wert($z, 'konto');
            $liste[] = ['datum' => $datum, 'valuta' => self::datum($wert($z, 'valuta')), 'betrag' => self::betrag($wert($z, 'betrag')),
                'gegenseite' => $gegenseite, 'iban' => str_replace(' ', '', $wert($z, 'iban')), 'zweck' => $zweck, 'referenz' => ''];

            if ($wert($z, 'saldo') !== '' && (!$saldo || $datum >= $saldo['datum'])) {
                $saldo = ['datum' => $datum, 'betrag' => self::betrag($wert($z, 'saldo'))];
            }
        }

        return ['zeilen' => $liste, 'saldo' => $saldo, 'iban' => str_replace(' ', '', $iban)] + $leer;
    }

    /** „1.234,56“, „-12,30“, „12.30“, „45,00 S“ → Zahl mit Vorzeichen. */
    public static function betrag(string $s): float
    {
        $s = str_replace(["\u{00A0}", ' ', '€', 'EUR'], '', $s);
        $soll = preg_match('/S$/i', $s) === 1;
        $s = preg_replace('/[SH]$/i', '', $s) ?? $s;
        $s = str_contains($s, ',') ? str_replace(['.', ','], ['', '.'], $s) : $s;

        return round(($soll ? -1 : 1) * (float) $s, 2);
    }

    /** „05.01.26“, „05.01.2026“, „2026-01-05“ → JJJJ-MM-TT; sonst null. */
    public static function datum(string $s): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return "$m[1]-$m[2]-$m[3]";
        }

        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2}|\d{4})$/', $s, $m)) {
            $j = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];

            return sprintf('%04d-%02d-%02d', $j, $m[2], $m[1]);
        }

        return null;
    }
}
