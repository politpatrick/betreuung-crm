<?php
/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Espo\Modules\Betreuung\Tools\Auswertung;

use Espo\Core\AclManager;
use Espo\Entities\User;
use Espo\Modules\Betreuung\Tools\Fristen\Betreuungsende;
use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;
use Espo\ORM\Entity;
use Espo\ORM\EntityManager;

/**
 * Auswertungen (Plan 14a) für einen Zeitraum, Stichtag ist dessen Ende. Admins und wer alle Akten lesen darf
 * (Büro/Verwaltung), sehen alle Mitarbeiter:innen, alle anderen nur sich selbst (zuständig = assignedUser).
 *
 * - Fallbelastung: zum Stichtag geführte Akten (Beginn wie in der Bestandsliste: „Eigene Bestellung ab“, sonst
 *   „Betreuung wirksam seit“, sonst „Bestellt am“; Ende „Betreuung endet am“; ohne Beginn zählt der Status), mittellos,
 *   Wohnform stationär/andere (Fallpauschalen VBVG), im Zeitraum begonnen und beendet.
 * - Fristen: Aufgaben mit Fälligkeit im Zeitraum (ohne abgebrochene): rechtzeitig, verspätet erledigt, überfällig,
 *   noch offen; Quote = rechtzeitig unter den fälligen bis heute.
 * - Vergütungen: beantragt (Antrag im Zeitraum), festgesetzt und bezahlt (ohne abgelehnte), Anteil Staatskasse bzw.
 *   betreute Person am Bezahlten, offen zum Stichtag, mittlere Dauer Antrag bis Zahlung.
 * - Persönliche Kontakte je geführter Akte: Termine und Telefonate (gehalten) im Zeitraum, letzter Kontakt, ohne Kontakt
 *   seit mehr als drei Monaten.
 */
class Auswertung
{
    private const STATIONAER = 'Stationäre Einrichtung';
    private const MITTELLOS = 'Mittellos (Staatskasse)';
    private const NICHT_MITTELLOS = 'Nicht mittellos (Betreute Person)';

    /** @var array<string, string> Kennung => Name der Mitarbeiter:in */
    private array $namen = [];

    public function __construct(
        private EntityManager $entityManager,
        private AclManager $aclManager,
        private User $user,
    ) {}

    /** @return array<string, mixed> */
    public function daten(string $von, string $bis): array
    {
        $alle = $this->user->isAdmin() || $this->aclManager->getLevel($this->user, 'Betreuter', 'read') === 'all';
        $personen = $this->personen($alle);

        return [
            'zeitraum' => ['von' => $von, 'bis' => $bis],
            'alle' => $alle,
            'fallbelastung' => $this->fallbelastung($personen, $von, $bis),
            'fristen' => $this->fristen($alle, $von, $bis),
            'verguetungen' => $this->verguetungen($alle, $von, $bis),
            'kontakte' => $this->kontakte($personen, $von, $bis),
        ];
    }

    /**
     * Akten im Blick mit Beginn und Ende der Betreuung.
     *
     * @return list<array{p: Entity, beginn: ?string, ende: ?string}>
     */
    private function personen(bool $alle): array
    {
        $liste = [];
        $repo = $this->entityManager->getRDBRepository('Betreuter');

        foreach (($alle ? $repo : $repo->where(['assignedUserId' => $this->user->getId()]))->order('name')->find() as $p) {
            $rb = $this->entityManager->getRDBRepository('Case')
                ->where(['betreuterId' => $p->getId(), 'vorgangsart' => AbrechnungService::VORGANGSART])->findOne();
            $liste[] = ['p' => $p, 'beginn' => $rb?->get('abrechnungAb') ?: ($rb?->get('betreuungBeginn') ?: $p->get('bestellungsdatum')),
                'ende' => $rb?->get('betreuungEnde') ?: null];
        }

        return $liste;
    }

    /** @param array{p: Entity, beginn: ?string, ende: ?string} $a */
    private function gefuehrt(array $a, string $tag): bool
    {
        return $a['beginn']
            ? $a['beginn'] <= $tag && (!$a['ende'] || $a['ende'] >= $tag)
            : !Betreuungsende::beendet($a['p']->get('status'));
    }

