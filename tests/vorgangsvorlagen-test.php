<?php
/*
 * Tests: Vorgangsvorlagen – Vorgang aus Vorlage (Vorgangsart, Institution aus der Rolle in der Akte, Beschreibung mit
 * Platzhaltern aus Stammdaten/Erstgespräch, Aufgaben mit Fristen, Stammblatt-Zeile); Stammblatt-Zeile zeigt ihre Vorgänge;
 * Abschluss mit Ergebnis wird neuer Stand der Zeile (Nachweise aus dem Vorgang), nur einmal; mitgelieferte Vorlagen.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/vorgangsvorlagen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\Modules\Betreuung\Tools\Vorgaenge\Vorgangsvorlagen;

$t = EspoTest::start();
$em = $t->em();
$v = $t->create(Vorgangsvorlagen::class);

$p = $t->person(['lastName' => 'Vorlage', 'pflegegrad' => '2', 'krankenversichertennummer' => 'K123', 'sichtUnterstuetzung' => 'beim Duschen']);
$kasse = $em->createEntity('Account', ['name' => 'Test-Pflegekasse']);
$t->create(Beteiligte::class)->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Pflegekasse']);
$alt = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit', 'merkmal' => 'Pflegegrad, Pflegedienst',
    'istStand' => 'Pflegegrad 2', 'wunsch' => 'zu Hause bleiben', 'gueltigAb' => '2025-01-01']);

$vorlage = $em->createEntity('BetreuungVorgangsvorlage', ['name' => 'Pflegegrad beantragen (Test)', 'vorgangsart' => 'Gesundheitssorge',
    'rolle' => 'Pflegekasse', 'stammblattBereich' => 'gesundheit', 'stammblattMerkmal' => 'Pflegegrad, Pflegedienst', 'aktiv' => true,
    'beschreibung' => "Pflegegrad: {{betreuter.pflegegrad}}\nKasse: {{rolle.pflegekasse}}\nVers.-Nr. {{betreuter.krankenversichertennummer}}\nWunsch: {{betreuter.sichtUnterstuetzung}}{{unbekannt}}",
    'aufgaben' => "Antrag stellen | Antrag | 3\nBegutachtung begleiten | Sonstiges | 21\nBescheid prüfen | Widerspruchsfrist | 42\n\n"]);

$case = $v->anlegen($p, $vorlage);
check('Vorgang aus Vorlage', [$case->get('name'), $case->get('vorgangsart'), $case->get('status'), $case->get('betreuterId'), $case->get('vorlageId')],
    ['Pflegegrad beantragen (Test)', 'Gesundheitssorge', 'Offen', $p->getId(), $vorlage->getId()]);
check('Institution aus der Rolle', $case->get('accountId'), $kasse->getId());
check('Beschreibung aus der Akte', $case->get('description'), "Pflegegrad: 2\nKasse: Test-Pflegekasse\nVers.-Nr. K123\nWunsch: beim Duschen");
$auf = array_map(fn ($a) => [$a->get('name'), $a->get('fristart'), $a->get('dateEndDate')], iterator_to_array(
    $em->getRDBRepository('Task')->where(['parentType' => 'Case', 'parentId' => $case->getId()])->order('dateEndDate')->find()));
$tag = fn (int $n) => date('Y-m-d', strtotime("+$n days"));
check('Aufgaben mit Fristen', $auf, [['Antrag stellen', 'Antrag', $tag(3)], ['Begutachtung begleiten', 'Sonstiges', $tag(21)],
    ['Bescheid prüfen', 'Widerspruchsfrist', $tag(42)]]);

$s = $t->create(Stammblatt::class);
$zeile = fn () => array_values(array_filter($s->zeilen($p->getId(), 'gesundheit'), fn ($z) => $z['merkmal'] === 'Pflegegrad, Pflegedienst'))[0];
check('Zeile zeigt ihren Vorgang', array_map(fn ($x) => [$x['name'], $x['status']], $zeile()['vorgaenge']), [['Pflegegrad beantragen (Test)', 'Offen']]);

// Abschluss mit Ergebnis → neuer Stand mit Nachweis
$bescheid = $em->createEntity('Document', ['name' => 'Bescheid Pflegegrad 3 Test']);
$em->getRDBRepository('Case')->getRelation($case, 'dokumente')->relate($bescheid);
$case->set(['status' => 'Abgeschlossen', 'ergebnis' => 'Pflegegrad 3', 'ergebnisAb' => '2026-03-01']);
$em->saveEntity($case);
$z = array_values(array_filter($s->zeilen($p->getId(), 'gesundheit', '2026-03-15'), fn ($x) => $x['merkmal'] === 'Pflegegrad, Pflegedienst'))[0];
check('Ergebnis als neuer Stand', [$z['istStand'], $z['seit'], $z['wunsch'], array_column($z['nachweise'], 'name')],
    ['Pflegegrad 3', '2026-03-01', 'zu Hause bleiben', ['Bescheid Pflegegrad 3 Test']]);
check('vorheriger Stand endet am Vortag', $em->getEntityById('BetreuungMerkmal', $alt->getId())->get('gueltigBis'), '2026-02-28');
$em->saveEntity($em->getEntityById('Case', $case->getId()));
check('nur einmal übernommen', $em->getRDBRepository('BetreuungMerkmal')->where(['betreuterId' => $p->getId(), 'istStand' => 'Pflegegrad 3'])->count(), 1);

// ohne Häkchen keine Übernahme
$c2 = $v->anlegen($p, $vorlage);
$c2->set(['status' => 'Abgeschlossen', 'ergebnis' => 'abgelehnt', 'ergebnisUebernehmen' => false]);
$em->saveEntity($c2);
check('ohne Übernahme kein neuer Stand', $em->getRDBRepository('BetreuungMerkmal')->where(['betreuterId' => $p->getId(), 'istStand' => 'abgelehnt'])->count(), 0);

// mitgelieferte Vorlagen
$katalog = $v->katalog();
check('mitgelieferte Vorlagen', [count($katalog) >= 18, in_array('pflegegrad', array_column($katalog, 'kennung'), true)], [true, true]);
$bekannt = array_values($t->create(Beteiligte::class)->rollen());
$fehler = [];
foreach ($katalog as $k) {
    $k['rolle'] && !in_array($k['rolle'], $bekannt, true) && $fehler[] = $k['kennung'] . ': Rolle ' . $k['rolle'];
    foreach ($v->aufgabenZeilen($k['aufgaben']) as $a) {
        $a['fristart'] !== '' && !in_array($a['fristart'], $em->getDefs()->getEntity('Task')->getField('fristart')->getParam('options'), true)
            && $fehler[] = $k['kennung'] . ': Aufgabenart ' . $a['fristart'];
    }
}
check('Katalog: Rollen und Aufgabenarten gültig', $fehler, []);

$t->ende();
fertig();
