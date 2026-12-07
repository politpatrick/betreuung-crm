<?php
/*
 * Tests: Konten und Vermögenswerte – Vermögensposten mit Ständen, Vermögen zum Stichtag (letzter Stand bis dahin),
 * Verbindlichkeiten, Reinvermögen, Platzhalter fürs Vermögensverzeichnis und die Vermögensentwicklung im Bericht.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/vermoegen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\Berichtsdaten;
use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge;
use Espo\Modules\Betreuung\Tools\Vermoegen\Vermoegen;

$t = EspoTest::start();
$em = $t->em();
$v = $t->create(Vermoegen::class);

$p = $t->person(['lastName' => 'Vermögen', 'bestellungsdatum' => '2026-01-01']);
$bank = $em->createEntity('Account', ['name' => 'Sparkasse Test']);
$posten = fn (array $w) => $em->createEntity('BetreuungVermoegen', $w + ['betreuterId' => $p->getId(), 'seite' => 'Vermögen']);
$stand = fn ($po, string $tag, float $betrag) => $em->createEntity('BetreuungVermoegensstand',
    ['postenId' => $po->getId(), 'stichtag' => $tag, 'betrag' => $betrag]);

$giro = $posten(['name' => 'Girokonto', 'art' => 'Girokonto', 'institutId' => $bank->getId(), 'nummer' => 'DE00 1234']);
$stand($giro, '2026-01-01', 1000.0);
$s2 = $stand($giro, '2026-06-01', 1500.0);
$spar = $posten(['name' => 'Sparbuch', 'art' => 'Sparkonto', 'eroeffnetAm' => '2026-03-01']);
$stand($spar, '2026-03-01', 500.0);
$alt = $posten(['name' => 'Altes Konto', 'art' => 'Girokonto', 'aufgeloestAm' => '2026-04-30']);
$stand($alt, '2026-01-01', 300.0);
$schuld = $posten(['name' => 'Ratenkredit', 'art' => 'Darlehen', 'seite' => 'Verbindlichkeit']);
$stand($schuld, '2026-02-01', 200.0);
$posten(['name' => 'Depot', 'art' => 'Depot']);

$name = fn ($l) => array_column($l, 'bezeichnung');
$a = $v->stand($p->getId(), '2026-02-28');
check('Februar: Posten', $name($a['vermoegen']), ['Altes Konto', 'Depot', 'Girokonto']);
check('Februar: Girokonto alter Stand', [$a['vermoegen'][2]['betrag'], $a['vermoegen'][2]['standVom']], [1000.0, '2026-01-01']);
check('Institut und Nummer', [$a['vermoegen'][2]['institut'], $a['vermoegen'][2]['nummer']], ['Sparkasse Test', 'DE00 1234']);
check('ohne Stand: Betrag leer, gezählt', [$a['vermoegen'][1]['betrag'], $a['ohneStand']], [null, 1]);

$b = $v->stand($p->getId(), '2026-06-30');
check('Juni: aufgelöst fällt weg, neues Konto dazu', $name($b['vermoegen']), ['Depot', 'Girokonto', 'Sparbuch']);
check('Juni: neuer Stand', $b['vermoegen'][1]['betrag'], 1500.0);
check('Verbindlichkeiten', [$name($b['verbindlichkeiten']), $b['verbindlichkeiten'][0]['betrag']], [['Ratenkredit'], 200.0]);
check('Summen und Reinvermögen', [$b['summeVermoegen'], $b['summeVerbindlichkeiten'], $b['rein']], [2000.0, 200.0, 1800.0]);

check('Stand: Name und Person', [$s2->get('name'), $s2->get('betreuterId')], ['Girokonto · 01.06.2026', $p->getId()]);
check('Posten: Zuständig von der Person', $giro->get('assignedUserId'), $p->get('assignedUserId'));
$stand($giro, '2026-07-01', -50.0);
check('überzogenes Konto zählt negativ', $v->stand($p->getId(), '2026-07-01')['vermoegen'][1]['betrag'], -50.0);

$w = $t->create(Berichtsdaten::class)->werte($p, '2026-06-30');
check('Platzhalter Liste', array_column($w['vermoegen'], 'bezeichnung'), ['Depot', 'Girokonto', 'Sparbuch']);
check('Platzhalter Zeile', [$w['vermoegen'][1]['betrag'], $w['vermoegen'][1]['standVom'], $w['vermoegen'][0]['betrag']],
    ['1.500,00', '01.06.2026', 'kein Stand']);
check('Platzhalter Summen', [$w['vermoegen.summe'], $w['verbindlichkeiten.summe'], $w['vermoegen.rein']], ['2.000,00', '200,00', '1.800,00']);
check('Vermögensentwicklung im Berichtszeitraum', [$w['vermoegen.beginn'], $w['vermoegen.ende']], ['1.300,00', '1.800,00']);
check('Zeilennummern für Formeln', [$w['vermoegen.letzteZeile'], $w['verbindlichkeiten.letzteZeile']], ['4', '2']);

// Vorlagen: Vermögensverzeichnis und Jahresbericht mit den echten Platzhaltern füllen
$werte = $t->create(BriefService::class)->platzhalter((object) ['betreuterId' => $p->getId(), 'stichtag' => '2026-06-30',
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
$text = function (string $datei) use ($werte) {
    $tmp = tempnam(sys_get_temp_dir(), 'v');
    file_put_contents($tmp, (new DocxMerge())->merge(file_get_contents(__DIR__ . '/../src/scripts/' . $datei), $werte));
    $zip = new ZipArchive();
    $zip->open($tmp);
    $xml = $zip->getFromName('word/document.xml') . $zip->getFromName('word/header1.xml');
    $zip->close();
    unlink($tmp);

    return html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $xml)));
};
$vv = $text('bericht-vermoegen.docx');
if (getenv("ZEIGEN")) { echo $vv; }
check('Verzeichnis: keine offenen Platzhalter', preg_match_all('/\{\{[^}]*\}\}/', $vv, $m) ? $m[0] : [], []);
check('Verzeichnis: Posten, Stand, Summen', [str_contains($vv, 'Sparkasse Test'), str_contains($vv, '1.500,00'),
    str_contains($vv, '1.800,00 €'), str_contains($vv, 'Ratenkredit'), str_contains($vv, 'Stichtag: 30.06.2026')], [true, true, true, true, true]);
$jb = $text('bericht-jahr.docx');
check('Jahresbericht: Vermögensentwicklung gefüllt', [str_contains($jb, '1.300,00'), str_contains($jb, '{{vermoegen')], [true, false]);

$t->ende();
fertig();
