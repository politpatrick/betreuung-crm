<?php
/*
 * Tests: Erstgespräch (Plan 2b.7) – Speichern schreibt Sicht und Absprachen in die Akte, legt den Termin „Erstgespräch“
 * (stattgefunden, persönlicher Kontakt) mit Ankommen und Akutcheck an, je „ja“ eine Akut-Aufgabe an der Stammblatt-Zeile,
 * nächster Termin geplant; Platzhalter für die Vorlage; Vermögenssicherung als Erstfristen.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/erstgespraech-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Erstgespraech\Erstgespraech;

$t = EspoTest::start();
$em = $t->em();
$e = $t->create(Erstgespraech::class);
$p = $t->person(['lastName' => 'Erst']);
$heute = date('Y-m-d');
$frist = date('Y-m-d', strtotime('+4 days'));

check('Katalog: Akutcheck nach Formular', count($e->katalog()['akutcheck']), 11);
check('Katalog: Ankommen', count($e->katalog()['ankommen']), 4);

$r = $e->speichern($p, (object) [
    'datum' => $heute, 'uhrzeit' => '10:00', 'dauer' => 90, 'ort' => 'Hausbesuch', 'anwesende' => 'Tochter (auf Wunsch der Person)',
    'ankommen' => ['Mich und meine Rolle verständlich vorgestellt', 'Aufgabenbereiche und Grenzen erklärt'],
    'person' => (object) ['sichtBelastung' => 'Die Briefe vom Amt', 'verstaendigung' => ['Leichte Sprache'],
        'erreichbarkeit' => 'vormittags telefonisch', 'selbstUebernimmt' => 'Einkaufen', 'aktenzeichen' => 'darf nicht'],
    'akut' => [
        (object) ['thema' => 'Strom, Gas, Wasser, Telefon', 'bedarf' => true, 'schritt' => 'Stromsperre abwenden', 'frist' => $frist],
        (object) ['thema' => 'Wohnung (Kündigung, Räumung, Miete)', 'bedarf' => false],
        (object) ['thema' => 'Geld für den Lebensunterhalt', 'bedarf' => true, 'schritt' => 'Vorschuss beim Sozialamt'],
    ],
    'zusagen' => 'Bis Freitag: Antrag Sozialamt', 'eindruck' => 'Wohnung aufgeräumt, wirkte angespannt',
    'naechsterTermin' => date('Y-m-d', strtotime('+14 days')) . ' 10:00',
]);

$p = $em->getEntityById('Betreuter', $p->getId());
check('Sicht und Absprachen in der Akte', [$p->get('sichtBelastung'), $p->get('verstaendigung'), $p->get('erreichbarkeit'), $p->get('selbstUebernimmt')],
    ['Die Briefe vom Amt', ['Leichte Sprache'], 'vormittags telefonisch', 'Einkaufen']);
check('nur erlaubte Felder', $p->get('aktenzeichen'), null);

$m = $em->getEntityById('Meeting', $r['termin']);
check('Termin Erstgespräch', [$m->get('name'), $m->get('kontaktart'), $m->get('status'), $m->get('parentId'), $m->get('ort')],
    ['Erstgespräch', 'Erstgespräch', 'Held', $p->getId(), 'Hausbesuch']);
check('Termin: Ankommen und Akutcheck', [count($m->get('ankommen')), array_map(fn ($x) => [$x->thema, $x->bedarf], (array) $m->get('akutcheck'))],
    [2, [['Strom, Gas, Wasser, Telefon', true], ['Wohnung (Kündigung, Räumung, Miete)', false], ['Geld für den Lebensunterhalt', true]]]);
check('zählt als persönlicher Kontakt', $p->get('letzterKontakt'), $heute);

$akut = iterator_to_array($em->getRDBRepository('Task')->where(['betreuterId' => $p->getId(), 'fristart' => 'Akutcheck'])->order('name')->find());
check('je „ja“ eine Akut-Aufgabe', array_map(fn ($a) => $a->get('name'), array_values($akut)),
    ['Akut: Geld für den Lebensunterhalt – Vorschuss beim Sozialamt', 'Akut: Strom, Gas, Wasser, Telefon – Stromsperre abwenden']);
$strom = array_values(array_filter($akut, fn ($a) => str_contains($a->get('name'), 'Strom')))[0];
check('Akut-Aufgabe an der Stammblatt-Zeile mit Frist', [$strom->get('stammblattBereich'), $strom->get('stammblattMerkmal'), $strom->get('dateEndDate'), $strom->get('priority')],
    ['wohnen', 'Energieversorger, Rundfunkbeitrag', $frist, 'High']);
$geld = array_values(array_filter($akut, fn ($a) => str_contains($a->get('name'), 'Geld')))[0];
check('ohne Frist: drei Tage', $geld->get('dateEndDate'), date('Y-m-d', strtotime('+3 days')));
check('nächster Termin geplant', $em->getEntityById('Meeting', $r['naechsterTermin'])?->get('status'), 'Planned');

$w = $t->create(BriefService::class)->platzhalter((object) ['betreuterId' => $p->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
check('Platzhalter Eckdaten', [$w['erstgespraech.datum'] ?? null, $w['erstgespraech.ort'] ?? null, $w['erstgespraech.dauer'] ?? null],
    [date('d.m.Y'), 'Hausbesuch', '90 Minuten']);
check('Platzhalter Ankommen', explode("\n", $w['erstgespraech.ankommen'] ?? '')[0] ?? null, '☑ Mich und meine Rolle verständlich vorgestellt');
check('Platzhalter Ankommen offen', str_contains($w['erstgespraech.ankommen'] ?? '', '☐ Vertraulichkeit und ihre Grenzen erklärt'), true);
check('Akutcheck-Tabelle alle Themen', count($w['akutcheck'] ?? []), 11);
check('Akutcheck-Zeile', array_values(array_filter($w['akutcheck'] ?? [], fn ($z) => $z['thema'] === 'Strom, Gas, Wasser, Telefon'))[0] ?? null,
    ['thema' => 'Strom, Gas, Wasser, Telefon', 'bedarf' => '☑ ja  ☐ nein', 'schritt' => 'Stromsperre abwenden (bis ' . date('d.m.Y', strtotime($frist)) . ')']);
check('Akutcheck nicht besprochen', array_values(array_filter($w['akutcheck'] ?? [], fn ($z) => $z['thema'] === 'Selbst- oder Fremdgefährdung'))[0]['bedarf'] ?? null, '☐ ja  ☐ nein');

// Vorlage „Erstgespräch“ aus der Akte
$tmp = tempnam(sys_get_temp_dir(), 'e');
file_put_contents($tmp, (new Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge())->merge(file_get_contents(__DIR__ . '/../src/scripts/bericht-erstgespraech.docx'), $w));
$zip = new ZipArchive();
$zip->open($tmp);
$text = html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $zip->getFromName('word/document.xml'))));
$zip->close();
unlink($tmp);
check('Vorlage: keine offenen Platzhalter', preg_match_all('/\{\{[^}]*\}\}/', $text, $x) ? array_values(array_unique($x[0])) : [], []);
check('Vorlage: Sicht, Akutcheck, Eindruck', [str_contains($text, 'Die Briefe vom Amt'), substr_count($text, '☐ ja'), str_contains($text, 'Stromsperre abwenden'),
    str_contains($text, 'wirkte angespannt'), str_contains($text, '☑ Mich und meine Rolle')], [true, 9, true, true, true]);

// Vermögenssicherung als Erstfristen
$q = $t->person(['lastName' => 'Vermoegen', 'aufgabenkreise' => ['Vermögenssorge', 'Entgegennahme/Öffnen der Post'], 'bestellungsdatum' => $heute]);
$namen = array_map(fn ($a) => $a->get('name'), iterator_to_array($em->getRDBRepository('Task')->where(['parentId' => $q->getId(), 'fristart' => 'Vermögenssicherung'])->find()));
sort($namen);
check('Vermögenssicherung bei Vermögenssorge (mit Post und B7c-Prüfpunkten)', [count($namen),
    array_values(array_intersect(['Banken informieren, Konten sichern – ' . $q->get('name'), 'Post umleiten (Nachsendeauftrag) – ' . $q->get('name'),
    'Versicherungen und Verträge sichten – ' . $q->get('name')], $namen))], [8, ['Banken informieren, Konten sichern – ' . $q->get('name'),
    'Post umleiten (Nachsendeauftrag) – ' . $q->get('name'), 'Versicherungen und Verträge sichten – ' . $q->get('name')]]);
$o = $t->person(['lastName' => 'OhneVermoegen', 'aufgabenkreise' => ['Gesundheitssorge'], 'bestellungsdatum' => $heute]);
check('ohne Vermögenssorge keine', $em->getRDBRepository('Task')->where(['parentId' => $o->getId(), 'fristart' => 'Vermögenssicherung'])->count(), 0);

$t->ende();
fertig();
