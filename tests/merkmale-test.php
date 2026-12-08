<?php
/*
 * Tests: Stammblatt-Merkmale – Katalog je Bereich (B2–B5, B10, B11), Zeilen mit erfassten Einträgen, unerfasste
 * Katalogzeilen als „offen“, eigene Merkmale, Platzhalter je Bereich. Gegen EspoCRM, alles wird zurückgerollt.
 * Aufruf: php tests/merkmale-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;

$t = EspoTest::start();
$em = $t->em();
$s = $t->create(Stammblatt::class);

check('Bereiche aus dem Katalog', array_column($s->bereiche(), 'name'), ['biografie', 'sozial', 'gesundheit', 'wohnen', 'behoerden', 'vorsorge']);
check('Merkmale Wohnen (B5)', count($s->bereiche()[3]['merkmale']), 8);

$p = $t->person(['lastName' => 'Merkmale']);
$neu = fn (array $w) => $em->createEntity('BetreuungMerkmal', $w + ['betreuterId' => $p->getId()]);
$m = $neu(['bereich' => 'wohnen', 'merkmal' => 'Mietvertrag, Miethöhe, Rückstände', 'istStand' => '2 Monatsmieten Rückstand',
    'wunsch' => 'Wohnung behalten', 'quelle' => ['P', 'D'], 'status' => 'bestätigt']);
// Ziele sind eigene Einträge (ADR 0014); die Zeile fasst die offenen zusammen
$em->createEntity('BetreuungZiel', ['betreuterId' => $p->getId(), 'bereich' => 'wohnen', 'merkmal' => 'Mietvertrag, Miethöhe, Rückstände',
    'name' => 'Ratenzahlung vereinbaren']);
$neu(['bereich' => 'wohnen', 'merkmal' => 'Gartenpflege', 'istStand' => 'Nachbar hilft', 'status' => 'offen']);

$z = $s->zeilen($p->getId(), 'wohnen');
check('alle Katalogzeilen plus eigene', [count($z), $z[8]['merkmal']], [9, 'Gartenpflege']);
check('erfasste Zeile', [$z[1]['merkmal'], $z[1]['istStand'], $z[1]['id'], $z[1]['quelle'], $z[1]['status']],
    ['Mietvertrag, Miethöhe, Rückstände', '2 Monatsmieten Rückstand', $m->getId(), ['P', 'D'], 'bestätigt']);
check('unerfasste Zeile offen ohne ID', [$z[0]['merkmal'], $z[0]['id'], $z[0]['status']], ['Wohnform, Vermieter / Einrichtung', null, '']);
check('Name und Zuständigkeit', [$m->get('name'), $m->get('assignedUserId')], ['Mietvertrag, Miethöhe, Rückstände', $p->get('assignedUserId')]);

$w = $s->platzhalter($p);
check('Platzhalter je Bereich', [count($w['merkmale.wohnen']), $w['merkmale.wohnen'][1]['istStand'], $w['merkmale.wohnen'][1]['quelleStatus']],
    [9, '2 Monatsmieten Rückstand', 'P, D · ✓']);
check('leerer Bereich hat Katalogzeilen', [count($w['merkmale.vorsorge']), $w['merkmale.vorsorge'][0]['istStand']], [5, '']);
check('Kurzfassung für Berichte', $w['merkmale.wohnen.text'],
    "Mietvertrag, Miethöhe, Rückstände: 2 Monatsmieten Rückstand (Wunsch: Wohnung behalten; Ziel: Ratenzahlung vereinbaren)\nGartenpflege: Nachbar hilft");

// Merkmal-Formular: Institutionen/Kontakte werden Beteiligte (Rolle aus der Zeile), Aufgabenvorlage legt Aufgaben an
$hausarzt = $em->createEntity('Contact', ['firstName' => 'Hans', 'lastName' => 'Test-Hausarzt']);
$praxis = $em->createEntity('Account', ['name' => 'Test-Praxis']);
$vorlage = $em->getRDBRepository('BetreuungAufgabenvorlage')->where(['kennung' => 'krankenhaus'])->findOne();
$m2 = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit',
    'merkmal' => 'Hausarzt, Fachärzte, Therapien', 'istStand' => 'regelmäßig', 'kontakteIds' => [$hausarzt->getId()],
    'institutionenIds' => [$praxis->getId()], 'aufgabenvorlageId' => $vorlage->getId()]);
$bet = $t->create(Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte::class)->liste($p->getId());
$rolle = fn (string $n) => array_values(array_filter($bet, fn ($z) => $z['name'] === $n))[0]['rolle'] ?? 'fehlt';
check('Merkmal: Kontakt wird Beteiligte/r mit Rolle der Zeile', [$rolle('Hans Test-Hausarzt'), $rolle('Test-Praxis')], ['Hausarzt/-ärztin', 'Hausarzt/-ärztin']);
$auf = iterator_to_array($em->getRDBRepository('Task')->where(['betreuterId' => $p->getId(), 'vorlageId' => $vorlage->getId()])->find());
check('Merkmal: Aufgabenvorlage legt Aufgaben zur Zeile an', [count($auf), $auf[0]->get('stammblattMerkmal')], [3, 'Hausarzt, Fachärzte, Therapien']);
$m2->set('istStand', 'geändert');
$em->saveEntity($m2);
check('Merkmal: Vorlage nur einmal angewendet', $em->getRDBRepository('Task')->where(['betreuterId' => $p->getId(), 'vorlageId' => $vorlage->getId()])->count(), 3);
$z = array_values(array_filter($s->zeilen($p->getId(), 'gesundheit'), fn ($x) => $x['merkmal'] === 'Hausarzt, Fachärzte, Therapien'))[0];
check('Merkmal: Zeile zeigt verknüpfte Beteiligte', array_column($z['beteiligte'], 'name'), ['Hans Test-Hausarzt', 'Test-Praxis']);

// Merkmal-Formular: Vorgang wählen – bekommt den Standardvorgang der Zeile, Aufgaben der Vorlage landen dort
$vg = $em->createEntity('Case', ['name' => 'Ärzte (Test)', 'status' => 'Offen', 'betreuterId' => $p->getId()]);
$m3 = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit',
    'merkmal' => 'Zahnarzt, Impfausweis, Arztberichte, Versichertenkarte', 'istStand' => 'Zahnarzt fehlt', 'vorgangId' => $vg->getId(),
    'aufgabenvorlageId' => $em->getRDBRepository('BetreuungAufgabenvorlage')->where(['kennung' => 'hilfsmittel'])->findOne()->getId()]);
$vg = $em->getEntityById('Case', $vg->getId());
check('Merkmal-Vorgang bekommt den Standardvorgang der Zeile',
    $em->getEntityById('BetreuungStandardvorgang', (string) $vg->get('standardvorgangId'))?->get('kennung'), 'medizin');
check('Aufgaben der Vorlage im gewählten Vorgang', array_unique(array_map(fn ($a) => $a->get('parentId'), iterator_to_array(
    $em->getRDBRepository('Task')->where(['betreuterId' => $p->getId(), 'stammblattMerkmal' => 'Zahnarzt, Impfausweis, Arztberichte, Versichertenkarte'])->find()))),
    [$vg->getId()]);
$z = array_values(array_filter($s->zeilen($p->getId(), 'gesundheit'), fn ($x) => $x['merkmal'] === 'Zahnarzt, Impfausweis, Arztberichte, Versichertenkarte'))[0];
check('Zeile zeigt den Vorgang', array_column($z['vorgaenge'], 'name'), ['Ärzte (Test)']);
$vg2 = $em->createEntity('Case', ['name' => 'Anderes Thema (Test)', 'status' => 'Offen', 'betreuterId' => $p->getId(),
    'standardvorgangId' => $em->getRDBRepository('BetreuungStandardvorgang')->where(['kennung' => 'krisen'])->findOne()->getId()]);
$em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit', 'merkmal' => 'Hilfebedarf im Alltag',
    'istStand' => 'x', 'vorgangId' => $vg2->getId()]);
check('vorhandener Standardvorgang bleibt', $em->getRDBRepository('BetreuungStandardvorgang')
    ->where(['id' => $em->getEntityById('Case', $vg2->getId())->get('standardvorgangId')])->findOne()->get('kennung'), 'krisen');
$z = array_values(array_filter($s->zeilen($p->getId(), 'gesundheit'), fn ($x) => $x['merkmal'] === 'Hilfebedarf im Alltag'))[0];
check('Zeile zeigt auch einen Vorgang anderen Themas, wenn am Merkmal gewählt', in_array('Anderes Thema (Test)', array_column($z['vorgaenge'], 'name'), true), true);

// Beteiligte der Zeilen-Rollen stehen auch im Merkmal (Formular zeigt sie als ausgewählt)
$kasse = $em->createEntity('Account', ['name' => 'Test-Kasse']);
$bt = $t->create(Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte::class);
$bt->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Krankenkasse']);
$mk = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit',
    'merkmal' => 'Kranken- und Pflegekasse, Zuzahlungsbefreiung', 'istStand' => 'AOK']);
$ids = fn ($e, $l) => array_map(fn ($x) => $x->getId(), iterator_to_array($em->getRDBRepository('BetreuungMerkmal')
    ->getRelation($em->getEntityById('BetreuungMerkmal', $e->getId()), $l)->find()));
check('neues Merkmal übernimmt Beteiligte der Zeilen-Rolle', $ids($mk, 'institutionen'), [$kasse->getId()]);
$pk2 = $em->createEntity('Account', ['name' => 'Test-Pflegekasse 2']);
$t->create(Espo\Modules\Betreuung\Tools\Stammblatt\Zeilenbeteiligte::class)->setzenUndAbgleichen($p, 'Account', $pk2->getId(), ['rolle' => 'Pflegekasse']);
check('neue Rolle erscheint im vorhandenen Merkmal', in_array($pk2->getId(), $ids($mk, 'institutionen'), true), true);
$mk2 = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit',
    'merkmal' => 'Kranken- und Pflegekasse, Zuzahlungsbefreiung', 'istStand' => 'neu', 'vorgaengerId' => $mk->getId(), 'gueltigAb' => date('Y-m-d')]);
check('neuer Stand übernimmt die Beteiligten', count($ids($mk2, 'institutionen')), 2);

// Vorlage „Stammblatt“ vollständig aus der Akte
$p->set(['geburtsort' => 'Teststadt', 'richter' => 'Richterin Test']);
$em->saveEntity($p);
$werte = $t->create(BriefService::class)->platzhalter((object) ['betreuterId' => $p->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
$tmp = tempnam(sys_get_temp_dir(), 's');
file_put_contents($tmp, (new DocxMerge())->merge(file_get_contents(__DIR__ . '/../src/scripts/bericht-stammblatt.docx'), $werte));
$zip = new ZipArchive();
$zip->open($tmp);
$text = html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $zip->getFromName('word/document.xml') . $zip->getFromName('word/header1.xml'))));
$zip->close();
unlink($tmp);
check('Stammblatt: keine offenen Platzhalter', preg_match_all('/\{\{[^}]*\}\}/', $text, $m) ? array_unique($m[0]) : [], []);
check('Stammblatt: Felder und Merkmale', [str_contains($text, 'Teststadt'), str_contains($text, 'Richterin Test'),
    str_contains($text, '2 Monatsmieten Rückstand'), str_contains($text, 'Gartenpflege'), str_contains($text, 'Überzeugungen und Werte')],
    [true, true, true, true, true]);

$t->ende();
fertig();
