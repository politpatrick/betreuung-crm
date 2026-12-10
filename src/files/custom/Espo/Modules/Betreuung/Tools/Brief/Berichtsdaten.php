<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Brief;

use DateTimeImmutable;
use DateTimeZone;
use Espo\Core\Utils\Config;
use Espo\Modules\Betreuung\Tools\Gespraeche\Berichtsgespraech;
use Espo\Modules\Betreuung\Tools\Kontakte\Kontaktnachweise;
use Espo\Modules\Betreuung\Tools\Vermoegen\Vermoegen;
use Espo\Modules\Betreuung\Tools\Zahlungen\Zahlungen;
use Espo\Modules\Betreuung\Tools\Ziele\Ziele;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Platzhalter für Berichte nach § 1863 BGB: Berichtszeitraum (ab dem Tag nach dem letzten erledigten Anfangs- bzw.
 * Jahresbericht, sonst ab Bestellung, bis zum Stichtag), Stammdaten der Betreuung und Listen aus der Akte –
 * persönliche Kontakte, offene und im Zeitraum abgeschlossene Vorgänge, im Zeitraum erledigte Aufgaben – sowie die zum
 * Stichtag laufenden Zahlungen und das Vermögen zum Stichtag als Listen für Tabellen ({{einnahmen.anzeige}} … je Zeile,
 * siehe DocxMerge), dazu das Reinvermögen zu Beginn und Ende des Berichtszeitraums.
 */
class Berichtsdaten
{
    private const BERICHTE = ['Anfangsbericht', 'Jahresbericht'];

    public function __construct(
        private EntityManager $entityManager,
        private Config $config,
        private Zahlungen $zahlungen,
        private Vermoegen $vermoegen,
        private Ziele $ziele,
        private Berichtsgespraech $berichtsgespraech,
    ) {}

    /**
     * @return array<string, string|list<array<string, string>>>
     */
    public function werte(Entity $p, string $stichtag): array
    {
        $fmt = fn (?string $d) => $d ? date('d.m.Y', strtotime($d)) : '';
        $von = $this->beginn($p, $stichtag);
        $umfang = trim((string) $p->get('einwilligungsvorbehaltUmfang'));
        $kontakte = $this->kontakte($p, $von, $stichtag);
        $kooperation = $this->kontakte($p, $von, $stichtag, false);

        return [
            'berichtszeitraum' => $von ? $fmt($von) . ' bis ' . $fmt($stichtag) : '',
            'betreuter.bestelltAm' => $fmt($p->get('bestellungsdatum')),
            'betreuter.aufgabenkreise' => implode(', ', (array) $p->get('aufgabenkreise')),
            'betreuter.einwilligungsvorbehalt' => $p->get('einwilligungsvorbehalt')
                ? 'ja' . ($umfang !== '' ? ', für: ' . $umfang : '') : 'nein',
            'betreuter.betreuungsart' => (string) $p->get('betreuungsart'),
            'betreuter.aktennummer' => (string) $p->get('aktennummer'),
            'kontakte' => implode("\n", $kontakte),
            'kontakte.anzahl' => (string) count($kontakte),
            'kooperation' => implode("\n", $kooperation),
            'kooperation.anzahl' => (string) count($kooperation),
            'vorgaenge.offen' => $this->vorgaenge($p, ['status!=' => 'Abgeschlossen']),
            'vorgaenge.abgeschlossen' => $this->vorgaenge($p, ['status' => 'Abgeschlossen',
                'modifiedAt>=' => ($von ?: '1900-01-01') . ' 00:00:00', 'modifiedAt<=' => $stichtag . ' 23:59:59']),
            'aufgaben.erledigt' => $this->erledigt($p, $von, $stichtag),
            'stichtag' => $fmt($stichtag),
        ] + $this->zahlungen($p, $stichtag) + $this->vermoegen($p, $von, $stichtag) + $this->ziele->platzhalter($p, $von, $stichtag)
            + $this->berichtsgespraech->platzhalter($p, $von, $stichtag);
    }

