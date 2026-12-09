<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Haushaltsbuch;

use Espo\Core\Utils\Metadata;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Rechnungslegung (§ 1865 BGB, Plan 2c.14) aus den Kontobewegungen: je Konto bzw. Kasse Anfangsbestand, Einnahmen,
 * Ausgaben, rechnerischer Endbestand und Kontostand laut Stand am letzten Tag; Einnahmen und Ausgaben nach Kategorien
 * (Umbuchungen zwischen eigenen Konten gesondert) und die Einzelaufstellung.
 */
class Rechnungslegung
{
    /** Diese Arten gehören immer in die Rechnungslegung, andere nur mit Buchungen im Zeitraum. */
    private const KONTEN = ['Girokonto', 'Bargeld'];
    private const OHNE = 'Nicht zugeordnet';

    public function __construct(
        private EntityManager $entityManager,
        private Metadata $metadata,
        private Buchungen $buchungen,
    ) {}

    /** @return array<string, mixed> */
    public function daten(string $personId, string $von, string $bis): array
    {
        $vorTag = date('Y-m-d', strtotime("$von -1 day"));
        $posten = $this->entityManager->getRDBRepository('BetreuungVermoegen')->where([
            'betreuterId' => $personId, 'seite!=' => 'Verbindlichkeit',
            'OR' => [['eroeffnetAm' => null], ['eroeffnetAm<=' => $bis]],
            'AND' => [['OR' => [['aufgeloestAm' => null], ['aufgeloestAm>=' => $von]]]],
        ])->order('name')->find();
        $konten = [];
        $alle = [];
        $ein = [];
        $aus = [];
        $umbuchungen = 0.0;

        foreach ($posten as $po) {
            $liste = iterator_to_array($this->entityManager->getRDBRepository('BetreuungBuchung')
                ->where(['postenId' => $po->getId(), 'datum>=' => $von, 'datum<=' => $bis])->order('datum')->order('createdAt')->find());

            if (!$liste && !in_array($po->get('art'), self::KONTEN, true)) {
                continue;
            }

            $k = ['id' => $po->getId(), 'bezeichnung' => (string) $po->get('name'), 'art' => (string) $po->get('art'), 'nummer' => (string) $po->get('nummer'),
                'anfang' => $this->buchungen->bestand($po->getId(), $vorTag), 'einnahmen' => 0.0, 'ausgaben' => 0.0, 'umbuchungen' => 0.0];

            foreach ($liste as $b) {
                $betrag = (float) $b->get('betrag');
                $kat = (string) $b->get('kategorie') ?: self::OHNE;
                $alle[] = ['datum' => $b->get('datum'), 'konto' => $k['bezeichnung'], 'gegenseite' => (string) $b->get('gegenseite'),
                    'zweck' => trim(preg_replace('/\s+/u', ' ', (string) $b->get('verwendungszweck')) ?? ''), 'kategorie' => $kat, 'betrag' => $betrag];

                if ($kat === Buchungen::UMBUCHUNG) {
                    $k['umbuchungen'] += $betrag;
                    $umbuchungen += $betrag;
                } elseif ($betrag > 0) {
                    $k['einnahmen'] += $betrag;
                    $ein[$kat] = ($ein[$kat] ?? 0) + $betrag;
                } else {
                    $k['ausgaben'] -= $betrag;
                    $aus[$kat] = ($aus[$kat] ?? 0) - $betrag;
                }
            }

            // Abgleich mit dem letzten Stand im Zeitraum: rechnerischer Bestand an dessen Tag gegen den Stand
            $stand = $this->entityManager->getRDBRepository('BetreuungVermoegensstand')
                ->where(['postenId' => $po->getId(), 'stichtag>=' => $von, 'stichtag<=' => $bis])
                ->order('stichtag', 'DESC')->order('createdAt', 'DESC')->findOne();
            $k = array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $k);
            $k['ende'] = round($k['anfang'] + $k['einnahmen'] - $k['ausgaben'] + $k['umbuchungen'], 2);
            $k['kontostand'] = $stand ? round((float) $stand->get('betrag'), 2) : null;
            $k['kontostandVom'] = $stand?->get('stichtag');
            $k['differenz'] = $stand ? round($k['anfang'] + array_sum(array_map(fn ($b) => (float) $b->get('betrag'),
                array_filter($liste, fn ($b) => $b->get('datum') <= $stand->get('stichtag')))) - $k['kontostand'], 2) : null;
            $konten[] = $k;
        }

        usort($alle, fn ($a, $b) => $a['datum'] <=> $b['datum']);
        $reihe = array_flip([...array_values(array_filter((array) $this->metadata->get(['entityDefs', 'BetreuungBuchung', 'fields', 'kategorie', 'options']))), self::OHNE]);
        $gruppen = function (array $summen) use ($reihe) {
            uksort($summen, fn ($a, $b) => ($reihe[$a] ?? 99) <=> ($reihe[$b] ?? 99));

            return array_map(fn ($k, $v) => ['kategorie' => $k, 'betrag' => round($v, 2)], array_keys($summen), $summen);
        };
        $summe = fn (string $f) => round(array_sum(array_column($konten, $f)), 2);

