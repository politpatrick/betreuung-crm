<?php
/*
 * Tests: persönliche Kontakte (Kontaktnachweise und alte Anrufe mit der betreuten Person) und „Letzter persönlicher
 * Kontakt“ – Kontakte für die Person mit Dritten und Aktennotizen zählen nicht (Plan 25); Liste der Kontaktnachweise.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/kontakte-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Kontakte\Kontaktnachweise;

$t = EspoTest::start();
$em = $t->em();
$letzter = fn ($p) => $em->getEntityById('Betreuter', $p->getId())->get('letzterKontakt');

$p = $t->person(['lastName' => 'Kontakt']);
check('ohne Kontakt: leer', $letzter($p), null);

// Hausbesuch (Termin, stattgefunden) an der Person
$besuch = $em->createEntity('Meeting', ['name' => 'Hausbesuch', 'status' => 'Held', 'kontaktart' => 'Hausbesuch',
    'dateStart' => '2026-10-01 08:00:00', 'dateEnd' => '2026-10-01 09:00:00', 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
check('Hausbesuch zählt', $letzter($p), '2026-10-01');
check('Kontaktart gespeichert', $em->getEntityById('Meeting', $besuch->getId())->get('kontaktart'), 'Hausbesuch');

// Anruf am Vorgang der Person zählt auch (jede Kontaktart setzt zurück)
$vorgang = $em->createEntity('Case', ['name' => 'Wohnen', 'vorgangsart' => 'Wohnen', 'betreuterId' => $p->getId(), 'status' => 'Offen']);
$anruf = $em->createEntity('Call', ['name' => 'Telefonat', 'status' => 'Held', 'dateStart' => '2026-11-15 13:00:00',
    'dateEnd' => '2026-11-15 13:10:00', 'parentType' => 'Case', 'parentId' => $vorgang->getId()]);
check('Anruf am Vorgang zählt', $letzter($p), '2026-11-15');

// Geplant zählt nicht
$em->createEntity('Meeting', ['name' => 'Termin geplant', 'status' => 'Planned', 'dateStart' => '2026-12-20 09:00:00',
    'dateEnd' => '2026-12-20 10:00:00', 'parentType' => 'Betreuter', 'parentId' => $p->getId()]);
check('geplanter Termin zählt nicht', $letzter($p), '2026-11-15');

// Gelöscht: wieder der vorherige
$em->removeEntity($anruf);
check('Anruf gelöscht: vorheriger Kontakt', $letzter($p), '2026-10-01');

// Termin auf andere Person umgehängt: beide aktualisiert
$q = $t->person(['lastName' => 'Andere']);
$besuch->set(['parentType' => 'Betreuter', 'parentId' => $q->getId()]);
$em->saveEntity($besuch);
check('umgehängt: alte Person ohne Kontakt', $letzter($p), null);
check('umgehängt: neue Person mit Kontakt', $letzter($q), '2026-10-01');

// Plan 25: nur Kontakte mit der Person zählen
$r = $t->person(['lastName' => 'Nachweis']);
$aok = $em->createEntity('Account', ['name' => 'Kasse Nachweis']);
$termin = fn (array $w) => $em->createEntity('Meeting', $w + ['status' => 'Held', 'parentType' => 'Betreuter', 'parentId' => $r->getId()]);
$termin(['name' => 'Besuch', 'kontaktart' => 'Hausbesuch', 'mitWem' => 'mit der Person', 'dateStart' => '2026-09-01 08:00:00', 'dateEnd' => '2026-09-01 09:00:00']);
$termin(['name' => 'Rückfrage Kasse', 'kontaktart' => 'Telefonat', 'mitWem' => 'für die Person', 'gespraechspartnerType' => 'Account',
    'gespraechspartnerId' => $aok->getId(), 'dateStart' => '2026-10-05 10:00:00', 'dateEnd' => '2026-10-05 10:10:00']);
$termin(['name' => 'Notiz Wohnung', 'kontaktart' => 'Aktennotiz', 'dateStart' => '2026-10-06 10:00:00', 'dateEnd' => '2026-10-06 10:00:00']);
check('Telefonat mit Dritten und Aktennotiz zählen nicht', $letzter($r), '2026-09-01');
$alt = $termin(['name' => 'Alter Termin', 'kontaktart' => 'Im Büro', 'dateStart' => '2026-09-20 08:00:00', 'dateEnd' => '2026-09-20 09:00:00']);
$em->getPDO()->prepare('UPDATE meeting SET mit_wem = NULL WHERE id = ?')->execute([$alt->getId()]);
$t->create(\Espo\Modules\Betreuung\Tools\Kontakte\LetzterKontakt::class)->aktualisieren($r->getId());
check('ohne „mit wem“ (Bestand) zählt wie bisher', $letzter($r), '2026-09-20');
check('neuer Kontaktnachweis: mit der Person vorbelegt', $em->getEntityById('Meeting', $termin(['name' => 'X', 'dateStart' => '2026-08-01 08:00:00',
    'dateEnd' => '2026-08-01 09:00:00'])->getId())->get('mitWem'), 'mit der Person');

$k = $t->create(Kontaktnachweise::class);
check('Liste: neueste zuerst, mit Art, mit wem und Gesprächspartner', array_map(fn ($z) => [$z['datum'], $z['art'], $z['mitWem'], $z['partner']],
    array_slice($k->liste($r->getId()), 0, 3)), [['2026-10-06', 'Aktennotiz', 'mit der Person', ''],
    ['2026-10-05', 'Telefonat', 'für die Person', 'Kasse Nachweis'], ['2026-09-20', 'Im Büro', 'mit der Person', '']]);
check('Filter „für die Person“', array_column($k->liste($r->getId(), 'fuer'), 'name'), ['Rückfrage Kasse']);
check('Filter „mit der Person“ ohne Aktennotizen', array_column($k->liste($r->getId(), 'mit'), 'name'), ['Alter Termin', 'Besuch', 'X']);

$t->ende();
fertig();