    /**
     * Laufende Zahlungen als Tabellenlisten, Beträge im deutschen Format.
     *
     * @return array<string, string|list<array<string, string>>>
     */
    private function zahlungen(Entity $p, string $stichtag): array
    {
        $l = $this->zahlungen->laufend($p->getId(), $stichtag);
        $euro = fn (float $b) => number_format($b, 2, ',', '.');
        $datum = fn (?string $d) => $d ? date('d.m.Y', strtotime($d)) : '';
        $zeilen = fn (array $liste) => array_map(fn (array $z) => [
            'anzeige' => $z['bezeichnung'] . ($z['partner'] !== '' ? ' – ' . $z['partner'] : '')
                . (!in_array($z['turnus'], ['monatlich', ''], true) ? ' (' . $euro($z['betrag']) . ' € ' . $z['turnus'] . ')' : ''),
            'bezeichnung' => $z['bezeichnung'],
            'partner' => $z['partner'],
            'turnus' => $z['turnus'],
            'betrag' => $euro($z['betrag']),
            'monatlich' => $euro($z['monatlich']),
            'beginn' => $datum($z['beginn']),
            'ende' => $datum($z['ende']),
        ], $liste ?: [['bezeichnung' => '', 'partner' => '', 'turnus' => '', 'betrag' => 0.0, 'monatlich' => 0.0,
            'beginn' => null, 'ende' => null]]);

        return [
            'einnahmen' => $zeilen($l['einnahmen']),
            'ausgaben' => $zeilen($l['ausgaben']),
            'einnahmen.summe' => $euro($l['summeEinnahmen']),
            'ausgaben.summe' => $euro($l['summeAusgaben']),
            'zahlungen.saldo' => $euro($l['saldo']),
            // Kopfzeile + Einträge: Zeilennummer für Formeln wie =SUM(B2:B{{einnahmen.letzteZeile}})
            // (ohne Zahlungen eine leere Zeile zum Ausfüllen)
            'einnahmen.letzteZeile' => (string) (max(1, count($l['einnahmen'])) + 1),
            'ausgaben.letzteZeile' => (string) (max(1, count($l['ausgaben'])) + 1),
        ];
    }

    /**
     * Vermögen zum Stichtag als Tabellenlisten (Vermögensverzeichnis), Reinvermögen zu Beginn und Ende des Zeitraums.
     *
     * @return array<string, string|list<array<string, string>>>
     */
    private function vermoegen(Entity $p, ?string $von, string $stichtag): array
    {
        $v = $this->vermoegen->stand($p->getId(), $stichtag);
        $euro = fn (?float $b) => $b === null ? 'kein Stand' : number_format($b, 2, ',', '.');
        $zeilen = fn (array $liste) => array_map(fn (array $z) => [
            'bezeichnung' => $z['bezeichnung'],
            'art' => $z['art'],
            'institut' => $z['institut'],
            'nummer' => $z['nummer'],
            'betrag' => $euro($z['betrag']),
            'standVom' => $z['standVom'] ? date('d.m.Y', strtotime($z['standVom'])) : '',
            'nachweis' => $z['nachweis'],
        ], $liste ?: [['bezeichnung' => '', 'art' => '', 'institut' => '', 'nummer' => '', 'betrag' => 0.0, 'standVom' => null,
            'nachweis' => '']]);

        return [
            'vermoegen' => $zeilen($v['vermoegen']),
            'verbindlichkeiten' => $zeilen($v['verbindlichkeiten']),
            'vermoegen.summe' => $euro($v['summeVermoegen']),
            'verbindlichkeiten.summe' => $euro($v['summeVerbindlichkeiten']),
            'vermoegen.rein' => $euro($v['rein']),
            'vermoegen.beginn' => $von ? $euro($this->vermoegen->stand($p->getId(), $von)['rein']) : '',
            'vermoegen.ende' => $euro($v['rein']),
            'vermoegen.letzteZeile' => (string) (max(1, count($v['vermoegen'])) + 1),
            'verbindlichkeiten.letzteZeile' => (string) (max(1, count($v['verbindlichkeiten'])) + 1),
        ];
    }