        return [
            'von' => $von, 'bis' => $bis, 'konten' => $konten,
            'einnahmen' => $gruppen($ein), 'ausgaben' => $gruppen($aus),
            'summeEinnahmen' => round(array_sum($ein), 2), 'summeAusgaben' => round(array_sum($aus), 2),
            'umbuchungen' => round($umbuchungen, 2), 'anfang' => $summe('anfang'), 'ende' => $summe('ende'),
            'ohneKategorie' => count(array_filter($alle, fn ($b) => $b['kategorie'] === self::OHNE)),
            'buchungen' => $alle,
        ];
    }

    /**
     * Platzhalter für die Briefvorlage „Rechnungslegung“: Zeitraum ein Jahr bis zum Stichtag (frühestens ab Bestellung).
     *
     * @return array<string, string|list<array<string, string>>>
     */
    public function platzhalter(Entity $p, string $stichtag): array
    {
        $von = date('Y-m-d', strtotime("$stichtag -1 year +1 day"));
        $von = max($von, (string) ($p->get('bestellungsdatum') ?: $von));
        $d = $this->daten($p->getId(), $von, $stichtag);
        $euro = fn (?float $b) => $b === null ? '' : number_format($b, 2, ',', '.');
        $datum = fn (string $t) => date('d.m.Y', strtotime($t));
        $leer = fn (array $z) => [array_map(fn () => '', $z)];
        $konten = array_map(fn ($k) => ['bezeichnung' => $k['bezeichnung'], 'nummer' => $k['nummer'], 'anfang' => $euro($k['anfang']),
            'einnahmen' => $euro($k['einnahmen']), 'ausgaben' => $euro($k['ausgaben']), 'umbuchungen' => $euro($k['umbuchungen']),
            'ende' => $euro($k['ende']), 'kontostand' => $k['kontostand'] === null ? 'kein Stand'
                : $euro($k['kontostand']) . ($k['kontostandVom'] !== $d['bis'] ? ' (' . $datum($k['kontostandVom']) . ')' : '')], $d['konten']);
        $gruppen = fn (array $l) => array_map(fn ($g) => ['kategorie' => $g['kategorie'], 'betrag' => $euro($g['betrag'])], $l);
        $hinweise = [];
        $d['ohneKategorie'] && $hinweise[] = "{$d['ohneKategorie']} Buchung(en) ohne Kategorie.";

        foreach ($d['konten'] as $k) {
            $k['kontostandVom'] !== $stichtag && $hinweise[] = "{$k['bezeichnung']}: kein Kontostand zum {$datum($stichtag)} erfasst"
                . ($k['kontostandVom'] ? " (letzter vom {$datum($k['kontostandVom'])})." : '.');
            $k['differenz'] && $hinweise[] = "{$k['bezeichnung']}: rechnerischer Bestand weicht um {$euro($k['differenz'])} € vom Kontostand ab.";
        }

        return [
            'rechnung.zeitraum' => $datum($von) . ' bis ' . $datum($stichtag),
            'rechnung.konten' => $konten ?: $leer(['bezeichnung' => '', 'nummer' => '', 'anfang' => '', 'einnahmen' => '', 'ausgaben' => '',
                'umbuchungen' => '', 'ende' => '', 'kontostand' => '']),
            'rechnung.einnahmen' => $gruppen($d['einnahmen']) ?: $leer(['kategorie' => '', 'betrag' => '']),
            'rechnung.ausgaben' => $gruppen($d['ausgaben']) ?: $leer(['kategorie' => '', 'betrag' => '']),
            'rechnung.buchungen' => array_map(fn ($b) => ['datum' => $datum($b['datum']), 'konto' => $b['konto'], 'gegenseite' => $b['gegenseite'],
                'zweck' => mb_strimwidth($b['zweck'], 0, 80, '…'), 'kategorie' => $b['kategorie'],
                'einnahme' => $b['betrag'] > 0 ? $euro($b['betrag']) : '', 'ausgabe' => $b['betrag'] < 0 ? $euro(-$b['betrag']) : ''], $d['buchungen'])
                ?: $leer(['datum' => '', 'konto' => '', 'gegenseite' => '', 'zweck' => '', 'kategorie' => '', 'einnahme' => '', 'ausgabe' => '']),
            'rechnung.anfang' => $euro($d['anfang']),
            'rechnung.ende' => $euro($d['ende']),
            'rechnung.einnahmen.summe' => $euro($d['summeEinnahmen']),
            'rechnung.ausgaben.summe' => $euro($d['summeAusgaben']),
            'rechnung.umbuchungen' => $euro($d['umbuchungen']),
            'rechnung.hinweise' => implode("\n", $hinweise),
        ];
    }
}
