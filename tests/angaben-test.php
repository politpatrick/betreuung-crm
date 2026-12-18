<?php
/*
 * Tests: Angaben (Diagnosen, Medikamente, Allergien, Hilfsmittel) – Suche im ICD-10-GM und in ergänzbaren Listen,
 * Platzhalter für Vorlagen, Themenkarten im Stammblatt (Felder und Listen je Zeile), Signal für Standardvorgänge,
 * Übernahme alter Freitextfelder. Gegen EspoCRM, alles wird zurückgerollt.
 * Aufruf: php tests/angaben-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Angaben\Angaben;
use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\Modules\Betreuung\Tools\Vorgaenge\Standardvorgaenge;

$t = EspoTest::start();
$em = $t->em();
$a = $t->create(Angaben::class);

// Suche: Diagnosen im ICD-10-GM (Titel, Kode, Einschlüsse; jedes Wort zählt, Umlaute egal)
$kodes = fn (array $treffer) => array_column($treffer, 'code');
check('Diagnose nach Wort', in_array('F03', $kodes($a->vorschlaege('diagnose', 'demenz')), true), true);
check('Diagnose nach Kode zuerst', $a->vorschlaege('diagnose', 'E11.9')[0]['code'] ?? null, 'E11.9');
check('mehrere Wörter', in_array('E11.90', $kodes($a->vorschlaege('diagnose', 'typ 2 diabetes entgleist')), true), true);
check('Einschluss gefunden', in_array('F03', $kodes($a->vorschlaege('diagnose', 'senil psychose')), true), true);
check('Treffer begrenzt', count($a->vorschlaege('diagnose', 'a')) <= 30, true);
check('Quelle genannt', str_contains($a->icdQuelle(), 'BfArM'), true);

// ergänzbare Listen: Grundliste plus bereits benutzte Werte
check('Allergie aus der Grundliste', array_column($a->vorschlaege('allergie', 'peni'), 'name'), ['Penicillin']);
$p = $t->person(['lastName' => 'Angaben']);
$neu = fn (array $w) => $em->createEntity('BetreuungAngabe', $w + ['betreuterId' => $p->getId()]);
$neu(['art' => 'allergie', 'name' => 'Erdbeeren', 'reaktion' => 'Hautausschlag']);
check('benutzter Wert wird vorgeschlagen', array_column($a->vorschlaege('allergie', 'erdb'), 'name'), ['Erdbeeren']);
check('Hilfsmittel aus der Grundliste', in_array('Rollator', array_column($a->vorschlaege('hilfsmittel', 'roll'), 'name'), true), true);

// Liste und Platzhalter
$neu(['art' => 'diagnose', 'name' => 'Nicht näher bezeichnete Demenz', 'code' => 'F03', 'notfall' => true]);
$neu(['art' => 'diagnose', 'name' => 'Benigne essentielle Hypertonie', 'code' => 'I10.00']);
$neu(['art' => 'medikament', 'name' => 'Ramipril 5 mg', 'dosierung' => '1-0-0']);
$neu(['art' => 'medikament', 'name' => 'Lorazepam 1 mg', 'dosierung' => 'bei Unruhe', 'bedarf' => true]);
$neu(['art' => 'medikament', 'name' => 'Amoxicillin', 'dosierung' => '1-1-1', 'bis' => date('Y-m-d', strtotime('-1 day'))]);
$neu(['art' => 'hilfsmittel', 'name' => 'Rollator']);
check('Liste je Art, beendete nicht', array_map(fn ($l) => count($l), $a->liste($p->getId())),
    ['diagnose' => 2, 'medikament' => 2, 'allergie' => 1, 'hilfsmittel' => 1]);
check('beendete am Stichtag davor noch', count($a->liste($p->getId(), date('Y-m-d', strtotime('-2 day')))['medikament']), 3);

$w = $t->create(BriefService::class)->platzhalter((object) ['betreuterId' => $p->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
check('Platzhalter Diagnosen', $w['betreuter.diagnosen'] ?? null, "F03 Nicht näher bezeichnete Demenz\nI10.00 Benigne essentielle Hypertonie");
check('Platzhalter Notfall-Diagnosen', $w['betreuter.notfallDiagnosen'] ?? null, 'F03 Nicht näher bezeichnete Demenz');
check('Platzhalter Medikamente', $w['betreuter.medikamente'] ?? null, "Ramipril 5 mg 1-0-0\nLorazepam 1 mg bei Unruhe (Bedarf)");
check('Platzhalter Allergien', $w['betreuter.allergien'] ?? null, 'Erdbeeren (Hautausschlag)');
check('Platzhalter Hilfsmittel', $w['betreuter.hilfsmittel'] ?? null, 'Rollator');
check('Liste für Tabellen', array_column($w['angaben.diagnose'] ?? [], 'code'), ['F03', 'I10.00']);

// Themenkarten: Felder und Listen je Zeile
$s = $t->create(Stammblatt::class);
$zeile = fn ($b, $m) => array_values(array_filter($s->zeilen($p->getId(), $b), fn ($z) => $z['merkmal'] === $m))[0];
check('Zeile mit Liste', array_keys($zeile('gesundheit', 'Diagnosen (soweit erforderlich)')['angaben']), ['diagnose']);
check('Zeile mit drei Listen', array_map('count', $zeile('gesundheit', 'Medikation, Allergien, Hilfsmittel')['angaben']),
    ['medikament' => 2, 'allergie' => 1, 'hilfsmittel' => 1]);
check('Zeile mit Feldern', $zeile('gesundheit', 'Pflegegrad, Pflegedienst')['felder'], ['pflegegrad', 'pflegegradSeit', 'pflegeleistungen', 'pflegegutachtenAm', 'beratungsbesuchAm', 'pflegedienstEinsatz']);
check('Vorsorge-Felder', $zeile('vorsorge', 'Vorsorgevollmacht')['felder'],
    ['vorsorgevollmacht', 'vorsorgevollmachtDatum', 'vorsorgevollmachtUmfang', 'vorsorgevollmachtOrt']);

// jede Karte in Gesundheit & Vorsorge hat Felder oder Listen; jedes Feld gibt es, Auswahlen haben Optionen
$md = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->get('metadata');
$ohne = $fehlt = [];

foreach (array_filter($s->bereiche(), fn ($b) => ($b['darstellung'] ?? '') === 'karten') as $b) {
    foreach ($b['merkmale'] as $m) {
        $k = $b['angaben'][$m] ?? [];
        ($k['felder'] ?? []) || ($k['listen'] ?? []) || $ohne[] = $m;

        foreach ($k['felder'] ?? [] as $f) {
            $d = $md->get(['entityDefs', 'Betreuter', 'fields', $f]);
            (!$d || in_array($d['type'], ['enum', 'multiEnum'], true) && count(array_filter($d['options'] ?? [])) < 2) && $fehlt[] = $f;
        }
    }
}

check('jede Karte mit Feldern oder Listen', $ohne, []);
check('Kartenfelder vorhanden, Auswahlen mit Optionen', $fehlt, []);
check('Felder nicht doppelt im Layout', array_values(array_intersect(['krankenversichertennummer', 'kinder', 'religion', 'biografie',
    'wohnform', 'schluessel', 'zuVersorgen'], array_merge(...array_map(
    fn ($p) => array_map(fn ($c) => $c['name'] ?? '', array_merge(...$p['rows'])), json_decode((string) file_get_contents(
    'custom/Espo/Modules/Betreuung/Resources/layouts/Betreuter/detail.json'), true))))), []);
check('Bereich als Karten', array_column(array_filter($s->bereiche(), fn ($b) => ($b['darstellung'] ?? '') === 'karten'), 'name'),
    ['biografie', 'sozial', 'gesundheit', 'wohnen', 'behoerden', 'vorsorge']);

// Standardvorgang „Medizinische Versorgung“ erkennt die Angaben
$v = array_values(array_filter($t->create(Standardvorgaenge::class)->vorschlaege($p), fn ($x) => $x['kennung'] === 'medizin'))[0];
check('Signal aus Angaben', array_values(array_filter($v['gruende'], fn ($g) => str_starts_with($g, 'Diagnosen'))), ['Diagnosen: 2']);

// alte Freitextfelder übernehmen: je Zeile ein Eintrag, nur einmal
$q = $t->person(['lastName' => 'Altbestand']);
check('Übernahme', $a->uebernehmen($q->getId(), 'medikament', "Ramipril 5 mg 1-0-0\n\n- Metformin 500 mg 1-0-1\n"), 2);
check('nicht doppelt', $a->uebernehmen($q->getId(), 'medikament', "Ramipril 5 mg 1-0-0"), 0);
check('übernommene Einträge', array_column($a->liste($q->getId())['medikament'], 'name'), ['Ramipril 5 mg 1-0-0', 'Metformin 500 mg 1-0-1']);

$t->ende();
fertig();
