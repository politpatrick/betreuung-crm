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
 *
 * Admins und Büro können auf ein Team (Teams der Akte) und eine Mitarbeiter:in eingrenzen und je Team statt je
 * Mitarbeiter:in gliedern (Wunsch des Nutzers, 15.12.2026): Eine Akte in mehreren Teams zählt in jedem, die Summe jede
 * Akte einmal; Aufgaben und Vergütungen gehören zum Team ihrer Akte.
 */
class Auswertung
{
    private const STATIONAER = 'Stationäre Einrichtung';
    private const MITTELLOS = 'Mittellos (Staatskasse)';
    private const NICHT_MITTELLOS = 'Nicht mittellos (Betreute Person)';

    /** @var array<string, string> Kennung => Name der Mitarbeiter:in */
    private array $namen = [];

    /** Zeilen je Team statt je Mitarbeiter:in */
    private bool $jeTeam = false;
    private ?string $team = null;

    /** @var array<string, list<string>> Akte => Teams */
    private array $aktenTeams = [];

    /** @var array<string, string> Team => Name */
    private array $teamNamen = [];

    public function __construct(
        private EntityManager $entityManager,
        private AclManager $aclManager,
        private User $user,
    ) {}

    /**
     * @param array{team?: ?string, benutzer?: ?string, gliederung?: ?string} $auswahl nur für Admins und Büro wirksam
     * @return array<string, mixed>
     */
    public function daten(string $von, string $bis, array $auswahl = []): array
    {
        $alle = $this->user->isAdmin() || $this->aclManager->getLevel($this->user, 'Betreuter', 'read') === 'all';
        $this->team = $alle ? ((string) ($auswahl['team'] ?? '') ?: null) : null;
        $benutzer = $alle ? ((string) ($auswahl['benutzer'] ?? '') ?: null) : null;
        $this->jeTeam = $alle && ($auswahl['gliederung'] ?? '') === 'team';
        $this->aktenTeams = $this->aktenTeams();
        $this->teamNamen = [];

        foreach ($this->entityManager->getRDBRepository('Team')->order('name')->find() as $t) {
            $this->teamNamen[$t->getId()] = (string) $t->get('name');
        }

        // Wer gezählt wird: eigene Zahlen, sonst alle – eingegrenzt auf eine Mitarbeiter:in und die Akten eines Teams
        $filter = $alle ? [] : ['assignedUserId' => $this->user->getId()];
        $benutzer && $filter['assignedUserId'] = $benutzer;

        if ($this->team) {
            $filter['betreuterId'] = array_keys(array_filter($this->aktenTeams, fn ($t) => in_array($this->team, $t, true))) ?: ['-'];
        }

        $personen = $this->personen($filter);

        return [
            'zeitraum' => ['von' => $von, 'bis' => $bis],
            'alle' => $alle,
            'auswahl' => ['team' => $this->team, 'benutzer' => $benutzer, 'gliederung' => $this->jeTeam ? 'team' : 'mitarbeiter'],
            'optionen' => $alle ? $this->optionen() : ['teams' => [], 'benutzer' => []],
            'fallbelastung' => $this->fallbelastung($personen, $von, $bis),
            'fristen' => $this->fristen($filter, $von, $bis),
            'verguetungen' => $this->verguetungen($filter, $von, $bis),
            'kontakte' => $this->kontakte($personen, $von, $bis),
        ];
    }

    /**
     * Teams je Akte (Teams der betreuten Person).
     *
     * @return array<string, list<string>>
     */
    private function aktenTeams(): array
    {
        $liste = [];
        $abfrage = $this->entityManager->getPDO()
            ->query("SELECT entity_id, team_id FROM entity_team WHERE entity_type = 'Betreuter' AND deleted = 0");

        foreach ($abfrage ?: [] as $zeile) {
            $liste[(string) $zeile['entity_id']][] = (string) $zeile['team_id'];
        }

        return $liste;
    }

    /**
     * Auswahl für die Filter: Teams und aktive Mitarbeiter:innen.
     *
     * @return array{teams: list<array{id: string, name: string}>, benutzer: list<array{id: string, name: string}>}
     */
    private function optionen(): array
    {
        $benutzer = [];

        foreach ($this->entityManager->getRDBRepository('User')->where(['isActive' => true, 'type' => ['regular', 'admin']])
            ->order('name')->find() as $u) {
            $benutzer[] = ['id' => $u->getId(), 'name' => (string) $u->get('name')];
        }

        return [
            'teams' => array_map(fn ($id, $name) => ['id' => (string) $id, 'name' => $name], array_keys($this->teamNamen), $this->teamNamen),
            'benutzer' => $benutzer,
        ];
    }