    /**
     * @param list<array{p: Entity, beginn: ?string, ende: ?string}> $personen
     * @return array{zeilen: list<array<string, mixed>>, summe: array<string, mixed>}
     */
    private function fallbelastung(array $personen, string $von, string $bis): array
    {
        $leer = ['gefuehrt' => 0, 'mittellos' => 0, 'nichtMittellos' => 0, 'ohneAngabe' => 0, 'stationaer' => 0, 'ambulant' => 0,
            'neu' => 0, 'beendet' => 0];
        $je = [];

        foreach ($personen as $a) {
            $p = $a['p'];
            $z = &$je[(string) $p->get('assignedUserId')];
            $z ??= $leer;

            if ($this->gefuehrt($a, $bis)) {
                $z['gefuehrt']++;
                $z[match ($p->get('verguetung')) { self::MITTELLOS => 'mittellos', self::NICHT_MITTELLOS => 'nichtMittellos', default => 'ohneAngabe' }]++;
                $z[$p->get('wohnform') === self::STATIONAER ? 'stationaer' : 'ambulant']++;
            }

            $a['beginn'] && $a['beginn'] >= $von && $a['beginn'] <= $bis && $z['neu']++;
            $a['ende'] && $a['ende'] >= $von && $a['ende'] <= $bis && $z['beendet']++;
            unset($z);
        }

        return $this->tabelle($je, $leer);
    }

    /** @return array{zeilen: list<array<string, mixed>>, summe: array<string, mixed>, arten: list<array<string, mixed>>} */
    private function fristen(bool $alle, string $von, string $bis): array
    {
        $heute = date('Y-m-d');
        $leer = ['faellig' => 0, 'rechtzeitig' => 0, 'verspaetet' => 0, 'ueberfaellig' => 0, 'offen' => 0];
        $wo = ['status!=' => ['Canceled', 'Deferred'], 'OR' => [
            ['dateEndDate>=' => $von, 'dateEndDate<=' => $bis],
            ['dateEndDate' => null, 'dateEnd>=' => $von . ' 00:00:00', 'dateEnd<=' => $bis . ' 23:59:59'],
        ]];
        $alle || $wo['assignedUserId'] = $this->user->getId();
        $je = [];
        $arten = [];

        foreach ($this->entityManager->getRDBRepository('Task')->where($wo)->find() as $t) {
            $faellig = $t->get('dateEndDate') ?: substr((string) $t->get('dateEnd'), 0, 10);
            $erledigt = $t->get('status') === 'Completed';
            $ergebnis = match (true) {
                $erledigt => $t->get('dateCompleted') && substr((string) $t->get('dateCompleted'), 0, 10) > $faellig ? 'verspaetet' : 'rechtzeitig',
                $faellig < $heute => 'ueberfaellig',
                default => 'offen',
            };

            foreach ([&$je[(string) $t->get('assignedUserId')], &$arten[(string) $t->get('fristart') ?: 'ohne Fristart']] as &$z) {
                $z ??= $leer;
                $z['faellig']++;
                $z[$ergebnis]++;
            }

            unset($z);
        }

        ksort($arten);
        $quote = fn (array $z) => $z + ['quote' => ($n = $z['rechtzeitig'] + $z['verspaetet'] + $z['ueberfaellig'])
            ? (int) round($z['rechtzeitig'] / $n * 100) : null];
        $tabelle = $this->tabelle($je, $leer);

        return [
            'zeilen' => array_map($quote, $tabelle['zeilen']),
            'summe' => $quote($tabelle['summe']),
            'arten' => array_values(array_map(fn ($art, $z) => ['fristart' => $art] + $quote($z), array_keys($arten), $arten)),
        ];
    }

