<?php
/*
 * Tests: Auswertungen (Plan 14a) – Fallbelastung je Mitarbeiter:in zum Stichtag (geführt, mittellos, Wohnform, neu,
 * beendet), Fristeneinhaltung (rechtzeitig, verspätet, überfällig, offen; je Fristart), Vergütungen (beantragt,
 * festgesetzt, bezahlt, Staatskasse/betreute Person, offen, Dauer Antrag bis Zahlung), persönliche Kontakte je Akte;
 * Betreuer:innen sehen nur die eigenen Zahlen. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/auswertung-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\InjectableFactory;
use Espo\Core\ORM\Repository\Option\SaveOption;
use Espo\Core\Utils\Util;
use Espo\Modules\Betreuung\Tools\Auswertung\Auswertung;
use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;

$t = EspoTest::start();
$em = $t->em();
$nutzer = fn (string $n) => $em->createEntity('User', ['userName' => 'aw-' . strtolower($n) . '-' . Util::generateId(), 'lastName' => $n, 'type' => 'regular']);
$anna = $nutzer('Anna');
$bert = $nutzer('Bert');
$cara = $nutzer('Cara');
$fuer = fn ($u) => $t->create(InjectableFactory::class)->createWith(Auswertung::class, ['user' => $u]);
$rb = function ($p, ?string $beginn, ?string $ende = null) use ($em) {
    $v = $em->getRDBRepository('Case')->where(['betreuterId' => $p->getId(), 'vorgangsart' => AbrechnungService::VORGANGSART])->findOne()
        ?? $em->createEntity('Case', ['name' => 'Rechtliche Betreuung', 'vorgangsart' => AbrechnungService::VORGANGSART, 'status' => 'Offen',
            'betreuterId' => $p->getId()]);
    $v->set(['betreuungBeginn' => $beginn, 'betreuungEnde' => $ende]);
    $em->saveEntity($v);
};
$person = fn (string $n, $u, array $w) => $t->person($w + ['firstName' => 'AW', 'lastName' => $n, 'assignedUserId' => $u->getId()]);
$zeile = fn (array $zeilen, $u) => array_values(array_filter($zeilen, fn ($z) => $z['userId'] === $u->getId()))[0] ?? [];

// Fallbelastung
$p1 = $person('Eins', $anna, ['verguetung' => 'Mittellos (Staatskasse)', 'wohnform' => 'Stationäre Einrichtung']);
$rb($p1, '2025-05-01');
$p2 = $person('Zwei', $anna, ['verguetung' => 'Nicht mittellos (Betreute Person)', 'wohnform' => 'Eigene Wohnung', 'bestellungsdatum' => '2026-03-01']);
$rb($p2, null);
$p3 = $person('Drei', $anna, ['verguetung' => 'Mittellos (Staatskasse)']);
$rb($p3, '2020-01-01', '2026-05-31');
$p4 = $person('Vier', $bert, ['verguetung' => 'Mittellos (Staatskasse)']);
$rb($p4, '2024-01-01');

$alle = $fuer($t->em()->getEntityById('User', 'system'))->daten('2026-01-01', '2026-06-30');
check('Admin sieht alle', $alle['alle'], true);
$fa = $zeile($alle['fallbelastung']['zeilen'], $anna);
check('Fallbelastung Anna zum 30.06.', [$fa['gefuehrt'] ?? null, $fa['mittellos'] ?? null, $fa['nichtMittellos'] ?? null, $fa['stationaer'] ?? null,
    $fa['ambulant'] ?? null, $fa['neu'] ?? null, $fa['beendet'] ?? null], [2, 1, 1, 1, 1, 1, 1]);
check('Fallbelastung Bert', $zeile($alle['fallbelastung']['zeilen'], $bert)['gefuehrt'] ?? null, 1);

$nurAnna = $fuer($anna)->daten('2026-01-01', '2026-06-30');
check('Betreuer:in sieht nur die eigenen Zahlen', [$nurAnna['alle'], array_column($nurAnna['fallbelastung']['zeilen'], 'userId')],
    [false, [$anna->getId()]]);

// Persönliche Kontakte (Annas Akten)
$em->createEntity('Meeting', ['name' => 'Hausbesuch', 'status' => 'Held', 'parentType' => 'Betreuter', 'parentId' => $p1->getId(),
    'assignedUserId' => $anna->getId(), 'dateStart' => '2026-03-05 09:00:00', 'dateEnd' => '2026-03-05 10:00:00']);
$em->createEntity('Call', ['name' => 'Telefonat', 'status' => 'Held', 'parentType' => 'Betreuter', 'parentId' => $p1->getId(),
    'assignedUserId' => $anna->getId(), 'dateStart' => '2026-06-01 09:00:00', 'dateEnd' => '2026-06-01 09:10:00']);
$k = $fuer($anna)->daten('2026-01-01', '2026-06-30')['kontakte'];
check('Kontakte je Akte, ohne Kontakt zuerst', array_map(fn ($z) => [$z['name'], $z['persoenlich'], $z['telefonisch'], $z['letzter'], $z['ohneKontakt']],
    $k['zeilen']), [['AW Zwei', 0, 0, null, true], ['AW Eins', 1, 1, '2026-06-01', false]]);
check('Akten ohne Kontakt seit drei Monaten', $k['ohneKontakt'], 1);

// Fristeneinhaltung (Caras Aufgaben)
$aufgabe = function (string $name, string $faellig, string $status, ?string $erledigt, string $art) use ($em, $cara) {
    $a = $em->createEntity('Task', ['name' => $name, 'status' => $status, 'dateEndDate' => $faellig, 'fristart' => $art, 'assignedUserId' => $cara->getId()]);
    $erledigt && $em->getPDO()->prepare('UPDATE task SET date_completed = ? WHERE id = ?')->execute([$erledigt . ' 10:00:00', $a->getId()]);
};
$aufgabe('Jahresbericht rechtzeitig', '2026-02-10', 'Completed', '2026-02-09', 'Jahresbericht');
$aufgabe('Jahresbericht verspätet', '2026-03-10', 'Completed', '2026-03-15', 'Jahresbericht');
$aufgabe('Widerspruch überfällig', '2026-04-10', 'Not Started', null, 'Widerspruchsfrist');
$aufgabe('abgebrochen', '2026-05-10', 'Canceled', null, 'Widerspruchsfrist');
$aufgabe('später', '2026-08-01', 'Not Started', null, 'Jahresbericht');
$f = $fuer($cara)->daten('2026-01-01', '2026-06-30')['fristen'];
$fc = $zeile($f['zeilen'], $cara);
check('Fristen Cara', [$fc['faellig'] ?? null, $fc['rechtzeitig'] ?? null, $fc['verspaetet'] ?? null, $fc['ueberfaellig'] ?? null, $fc['offen'] ?? null,
    $fc['quote'] ?? null], [3, 1, 1, 1, 0, 33]);
check('Fristen je Fristart', array_map(fn ($z) => [$z['fristart'], $z['faellig'], $z['rechtzeitig'], $z['verspaetet'], $z['ueberfaellig'], $z['quote']],
    $f['arten']), [['Jahresbericht', 2, 1, 1, 0, 50], ['Widerspruchsfrist', 1, 0, 0, 1, 0]]);
$offen = $zeile($fuer($cara)->daten('2026-07-01', date('Y-m-d', strtotime('+1 year')))['fristen']['zeilen'], $cara);
// erledigte Jahresberichte legen ihre Folgefrist ein Jahr später an: zwei künftige (offen), „später“ liegt vor heute
check('künftig fällig: offen; vor heute fällig: überfällig', [$offen['offen'] ?? null, $offen['ueberfaellig'] ?? null], [2, 1]);

// Vergütungen (Caras Abrechnungen)
$abr = fn (array $w) => $em->createEntity('BetreuungAbrechnung', $w + ['name' => 'Abrechnung', 'art' => 'Berufsbetreuer', 'assignedUserId' => $cara->getId(),
    'betreuterId' => $p4->getId()], [SaveOption::SKIP_HOOKS => true]);
$abr(['status' => 'Bezahlt', 'antragAm' => '2026-02-01', 'festgesetztAm' => '2026-03-01', 'bezahltAm' => '2026-03-21', 'summe' => 1000,
    'summeStaatskasse' => 1000, 'summeBetreuter' => 0]);
$abr(['status' => 'Festgesetzt', 'antragAm' => '2026-05-01', 'festgesetztAm' => '2026-06-01', 'summe' => 500, 'summeStaatskasse' => 200, 'summeBetreuter' => 300]);
$abr(['status' => 'Bezahlt', 'antragAm' => '2025-11-01', 'festgesetztAm' => '2025-12-01', 'bezahltAm' => '2026-01-11', 'summe' => 800,
    'summeStaatskasse' => 0, 'summeBetreuter' => 800]);
$abr(['status' => 'Abgelehnt', 'antragAm' => '2026-04-01', 'festgesetztAm' => '2026-04-20', 'summe' => 300]);
$vc = $zeile($fuer($cara)->daten('2026-01-01', '2026-06-30')['verguetungen']['zeilen'], $cara);
check('Vergütungen Cara', [$vc['beantragt'] ?? null, $vc['festgesetzt'] ?? null, $vc['bezahlt'] ?? null, $vc['staatskasse'] ?? null,
    $vc['betreuter'] ?? null, $vc['offen'] ?? null, $vc['dauerTage'] ?? null], [1800.0, 1500.0, 1800.0, 1000.0, 800.0, 500.0, 60]);

// Nach Teams und Mitarbeiter:innen (Wunsch 15.12.2026): eine Akte in mehreren Teams zählt in jedem, die Summe einmal;
// Filter auf ein Team bzw. eine Mitarbeiter:in nur für Admins und Büro – Betreuer:innen sehen weiter nur sich selbst
$t1 = $em->createEntity('Team', ['name' => 'AW-Team Nord']);
$t2 = $em->createEntity('Team', ['name' => 'AW-Team Süd']);
foreach ([[$p1, [$t1]], [$p2, [$t1, $t2]], [$p4, [$t2]]] as [$p, $teams]) {
    $p->set('teamsIds', array_map(fn ($x) => $x->getId(), $teams));
    $em->saveEntity($p);
}
$admin = $t->em()->getEntityById('User', 'system');
$teamZeile = fn (array $zeilen, $team) => array_values(array_filter($zeilen, fn ($z) => ($z['teamId'] ?? null) === $team->getId()))[0] ?? [];
$jeTeam = $fuer($admin)->daten('2026-01-01', '2026-06-30', ['gliederung' => 'team']);
check('je Team: Akte in zwei Teams zählt in beiden', [$teamZeile($jeTeam['fallbelastung']['zeilen'], $t1)['gefuehrt'] ?? null,
    $teamZeile($jeTeam['fallbelastung']['zeilen'], $t2)['gefuehrt'] ?? null], [2, 2]);
$jeMa = $fuer($admin)->daten('2026-01-01', '2026-06-30');
check('je Team: Summe zählt jede Akte einmal (wie je Mitarbeiter:in)', [$jeTeam['fallbelastung']['summe']['gefuehrt'],
    $jeTeam['fristen']['summe']['faellig'], $jeTeam['verguetungen']['summe']['beantragt']],
    [$jeMa['fallbelastung']['summe']['gefuehrt'], $jeMa['fristen']['summe']['faellig'], $jeMa['verguetungen']['summe']['beantragt']]);
$sued = $fuer($admin)->daten('2026-01-01', '2026-06-30', ['team' => $t2->getId()]);
check('Filter Team Süd: Akten Zwei (Anna) und Vier (Bert)', [array_column($sued['fallbelastung']['zeilen'], 'gefuehrt', 'userId'),
    array_column($sued['kontakte']['zeilen'], 'name')], [[$anna->getId() => 1, $bert->getId() => 1], ['AW Vier', 'AW Zwei']]);
check('Filter Team Süd: Vergütungen der Akte Vier', $zeile($sued['verguetungen']['zeilen'], $cara)['beantragt'] ?? null, 1800.0);
$suedTeam = $fuer($admin)->daten('2026-01-01', '2026-06-30', ['team' => $t2->getId(), 'gliederung' => 'team']);
check('Filter Team Süd je Team: nur dieses Team', array_column($suedTeam['fallbelastung']['zeilen'], 'name'), ['AW-Team Süd']);
$bertNur = $fuer($admin)->daten('2026-01-01', '2026-06-30', ['benutzer' => $bert->getId()]);
check('Filter Mitarbeiter:in Bert', array_column($bertNur['fallbelastung']['zeilen'], 'userId'), [$bert->getId()]);
check('Auswahl für den Filter: Teams und Mitarbeiter:innen', [in_array($t1->getId(), array_column($jeMa['optionen']['teams'], 'id'), true),
    in_array($bert->getId(), array_column($jeMa['optionen']['benutzer'], 'id'), true)], [true, true]);
$annaFilter = $fuer($anna)->daten('2026-01-01', '2026-06-30', ['benutzer' => $bert->getId(), 'gliederung' => 'team']);
check('Betreuer:in: Filter und Gliederung wirken nicht, keine Auswahl', [array_column($annaFilter['fallbelastung']['zeilen'], 'userId'),
    $annaFilter['optionen']], [[$anna->getId()], ['teams' => [], 'benutzer' => []]]);

$t->ende();
fertig();
