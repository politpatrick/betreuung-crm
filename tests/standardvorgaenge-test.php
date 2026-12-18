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
$em->createEntity('BetreuungZahlung', ['betreuterId' => $p->getId(), 'name' => 'DRV Bund', 'leistungsart' => 'Altersrente', 'richtung' => 'Einnahme', 'betrag' => 900.0,
    'turnus' => 'monatlich', 'beginn' => '2025-01-01']);
$em->createEntity('BetreuungVermoegen', ['betreuterId' => $p->getId(), 'name' => 'Girokonto', 'art' => 'Girokonto', 'seite' => 'Vermögen']);
$pk = $em->createEntity('Case', ['name' => 'Pflegekasse', 'vorgangsart' => 'Gesundheitssorge', 'status' => 'Offen', 'betreuterId' => $p->getId()]);

$v = $s->vorschlaege($p);
$von = fn (string $k) => array_values(array_filter($v, fn ($x) => $x['kennung'] === $k))[0];
check('Krankenversicherung: Grund Beteiligte, empfohlen', [$von('krankenversicherung')['gruende'], $von('krankenversicherung')['empfohlen']],
    [['Beteiligte: Test-AOK (Krankenkasse)'], true]);
check('Pflegekasse: vorhanden, nicht empfohlen', [$von('pflegekasse')['vorhanden']['id'] ?? null, $von('pflegekasse')['empfohlen'],
    in_array('Pflegegrad 2', $von('pflegekasse')['gruende'], true)], [$pk->getId(), false, true]);
check('Rente aus der Leistungsart der Zahlung (nicht aus dem Namen)', $von('rente')['gruende'], ['Zahlung: DRV Bund']);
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
$felder = array_column($sd['felder'], 'wert', 'feld');
check('Stammdaten: leere Mehrfachauswahl leer (nicht „Array“)', $felder['zusatzversicherungen'] ?? null, '');
check('Stammdaten: alle Felder der Themenkarten des Vorgangs, jedes einmal', [$felder['krankenversichertennummer'] ?? null,
    array_key_exists('zuzahlungsbefreitBis', $felder), array_key_exists('rehaBedarf', $felder), count($felder) === count(array_unique(array_keys($felder)))],
    ['K777', true, true, true]);
check('Stammdaten: Beteiligte in den Rollen', array_column($sd['beteiligte'], 'name'), ['Test-AOK']);
check('Stammdaten ohne Standardvorgang leer', $s->stammdaten($pk)['zeilen'], []);

// Aufgabenvorlage findet den Themen-Vorgang über den Standardvorgang (auch wenn er anders heißt)
$case->set('name', 'AOK – Krankenversicherung');
$em->saveEntity($case);
$vorlage = $em->getRDBRepository('BetreuungAufgabenvorlage')->where(['kennung' => 'zuzahlung'])->findOne();
check('Aufgabenvorlage → Vorgang über Standardvorgang', $t->create(Aufgabenvorlagen::class)->vorschlag($p, $vorlage)?->getId(), $case->getId());

// Hinweise mit Bedingung (Plan Standardvorgänge 15.12.2026): Wert, Nicht-Wert, Aufgabenbereich, „&“, Genehmigung, Vermögensart
check('Bedingung zerlegen', [Standardvorgaenge::bedingung('wohnform=Eigene Wohnung'), Standardvorgaenge::bedingung('strafverfahren!=keine bekannt'),
    Standardvorgaenge::bedingung('pflegegrad')], [['wohnform', '=', 'Eigene Wohnung'], ['strafverfahren', '!=', 'keine bekannt'], ['pflegegrad', '', '']]);
$w = $t->person(['lastName' => 'Signale', 'wohnform' => 'Stationäre Einrichtung', 'verguetung' => 'Mittellos (Staatskasse)',
    'schuldnerberatung' => 'nicht erforderlich', 'aufgabenkreise' => ['Freiheitsentziehende Maßnahmen', 'Kontrollbetreuung'],
    'staatsangehoerigkeit' => 'syrisch']);
$em->createEntity('BetreuungGenehmigung', ['betreuterId' => $w->getId(), 'name' => 'Test', 'art' => 'Grundstücksgeschäft (§ 1850 BGB)', 'status' => 'Beantragt']);
$em->createEntity('BetreuungVermoegen', ['betreuterId' => $w->getId(), 'name' => 'Auto', 'art' => 'Fahrzeug', 'seite' => 'Vermögen']);
$vw = $s->vorschlaege($w);
$g = fn (string $k) => array_values(array_filter($vw, fn ($x) => $x['kennung'] === $k))[0]['gruende'];
check('Wohnform wählt Einrichtung, nicht Mietwohnung', [$g('einrichtung'), $g('mietwohnung')], [['Wohnform: Stationäre Einrichtung'], []]);
check('„nicht erforderlich“ schlägt keine Schulden vor', $g('schulden'), []);
check('Aufgabenbereich schlägt den Vorgang vor', [$g('fem'), $g('kontrollbetreuung'), $g('unterbringung')],
    [['Aufgabenbereich: Freiheitsentziehende Maßnahmen (§ 1831 Abs. 4 BGB)'], ['Aufgabenbereich: Kontrollbetreuung (§ 1815 Abs. 3 BGB)'], []]);
