<?php
/*
 * Tests: Übergabepaket wieder einspielen (Plan 2c.9) – Vorschau (Person, Umfang, mögliche Doppelte, Abgleich der
 * Beteiligten mit dem Adressbuch) und Einspielen als neue Akte mit neuen Kennungen: Verweise innerhalb des Pakets
 * umgestellt, offene Aufgaben an die einspielende Person, keine zusätzlichen Aufgaben aus Automatiken, Dokumentdateien,
 * Beteiligte mit Rolle. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/paketimport-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Conflict;
use Espo\Modules\Betreuung\Tools\Akte\Aktenpaket;
use Espo\Modules\Betreuung\Tools\Akte\Paketimport;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;

$t = EspoTest::start();
$em = $t->em();
$p = $t->person(['firstName' => 'Anna', 'lastName' => 'Paket', 'geburtsort' => 'Teststadt', 'geburtsdatum' => '1950-05-04']);
$pid = $p->getId();
$em->createEntity('BetreuungMerkmal', ['betreuterId' => $pid, 'bereich' => 'wohnen', 'merkmal' => 'Wohnform, Vermieter / Einrichtung', 'istStand' => 'Mietwohnung 2. OG']);
$kasse = $em->createEntity('Account', ['name' => 'Test-Kasse Paket', 'phoneNumber' => '0123 777', 'billingAddressCity' => 'Teststadt']);
$t->create(Beteiligte::class)->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Krankenkasse', 'aktenzeichen' => 'KV-7', 'seit' => '2024-01-01']);
$vg = $em->createEntity('Case', ['name' => 'Rentenversicherung (Paket)', 'status' => 'Offen', 'betreuterId' => $pid]);
$em->createEntity('Task', ['name' => 'Rentenbescheid prüfen (Paket)', 'status' => 'Not Started', 'parentType' => 'Case', 'parentId' => $vg->getId(),
    'betreuterId' => $pid, 'dateEndDate' => date('Y-m-d', strtotime('+7 days'))]);
$em->createEntity('Call', ['name' => 'Telefonat Paket', 'status' => 'Held', 'parentType' => 'Betreuter', 'parentId' => $pid,
    'dateStart' => date('Y-m-d 09:00:00', strtotime('-2 days')), 'dateEnd' => date('Y-m-d 09:10:00', strtotime('-2 days'))]);
$konto = $em->createEntity('BetreuungVermoegen', ['name' => 'Girokonto Paket', 'art' => 'Girokonto', 'seite' => 'Vermögen', 'betreuterId' => $pid]);
$em->createEntity('BetreuungVermoegensstand', ['postenId' => $konto->getId(), 'datum' => '2026-01-01', 'betrag' => 500]);
$att = $em->createEntity('Attachment', ['name' => 'Beleg.pdf', 'type' => 'application/pdf', 'role' => 'Attachment', 'contents' => '%PDF-1.4 Paket']);
$doc = $em->createEntity('Document', ['name' => 'Beleg Apotheke', 'fileId' => $att->getId(), 'status' => 'Active', 'betreuteIds' => [$pid],
    'dokumentDatum' => '2026-03-02', 'paperlessId' => 4711]);
$em->createEntity('BetreuungBuchung', ['postenId' => $konto->getId(), 'datum' => '2026-03-02', 'betrag' => -45.5, 'gegenseite' => 'Apotheke Paket',
    'belegId' => $doc->getId()]);

$aufgabenVorher = $em->getRDBRepository('Task')->where(['betreuterId' => $pid])->count();
$zip = $t->create(Aktenpaket::class)->zip($p, true);
$z = new ZipArchive();
$z->open($zip);
check('Paket trägt Formatkennung', json_decode((string) $z->getFromName('paket.json'), true)['format'] ?? null, Paketimport::FORMAT);
$z->close();

$imp = $t->create(Paketimport::class);
$v = $imp->vorschau($zip);
check('Vorschau: Person und Umfang', [$v['person']['name'], $v['anzahl']['aufgaben'], $v['anzahl']['dokumente'], $v['anzahl']['kontakte']],
    ['Anna Paket', $aufgabenVorher, 1, 1]);
check('Vorschau: vorhandene Akte als mögliche Doppelte', array_column($v['doppelt'], 'id'), [$pid]);
$zeile = array_values(array_filter($v['beteiligte'], fn ($b) => $b['name'] === 'Test-Kasse Paket'))[0] ?? [];
check('Vorschau: Beteiligte mit Vorschlag aus dem Adressbuch', [$zeile['rolle'] ?? null, $zeile['vorschlag']['id'] ?? null], ['Krankenkasse', $kasse->getId()]);

try {
    $imp->einspielen($zip, [], false);
    check('Doppelte ohne Bestätigung abgelehnt', 'eingespielt', 'Conflict');
} catch (Conflict) {
    check('Doppelte ohne Bestätigung abgelehnt', 'Conflict', 'Conflict');
}

$neu = $em->getEntityById('Betreuter', $imp->einspielen($zip, [$kasse->getId() => 'neu'], true));
$nid = $neu->getId();
check('neue Akte mit neuer Kennung und Aktennummer', [$nid !== $pid, $neu->get('aktennummer') !== $p->get('aktennummer'), $neu->get('geburtsort')],
    [true, true, 'Teststadt']);
check('Stammblatt übernommen', $em->getRDBRepository('BetreuungMerkmal')->where(['betreuterId' => $nid, 'istStand' => 'Mietwohnung 2. OG'])->count(), 1);
$nvg = $em->getRDBRepository('Case')->where(['betreuterId' => $nid, 'name' => 'Rentenversicherung (Paket)'])->findOne();
$task = $em->getRDBRepository('Task')->where(['betreuterId' => $nid, 'name' => 'Rentenbescheid prüfen (Paket)'])->findOne();
check('Aufgabe hängt am neuen Vorgang, zugewiesen an die einspielende Person',
    [$task?->get('parentId') === $nvg?->getId(), $task?->get('assignedUserId')], [true, 'system']);
check('keine zusätzlichen Aufgaben aus Automatiken', $em->getRDBRepository('Task')->where(['betreuterId' => $nid])->count(), $aufgabenVorher);
check('Kontakt (Telefonat) an der neuen Akte', $em->getRDBRepository('Call')->where(['parentType' => 'Betreuter', 'parentId' => $nid])->count(), 1);
$nkonto = $em->getRDBRepository('BetreuungVermoegen')->where(['betreuterId' => $nid, 'name' => 'Girokonto Paket'])->findOne();
$buchung = $em->getRDBRepository('BetreuungBuchung')->where(['postenId' => $nkonto?->getId()])->findOne();
$ndoc = $em->getRDBRepository('Betreuter')->getRelation($neu, 'dokumente')->findOne();
check('Konto mit Stand und Buchung, Beleg zeigt auf das neue Dokument', [
    $em->getRDBRepository('BetreuungVermoegensstand')->where(['postenId' => $nkonto?->getId()])->count(),
    $buchung?->get('gegenseite'), $buchung?->get('belegId') === $ndoc?->getId()], [1, 'Apotheke Paket', true]);
$natt = $ndoc ? $em->getEntityById('Attachment', $ndoc->get('fileId')) : null;
check('Dokument mit Datei, ohne paperless-Verweis', [$ndoc?->getId() !== $doc->getId(), $natt ? $em->getRDBRepository('Attachment')->getContents($natt) : null,
    $ndoc?->get('paperlessId')], [true, '%PDF-1.4 Paket', null]);
$nbet = array_values(array_filter($t->create(Beteiligte::class)->liste($nid), fn ($b) => $b['name'] === 'Test-Kasse Paket'));
check('Beteiligte „neu“: neuer Adressbuch-Eintrag mit Rolle und Angaben', [count($nbet), ($nbet[0]['id'] ?? null) !== $kasse->getId(),
    $nbet[0]['rolle'] ?? null, $nbet[0]['aktenzeichen'] ?? null, $nbet[0]['seit'] ?? null, $nbet[0]['telefon'] ?? null],
    [1, true, 'Krankenkasse', 'KV-7', '2024-01-01', '0123 777']);
$zweit = $imp->einspielen($zip, [$kasse->getId() => $kasse->getId()], true);
check('Beteiligte „vorhanden“: bestehender Eintrag verknüpft', array_column(array_filter($t->create(Beteiligte::class)->liste($zweit),
    fn ($b) => $b['name'] === 'Test-Kasse Paket'), 'id'), [$kasse->getId()]);
check('Ausgangsakte unverändert', $em->getRDBRepository('Task')->where(['betreuterId' => $pid])->count(), $aufgabenVorher);

$kaputt = tempnam(sys_get_temp_dir(), 'paket');
file_put_contents($kaputt, 'kein zip');
try {
    $imp->vorschau($kaputt);
    check('keine ZIP-Datei abgelehnt', 'gelesen', 'BadRequest');
} catch (BadRequest) {
    check('keine ZIP-Datei abgelehnt', 'BadRequest', 'BadRequest');
}
unlink($kaputt);
unlink($zip);

$t->ende();
fertig();
