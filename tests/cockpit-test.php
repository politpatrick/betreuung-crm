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
$md2 = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->get('metadata');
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

// Termine: geplante von heute bis in 7 Tagen, nach Beginn; abgehaltene, spätere und fremde nicht
$termin = fn (string $name, string $beginn, array $mehr = []) => $em->createEntity('Meeting', $mehr + ['name' => $name, 'status' => 'Planned',
    'dateStart' => $beginn, 'dateEnd' => $beginn, 'assignedUserId' => $ich->getId(), 'parentType' => 'Betreuter', 'parentId' => $p1->getId()]);
$termin('Hausbesuch', '2026-12-15 09:00:00', ['ort' => 'Lindenallee 12']);
$termin('Heute früh', '2026-12-14 07:30:00');
$termin('Schon gehalten', '2026-12-14 08:00:00', ['status' => 'Held']);
$termin('Nächster Monat', '2027-01-20 10:00:00');
$termin('Termin Kollegin', '2026-12-16 10:00:00', ['assignedUserId' => $kollegin->getId()]);
$nurTermine = fn (array $l) => array_values(array_filter($l, fn ($z) => str_contains($z['name'], 'Hausbesuch') || str_contains($z['name'], 'Heute')
    || str_contains($z['name'], 'gehalten') || str_contains($z['name'], 'Monat') || str_contains($z['name'], 'Kollegin')));
$d = $c->daten($ich, 'mein', $heute);
check('Termine (meine): heute bis 7 Tage, nach Beginn, mit Ort und Person', array_map(fn ($z) => [$z['name'], $z['ort'], $z['personId'], $z['person']],
    $nurTermine($d['termine'])), [['Heute früh', null, $p1->getId(), 'Test Cockpit-Eins'], ['Hausbesuch', 'Lindenallee 12', $p1->getId(), 'Test Cockpit-Eins']]);
check('Termine (alle): auch die der Kollegin', array_column($nurTermine($c->daten($ich, 'alle', $heute)['termine']), 'name'),
    ['Heute früh', 'Hausbesuch', 'Termin Kollegin']);

// E-Mails: ungelesene im eigenen Posteingang (neueste zuerst) und eingegangene ohne Akte (90 Tage)
$vorher = $c->daten($ich, 'mein', $heute)['emails'];
$mail = fn (string $betreff, string $datum, bool $gelesen, ?string $person = null) => (function () use ($em, $ich, $betreff, $datum, $gelesen, $person) {
    $m = $em->createEntity('Email', ['name' => $betreff, 'status' => 'Archived', 'dateSent' => $datum, 'from' => 'amt@cockpit.example',
        'fromString' => 'Wohngeldstelle Test <amt@cockpit.example>', 'betreuterId' => $person]);
    $em->getRDBRepository('Email')->getRelation($m, 'users')->relate($ich, ['isRead' => $gelesen]);

    return $m;
})();
$mail('Bescheid neu', date('Y-m-d H:i:s', strtotime('-1 hour')), false);
$mail('Älter ungelesen', date('Y-m-d H:i:s', strtotime('-2 days')), false, $p1->getId());
$mail('Gelesen', date('Y-m-d H:i:s', strtotime('-3 hours')), true);
$e = $c->daten($ich, 'mein', $heute)['emails'];
check('E-Mails: ungelesen gezählt, neueste zuerst', [$e['ungelesen'] - $vorher['ungelesen'], array_slice(array_column($e['liste'], 'betreff'), 0, 2)],
    [2, ['Bescheid neu', 'Älter ungelesen']]);
check('E-Mails: Absender mit Namen, Person der zugeordneten Mail', [$e['liste'][0]['von'], $e['liste'][1]['person']],
    ['Wohngeldstelle Test', 'Test Cockpit-Eins']);
check('E-Mails: ohne Akte gezählt (zugeordnete nicht)', $e['ohneAkte'] - $vorher['ohneAkte'], 2);