check('„&“: Hilfe zur Pflege nur bei Heim und mittellos', count($g('hilfezurpflege')), 2);
check('Genehmigung und Vermögensart', [$g('immobilie'), $g('fahrzeug')], [['Genehmigung: Grundstücksgeschäft (§ 1850 BGB) (Beantragt)'], ['Vermögen: Fahrzeug']]);
check('„!=“: andere Staatsangehörigkeit → Aufenthaltsrecht', $g('aufenthaltsrecht'), ['Staatsangehörigkeit: syrisch']);

// Neue Standardvorgänge (Maßnahmenkatalog des Nutzers, 18.12.2026): Vorschläge aus den neuen Stammdaten
$n = $t->person(['lastName' => 'Neu', 'wohnform' => 'Stationäre Einrichtung', 'mietvertrag' => 'unbefristeter Mietvertrag',
    'versorgungKinder' => 'beim anderen Elternteil', 'familienstand' => 'Getrennt lebend', 'rehaBedarf' => 'beantragt',
    'pflegeleistungen' => ['Pflegesachleistung', 'Wohnumfeldverbesserung'], 'aufenthaltstitel' => 'Aufenthaltserlaubnis']);
$em->createEntity('BetreuungZahlung', ['betreuterId' => $n->getId(), 'name' => 'Streamingdienst', 'richtung' => 'Ausgabe', 'betrag' => 9.99,
    'turnus' => 'monatlich', 'kategorie' => 'Mitgliedschaften, Abonnements']);
$em->createEntity('BetreuungZahlung', ['betreuterId' => $n->getId(), 'name' => 'BAföG', 'richtung' => 'Einnahme', 'betrag' => 500,
    'turnus' => 'monatlich', 'leistungsart' => 'BAföG']);
$em->createEntity('BetreuungVermoegen', ['betreuterId' => $n->getId(), 'name' => 'GmbH-Anteil', 'art' => 'Unternehmensbeteiligung', 'seite' => 'Vermögen']);
$vn = $s->vorschlaege($n);
$gn = fn (string $k) => array_values(array_filter($vn, fn ($x) => $x['kennung'] === $k))[0]['gruende'] ?? null;
check('Neu: Kinder, Trennung, Reha, Pflegedienst, Wohnraumanpassung', [$gn('kinder'), $gn('trennung'), $gn('reha'), $gn('pflegedienst'),
    count($gn('wohnraumanpassung'))], [['Kinder leben: beim anderen Elternteil'], ['Familienstand: Getrennt lebend'], ['Reha: beantragt'],
    ['Leistungen der Pflegekasse: Pflegesachleistung, Wohnumfeldverbesserung'], 1]);
check('Neu: Position der Zahlung, Leistungsart, Vermögensart', [$gn('vertraege'), $gn('ausbildung'), $gn('gewerbe')],
    [['Zahlung: Streamingdienst'], ['Zahlung: BAföG'], ['Vermögen: Unternehmensbeteiligung']]);
check('Neu: Heim bei bestehendem Mietvertrag → Wohnungsauflösung; Aufenthaltstitel → Aufenthaltsrecht',
    [count($gn('wohnungsaufloesung')), $gn('aufenthaltsrecht')], [2, ['Aufenthaltstitel: Aufenthaltserlaubnis']]);

// Katalog: Hinweise nennen nur Felder, Werte, Aufgabenbereiche und Leistungsarten, die es gibt
$md = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->get('metadata');
$fd = $md->get(['entityDefs', 'Betreuter', 'fields']);
$leistungen = $md->get(['entityDefs', 'BetreuungZahlung', 'fields', 'leistungsart', 'options']);
$genArten = implode(' ', $md->get(['entityDefs', 'BetreuungGenehmigung', 'fields', 'art', 'options']));
$vArten = $md->get(['entityDefs', 'BetreuungVermoegen', 'fields', 'art', 'options']);
$positionen = $md->get(['entityDefs', 'BetreuungZahlung', 'fields', 'kategorie', 'options']);
$ungueltig = [];
foreach ($s->katalog() as $k) {
    foreach (preg_split('/[\r\n&]+/', $k['signale']) as $sig) {
        [$art, $wert] = array_pad(explode(':', trim($sig), 2), 2, '');
        $ok = match ($art) {
            '' => true,
            'feld' => (function () use ($wert, $fd) {
                [$f, $op, $soll] = Standardvorgaenge::bedingung($wert);
                return isset($fd[$f]) && ($op === '' || !isset($fd[$f]['options']) || in_array($soll, $fd[$f]['options'], true));
            })(),
            'aufgabenbereich' => in_array($wert, $fd['aufgabenkreise']['options'], true),
            'leistung' => in_array($wert, $leistungen, true),
            'position' => in_array($wert, $positionen, true),
            'genehmigung' => str_contains($genArten, $wert),
            'vermoegen' => in_array($wert, ['Vermögen', 'Verbindlichkeit', ...$vArten], true),
            'zahlung', 'angabe' => true,
            default => false,
        };
        $ok || $ungueltig[] = $k['kennung'] . ': ' . trim($sig);
    }
}
check('Hinweise im Katalog gültig', $ungueltig, []);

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
