<?php
/*
 * Tests: Verlauf und Quellen – Stammblatt-Merkmale mit gültig ab/bis („Neuer Stand“ beendet den vorherigen am Vortag),
 * Stand zum Stichtag in Zeilen und Platzhaltern, Dokumente als Nachweis; Rollen in der Akte mit seit/bis und Nachweisen,
 * beendete Rollen nur noch im Verlauf. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/verlauf-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Record\CreateParams;
use Espo\Core\Record\ServiceContainer;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;

$t = EspoTest::start();
$em = $t->em();
$s = $t->create(Stammblatt::class);
$b = $t->create(Beteiligte::class);

$p = $t->person(['lastName' => 'Verlauf']);
$zeile = 'Pflegegrad, Pflegedienst';
$v1 = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit', 'merkmal' => $zeile,
    'istStand' => 'Pflegegrad 2', 'gueltigAb' => '2025-06-01']);
$bescheid = $em->createEntity('Document', ['name' => 'Bescheid Pflegekasse Test']);
$v2 = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit', 'merkmal' => $zeile,
    'istStand' => 'Pflegegrad 3', 'gueltigAb' => '2026-03-01', 'vorgaengerId' => $v1->getId(), 'nachweiseIds' => [$bescheid->getId()]]);

check('Neuer Stand beendet den vorherigen am Vortag', $em->getEntityById('BetreuungMerkmal', $v1->getId())->get('gueltigBis'), '2026-02-28');
$finde = fn (array $zeilen) => array_values(array_filter($zeilen, fn ($z) => $z['merkmal'] === $zeile))[0];
$feb = $finde($s->zeilen($p->getId(), 'gesundheit', '2026-02-15'));
$mrz = $finde($s->zeilen($p->getId(), 'gesundheit', '2026-03-15'));
check('Stand zum 15.02.', [$feb['istStand'], $feb['seit'], $feb['bis']], ['Pflegegrad 2', '2025-06-01', '2026-02-28']);
check('Stand zum 15.03.', [$mrz['istStand'], $mrz['seit'], $mrz['id']], ['Pflegegrad 3', '2026-03-01', $v2->getId()]);
check('Verlauf der Zeile', array_map(fn ($x) => [$x['istStand'], $x['gueltigAb'], $x['gueltigBis']], $mrz['verlauf']),
    [['Pflegegrad 2', '2025-06-01', '2026-02-28']]);
check('Nachweis an der Zeile', array_column($mrz['nachweise'], 'name'), ['Bescheid Pflegekasse Test']);
check('vor dem ersten Stand leer', $finde($s->zeilen($p->getId(), 'gesundheit', '2025-01-01'))['istStand'], '');

$w = $s->platzhalter($p, '2026-02-15');
$z = array_values(array_filter($w['merkmale.gesundheit'], fn ($x) => $x['merkmal'] === $zeile))[0];
check('Platzhalter zum Stichtag', [$z['istStand'], $z['seit']], ['Pflegegrad 2', '01.06.2025']);
$z = array_values(array_filter($s->platzhalter($p, '2026-03-15')['merkmale.gesundheit'], fn ($x) => $x['merkmal'] === $zeile))[0];
check('Platzhalter mit Nachweis', $z['nachweise'], 'Bescheid Pflegekasse Test');

// Rollen in der Akte mit seit/bis und Nachweisen
$alt = $em->createEntity('Contact', ['firstName' => 'Alt', 'lastName' => 'Test-Arzt']);
$neu = $em->createEntity('Contact', ['firstName' => 'Neu', 'lastName' => 'Test-Arzt']);
$vollmacht = $em->createEntity('Document', ['name' => 'Vollmacht Test']);
$b->setzen($p, 'Contact', $alt->getId(), ['rolle' => 'Hausarzt/-ärztin', 'seit' => '2020-01-01', 'bis' => '2026-05-31']);
$b->setzen($p, 'Contact', $neu->getId(), ['rolle' => 'Hausarzt/-ärztin', 'seit' => '2026-06-01', 'nachweiseIds' => [$vollmacht->getId()]]);
$liste = $b->liste($p->getId(), '2026-07-01');
$von = fn (string $n) => array_values(array_filter($liste, fn ($x) => $x['name'] === $n))[0];
check('aktiv und beendet', [$von('Alt Test-Arzt')['aktiv'], $von('Neu Test-Arzt')['aktiv'], $von('Alt Test-Arzt')['bis']], [false, true, '2026-05-31']);
check('Nachweis an der Rolle', array_column($von('Neu Test-Arzt')['nachweise'], 'name'), ['Vollmacht Test']);
check('Platzhalter nur aktive Rolle', $b->platzhalter($p, '2026-07-01')['rolle.hausarzt'], 'Neu Test-Arzt');
check('zum früheren Stichtag der alte Arzt', $b->platzhalter($p, '2026-01-15')['rolle.hausarzt'], 'Alt Test-Arzt');
$row = array_values(array_filter($s->zeilen($p->getId(), 'gesundheit', '2026-07-01'), fn ($x) => $x['merkmal'] === 'Hausarzt, Fachärzte, Therapien'))[0];
check('Stammblatt-Zeile nur aktive Rolle', array_column($row['beteiligte'], 'name'), ['Neu Test-Arzt']);

check('Einzelfelder im Änderungsprotokoll', array_map(fn ($f) => (bool) $em->getDefs()->getEntity('Betreuter')->getField($f)->getParam('audited'),
    ['pflegegrad', 'gdb', 'wohnform', 'familienstand', 'aufgabenkreise', 'vorsorgevollmacht']), [true, true, true, true, true, true]);

// Über die Oberfläche (Record-Dienst wie der Browser): der Vorgänger darf beim Anlegen nicht verloren gehen
$dienste = $t->create(ServiceContainer::class);
$v3 = $dienste->get('BetreuungMerkmal')->create((object) ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit', 'merkmal' => $zeile,
    'istStand' => 'Pflegegrad 4', 'gueltigAb' => '2026-09-01', 'vorgaengerId' => $v2->getId()], CreateParams::create());
check('Neuer Stand über die Oberfläche beendet den vorherigen', [$v3->get('vorgaengerId'),
    $em->getEntityById('BetreuungMerkmal', $v2->getId())->get('gueltigBis')], [$v2->getId(), '2026-08-31']);
$z1 = $em->createEntity('BetreuungZahlung', ['betreuterId' => $p->getId(), 'name' => 'Rente', 'richtung' => 'Einnahme', 'betrag' => 1000.0,
    'turnus' => 'monatlich', 'beginn' => '2025-01-01']);
$z2 = $dienste->get('BetreuungZahlung')->create((object) ['betreuterId' => $p->getId(), 'name' => 'Rente', 'richtung' => 'Einnahme',
    'betrag' => 1050.0, 'turnus' => 'monatlich', 'beginn' => '2026-07-01', 'vorgaengerId' => $z1->getId()], CreateParams::create());
check('Folgezahlung über die Oberfläche beendet die vorherige', $em->getEntityById('BetreuungZahlung', $z1->getId())->get('ende'), '2026-06-30');

$t->ende();
fertig();
