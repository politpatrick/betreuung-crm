<?php
/*
 * Tests: Kalender-Abo und vCard (Plan 2c.13) – geheimer Link je Benutzer:in (neu erzeugen widerruft den alten), ICS mit
 * eigenen Terminen und offenen Aufgaben mit Frist; Bezeichnung der Person je Einstellung (Aktenzeichen, Initialen,
 * Name) – auch im Aufgabentitel; keine Notizen. vCard der aktiven Beteiligten einer Person.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/kalender-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Kalender\KalenderAbo;
use Espo\Modules\Betreuung\Tools\Kalender\Vcard;

$t = EspoTest::start();
$em = $t->em();
$abo = $t->create(KalenderAbo::class);
$ich = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->getByClass(Espo\Entities\User::class);
$ich = $em->getEntityById('User', $ich->getId());

$p = $t->person(['firstName' => 'Karla', 'lastName' => 'Kalender', 'aktenzeichen' => 'XVII 9/26', 'assignedUserId' => $ich->getId()]);
$morgen = date('Y-m-d', strtotime('+1 day'));
$em->createEntity('Meeting', ['name' => 'Hausbesuch bei Karla Kalender', 'kontaktart' => 'Hausbesuch', 'status' => 'Planned',
    'dateStart' => "$morgen 09:00:00", 'dateEnd' => "$morgen 10:00:00", 'parentType' => 'Betreuter', 'parentId' => $p->getId(),
    'ort' => 'Wohnung', 'description' => 'GEHEIME NOTIZ', 'assignedUserId' => $ich->getId()]);
$em->createEntity('Task', ['name' => 'Jahresbericht – Karla Kalender', 'status' => 'Not Started', 'dateEndDate' => $morgen,
    'parentType' => 'Betreuter', 'parentId' => $p->getId(), 'betreuterId' => $p->getId(), 'assignedUserId' => $ich->getId()]);
$em->createEntity('Task', ['name' => 'Erledigt', 'status' => 'Completed', 'dateEndDate' => $morgen, 'assignedUserId' => $ich->getId()]);

check('ohne Link kein Abo', $abo->ics('falsch'), null);
$token = $abo->neu($ich);
check('Token lang und zufällig', strlen($token) >= 40 && $token !== $abo->neu($ich), true);
$token = $abo->neu($ich);
$ics = $abo->ics($token);
check('ICS-Rahmen', [str_starts_with($ics, "BEGIN:VCALENDAR\r\n"), str_ends_with($ics, "END:VCALENDAR\r\n")], [true, true]);
check('Termin mit Aktenzeichen, ohne Name und Notiz', [str_contains($ics, 'SUMMARY:Hausbesuch – XVII 9/26'), str_contains($ics, 'Karla'),
    str_contains($ics, 'GEHEIM'), str_contains($ics, 'LOCATION')], [true, false, false, false]);
check('Termin in UTC', str_contains($ics, 'DTSTART:' . str_replace('-', '', $morgen) . 'T090000Z'), true);
check('Aufgabe ganztägig, Name ersetzt', [str_contains($ics, 'DTSTART;VALUE=DATE:' . str_replace('-', '', $morgen)),
    str_contains($ics, 'SUMMARY:Jahresbericht – XVII 9/26')], [true, true]);
check('erledigte Aufgabe fehlt', str_contains($ics, 'SUMMARY:Erledigt'), false);

$abo->anzeige($ich, 'initialen');
$ics = $abo->ics($token);
check('Initialen', [str_contains($ics, 'SUMMARY:Hausbesuch – K. K. (XVII 9/26)'), str_contains($ics, 'Karla')], [true, false]);
$abo->anzeige($ich, 'name');
$ics = $abo->ics($token);
check('Name mit Ort', [str_contains($ics, 'SUMMARY:Hausbesuch – Karla Kalender'), str_contains($ics, 'LOCATION:Wohnung'),
    str_contains($ics, 'GEHEIM')], [true, true, false]);
check('Zeilen höchstens 75 Bytes', max(array_map('strlen', explode("\r\n", $ics))) <= 75, true);

$abo->aus($ich);
check('Abo beendet', $abo->ics($token), null);

$bet = $t->create(Beteiligte::class);
$arzt = $em->createEntity('Contact', ['firstName' => 'Hanna', 'lastName' => 'Test-Ärztin', 'phoneNumber' => '0123 111',
    'addressStreet' => 'Am Markt 1', 'addressPostalCode' => '12345', 'addressCity' => 'Teststadt']);
$heim = $em->createEntity('Account', ['name' => 'Haus Test; Pflege', 'phoneNumber' => '0123 999']);
$alt = $em->createEntity('Contact', ['firstName' => 'Alter', 'lastName' => 'Kontakt']);
$bet->setzen($p, 'Contact', $arzt->getId(), ['rolle' => 'Hausarzt/-ärztin']);
$bet->setzen($p, 'Account', $heim->getId(), ['rolle' => 'Einrichtung/Heim']);
$bet->setzen($p, 'Contact', $alt->getId(), ['rolle' => 'Angehörige/r', 'bis' => '2020-01-01']);
$abo->anzeige($ich, 'aktenzeichen');
[$name, $vcf] = $t->create(Vcard::class)->fuer($p->getId());
check('Dateiname ohne Name der Person', $name, 'Kontakte_XVII_9-26.vcf');
check('zwei aktive Karten', substr_count($vcf, 'BEGIN:VCARD'), 2);
check('Kontakt', [str_contains($vcf, "N:Test-Ärztin;Hanna;;;\r\n"), str_contains($vcf, 'TEL;TYPE=WORK,VOICE:0123 111'),
    str_contains($vcf, 'ADR;TYPE=WORK:;;Am Markt 1;Teststadt;;12345;'), str_contains($vcf, 'NOTE:Hausarzt/-ärztin – XVII 9/26')],
    [true, true, true, true]);
check('Institution maskiert', [str_contains($vcf, 'ORG:Haus Test\; Pflege'), str_contains($vcf, 'Karla')], [true, false]);

$t->ende();
fertig();