    /**
     * Zeilen, in die ein Eintrag zählt: seine Mitarbeiter:in bzw. die Teams seiner Akte (bei Filter nur dieses Team).
     *
     * @return list<string>
     */
    private function schluessel(?string $userId, ?string $betreuterId): array
    {
        if (!$this->jeTeam) {
            return [(string) $userId];
        }

        $teams = $this->aktenTeams[(string) $betreuterId] ?? [];
        $this->team && $teams = array_values(array_intersect($teams, [$this->team]));

        return $teams ?: [''];
    }

    /**
     * Einen Eintrag zählen: in jede seiner Zeilen und einmal in die Summe.
     *
     * @param array<string, array<string, mixed>> $je
     * @param array<string, mixed> $summe
     * @param list<string> $schluessel
     * @param array<string, mixed> $leer
     */
    private function zaehle(array &$je, array &$summe, array $schluessel, array $leer, callable $plus): void
    {
        foreach ($schluessel as $s) {
            $je[$s] ??= $leer;
            $plus($je[$s]);
        }

        $plus($summe);
    }

    /**
     * Akten im Blick mit Beginn und Ende der Betreuung.
     *
     * @param array<string, mixed> $filter assignedUserId, betreuterId
     * @return list<array{p: Entity, beginn: ?string, ende: ?string}>
     */
    private function personen(array $filter): array
    {
        $liste = [];
        $wo = array_diff_key($filter, ['betreuterId' => 0]) + (isset($filter['betreuterId']) ? ['id' => $filter['betreuterId']] : []);

        foreach ($this->entityManager->getRDBRepository('Betreuter')->where($wo)->order('name')->find() as $p) {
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
        $summe = $leer;

        foreach ($personen as $a) {
            $p = $a['p'];
            $gefuehrt = $this->gefuehrt($a, $bis);

            $this->zaehle($je, $summe, $this->schluessel($p->get('assignedUserId'), $p->getId()), $leer,
                function (array &$z) use ($a, $p, $gefuehrt, $von, $bis) {
                    if ($gefuehrt) {
                        $z['gefuehrt']++;
                        $z[match ($p->get('verguetung')) {
                            self::MITTELLOS => 'mittellos',
                            self::NICHT_MITTELLOS => 'nichtMittellos',
                            default => 'ohneAngabe',
                        }]++;
                        $z[$p->get('wohnform') === self::STATIONAER ? 'stationaer' : 'ambulant']++;
                    }

                    $a['beginn'] && $a['beginn'] >= $von && $a['beginn'] <= $bis && $z['neu']++;
                    $a['ende'] && $a['ende'] >= $von && $a['ende'] <= $bis && $z['beendet']++;
                });
        }

        return $this->tabelle($je, $summe);
    }

    /**
     * @param array<string, mixed> $filter assignedUserId, betreuterId
     * @return array{zeilen: list<array<string, mixed>>, summe: array<string, mixed>, arten: list<array<string, mixed>>}
     */
    private function fristen(array $filter, string $von, string $bis): array
    {
        $heute = date('Y-m-d');
        $leer = ['faellig' => 0, 'rechtzeitig' => 0, 'verspaetet' => 0, 'ueberfaellig' => 0, 'offen' => 0];
        $wo = $filter + ['status!=' => ['Canceled', 'Deferred'], 'OR' => [
            ['dateEndDate>=' => $von, 'dateEndDate<=' => $bis],
            ['dateEndDate' => null, 'dateEnd>=' => $von . ' 00:00:00', 'dateEnd<=' => $bis . ' 23:59:59'],
        ]];
        $je = [];
        $summe = $leer;
        $arten = [];

        foreach ($this->entityManager->getRDBRepository('Task')->where($wo)->find() as $t) {
            $faellig = $t->get('dateEndDate') ?: substr((string) $t->get('dateEnd'), 0, 10);
            $erledigt = $t->get('status') === 'Completed';
            $ergebnis = match (true) {
                $erledigt => $t->get('dateCompleted') && substr((string) $t->get('dateCompleted'), 0, 10) > $faellig ? 'verspaetet' : 'rechtzeitig',
                $faellig < $heute => 'ueberfaellig',
                default => 'offen',
            };
            $zaehlen = function (array &$z) use ($ergebnis) {
                $z['faellig']++;
                $z[$ergebnis]++;
            };

            $this->zaehle($je, $summe, $this->schluessel($t->get('assignedUserId'), $t->get('betreuterId')), $leer, $zaehlen);
            $art = (string) $t->get('fristart') ?: 'ohne Fristart';
            $arten[$art] ??= $leer;
            $zaehlen($arten[$art]);
        }

        ksort($arten);
        $quote = fn (array $z) => $z + ['quote' => ($n = $z['rechtzeitig'] + $z['verspaetet'] + $z['ueberfaellig'])
            ? (int) round($z['rechtzeitig'] / $n * 100) : null];
        $tabelle = $this->tabelle($je, $summe);

        return [
            'zeilen' => array_map($quote, $tabelle['zeilen']),
            'summe' => $quote($tabelle['summe']),
            'arten' => array_values(array_map(fn ($art, $z) => ['fristart' => $art] + $quote($z), array_keys($arten), $arten)),
        ];
    }

    /**
     * @param array<string, mixed> $filter assignedUserId, betreuterId
     * @return array{zeilen: list<array<string, mixed>>, summe: array<string, mixed>}
     */
    private function verguetungen(array $filter, string $von, string $bis): array
    {
        $leer = ['beantragt' => 0.0, 'festgesetzt' => 0.0, 'bezahlt' => 0.0, 'staatskasse' => 0.0, 'betreuter' => 0.0, 'offen' => 0.0, 'tage' => []];
        $im = fn (?string $d) => $d && $d >= $von && $d <= $bis;
        $je = [];
        $gesamt = $leer;

        foreach ($this->entityManager->getRDBRepository('BetreuungAbrechnung')->where($filter)->find() as $a) {
            $summe = (float) $a->get('summe');
            $abgelehnt = $a->get('status') === 'Abgelehnt';

            $this->zaehle($je, $gesamt, $this->schluessel($a->get('assignedUserId'), $a->get('betreuterId')), $leer,
                function (array &$z) use ($a, $summe, $abgelehnt, $im, $bis) {
                    $im($a->get('antragAm')) && $z['beantragt'] += $summe;
                    !$abgelehnt && $im($a->get('festgesetztAm')) && $z['festgesetzt'] += $summe;

                    if (!$abgelehnt && $im($a->get('bezahltAm'))) {
                        $z['bezahlt'] += $summe;
                        $z['staatskasse'] += (float) $a->get('summeStaatskasse');
                        $z['betreuter'] += (float) $a->get('summeBetreuter');
                        $a->get('antragAm') && $z['tage'][] = (strtotime($a->get('bezahltAm')) - strtotime($a->get('antragAm'))) / 86400;
                    }

                    if (!$abgelehnt && $a->get('festgesetztAm') && $a->get('festgesetztAm') <= $bis
                        && (!$a->get('bezahltAm') || $a->get('bezahltAm') > $bis)) {
                        $z['offen'] += $summe;
                    }
                });
        }

        $dauer = fn (array $z) => array_diff_key($z, ['tage' => 0]) + ['dauerTage' => $z['tage'] ? (int) round(array_sum($z['tage']) / count($z['tage'])) : null];
        $tabelle = $this->tabelle($je, $gesamt);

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
     * Zeilen je Mitarbeiter:in bzw. Team (nach Name) und die Summe (jeder Eintrag einmal).
     *
     * @param array<string, array<string, mixed>> $je
     * @param array<string, mixed> $summe
     * @return array{zeilen: list<array<string, mixed>>, summe: array<string, mixed>}
     */
    private function tabelle(array $je, array $summe): array
    {
        $zeilen = [];

        foreach ($je as $schluessel => $z) {
            $schluessel = (string) $schluessel;
            $zeilen[] = ($this->jeTeam
                ? ['teamId' => $schluessel ?: null, 'name' => $schluessel ? ($this->teamNamen[$schluessel] ?? '–') : 'ohne Team']
                : ['userId' => $schluessel ?: null, 'name' => $schluessel ? $this->name($schluessel) : 'ohne Zuständigkeit']) + $z;
        }

        usort($zeilen, fn ($x, $y) => strcmp($x['name'], $y['name']));

        return ['zeilen' => $zeilen, 'summe' => $summe];
    }

    private function name(string $userId): string
    {
        return $this->namen[$userId] ??= (string) ($this->entityManager->getEntityById('User', $userId)?->get('name') ?? '–');
    }
}
