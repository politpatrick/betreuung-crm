<?php
/*
 * Tests (Plan 33a): Eingruppierung der Betreuerin nach § 8 VBVG (Vergütungsstufe 1/2) an der Registrierung; ein neuer
 * Vorgang „Rechtliche Betreuung“ ohne Abrechnungsvorlage bekommt die Vorlage für Berufsbetreuer dieser Stufe
 * vorgeschlagen (neueste gültige). Eine gewählte Vorlage bleibt, ohne Eingruppierung bleibt das Feld leer.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/eingruppierung-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;

$t = EspoTest::start();
$em = $t->em();

$betreuerin = $em->createEntity('User', ['userName' => 'test-eingruppierung', 'lastName' => 'Eingruppiert', 'type' => 'regular']);
$ohne = $em->createEntity('User', ['userName' => 'test-ohne-stufe', 'lastName' => 'Ohne Stufe', 'type' => 'regular']);
$em->createEntity('BetreuungRegistrierung', ['name' => 'Registrierung Test', 'betreuerId' => $betreuerin->getId(), 'vbvgEinstufung' => '2']);

$vorlage = fn (string $name, string $stufe, string $ab, string $art = 'Berufsbetreuer') => $em->createEntity(AbrechnungService::VORLAGE,
    ['name' => $name, 'art' => $art, 'verguetungsstufe' => $stufe, 'gueltigAb' => $ab, 'aktiv' => true]);
$v1 = $vorlage('Test Stufe 1', '1', '2026-01-01');
$v2alt = $vorlage('Test Stufe 2 alt', '2', '2025-01-01');
$v2 = $vorlage('Test Stufe 2', '2', '2026-07-01');  // neuer als die Vorlagen der Installation (01.01.2026)
$vorlage('Test Verein Stufe 2', '2', '2026-08-01', 'Betreuungsverein');

$rb = fn (string $userId, array $w = []) => $em->getEntityById('Case', $em->createEntity('Case', $w + ['name' => 'Rechtliche Betreuung',
    'vorgangsart' => AbrechnungService::VORGANGSART, 'status' => 'Offen', 'assignedUserId' => $userId,
    'betreuterId' => $t->person(['lastName' => 'Eingruppierung ' . uniqid(), 'assignedUserId' => $userId])->getId()])->getId());

check('Eingruppierung ist Auswahl Stufe 1/2', $t->create(\Espo\Core\Utils\Metadata::class)
    ->get(['entityDefs', 'BetreuungRegistrierung', 'fields', 'vbvgEinstufung', 'options']), ['', '1', '2']);
check('neuer Vorgang: Vorlage der Stufe, neueste, nur Berufsbetreuer', $rb($betreuerin->getId())->get('abrechnungsvorlageId'), $v2->getId());
check('gewählte Vorlage bleibt', $rb($betreuerin->getId(), ['abrechnungsvorlageId' => $v1->getId()])->get('abrechnungsvorlageId'), $v1->getId());
check('ohne Eingruppierung kein Vorschlag', $rb($ohne->getId())->get('abrechnungsvorlageId'), null);

$t->ende();
fertig();
