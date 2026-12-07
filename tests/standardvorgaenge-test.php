<?php
/*
 * Tests: Standardvorgänge – Vorgänge (Themen) aus den Stammdaten ableiten: Vorschläge mit Begründung (Beteiligte in der
 * Rolle, Stammblatt-Zeilen, Felder, Zahlungen, Vermögen), vorhandene erkannt; Anlegen mit Institution, Kontakten und
 * Beschreibung aus der Akte; Stammblatt-Zeile kennt ihren Vorgang; Aufgabenvorlagen finden den Vorgang über den
 * Standardvorgang. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/standardvorgaenge-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Aufgaben\Aufgabenvorlagen;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;
use Espo\Modules\Betreuung\Tools\Vorgaenge\Standardvorgaenge;

$t = EspoTest::start();
$em = $t->em();
$s = $t->create(Standardvorgaenge::class);

$p = $t->person(['lastName' => 'Standardvorgang', 'pflegegrad' => '2', 'addressStreet' => 'Teststraße 1']);
$aok = $em->createEntity('Account', ['name' => 'Test-AOK']);
$t->create(Beteiligte::class)->setzen($p, 'Account', $aok->getId(), ['rolle' => 'Krankenkasse']);
$em->createEntity('BetreuungZahlung', ['betreuterId' => $p->getId(), 'name' => 'Altersrente', 'richtung' => 'Einnahme', 'betrag' => 900.0,
    'turnus' => 'monatlich', 'beginn' => '2025-01-01']);
$em->createEntity('BetreuungVermoegen', ['betreuterId' => $p->getId(), 'name' => 'Girokonto', 'art' => 'Girokonto', 'seite' => 'Vermögen']);
$pk = $em->createEntity('Case', ['name' => 'Pflegekasse', 'vorgangsart' => 'Gesundheitssorge', 'status' => 'Offen', 'betreuterId' => $p->getId()]);

$v = $s->vorschlaege($p);
$von = fn (string $k) => array_values(array_filter($v, fn ($x) => $x['kennung'] === $k))[0];
check('Krankenversicherung: Grund Beteiligte, empfohlen', [$von('krankenversicherung')['gruende'], $von('krankenversicherung')['empfohlen']],
    [['Beteiligte: Test-AOK (Krankenkasse)'], true]);
check('Pflegekasse: vorhanden, nicht empfohlen', [$von('pflegekasse')['vorhanden']['id'] ?? null, $von('pflegekasse')['empfohlen'],
    in_array('Pflegegrad: 2', $von('pflegekasse')['gruende'], true)], [$pk->getId(), false, true]);
check('Rente aus Zahlung', $von('rente')['gruende'], ['Zahlung: Altersrente']);
check('Bank aus Vermögen', $von('bank')['gruende'], ['1 Vermögensposten']);
check('Steuern ohne Daten', [$von('steuern')['gruende'], $von('steuern')['empfohlen']], [[], false]);
check('Name mit Platzhalter', $von('mietwohnung')['name'], 'Mietwohnung – Teststraße 1');

$kv = $em->getRDBRepository('BetreuungStandardvorgang')->where(['kennung' => 'krankenversicherung'])->findOne();
$case = $s->anlegen($p, $kv);
check('Vorgang angelegt', [$case->get('name'), $case->get('vorgangsart'), $case->get('status'), $case->get('accountId'), $case->get('standardvorgangId')],
    ['Krankenversicherung', 'Gesundheitssorge', 'Offen', $aok->getId(), $kv->getId()]);
check('Beschreibung aus der Akte', str_starts_with((string) $case->get('description'), 'Krankenkasse: Test-AOK'), true);
check('danach vorhanden', $von2 = array_values(array_filter($s->vorschlaege($p), fn ($x) => $x['kennung'] === 'krankenversicherung'))[0]['vorhanden']['id'] ?? null, $case->getId());

$zeile = array_values(array_filter($t->create(Stammblatt::class)->zeilen($p->getId(), 'gesundheit'),
    fn ($z) => $z['merkmal'] === 'Kranken- und Pflegekasse, Zuzahlungsbefreiung'))[0];
check('Stammblatt-Zeile kennt ihren Vorgang', array_column($zeile['vorgaenge'], 'name'), ['Krankenversicherung']);
check('Stammblatt-Zeile kennt passende Standardvorgänge', array_column($zeile['standardvorgaenge'], 'kennung'), ['krankenversicherung']);

// Stammdaten im Vorgang: Zeilen des Standardvorgangs mit Stand, Felder, Beteiligte in den Rollen
$em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'gesundheit',
    'merkmal' => 'Kranken- und Pflegekasse, Zuzahlungsbefreiung', 'istStand' => 'befreit bis 31.12.', 'gueltigAb' => '2026-01-01']);
$p->set('krankenversichertennummer', 'K777');
$em->saveEntity($p);
$sd = $s->stammdaten($case);
check('Stammdaten: Zeilen mit Stand', array_map(fn ($z) => [$z['merkmal'], $z['istStand'], $z['seit']], $sd['zeilen']),
    [['Kranken- und Pflegekasse, Zuzahlungsbefreiung', 'befreit bis 31.12.', '2026-01-01'], ['Zusatzversicherungen, Reha-Bedarf', '', null]]);
check('Stammdaten: Felder aus den Hinweisen', array_map(fn ($f) => [$f['label'], $f['wert']], $sd['felder']), [['Krankenversichertennummer', 'K777']]);
check('Stammdaten: Beteiligte in den Rollen', array_column($sd['beteiligte'], 'name'), ['Test-AOK']);
check('Stammdaten ohne Standardvorgang leer', $s->stammdaten($pk)['zeilen'], []);

// Aufgabenvorlage findet den Themen-Vorgang über den Standardvorgang (auch wenn er anders heißt)
$case->set('name', 'AOK – Krankenversicherung');
$em->saveEntity($case);
$vorlage = $em->getRDBRepository('BetreuungAufgabenvorlage')->where(['kennung' => 'zuzahlung'])->findOne();
check('Aufgabenvorlage → Vorgang über Standardvorgang', $t->create(Aufgabenvorlagen::class)->vorschlag($p, $vorlage)?->getId(), $case->getId());

// Katalog: alle Stammblatt-Zeilen (außer Biografie) haben einen Standardvorgang, Rollen sind bekannt
$rollen = array_values($t->create(Beteiligte::class)->rollen());
$fehler = [];
$abgedeckt = [];
foreach ($s->katalog() as $k) {
    foreach (array_filter(explode("\n", $k['rollen'])) as $r) {
        in_array($r, $rollen, true) || $fehler[] = $k['kennung'] . ': ' . $r;
    }
    foreach ($s->zeilenListe($k['stammblattZeilen']) as [$b, $m]) {
        $abgedeckt[] = "$b|$m";
    }
}
foreach ($t->create(Stammblatt::class)->bereiche() as $b) {
    foreach ($b['name'] === 'biografie' ? [] : $b['merkmale'] as $m) {
        in_array($b['name'] . '|' . $m, $abgedeckt, true) || $fehler[] = 'ohne Vorgang: ' . $m;
    }
}
check('Katalog vollständig und gültig', [count($s->katalog()) >= 25, $fehler], [true, []]);

$t->ende();
fertig();
