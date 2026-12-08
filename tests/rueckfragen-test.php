<?php
/*
 * Tests: Rückfragen vor dem Brief (Plan 2c.5) – Fragen aus dem Feld „Rückfragen“ der Vorlage und aus {{frage.…}} in der
 * Word-Datei; Antworten als Platzhalter (Datum deutsch, ja/nein), je Person und Vorlage gemerkt.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/rueckfragen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Brief\Rueckfragen;

$t = EspoTest::start();
$em = $t->em();

// Vorlage: Word-Datei mit Fragen-Platzhaltern und bedingtem Satz
$docx = function (string $text): string {
    $tmp = tempnam(sys_get_temp_dir(), 'r');
    $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" '
        . 'ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
    $z->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
        . '<w:p><w:r><w:t>' . $text . '</w:t></w:r></w:p></w:body></w:document>');
    $z->close();
    $inhalt = file_get_contents($tmp);
    unlink($tmp);

    return $inhalt;
};
$att = $em->createEntity('Attachment', ['name' => 'Antrag.docx', 'type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'role' => 'Attachment', 'contents' => $docx('Anlass: {{frage.anlass}}; Art: {{frage.art}}; Frist: {{frage.frist}}; {{#wenn frage.eilig}}EILT{{/wenn}} {{frage.weitereAngabe}}')]);
$vorlage = $em->createEntity('BetreuungBriefvorlage', ['name' => 'Test-Antrag mit Rückfragen', 'dateiId' => $att->getId(), 'aktiv' => true,
    'rueckfragen' => "anlass | Anlass des Schreibens | text\nfrist | Frist bis | datum\nart | Art des Antrags | auswahl: Erstantrag, Weiterbewilligung\neilig | Eilt es? | janein"]);

$r = $t->create(Rueckfragen::class);
check('Fragen: Definition und aus der Vorlage', array_map(fn ($f) => [$f['name'], $f['typ']], $r->fragen($vorlage)),
    [['anlass', 'text'], ['frist', 'datum'], ['art', 'auswahl'], ['eilig', 'janein'], ['weitereAngabe', 'text']]);
check('Auswahl mit Optionen', $r->fragen($vorlage)[2]['optionen'], ['Erstantrag', 'Weiterbewilligung']);
check('erkannte Frage mit lesbarer Bezeichnung', $r->fragen($vorlage)[4]['label'], 'Weitere Angabe');

$p = $t->person(['lastName' => 'Rueckfragen']);
$b = $t->create(BriefService::class);
$opt = $b->briefOptionen($p->getId());
$v = array_values(array_filter($opt->vorlagen, fn ($x) => $x['id'] === $vorlage->getId()))[0];
check('Briefdialog bekommt die Fragen', count($v['fragen']), 5);

$doc = $b->briefErstellen((object) ['betreuterId' => $p->getId(), 'vorlageId' => $vorlage->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId(),
    'antworten' => (object) ['anlass' => 'Umzug', 'frist' => '2027-01-31', 'art' => 'Weiterbewilligung', 'eilig' => true, 'weitereAngabe' => '']]);
$z = new ZipArchive();
$tmp = tempnam(sys_get_temp_dir(), 'r');
file_put_contents($tmp, $em->getRDBRepository('Attachment')->getContents($em->getEntityById('Attachment', $doc->get('fileId'))));
$z->open($tmp);
$text = strip_tags($z->getFromName('word/document.xml'));
$z->close();
unlink($tmp);
check('Antworten im Brief', $text, 'Anlass: Umzug; Art: Weiterbewilligung; Frist: 31.01.2027; EILT ');

$opt = $b->briefOptionen($p->getId());
$v = array_values(array_filter($opt->vorlagen, fn ($x) => $x['id'] === $vorlage->getId()))[0];
check('Antworten je Person gemerkt', (array) $v['antworten'], ['anlass' => 'Umzug', 'frist' => '2027-01-31', 'art' => 'Weiterbewilligung', 'eilig' => true, 'weitereAngabe' => '']);
$q = $t->person(['lastName' => 'Andere']);
$v2 = array_values(array_filter($b->briefOptionen($q->getId())->vorlagen, fn ($x) => $x['id'] === $vorlage->getId()))[0];
check('andere Person ohne gemerkte Antworten', (array) $v2['antworten'], []);

$t->ende();
fertig();