    /** @return array{zeilen: list<array<string, mixed>>, summe: array<string, mixed>} */
    private function verguetungen(bool $alle, string $von, string $bis): array
    {
        $leer = ['beantragt' => 0.0, 'festgesetzt' => 0.0, 'bezahlt' => 0.0, 'staatskasse' => 0.0, 'betreuter' => 0.0, 'offen' => 0.0, 'tage' => []];
        $im = fn (?string $d) => $d && $d >= $von && $d <= $bis;
        $repo = $this->entityManager->getRDBRepository('BetreuungAbrechnung');
        $je = [];

        foreach (($alle ? $repo : $repo->where(['assignedUserId' => $this->user->getId()]))->find() as $a) {
            $z = &$je[(string) $a->get('assignedUserId')];
            $z ??= $leer;
            $summe = (float) $a->get('summe');
            $abgelehnt = $a->get('status') === 'Abgelehnt';

            $im($a->get('antragAm')) && $z['beantragt'] += $summe;
            !$abgelehnt && $im($a->get('festgesetztAm')) && $z['festgesetzt'] += $summe;

            if (!$abgelehnt && $im($a->get('bezahltAm'))) {
                $z['bezahlt'] += $summe;
                $z['staatskasse'] += (float) $a->get('summeStaatskasse');
                $z['betreuter'] += (float) $a->get('summeBetreuter');
                $a->get('antragAm') && $z['tage'][] = (strtotime($a->get('bezahltAm')) - strtotime($a->get('antragAm'))) / 86400;
            }

            if (!$abgelehnt && $a->get('festgesetztAm') && $a->get('festgesetztAm') <= $bis && (!$a->get('bezahltAm') || $a->get('bezahltAm') > $bis)) {
                $z['offen'] += $summe;
            }

            unset($z);
        }

        $dauer = fn (array $z) => array_diff_key($z, ['tage' => 0]) + ['dauerTage' => $z['tage'] ? (int) round(array_sum($z['tage']) / count($z['tage'])) : null];
        $tabelle = $this->tabelle($je, $leer, fn ($a, $b) => is_array($a) ? [...$a, ...$b] : $a + $b);

        return ['zeilen' => array_map($dauer, $tabelle['zeilen']), 'summe' => $dauer($tabelle['summe'])];
    }

    /**
     * @param list<array{p: Entity, beginn: ?string, ende: ?string}> $personen
     * @return array{zeilen: list<array<string, mixed>>, ohneKontakt: int}
     */
    private function kontakte(array $personen, string $von, string $bis): array
    {
        $grenze = date('Y-m-d', strtotime("$bis -3 months"));
        $zeilen = [];

        foreach ($personen as $a) {
            if (!$this->gefuehrt($a, $bis)) {
                continue;
            }

            $p = $a['p'];
            $anzahl = [];
            $letzter = null;

            foreach (['Meeting' => 'persoenlich', 'Call' => 'telefonisch'] as $typ => $art) {
                $gehalten = ['parentType' => 'Betreuter', 'parentId' => $p->getId(), 'status' => 'Held'];
                $anzahl[$art] = $this->entityManager->getRDBRepository($typ)
                    ->where($gehalten + ['dateStart>=' => $von . ' 00:00:00', 'dateStart<=' => $bis . ' 23:59:59'])->count();
                $l = $this->entityManager->getRDBRepository($typ)->where($gehalten + ['dateStart<=' => $bis . ' 23:59:59'])
                    ->order('dateStart', 'DESC')->findOne()?->get('dateStart');
                $l && ($letzter === null || substr($l, 0, 10) > $letzter) && $letzter = substr($l, 0, 10);
            }

            $zeilen[] = ['personId' => $p->getId(), 'name' => (string) $p->get('name'), 'userName' => $this->name((string) $p->get('assignedUserId')),
                ...$anzahl, 'letzter' => $letzter, 'ohneKontakt' => !$letzter || $letzter < $grenze];
        }

        usort($zeilen, fn ($x, $y) => [$x['ohneKontakt'] ? 0 : 1, $x['name']] <=> [$y['ohneKontakt'] ? 0 : 1, $y['name']]);

        return ['zeilen' => $zeilen, 'ohneKontakt' => count(array_filter($zeilen, fn ($z) => $z['ohneKontakt']))];
    }

    /**
     * Zeilen je Mitarbeiter:in (nach Name) und Summe.
     *
     * @param array<string, array<string, mixed>> $je
     * @param array<string, mixed> $leer
     * @return array{zeilen: list<array<string, mixed>>, summe: array<string, mixed>}
     */
    private function tabelle(array $je, array $leer, ?callable $plus = null): array
    {
        $plus ??= fn ($a, $b) => $a + $b;
        $summe = $leer;
        $zeilen = [];

        foreach ($je as $userId => $z) {
            $zeilen[] = ['userId' => $userId ?: null, 'name' => $userId ? $this->name($userId) : 'ohne Zuständigkeit'] + $z;

            foreach ($z as $k => $v) {
                $summe[$k] = $plus($summe[$k], $v);
            }
        }

        usort($zeilen, fn ($x, $y) => strcmp($x['name'], $y['name']));

        return ['zeilen' => $zeilen, 'summe' => $summe];
    }

    private function name(string $userId): string
    {
        return $this->namen[$userId] ??= (string) ($this->entityManager->getEntityById('User', $userId)?->get('name') ?? '–');
    }
}
