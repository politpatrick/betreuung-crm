<?php
/*
 * Tests (Plan 26a): Gesprächsführung „Stammdaten aktualisieren“ – Leitfaden aus dem Stammblatt mit den aktuellen
 * Werten; Speichern ändert nur erlaubte Personenfelder (Änderungsprotokoll), legt für geänderte Einschätzungen einen
 * neuen Stand „gültig ab heute“ an (der alte endet gestern), lässt unveränderte stehen und hält das Gespräch als
 * Kontaktnachweis mit einer Zusammenfassung fest. Plan 26b: Jahresbericht-Gespräch nach der Berichtsgliederung 1–7
 * mit drei Perspektiven, Vorjahresantworten, Antworten am Kontaktnachweis und Platzhaltern für den Bericht. Plan 26c:
 * Stammdaten aus dem Erstgespräch hängen am Kontaktnachweis des Erstgesprächs (kein zweiter), fremde werden abgelehnt.
 * Gegen EspoCRM, alles wird zurückgerollt.
 * Aufruf: php tests/gespraeche-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Gespraeche\Berichtsgespraech;
use Espo\Modules\Betreuung\Tools\Gespraeche\Gespraech;

$t = EspoTest::start();
$em = $t->em();
$heute = date('Y-m-d');
$gestern = date('Y-m-d', strtotime('-1 day'));
$WOHNFORM = 'Wohnform, Vermieter / Einrichtung';

$p = $t->person(['lastName' => 'Gespräch', 'wohnform' => 'Eigene Wohnung', 'pflegegrad' => '2']);
$alt = $em->createEntity('BetreuungMerkmal', ['betreuterId' => $p->getId(), 'bereich' => 'wohnen', 'merkmal' => $WOHNFORM,
    'istStand' => 'lebt allein', 'wunsch' => 'zu Hause bleiben', 'gueltigAb' => '2026-01-01']);
$g = $t->create(Gespraech::class);

$l = $g->leitfaden('stammdaten', $p);
$wohnen = array_values(array_filter($l['schritte'], fn ($s) => $s['bereich'] === 'wohnen'))[0] ?? null;
$zeile = array_values(array_filter($wohnen['zeilen'] ?? [], fn ($z) => $z['merkmal'] === $WOHNFORM))[0] ?? null;
check('Leitfaden: je Bereich ein Schritt', count($l['schritte']), 6);
check('Zeile mit Feldern, aktuellen Werten und Einschätzung', [$zeile['felder'][0] ?? null, $l['werte']['wohnform'] ?? null,
    $zeile['einschaetzung']['istStand'] ?? null], ['wohnform', 'Eigene Wohnung', 'lebt allein']);

$r = $g->speichern($p, 'stammdaten', (object) [
    'felder' => (object) ['wohnform' => 'Stationäre Einrichtung', 'pflegegrad' => '2', 'lastName' => 'Gehackt'],
    'einschaetzungen' => [
        (object) ['bereich' => 'wohnen', 'merkmal' => $WOHNFORM, 'istStand' => 'seit Dezember im Pflegeheim', 'ressourcen' => '',
            'wunsch' => 'zu Hause bleiben'],
        (object) ['bereich' => 'wohnen', 'merkmal' => 'Mietvertrag, Miethöhe, Rückstände', 'istStand' => '', 'ressourcen' => '', 'wunsch' => ''],
    ],
    'kontakt' => (object) ['kontaktart' => 'Hausbesuch', 'datum' => $heute, 'uhrzeit' => '10:00', 'dauer' => 45, 'notiz' => 'gut gelaunt'],
]);
$neu = $em->getEntityById('Betreuter', $p->getId());
check('erlaubtes Feld geändert, fremdes nicht', [$neu->get('wohnform'), $neu->get('lastName')], ['Stationäre Einrichtung', 'Gespräch']);

$staende = array_map(fn ($m) => [$m->get('istStand'), $m->get('gueltigAb'), $m->get('gueltigBis'), $m->get('vorgaengerId')],
    iterator_to_array($em->getRDBRepository('BetreuungMerkmal')->where(['betreuterId' => $p->getId(), 'merkmal' => $WOHNFORM])
        ->order('gueltigAb')->find()));
check('geänderte Einschätzung: neuer Stand ab heute, alter endet gestern', $staende,
    [['lebt allein', '2026-01-01', $gestern, null], ['seit Dezember im Pflegeheim', $heute, null, $alt->getId()]]);
check('leere, nie erfasste Einschätzung: kein Eintrag', $em->getRDBRepository('BetreuungMerkmal')
    ->where(['betreuterId' => $p->getId(), 'merkmal' => 'Mietvertrag, Miethöhe, Rückstände'])->count(), 0);

$k = $em->getEntityById('Meeting', $r['kontaktnachweisId']);
check('Kontaktnachweis mit Leitfaden, Art und Zusammenfassung', [$k->get('leitfaden'), $k->get('kontaktart'), $k->get('status'),
    $k->get('mitWem'), str_contains((string) $k->get('description'), 'Wohnform: Eigene Wohnung → Stationäre Einrichtung'),
    str_contains((string) $k->get('description'), 'gut gelaunt')],
    ['Stammdaten aktualisieren', 'Hausbesuch', 'Held', 'mit der Person', true, true]);
check('Rückmeldung: Zahl der Änderungen, Hinweis auf ignorierte Felder', [$r['felder'], $r['einschaetzungen'], $r['ignoriert']], [1, 1, ['lastName']]);

$r2 = $g->speichern($em->getEntityById('Betreuter', $p->getId()), 'stammdaten', (object) [
    'felder' => (object) ['wohnform' => 'Stationäre Einrichtung'],
    'einschaetzungen' => [(object) ['bereich' => 'wohnen', 'merkmal' => $WOHNFORM, 'istStand' => 'seit Dezember im Pflegeheim',
        'ressourcen' => '', 'wunsch' => 'zu Hause bleiben']],
]);
check('nichts geändert, ohne Kontaktnachweis: nichts angelegt', [$r2['felder'], $r2['einschaetzungen'], $r2['kontaktnachweisId']], [0, 0, null]);

// Plan 26b: Jahresbericht-Gespräch
$j = $t->person(['lastName' => 'Jahresgespräch']);
$em->createEntity('Meeting', ['name' => 'Jahresbericht-Gespräch', 'leitfaden' => 'Jahresbericht-Gespräch', 'status' => 'Held',
    'kontaktart' => 'Hausbesuch', 'dateStart' => '2025-11-10 09:00:00', 'dateEnd' => '2025-11-10 10:00:00', 'parentType' => 'Betreuter',
    'parentId' => $j->getId(), 'gespraech' => ['antworten' => ['1.1' => ['sicht' => 'Vorjahr: fühlt sich wohl']], 'empfehlung' => 0]]);
$lj = $g->leitfaden('jahresbericht', $j);
$ab = array_column(array_merge(...array_column($lj['schritte'], 'abschnitte')), null, 'nr');
check('Jahresbericht: sieben Schritte, 18 Abschnitte', [count($lj['schritte']), count($ab)], [7, 18]);
check('Perspektiven je Abschnitt', [$ab['1.1']['perspektiven'], $ab['7.1']['perspektiven'], $ab['7.3']['perspektiven']],
    [['sicht', 'beobachtung', 'einschaetzung'], ['sicht'], ['einschaetzung']]);
check('Vorjahresantwort und -empfehlung', [((array) $ab['1.1']['vorjahr'])['sicht'] ?? null, $lj['empfehlung']['vorjahr']], ['Vorjahr: fühlt sich wohl', 0]);
check('Hinweis 6.1 mit Nachsatz zur Besprechung', str_contains($ab['6.1']['hinweis'], 'besprochen'), true);

$rj = $g->speichern($j, 'jahresbericht', (object) [
    'antworten' => (object) [
        '1.1' => (object) ['sicht' => 'Sie fühlt sich im Heim wohl.', 'beobachtung' => 'Wirkt ausgeglichen.', 'einschaetzung' => ''],
        '7.3' => (object) ['einschaetzung' => 'Betreuung weiter erforderlich.', 'sicht' => 'nicht erlaubt'],
        '9.9' => (object) ['sicht' => 'gibt es nicht'],
    ],
    'empfehlung' => 0,
    'kontakt' => (object) ['kontaktart' => 'Hausbesuch', 'datum' => $heute, 'uhrzeit' => '14:00', 'dauer' => 60],
]);
$kj = $em->getEntityById('Meeting', $rj['kontaktnachweisId']);
$gj = json_decode(json_encode($kj->get('gespraech')), true);
check('Antworten am Kontaktnachweis, nur bekannte Abschnitte und Perspektiven', [$kj->get('leitfaden'), array_keys($gj['antworten']),
    $gj['antworten']['7.3'], $gj['empfehlung'], $rj['abschnitte']],
    ['Jahresbericht-Gespräch', ['1.1', '7.3'], ['einschaetzung' => 'Betreuung weiter erforderlich.'], 0, 2]);

$ph = $t->create(Berichtsgespraech::class)->platzhalter($j, date('Y-m-d', strtotime('-11 months')), $heute);
check('Platzhalter: Abschnitt mit Perspektiven', $ph['gespraech.1.1'],
    "Sicht der betreuten Person: Sie fühlt sich im Heim wohl.\nEigene Beobachtung: Wirkt ausgeglichen.");
check('Platzhalter: einzelne Perspektive, leerer Abschnitt', [$ph['gespraech.1.1.beobachtung'], $ph['gespraech.2']], ['Wirkt ausgeglichen.', '']);
check('Kästchen der Empfehlung', [$ph['gespraech.kasten.0'], $ph['gespraech.kasten.1']], ['■', '□']);
$alt = $t->create(Berichtsgespraech::class)->platzhalter($j, '2025-01-01', '2025-12-31');
check('nur das Gespräch im Berichtszeitraum', $alt['gespraech.1.1'], 'Sicht der betreuten Person: Vorjahr: fühlt sich wohl');
$ohne = $t->create(Berichtsgespraech::class)->platzhalter($t->person(['lastName' => 'Ohne Gespräch']), null, $heute);
check('ohne Gespräch: leer, Kästchen offen', [$ohne['gespraech.1.1'], $ohne['gespraech.kasten.0']], ['', '□']);

// Plan 26c: Stammdaten im Anschluss an das Erstgespräch
$e = $t->person(['lastName' => 'Erstgespräch-Stammdaten']);
$eg = $em->createEntity('Meeting', ['name' => 'Erstgespräch', 'kontaktart' => 'Erstgespräch', 'leitfaden' => 'Erstgespräch', 'status' => 'Held',
    'dateStart' => $heute . ' 08:00:00', 'dateEnd' => $heute . ' 09:00:00', 'parentType' => 'Betreuter', 'parentId' => $e->getId(),
    'description' => 'Dauer: 60 Minuten']);
$vorher = $em->getRDBRepository('Meeting')->where(['parentId' => $e->getId()])->count();
$re = $g->speichern($e, 'stammdaten', (object) ['felder' => (object) ['wohnform' => 'Eigene Wohnung'], 'einschaetzungen' => [],
    'kontaktnachweisId' => $eg->getId()]);
$eg2 = $em->getEntityById('Meeting', $eg->getId());
check('am Kontaktnachweis des Erstgesprächs angehängt, kein zweiter', [$re['kontaktnachweisId'], $em->getRDBRepository('Meeting')
    ->where(['parentId' => $e->getId()])->count() - $vorher, str_starts_with((string) $eg2->get('description'), 'Dauer: 60 Minuten'),
    str_contains((string) $eg2->get('description'), 'Wohnform: – → Eigene Wohnung')], [$eg->getId(), 0, true, true]);
try {
    $g->speichern($j, 'stammdaten', (object) ['felder' => new stdClass(), 'kontaktnachweisId' => $eg->getId()]);
    $fremd = 'angenommen';
} catch (\Espo\Core\Exceptions\BadRequest $x) {
    $fremd = 'abgelehnt';
}
check('Kontaktnachweis einer anderen Person: abgelehnt', $fremd, 'abgelehnt');

$t->ende();
fertig();
