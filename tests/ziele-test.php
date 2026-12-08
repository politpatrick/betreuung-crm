<?php
/*
 * Tests: Ziele (ADR 0014) – Stand mit Datum, Ziele je Stammblatt-Zeile, Aufgaben am Ziel mit Unterstützungsform,
 * Berichtstexte 5.1–5.3 (Wünsche, Ziele, Umsetzung, Maßnahmen), Übernahme alter Ziel-Texte aus Merkmalen.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/ziele-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\Modules\Betreuung\Tools\Ziele\Ziele;

$t = EspoTest::start();
$em = $t->em();
$p = $t->person(['lastName' => 'Ziele']);
$ziel = fn (array $w) => $em->createEntity('BetreuungZiel', $w + ['betreuterId' => $p->getId()]);

$z1 = $ziel(['name' => 'Ratenzahlung mit dem Vermieter vereinbaren', 'bereich' => 'wohnen', 'merkmal' => 'Mietvertrag, Miethöhe, Rückstände',
    'wunsch' => 'Wohnung behalten', 'zielDatum' => date('Y-m-d', strtotime('+3 months')), 'stand' => 'in Arbeit']);
$z2 = $ziel(['name' => 'Pflegegrad-Höherstufung beantragen', 'bereich' => 'gesundheit', 'merkmal' => 'Pflegegrad, Pflegedienst']);
check('Standard: offen, ohne Datum', [$z2->get('stand'), $z2->get('standAm')], ['offen', null]);
$z2->set(['stand' => 'erreicht', 'begruendung' => 'Pflegegrad 3 bewilligt']);
$em->saveEntity($z2);
check('erreicht bekommt das Datum', $z2->get('standAm'), date('Y-m-d'));
check('Zuständigkeit von der Person', $z1->get('assignedUserId'), $p->get('assignedUserId'));

// Aufgaben am Ziel mit Unterstützungsform
$aufgabe = fn (array $w) => $em->createEntity('Task', $w + ['betreuterId' => $p->getId(), 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
$aufgabe(['name' => 'Gespräch mit Vermieter', 'zielId' => $z1->getId(), 'unterstuetzungsform' => 'gemeinsames Handeln',
    'status' => 'Completed', 'dateEndDate' => date('Y-m-d', strtotime('-5 days'))]);
$aufgabe(['name' => 'Ratenplan schriftlich bestätigen', 'zielId' => $z1->getId(), 'unterstuetzungsform' => 'Beratung',
    'status' => 'Not Started', 'dateEndDate' => date('Y-m-d', strtotime('+10 days'))]);

// Themenkarte zeigt die Ziele der Zeile; Spalte „Ziel“ im Stammblatt aus den offenen Zielen
$s = $t->create(Stammblatt::class);
$zeile = fn ($b, $m) => array_values(array_filter($s->zeilen($p->getId(), $b), fn ($z) => $z['merkmal'] === $m))[0];
$w = $zeile('wohnen', 'Mietvertrag, Miethöhe, Rückstände');
check('Karte: Ziele der Zeile', array_column($w['ziele'], 'name'), ['Ratenzahlung mit dem Vermieter vereinbaren']);
check('Karte: Aufgaben je Ziel', [$w['ziele'][0]['aufgaben'], $w['ziele'][0]['erledigt']], [2, 1]);
check('Stammblatt-Spalte Ziel', $w['ziel'], 'Ratenzahlung mit dem Vermieter vereinbaren');
check('erreichtes Ziel bleibt ein Jahr sichtbar', array_column($zeile('gesundheit', 'Pflegegrad, Pflegedienst')['ziele'], 'stand'), ['erreicht']);

// Bericht
$merkmal = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'wohnen',
    'merkmal' => 'Wohnform, Vermieter / Einrichtung', 'istStand' => 'Mietwohnung', 'wunsch' => 'in der Nähe der Tochter wohnen']);
$b = $t->create(BriefService::class)->platzhalter((object) ['betreuterId' => $p->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
check('5.1 Wünsche aus Zielen und Stammblatt', $b['ziele.wuensche'] ?? null,
    "Wohnen – Wohnform, Vermieter / Einrichtung: in der Nähe der Tochter wohnen\nWohnen – Ratenzahlung mit dem Vermieter vereinbaren: Wohnung behalten");
check('5.2 offene Ziele', $b['ziele.offen'] ?? null,
    'Wohnen: Ratenzahlung mit dem Vermieter vereinbaren (bis ' . date('d.m.Y', strtotime('+3 months')) . ') – in Arbeit');
check('5.2 Umsetzung', str_contains($b['ziele.umsetzung'] ?? '', 'Pflegegrad-Höherstufung beantragen: erreicht am ' . date('d.m.Y') . ' – Pflegegrad 3 bewilligt'), true);
check('5.3 Maßnahmen je Ziel', $b['ziele.massnahmen'] ?? null, "Ratenzahlung mit dem Vermieter vereinbaren:\n"
    . '– durchgeführt ' . date('d.m.Y', strtotime('-5 days')) . ": Gespräch mit Vermieter (gemeinsames Handeln)\n"
    . '– beabsichtigt bis ' . date('d.m.Y', strtotime('+10 days')) . ': Ratenplan schriftlich bestätigen (Beratung)');
check('Tabellenliste ziele', array_column($b['ziele'] ?? [], 'name'), ['Ratenzahlung mit dem Vermieter vereinbaren', 'Pflegegrad-Höherstufung beantragen']);

// Prüfkriterium: Ziel erscheint im Anfangs- und Jahresbericht (Vorlagen mit den Akte-Blöcken unter 5.)
foreach (['anfang', 'jahr', 'schluss'] as $art) {
    $tmp = tempnam(sys_get_temp_dir(), 'z');
    file_put_contents($tmp, (new Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge())->merge(
        file_get_contents(__DIR__ . "/../src/scripts/bericht-$art.docx"), $b));
    $zip = new ZipArchive();
    $zip->open($tmp);
    $text = html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $zip->getFromName('word/document.xml'))));
    $zip->close();
    unlink($tmp);
    check("Bericht $art: Ziel und Maßnahme", [str_contains($text, 'Ratenzahlung mit dem Vermieter vereinbaren'),
        str_contains($text, 'Gespräch mit Vermieter (gemeinsames Handeln)'), (bool) preg_match('/\{\{ziele/', $text)], [true, true, false]);
}

// alte Ziel-Texte aus Merkmalen übernehmen (einmal)
$z = $t->create(Ziele::class);
check('Übernahme aus Merkmal', $z->uebernehmen($p->getId(), 'wohnen', 'Inventar, persönliches Eigentum (auch im Heim)', 'Inventarliste erstellen'), true);
check('nicht doppelt', $z->uebernehmen($p->getId(), 'wohnen', 'Inventar, persönliches Eigentum (auch im Heim)', 'Inventarliste erstellen'), false);

$t->ende();
fertig();
