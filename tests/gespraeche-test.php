<?php
/*
 * Tests (Plan 26a): Gesprächsführung „Stammdaten aktualisieren“ – Leitfaden aus dem Stammblatt mit den aktuellen
 * Werten; Speichern ändert nur erlaubte Personenfelder (Änderungsprotokoll), legt für geänderte Einschätzungen einen
 * neuen Stand „gültig ab heute“ an (der alte endet gestern), lässt unveränderte stehen und hält das Gespräch als
 * Kontaktnachweis mit einer Zusammenfassung fest. Gegen EspoCRM, alles wird zurückgerollt.
 * Aufruf: php tests/gespraeche-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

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
        ->order('createdAt')->find()));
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

$t->ende();
fertig();