    private function beginn(Entity $p, string $stichtag): ?string
    {
        $letzter = $this->entityManager->getRDBRepository('Task')
            ->where(['betreuterId' => $p->getId(), 'fristart' => self::BERICHTE, 'status' => 'Completed',
                'dateEndDate<' => $stichtag])
            ->order('dateEndDate', 'DESC')
            ->findOne();

        return $letzter ? date('Y-m-d', strtotime($letzter->get('dateEndDate') . ' +1 day')) : $p->get('bestellungsdatum');
    }

    /**
     * Stattgefundene Termine und Anrufe an der Person oder ihren Vorgängen im Zeitraum, nach Datum.
     *
     * @return string[]
     */
    private function kontakte(Entity $p, ?string $von, string $bis, bool $mitPerson = true): array
    {
        $vorgaenge = array_map(fn ($c) => $c->getId(), iterator_to_array(
            $this->entityManager->getRDBRepository('Case')->select(['id'])->where(['betreuterId' => $p->getId()])->find()));
        $zone = new DateTimeZone($this->config->get('timeZone') ?: 'UTC');
        $zeilen = [];

        foreach (['Meeting', 'Call'] as $typ) {
            $liste = $this->entityManager->getRDBRepository($typ)->where([
                'status' => 'Held',
                'OR' => [['parentType' => 'Betreuter', 'parentId' => $p->getId()], ['parentType' => 'Case', 'parentId' => $vorgaenge ?: ['-']]],
            ])->find();

            foreach ($liste as $a) {
                $tag = (new DateTimeImmutable($a->get('dateStart'), new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');

                if (($von && $tag < $von) || $tag > $bis || Kontaktnachweise::mitPerson($a) !== $mitPerson) {
                    continue;
                }

                $art = $typ === 'Call' ? 'Telefon' : ($a->get('kontaktart') ?: 'Termin');
                $partner = !$mitPerson && $a->get('gespraechspartnerId')
                    ? $this->entityManager->getEntityById((string) $a->get('gespraechspartnerType'), (string) $a->get('gespraechspartnerId'))?->get('name') : null;
                $zeilen[$tag . $a->getId()] = date('d.m.Y', strtotime($tag)) . " $art" . ($partner ? " mit $partner" : '') . ': ' . $a->get('name');
            }
        }

        ksort($zeilen);

        return array_values($zeilen);
    }

    /**
     * @param array<string, mixed> $bedingung
     */
    private function vorgaenge(Entity $p, array $bedingung): string
    {
        $zeilen = [];

        foreach ($this->entityManager->getRDBRepository('Case')->where(['betreuterId' => $p->getId()] + $bedingung)->order('name')->find() as $c) {
            $zeilen[] = $c->get('name') . ($c->get('vorgangsart') ? ' (' . $c->get('vorgangsart') . ')' : '');
        }

        return implode("\n", $zeilen);
    }

    private function erledigt(Entity $p, ?string $von, string $bis): string
    {
        $zeilen = [];
        $wo = ['betreuterId' => $p->getId(), 'status' => 'Completed', 'dateEndDate<=' => $bis];

        if ($von) {
            $wo['dateEndDate>='] = $von;
        }

        foreach ($this->entityManager->getRDBRepository('Task')->where($wo)->order('dateEndDate')->find() as $a) {
            $zeilen[] = date('d.m.Y', strtotime($a->get('dateEndDate'))) . ' ' . ($a->get('fristart') ?: 'Aufgabe') . ': ' . $a->get('name');
        }

        return implode("\n", $zeilen);
    }
}
