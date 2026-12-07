<?php
/*
 * Tests: Aufgabenvorlagen (ADR 0001/0011) – eine Vorlage legt Aufgaben in einem bestehenden Vorgang (Thema) an, keinen
 * Vorgang je Verfahren; Vorschlag des passenden Vorgangs; neuer Themen-Vorgang nur auf Wunsch. Aufgaben tragen Beteiligte
 * (aus der Rolle), Dokumente, Stammblatt-Zeile und Ergebnis; Erledigen mit Ergebnis wird neuer Stand (einmal).
 * Aufgaben erscheinen an Institution und Kontakt. Gegen EspoCRM, alles wird zurückgerollt.
 * Aufruf: php tests/aufgabenvorlagen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Adressbuch\Bezuege;
use Espo\Modules\Betreuung\Tools\Aufgaben\Aufgabenvorlagen;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;

$t = EspoTest::start();
$em = $t->em();
$v = $t->create(Aufgabenvorlagen::class);

$p = $t->person(['lastName' => 'Aufgabenvorlage', 'pflegegrad' => '2', 'krankenversichertennummer' => 'K123']);
$kasse = $em->createEntity('Account', ['name' => 'Test-Pflegekasse']);
$beraterin = $em->createEntity('Contact', ['firstName' => 'Pia', 'lastName' => 'Test-Beraterin']);
$b = $t->create(Beteiligte::class);
$b->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Pflegekasse']);
$b->setzen($p, 'Contact', $beraterin->getId(), ['rolle' => 'Pflegekasse', 'zusatz' => 'Pflegeberatung']);
$thema = $em->createEntity('Case', ['name' => 'Pflegeversicherung', 'vorgangsart' => 'Gesundheitssorge', 'status' => 'Offen', 'betreuterId' => $p->getId()]);
$em->createEntity('Case', ['name' => 'Wohnen', 'vorgangsart' => 'Wohnen', 'status' => 'Offen', 'betreuterId' => $p->getId()]);
$vorgaengeVorher = $em->getRDBRepository('Case')->where(['betreuterId' => $p->getId()])->count();

$vorlage = $em->createEntity('BetreuungAufgabenvorlage', ['name' => 'Pflegegrad beantragen (Test)', 'vorgangsart' => 'Gesundheitssorge',
    'vorgangName' => 'Pflegeversicherung', 'rolle' => 'Pflegekasse', 'stammblattBereich' => 'gesundheit',
    'stammblattMerkmal' => 'Pflegegrad, Pflegedienst', 'aktiv' => true, 'beschreibung' => "Pflegegrad: {{betreuter.pflegegrad}}\nKasse: {{rolle.pflegekasse}}",
    'aufgaben' => "Antrag stellen | Antrag | 3\nBescheid prüfen | Widerspruchsfrist | 42"]);

check('Vorschlag: offener Vorgang zum Thema', $v->vorschlag($p, $vorlage)?->getId(), $thema->getId());

$aufgaben = $v->anwenden($p, $vorlage, $thema->getId());
check('kein neuer Vorgang', $em->getRDBRepository('Case')->where(['betreuterId' => $p->getId()])->count(), $vorgaengeVorher);
$tag = fn (int $n) => date('Y-m-d', strtotime("+$n days"));
check('Aufgaben im Themen-Vorgang', array_map(fn ($a) => [$a->get('name'), $a->get('fristart'), $a->get('dateEndDate'), $a->get('parentType'),
    $a->get('parentId'), $a->get('betreuterId')], $aufgaben), [
    ['Antrag stellen', 'Antrag', $tag(3), 'Case', $thema->getId(), $p->getId()],
    ['Bescheid prüfen', 'Widerspruchsfrist', $tag(42), 'Case', $thema->getId(), $p->getId()]]);
$a1 = $em->getEntityById('Task', $aufgaben[0]->getId());
check('Beschreibung aus der Akte in der ersten Aufgabe', $a1->get('description'),
    "Pflegegrad: 2\nKasse: Pia Test-Beraterin (Pflegeberatung); Test-Pflegekasse");
check('nur die erste Aufgabe mit Beschreibung', $em->getEntityById('Task', $aufgaben[1]->getId())->get('description'), null);
check('Beteiligte aus der Rolle an der Aufgabe', [$a1->getLinkMultipleIdList('institutionen'), $a1->getLinkMultipleIdList('kontakte')],
    [[$kasse->getId()], [$beraterin->getId()]]);
check('Stammblatt-Zeile an der Aufgabe', [$a1->get('stammblattBereich'), $a1->get('stammblattMerkmal'), $a1->get('vorlageId')],
    ['gesundheit', 'Pflegegrad, Pflegedienst', $vorlage->getId()]);

// Aufgabe erscheint an der Institution und am Kontakt (über die Beteiligten der Aufgabe)
$bez = $t->create(Bezuege::class);
check('an der Institution', in_array($a1->getId(), array_column($bez->get('Account', $kasse->getId(), 'aufgaben')->list, 'id'), true), true);
check('am Kontakt', in_array($a1->getId(), array_column($bez->get('Contact', $beraterin->getId(), 'aufgaben')->list, 'id'), true), true);

// Stammblatt-Zeile zeigt ihre Aufgaben
$zeile = array_values(array_filter($t->create(Stammblatt::class)->zeilen($p->getId(), 'gesundheit'), fn ($z) => $z['merkmal'] === 'Pflegegrad, Pflegedienst'))[0];
check('Zeile zeigt offene Aufgaben', array_column($zeile['aufgaben'], 'name'), ['Antrag stellen', 'Bescheid prüfen']);

// Dokument in der Aufgabe, Erledigen mit Ergebnis → neuer Stand mit Nachweis
$bescheid = $em->createEntity('Document', ['name' => 'Bescheid Test']);
$a2 = $em->getEntityById('Task', $aufgaben[1]->getId());
$em->getRDBRepository('Task')->getRelation($a2, 'dokumente')->relate($bescheid);
$a2->set(['status' => 'Completed', 'ergebnis' => 'Pflegegrad 3', 'ergebnisAb' => '2026-03-01']);
$em->saveEntity($a2);
$z = array_values(array_filter($t->create(Stammblatt::class)->zeilen($p->getId(), 'gesundheit', '2026-03-15'), fn ($x) => $x['merkmal'] === 'Pflegegrad, Pflegedienst'))[0];
check('Ergebnis der Aufgabe als neuer Stand', [$z['istStand'], $z['seit'], array_column($z['nachweise'], 'name')], ['Pflegegrad 3', '2026-03-01', ['Bescheid Test']]);
$em->saveEntity($em->getEntityById('Task', $a2->getId()));
check('nur einmal übernommen', $em->getRDBRepository('BetreuungMerkmal')->where(['betreuterId' => $p->getId(), 'istStand' => 'Pflegegrad 3'])->count(), 1);

// neuer Themen-Vorgang nur auf Wunsch
$p2 = $t->person(['lastName' => 'Ohne Thema']);
check('ohne passenden Vorgang kein Vorschlag', $v->vorschlag($p2, $vorlage), null);
$neu = $v->anwenden($p2, $vorlage, null, true);
$case = $em->getEntityById('Case', $neu[0]->get('parentId'));
check('neuer Themen-Vorgang', [$case->get('name'), $case->get('vorgangsart'), $case->get('status')], ['Pflegeversicherung', 'Gesundheitssorge', 'Offen']);
$ohne = $v->anwenden($p2, $vorlage, null, false);
check('ohne Vorgang an der Person', [$ohne[0]->get('parentType'), $ohne[0]->get('parentId')], ['Betreuter', $p2->getId()]);

// mitgelieferte Vorlagen
$katalog = $v->katalog();
$rollen = array_values($b->rollen());
$arten = $em->getDefs()->getEntity('Task')->getField('fristart')->getParam('options');
$fehler = [];
foreach ($katalog as $k) {
    $k['rolle'] && !in_array($k['rolle'], $rollen, true) && $fehler[] = $k['kennung'] . ': Rolle ' . $k['rolle'];
    foreach ($v->aufgabenZeilen($k['aufgaben']) as $a) {
        $a['fristart'] !== '' && !in_array($a['fristart'], $arten, true) && $fehler[] = $k['kennung'] . ': ' . $a['fristart'];
    }
}
check('mitgelieferte Vorlagen gültig', [count($katalog) >= 18, $fehler], [true, []]);

$t->ende();
fertig();
