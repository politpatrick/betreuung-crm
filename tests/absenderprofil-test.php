<?php
/*
 * Tests: Absenderprofile (Plan 2c.7) – Auswahl im Briefdialog (für alle bzw. zugeordnete Benutzer, Standard vorgewählt),
 * Platzhalter absender.* aus dem Profil, Briefkopf (Kopf-/Fußzeilen) und Logo im erzeugten Brief.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/absenderprofil-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';
require __DIR__ . '/lib/docx-bau.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;

$t = EspoTest::start();
$em = $t->em();
$anhang = fn (string $name, string $typ, string $inhalt) => $em->createEntity('Attachment', ['name' => $name, 'type' => $typ, 'role' => 'Attachment', 'contents' => $inhalt]);

$kopf = docx_einfach('', 'Kopf: {{absender.organisation}} {{absender.logo}}');
$buero = $em->createEntity('BetreuungAbsenderprofil', ['name' => 'Test-Büro', 'aktiv' => true, 'standard' => true,
    'absenderName' => 'Test-Betreuungsbüro', 'organisation' => 'Büro Musterstadt', 'strasse' => 'Am Markt 1', 'plz' => '12345', 'ort' => 'Musterstadt',
    'telefon' => '0123 4567', 'email' => 'buero@example.org', 'web' => 'www.example.org', 'bankverbindung' => 'IBAN DE00 1234',
    'fusszeile' => 'Sprechzeiten Mo–Fr', 'briefkopfId' => $anhang('kopf.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $kopf)->getId(),
    'logoId' => $anhang('logo.png', 'image/png', png_klein())->getId()]);
$anderer = $em->createEntity('User', ['userName' => 'test-anderer-' . uniqid(), 'lastName' => 'Anderer']);
$em->createEntity('BetreuungAbsenderprofil', ['name' => 'Test-Nur-für-Andere', 'aktiv' => true, 'benutzerIds' => [$anderer->getId()]]);
$em->createEntity('BetreuungAbsenderprofil', ['name' => 'Test-Inaktiv', 'aktiv' => false]);

$p = $t->person(['lastName' => 'Profil']);
$b = $t->create(BriefService::class);
$opt = $b->briefOptionen($p->getId());
$namen = array_column($opt->profile, 'name');
check('Profile für mich (ohne fremde und inaktive)', [in_array('Test-Büro', $namen, true), in_array('Test-Nur-für-Andere', $namen, true), in_array('Test-Inaktiv', $namen, true)], [true, false, false]);
check('Standard vorgewählt', array_values(array_filter($opt->profile, fn ($x) => $x['standard']))[0]['id'] ?? null, $buero->getId());

$w = $b->platzhalter((object) ['betreuterId' => $p->getId(), 'absender' => 'User:' . $t->em()->getRDBRepository('User')->where(['userName' => 'system'])->findOne()?->getId(),
    'empfaenger' => 'Betreuter:' . $p->getId(), 'profilId' => $buero->getId()]);
check('Platzhalter aus dem Profil', [$w['absender.name'] ?? null, $w['absender.organisation'] ?? null, $w['absender.plzOrt'] ?? null,
    $w['absender.telefonZeile'] ?? null, $w['absender.web'] ?? null, $w['absender.bank'] ?? null, $w['absender.fusszeile'] ?? null],
    ['Test-Betreuungsbüro', 'Büro Musterstadt', '12345 Musterstadt', 'Tel. 0123 4567', 'www.example.org', 'IBAN DE00 1234', 'Sprechzeiten Mo–Fr']);

$vorlage = $em->createEntity('BetreuungBriefvorlage', ['name' => 'Test-Brief Profil', 'aktiv' => true,
    'dateiId' => $anhang('brief.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', docx_einfach('Hallo {{empfaenger.name}}', 'Alter Kopf'))->getId()]);
$doc = $b->briefErstellen((object) ['betreuterId' => $p->getId(), 'vorlageId' => $vorlage->getId(), 'profilId' => $buero->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
$teile = docx_lesen($em->getRDBRepository('Attachment')->getContents($em->getEntityById('Attachment', $doc->get('fileId'))));
$kopfteil = implode('', array_filter($teile, fn ($k) => (bool) preg_match('#^word/header\d+\.xml$#', $k), ARRAY_FILTER_USE_KEY));
$rels = $teile['word/_rels/document.xml.rels'];
check('Briefkopf aus dem Profil, Platzhalter gefüllt', [str_contains($kopfteil, 'Kopf: Büro Musterstadt'), str_contains($rels, 'Target="header1.xml"')], [true, false]);
check('Logo im Briefkopf', [str_contains($kopfteil, '<w:drawing>'), count(array_filter(array_keys($teile), fn ($k) => str_starts_with($k, 'word/media/logo')))], [true, 1]);
check('Brieftext gefüllt', str_contains($teile['word/document.xml'], 'Hallo ' . $p->get('name')), true);

$doc2 = $b->briefErstellen((object) ['betreuterId' => $p->getId(), 'vorlageId' => $vorlage->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
$teile2 = docx_lesen($em->getRDBRepository('Attachment')->getContents($em->getEntityById('Attachment', $doc2->get('fileId'))));
check('ohne Profil: Kopf der Vorlage bleibt', str_contains($teile2['word/_rels/document.xml.rels'], 'Target="header1.xml"'), true);

$t->ende();
fertig();
