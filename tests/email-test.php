<?php
/*
 * Tests: E-Mail in der Akte (Plan 12) – Zuordnung eingehender Mails (Aktenzeichen/Aktennummer im Betreff, eigene
 * Adresse der Person, Adresse eines Beteiligten nur einer Akte; mehrdeutig → offen), Akte und Vorgang aus dem Bezug,
 * manuelles Zuordnen, EML für paperless, Auswahl der Anhänge für den Posteingang, offene Archivierungen, Betreff und
 * Empfänger für den Versand. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/email-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Email\Archiv;
use Espo\Modules\Betreuung\Tools\Email\Zuordnung;

$t = EspoTest::start();
$em = $t->em();
$z = $t->create(Zuordnung::class);
$bet = $t->create(Beteiligte::class);
$p1 = $t->person(['firstName' => 'Erna', 'lastName' => 'Mailtest', 'aktenzeichen' => 'XVII 555/25', 'emailAddress' => 'erna.mailtest@example.org']);
$p2 = $t->person(['firstName' => 'Otto', 'lastName' => 'Mailtest']);
$jobcenter = $em->createEntity('Account', ['name' => 'Jobcenter Mailtest', 'emailAddress' => 'post@jobcenter-mailtest.example.org']);
$heim = $em->createEntity('Account', ['name' => 'Heim Mailtest', 'emailAddress' => 'verwaltung@heim-mailtest.example.org']);
$bet->setzen($p1, 'Account', $jobcenter->getId(), ['rolle' => 'Jobcenter']);
$bet->setzen($p2, 'Account', $jobcenter->getId(), ['rolle' => 'Jobcenter']);
$bet->setzen($p2, 'Account', $heim->getId(), ['rolle' => 'Einrichtung/Heim']);
$eingang = fn (string $von, string $betreff, array $w = []) => $em->createEntity('Email', $w + ['name' => $betreff, 'from' => $von,
    'to' => 'buero@example.org', 'status' => 'Archived', 'body' => 'Text', 'isHtml' => false, 'dateSent' => '2026-12-09 09:00:00']);
$neu = fn ($e) => $em->getEntityById('Email', $e->getId());

$m1 = $eingang('post@jobcenter-mailtest.example.org', 'Ihr Antrag, Az. des Gerichts XVII 555/25');
check('Aktenzeichen im Betreff: zugeordnet', [$neu($m1)->get('betreuterId'), $neu($m1)->get('parentType'), $neu($m1)->get('parentId')],
    [$p1->getId(), 'Betreuter', $p1->getId()]);
$m2 = $eingang('erna.mailtest@example.org', 'Frage');
check('eigene Adresse der Person: zugeordnet', $neu($m2)->get('betreuterId'), $p1->getId());
$m3 = $eingang('verwaltung@heim-mailtest.example.org', 'Heimkosten');
check('Beteiligter nur einer Akte: zugeordnet', $neu($m3)->get('betreuterId'), $p2->getId());
$m4 = $eingang('post@jobcenter-mailtest.example.org', 'Mitwirkung');
check('Beteiligter mehrerer Akten: offen, Vorschläge nach Namen', [$neu($m4)->get('betreuterId'),
    array_column($z->vorschlaege($neu($m4)), 'name')], [null, ['Erna Mailtest', 'Otto Mailtest']]);
$m5 = $eingang('fremd@example.org', 'Werbung', ['parentType' => 'Account', 'parentId' => $heim->getId()]);
check('unbekannt: offen, vorhandener Bezug bleibt', [$neu($m5)->get('betreuterId'), $neu($m5)->get('parentType')], [null, 'Account']);
$aktennr = $eingang('fremd@example.org', 'Rückfrage zu Akte ' . $em->getEntityById('Betreuter', $p2->getId())->get('aktennummer'));
check('Aktennummer im Betreff: zugeordnet', $neu($aktennr)->get('betreuterId'), $p2->getId());

$vg = $em->createEntity('Case', ['name' => 'Jobcenter – Bürgergeld (Mailtest)', 'status' => 'Offen', 'betreuterId' => $p2->getId()]);
$z->zuordnen($neu($m4), $p2->getId(), $vg->getId());
check('von Hand zugeordnet, mit Vorgang', [$neu($m4)->get('betreuterId'), $neu($m4)->get('vorgangId'), $neu($m4)->get('parentType')],
    [$p2->getId(), $vg->getId(), 'Betreuter']);
$aus = $em->createEntity('Email', ['name' => 'Antwort', 'from' => 'buero@example.org', 'to' => 'post@jobcenter-mailtest.example.org',
    'status' => 'Sent', 'parentType' => 'Case', 'parentId' => $vg->getId(), 'body' => 'Text', 'isHtml' => false, 'dateSent' => '2026-12-09 10:00:00']);
check('Bezug Vorgang: Akte und Vorgang gesetzt', [$neu($aus)->get('betreuterId'), $neu($aus)->get('vorgangId')], [$p2->getId(), $vg->getId()]);

// EML für paperless
$att = $em->createEntity('Attachment', ['name' => 'Bescheid.pdf', 'type' => 'application/pdf', 'role' => 'Attachment', 'contents' => '%PDF-1.4 Mailtest',
    'parentType' => 'Email', 'parentId' => $m1->getId()]);
$archiv = $t->create(Archiv::class);
$eml = $archiv->eml($neu($m1));
check('EML mit Kopf, Text und Anhang', [str_contains($eml, 'Subject: Ihr Antrag'), str_contains($eml, 'post@jobcenter-mailtest.example.org'),
    str_contains($eml, 'Bescheid.pdf'), str_contains($eml, 'Content-Type: multipart/mixed')], [true, true, true, true]);
check('Anhänge für den Posteingang', array_map(fn ($a) => $a->get('name'), $archiv->anhaenge($neu($m1))), ['Bescheid.pdf']);
check('geeignete Anhänge', [Archiv::geeignet('a.pdf', 'application/pdf', 10), Archiv::geeignet('b.docx', 'application/zip', 10),
    Archiv::geeignet('logo.png', 'image/png', 8000), Archiv::geeignet('scan.jpg', 'image/jpeg', 300000), Archiv::geeignet('x.ics', 'text/calendar', 900)],
    [true, true, false, true, false]);
$offen = array_map(fn ($e) => $e->getId(), $archiv->offene());
check('offene Archivierungen: zugeordnet, nicht archiviert', [in_array($m1->getId(), $offen, true), in_array($aus->getId(), $offen, true),
    in_array($m5->getId(), $offen, true)], [true, true, false]);

// Versand aus der Akte
$v = $z->versand($p1->getId());
check('Betreff und Empfänger für den Versand', [$v['betreff'], array_column($v['empfaenger'], 'email')],
    ['Betreuung Erna Mailtest, Az. XVII 555/25', ['erna.mailtest@example.org', 'post@jobcenter-mailtest.example.org']]);

$t->ende();
fertig();
