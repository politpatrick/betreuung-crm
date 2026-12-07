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
check('Merkmale B5 Wohnen', count($s->bereiche()[3]['merkmale']), 8);

$p = $t->person(['lastName' => 'Merkmale']);
$neu = fn (array $w) => $em->createEntity('BetreuungMerkmal', $w + ['betreuterId' => $p->getId()]);
$m = $neu(['bereich' => 'wohnen', 'merkmal' => 'Mietvertrag, Miethöhe, Rückstände', 'istStand' => '2 Monatsmieten Rückstand',
    'wunsch' => 'Wohnung behalten', 'ziel' => 'Ratenzahlung vereinbaren', 'quelle' => ['P', 'D'], 'status' => 'bestätigt']);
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
