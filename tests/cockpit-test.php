<?php
/*
 * Tests (Plan 5): Fristen-Cockpit – überfällige Aufgaben, Fälliges der nächsten 14 Tage, Berichte je Person mit Status
 * (auch „keine Berichtsfrist“) und Personen ohne persönlichen Kontakt seit der Warnfrist; Umfang „meine“ oder „alle“.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/cockpit-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Migration\Cockpit as CockpitMigration;
use Espo\Modules\Betreuung\Tools\Cockpit\Cockpit;

$t = EspoTest::start();
$em = $t->em();
$heute = '2026-12-14';

$ich = $em->getRDBRepository('User')->where(['type' => 'admin', 'isActive' => true])->findOne();
$kollegin = $em->createEntity('User', ['userName' => 'cockpit-test-' . uniqid(), 'lastName' => 'Kollegin', 'type' => 'regular', 'isActive' => true]);

$p1 = $t->person(['lastName' => 'Cockpit-Eins', 'status' => 'Aktiv', 'assignedUserId' => $ich->getId(), 'letzterKontakt' => '2026-12-01']);
$p2 = $t->person(['lastName' => 'Cockpit-Zwei', 'status' => 'Aktiv', 'assignedUserId' => $ich->getId(), 'letzterKontakt' => '2026-08-01']);
$p3 = $t->person(['lastName' => 'Cockpit-Drei', 'status' => 'Aktiv', 'assignedUserId' => $kollegin->getId()]);
$ruhend = $t->person(['lastName' => 'Cockpit-Ruhend', 'status' => 'Ruhend', 'assignedUserId' => $ich->getId()]);
// Personen anderer Tests/Beispiele beim Prüfen ausblenden: nur die hier angelegten zählen
$meine = [$p1->getId(), $p2->getId(), $p3->getId(), $ruhend->getId()];

$aufgabe = fn (string $name, string $faellig, array $mehr = []) => $em->createEntity('Task', $mehr + ['name' => $name,
    'status' => 'Not Started', 'dateEndDate' => $faellig, 'assignedUserId' => $ich->getId(), 'parentType' => 'Betreuter', 'parentId' => $p1->getId()]);
// Personen ohne eigene Berichtsfrist erhalten beim Anlegen automatische Fristen – für einen klaren Ausgangsstand entfernen
foreach ($em->getRDBRepository('Task')->where(['betreuterId' => $meine])->find() as $alt) {
    $em->removeEntity($alt);
}

$aufgabe('Antrag Wohngeld', '2026-12-10');
$aufgabe('Widerspruch prüfen', '2026-12-20', ['fristart' => 'Widerspruchsfrist']);
$aufgabe('Später', '2027-02-01');
$aufgabe('Schon erledigt', '2026-12-01', ['status' => 'Completed']);
$aufgabe('Jahresbericht 2026', '2026-12-22', ['fristart' => 'Jahresbericht']);
$aufgabe('Jahresbericht Zwei', '2027-03-01', ['fristart' => 'Jahresbericht', 'parentId' => $p2->getId()]);
$aufgabe('Rechnungslegung Drei', '2026-11-30', ['fristart' => 'Rechnungslegung', 'parentId' => $p3->getId(), 'assignedUserId' => $kollegin->getId()]);

$c = $t->create(Cockpit::class);
$nur = fn (array $liste, string $schluessel = 'personId') => array_values(array_filter($liste, fn ($z) => in_array($z[$schluessel] ?? null, $meine, true)));

$mein = $c->daten($ich, 'mein', $heute);
check('überfällig (meine): nur offene, fällig vor heute', array_column($nur($mein['ueberfaellig']), 'name'), ['Antrag Wohngeld']);
check('nächste 14 Tage (meine), nach Datum', array_column($nur($mein['bald']), 'name'), ['Widerspruch prüfen', 'Jahresbericht 2026']);

$alle = $c->daten($ich, 'alle', $heute);
check('überfällig (alle): auch die der Kollegin', array_column($nur($alle['ueberfaellig']), 'name'), ['Rechnungslegung Drei', 'Antrag Wohngeld']);

check('Berichte je Person (meine): nächste Frist und Status', array_map(fn ($z) => [$z['person'], $z['frist'], $z['status']], $nur($mein['berichte'])),
    [['Test Cockpit-Eins', '2026-12-22', 'bald'], ['Test Cockpit-Zwei', '2027-03-01', 'geplant']]);
check('Berichte (alle): überfällige zuerst, ohne ruhende Akte', array_map(fn ($z) => [$z['person'], $z['status']], $nur($alle['berichte'])),
    [['Test Cockpit-Drei', 'ueberfaellig'], ['Test Cockpit-Eins', 'bald'], ['Test Cockpit-Zwei', 'geplant']]);

$em->removeEntity($em->getRDBRepository('Task')->where(['name' => 'Jahresbericht Zwei'])->findOne());
check('aktive Person ohne Berichtsfrist wird gemeldet', array_map(fn ($z) => [$z['person'], $z['status']], $nur($c->daten($ich, 'mein', $heute)['berichte'])),
    [['Test Cockpit-Zwei', 'keine'], ['Test Cockpit-Eins', 'bald']]);

check('ohne Kontakt (alle): noch nie zuerst, dann am längsten her; ruhende nicht', array_map(fn ($z) => [$z['person'], $z['tage']], $nur($alle['ohneKontakt'])),
    [['Test Cockpit-Drei', null], ['Test Cockpit-Zwei', 135]]);
check('Warnfrist in Monaten wird mitgeliefert', $alle['kontaktMonate'], 3);

// Bestand: das Cockpit kommt einmal oben ins Dashboard der Erweiterung, die übrigen Kacheln rücken nach unten;
// eigene Dashboards ohne die Standardkacheln und solche mit Cockpit bleiben unverändert
$standard = [(object) ['name' => 'My Espo', 'layout' => [(object) ['id' => 'bt-aufgaben', 'name' => 'Tasks', 'x' => 0, 'y' => 0, 'width' => 2, 'height' => 4]]]];
[$neu, $opt] = CockpitMigration::einfuegen($standard, (object) []);
check('Dashboard: Cockpit oben, Rest darunter', array_map(fn ($k) => [$k->id, $k->y], $neu[0]->layout), [['bt-cockpit', 0], ['bt-aufgaben', 5]]);
check('Dashboard: Optionen mit Titel und Umfang', [$opt->{'bt-cockpit'}->title ?? null, $opt->{'bt-cockpit'}->umfang ?? null], ['Fristen-Cockpit', 'mein']);
check('Dashboard: zweites Mal und fremdes Dashboard unverändert', [CockpitMigration::einfuegen($neu, $opt), CockpitMigration::einfuegen(
    [(object) ['name' => 'Eigen', 'layout' => [(object) ['id' => 'x1', 'name' => 'Stream', 'x' => 0, 'y' => 0, 'width' => 4, 'height' => 4]]]], (object) [])],
    [null, null]);

$t->ende();
fertig();