// Bestand: das Cockpit kommt einmal oben ins Dashboard der Erweiterung, die übrigen Kacheln rücken nach unten;
// eigene Dashboards ohne die Standardkacheln und solche mit Cockpit bleiben unverändert
$standard = [(object) ['name' => 'My Espo', 'layout' => [(object) ['id' => 'bt-aufgaben', 'name' => 'Tasks', 'x' => 0, 'y' => 0, 'width' => 2, 'height' => 4]]]];
[$neu, $opt] = CockpitMigration::einfuegen($standard, (object) []);
check('Dashboard: Cockpit oben, Rest darunter', array_map(fn ($k) => [$k->id, $k->y], $neu[0]->layout), [['bt-cockpit', 0], ['bt-aufgaben', CockpitMigration::HOEHE]]);
check('Dashboard: Optionen mit Titel und Umfang', [$opt->{'bt-cockpit'}->title ?? null, $opt->{'bt-cockpit'}->umfang ?? null], ['Fristen-Cockpit', 'mein']);
check('Dashboard: zweites Mal und fremdes Dashboard unverändert', [CockpitMigration::einfuegen($neu, $opt), CockpitMigration::einfuegen(
    [(object) ['name' => 'Eigen', 'layout' => [(object) ['id' => 'x1', 'name' => 'Stream', 'x' => 0, 'y' => 0, 'width' => 4, 'height' => 4]]]], (object) [])],
    [null, null]);

// Wunsch des Nutzers: nur noch das Cockpit – die vier Standardkacheln der Erweiterung entfernen, Cockpit seitenfüllend,
// selbst hinzugefügte Kacheln bleiben (darunter)
$mitEigener = $neu;
$mitEigener[0]->layout[] = (object) ['id' => 'eigen1', 'name' => 'Stream', 'x' => 0, 'y' => 20, 'width' => 2, 'height' => 4];
foreach (['bt-vorgaenge', 'bt-kalender', 'bt-emails'] as $i => $id) {
    $mitEigener[0]->layout[] = (object) ['id' => $id, 'name' => 'X', 'x' => 2, 'y' => 5 + 4 * $i, 'width' => 2, 'height' => 4];
}
$opt->{'bt-emails'} = (object) ['title' => 'E-Mails'];
[$allein, $optAllein] = CockpitMigration::allein($mitEigener, $opt);
check('nur Cockpit: Standardkacheln weg, eigene bleibt darunter', array_map(fn ($k) => [$k->id, $k->y, $k->height], $allein[0]->layout),
    [['bt-cockpit', 0, CockpitMigration::HOEHE], ['eigen1', CockpitMigration::HOEHE, 4]]);
check('nur Cockpit: Optionen der entfernten Kacheln weg', [isset($optAllein->{'bt-emails'}), isset($optAllein->{'bt-cockpit'})], [false, true]);
check('nur Cockpit: ohne Cockpit oder schon erledigt unverändert', [CockpitMigration::allein($standard, (object) []),
    CockpitMigration::allein($allein, $optAllein)], [null, null]);

// Wunsch des Nutzers (2): sechs flache Panels statt eines Cockpits – je zwei nebeneinander in drei Reihen
[$panels, $optPanels] = CockpitMigration::panels($allein, $optAllein);
check('Panels: sechs Kacheln in drei Reihen zu zwei, eigene darunter', array_map(fn ($k) => [$k->name, $k->x, $k->y, $k->width], $panels[0]->layout), [
    ['BetreuungUeberfaellig', 0, 0, 2], ['BetreuungBald', 2, 0, 2], ['BetreuungTermine', 0, 1, 2], ['BetreuungBerichte', 2, 1, 2],
    ['BetreuungOhneKontakt', 0, 2, 2], ['BetreuungEmails', 2, 2, 2], ['Stream', 0, 3, 2]]);
check('Panels: Optionen mit Titel und Umfang, Cockpit-Optionen weg', [$optPanels->{'bt-ueberfaellig'}->title ?? null,
    $optPanels->{'bt-ueberfaellig'}->umfang ?? null, isset($optPanels->{'bt-cockpit'})], ['Überfällig', 'mein', false]);
check('Panels: ohne Cockpit unverändert', CockpitMigration::panels($standard, (object) []), null);
check('Panels: Dashlets angemeldet', array_map(fn ($n) => (bool) $md2->get(['dashlets', $n, 'view']), CockpitMigration::PANELS),
    array_fill(0, 6, true));

$t->ende();
fertig();
