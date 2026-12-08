<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Finanzen;

use Espo\Modules\Betreuung\Tools\Zahlungen\Zahlungen;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Finanzteil des Stammblatts (Formular „Erstgespräch und Stammblatt“, B7–B9) aus der Akte: B7 Konten und Vermögen mit
 * Zugriff, B7a monatliche Einnahmen und Ausgaben je Position mit Zahlweg, B7b Befreiungen (bis-Felder), B7c Sicherung
 * (Aufgaben „Vermögenssicherung“ mit Ergebnis), B8 Schulden mit Titel und Rate, B9 Verträge mit Kündigungsfrist.
 */
class Finanzblatt
{
    public const EINNAHMEN = ['Lohn, Rente, Sozialleistungen', 'Sonstige Einkünfte'];
    public const AUSGABEN = ['Miete oder Heimkosten', 'Energie', 'Telefon, Internet, Rundfunkbeitrag', 'Versicherungen',
        'Mitgliedschaften, Abonnements', 'Sonstige Ausgaben'];
    /** Positionen, deren Ausgaben auch als Verträge (B9) erscheinen */
    private const VERTRAEGE = ['Versicherungen', 'Mitgliedschaften, Abonnements', 'Telefon, Internet, Rundfunkbeitrag'];
    private const BEFREIUNGEN = [
        'Rundfunkbeitrag' => ['rundfunkbeitrag', 'rundfunkbefreitBis'],
        'Zuzahlungen Krankenversicherung' => ['zuzahlungsbefreiung', 'zuzahlungsbefreitBis'],
        'Schwerbehindertenausweis' => ['gdb', 'schwerbehindertenausweisBis'],
    ];

    public function __construct(
        private EntityManager $entityManager,
        private Zahlungen $zahlungen,
    ) {}

    /**
     * @return array<string, string|list<array<string, string>>>
     */
    public function platzhalter(Entity $person, string $stichtag): array
    {
        $euro = fn (float $b) => number_format($b, 2, ',', '.');
        $d = fn (?string $x) => $x ? date('d.m.Y', strtotime($x)) : '';
        $b7 = $b8 = [];

        foreach ($this->entityManager->getRDBRepository('BetreuungVermoegen')->where(['betreuterId' => $person->getId(),
            'OR' => [['aufgeloestAm' => null], ['aufgeloestAm>' => $stichtag]]])->order('name')->find() as $po) {
            $stand = $this->entityManager->getRDBRepository('BetreuungVermoegensstand')
                ->where(['postenId' => $po->getId(), 'stichtag<=' => $stichtag])->order('stichtag', 'DESC')->findOne();
            $betrag = $stand ? $euro((float) $stand->get('betrag')) . ' € (' . $d($stand->get('stichtag')) . ')' : '';

            if ($po->get('seite') === 'Verbindlichkeit') {
                $b8[] = ['glaeubiger' => (string) ($po->get('institutName') ?: $po->get('name')), 'aktenzeichen' => (string) $po->get('nummer'),
                    'forderung' => $betrag, 'titel' => (string) $po->get('titel'),
                    'rate' => $po->get('rate') ? $euro((float) $po->get('rate')) . ' €' : '', 'naechsterSchritt' => (string) $po->get('naechsterSchritt')];
            } else {
                $b7[] = ['name' => (string) $po->get('name'), 'art' => $po->get('art') . ($po->get('pKonto') ? ', P-Konto' : ''),
                    'institut' => (string) $po->get('institutName'), 'nummer' => (string) $po->get('nummer'), 'stand' => $betrag,
                    'zugriff' => (string) $po->get('zugriff'), 'nachweis' => (string) $stand?->get('nachweisName')];
            }
        }

        $zahlungen = iterator_to_array($this->entityManager->getRDBRepository('BetreuungZahlung')->where(['betreuterId' => $person->getId(),
            'beginn<=' => $stichtag, 'OR' => [['ende' => null], ['ende>=' => $stichtag]]])->order('name')->find());
        $position = fn (Entity $z) => $z->get('kategorie') ?: ($z->get('richtung') === 'Einnahme' ? 'Sonstige Einkünfte' : 'Sonstige Ausgaben');
        $b7a = [];
        $summe = ['Einnahme' => 0.0, 'Ausgabe' => 0.0];

        foreach ([...self::EINNAHMEN, ...self::AUSGABEN] as $pos) {
            $je = ['Einnahme' => 0.0, 'Ausgabe' => 0.0];
            $wege = [];

            foreach (array_filter($zahlungen, fn ($z) => $position($z) === $pos) as $z) {
                $je[$z->get('richtung')] += $this->zahlungen->monatlich($z);
                $weg = implode(', ', array_filter([(string) $z->get('zahlweg'), $z->get('faelligkeitstag') ? 'am ' . $z->get('faelligkeitstag') . '.' : '']));
                $weg !== '' && $wege[] = $z->get('name') . ': ' . $weg;
            }

            $summe['Einnahme'] += $je['Einnahme'];
            $summe['Ausgabe'] += $je['Ausgabe'];
            $b7a[] = ['position' => $pos, 'einnahme' => $je['Einnahme'] ? $euro($je['Einnahme']) : '',
                'ausgabe' => $je['Ausgabe'] ? $euro($je['Ausgabe']) : '', 'zahlweg' => implode('; ', $wege)];
        }

        $b9 = array_values(array_map(fn ($z) => ['vertrag' => (string) $z->get('name'),
            'anbieter' => implode(', ', array_filter([(string) $z->get('partnerName'), $z->get('vertragsnummer') ? 'Nr. ' . $z->get('vertragsnummer') : ''])),
            'beitrag' => $euro((float) $z->get('betrag')) . ' € ' . $z->get('turnus'), 'kuendigungsfrist' => (string) $z->get('kuendigungsfrist'),
            'bewertung' => (string) $z->get('bewertung')],
            array_filter($zahlungen, fn ($z) => $z->get('richtung') === 'Ausgabe'
                && (in_array($z->get('kategorie'), self::VERTRAEGE, true) || $z->get('vertragsnummer') || $z->get('kuendigungsfrist')))));

        $b7b = [];

        foreach (self::BEFREIUNGEN as $art => [$feld, $bis]) {
            $offen = $this->entityManager->getRDBRepository('Task')->where(['betreuterId' => $person->getId(), 'fristFeld' => $bis,
                'status!=' => ['Completed', 'Canceled']])->findOne();
            $stand = $person->get($feld);
            $b7b[] = ['art' => $art, 'stand' => is_array($stand) ? implode(', ', $stand) : (string) $stand, 'bis' => $d($person->get($bis)),
                'schritt' => $offen ? $offen->get('name') . ' (fällig ' . $d($offen->get('dateEndDate')) . ')' : ''];
        }

        $name = ' – ' . $person->get('name');
        $b7c = array_map(fn ($a) => ['pruefpunkt' => str_ends_with((string) $a->get('name'), $name) ? substr((string) $a->get('name'), 0, -strlen($name)) : (string) $a->get('name'),
            'erledigt' => $a->get('status') === 'Completed' ? $d(substr((string) ($a->get('dateCompleted') ?: $a->get('modifiedAt')), 0, 10)) : '',
            'ergebnis' => (string) $a->get('ergebnis')],
            iterator_to_array($this->entityManager->getRDBRepository('Task')->where(['fristart' => 'Vermögenssicherung', 'status!=' => 'Canceled',
                'OR' => [['betreuterId' => $person->getId()], ['parentType' => 'Betreuter', 'parentId' => $person->getId()]]])
                ->order('dateEndDate')->order('name')->find()));

        // ohne Einträge eine leere Zeile zum Ausfüllen
        $leer = fn (array $liste, array $felder) => $liste ?: [array_fill_keys($felder, '')];

        return [
            'b7' => $leer($b7, ['name', 'art', 'institut', 'nummer', 'stand', 'zugriff', 'nachweis']),
            'b7a' => $b7a,
            'b7a.einnahmen' => $euro($summe['Einnahme']),
            'b7a.ausgaben' => $euro($summe['Ausgabe']),
            'b7b' => $b7b,
            'b7c' => $leer($b7c, ['pruefpunkt', 'erledigt', 'ergebnis']),
            'b8' => $leer($b8, ['glaeubiger', 'aktenzeichen', 'forderung', 'titel', 'rate', 'naechsterSchritt']),
            'b9' => $leer($b9, ['vertrag', 'anbieter', 'beitrag', 'kuendigungsfrist', 'bewertung']),
        ];
    }
}
