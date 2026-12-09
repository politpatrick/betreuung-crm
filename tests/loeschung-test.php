<?php
/*
 * Tests: Löschkonzept (Plan 14b, ADR 0018) – „Aufbewahrung bis“ (10 Jahre ab Ende des Jahres des Betreuungsendes,
 * 30 Jahre bei Genehmigungen zu Freiheit/Gesundheit, nie vor der Steuerfrist der letzten Vergütungsabrechnung, von Hand
 * änderbar), Aufgabe „Akte zur Löschung freigeben“, endgültiges Löschen nur durch Admins mit Löschprotokoll ohne Namen,
 * Kontaktpersonen nur dieser Akte mit, Institutionen und Dokumente anderer Personen bleiben; Plan für paperless.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/loeschung-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\Forbidden;
use Espo\Core\InjectableFactory;
use Espo\Core\Utils\Util;
use Espo\Modules\Betreuung\Jobs\Loeschfristen;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Loeschung\Aufbewahrung;
use Espo\Modules\Betreuung\Tools\Loeschung\Loeschung;
use Espo\Modules\Betreuung\Tools\Verguetung\AbrechnungService;

$t = EspoTest::start();
$em = $t->em();
$auf = $t->create(Aufbewahrung::class);
$rb = function ($p, string $ende) use ($em) {
    $v = $em->getRDBRepository('Case')->where(['betreuterId' => $p->getId(), 'vorgangsart' => AbrechnungService::VORGANGSART])->findOne()
        ?? $em->createEntity('Case', ['name' => 'Rechtliche Betreuung', 'vorgangsart' => AbrechnungService::VORGANGSART, 'status' => 'Offen',
            'betreuterId' => $p->getId()]);
    $v->set('betreuungEnde', $ende);
    $em->saveEntity($v);
};
$neu = fn ($p) => $em->getEntityById('Betreuter', $p->getId());

// Aufbewahrung bis
$a = $t->person(['lastName' => 'Aufbewahrung']);
check('aktive Akte: keine Aufbewahrungsfrist', $auf->berechnen($a), null);
$rb($a, '2026-03-15');
$a->set('status', 'Aufgehoben');
$em->saveEntity($a);
check('beendet: 10 Jahre ab Ende des Jahres', $neu($a)->get('aufbewahrungBis'), '2036-12-31');
$em->createEntity('BetreuungGenehmigung', ['betreuterId' => $a->getId(), 'art' => 'Grundstücksgeschäft (§ 1850 BGB)', 'name' => 'Verkauf']);
check('Genehmigung ohne Freiheit/Gesundheit: 10 Jahre', $auf->berechnen($neu($a)), '2036-12-31');
$em->createEntity('BetreuungGenehmigung', ['betreuterId' => $a->getId(), 'art' => 'Unterbringung (§ 1831 Abs. 1 BGB)', 'name' => 'Unterbringung']);
check('Unterbringung: 30 Jahre', $auf->berechnen($neu($a)), '2056-12-31');

$v = $t->person(['lastName' => 'Verstorben', 'status' => 'Verstorben', 'sterbedatum' => '2019-07-01']);
check('verstorben ohne Ende am Vorgang: ab Sterbedatum', $auf->berechnen($v), '2029-12-31');
// nur gespeicherte Werte: ohne die Prüf- und Rechen-Hooks der Abrechnung
$abrechnung = fn (array $w) => $em->createEntity('BetreuungAbrechnung', $w + ['name' => 'Abrechnung', 'art' => 'Berufsbetreuer'],
    [Espo\Core\ORM\Repository\Option\SaveOption::SKIP_HOOKS => true]);
$abrechnung(['betreuterId' => $v->getId(), 'zeitraumBis' => '2023-06-30', 'bezahltAm' => '2024-02-01']);
check('nie vor der Steuerfrist der letzten Abrechnung (8 Jahre)', $auf->berechnen($v), '2032-12-31');

$h = $neu($a);
$h->set('aufbewahrungBis', '2040-06-30');
$em->saveEntity($h);
$auf->aktualisieren($neu($a));
check('von Hand geändert: bleibt', [$neu($a)->get('aufbewahrungBis'), $neu($a)->get('aufbewahrungVonHand')], ['2040-06-30', true]);
$h = $neu($a);
$h->set('status', 'Aktiv');
$em->saveEntity($h);
check('wieder aktiv: Frist entfällt', [$neu($a)->get('aufbewahrungBis'), $neu($a)->get('aufbewahrungVonHand')], [null, false]);

// Aufgabe „Akte zur Löschung freigeben“
$p = $t->person(['firstName' => 'Lotte', 'lastName' => 'Loeschtest', 'aktenzeichen' => 'XVII 9/09', 'emailAddress' => 'lotte.loeschtest@example.org']);
$rb($p, '2012-05-31');
$p = $neu($p);
$p->set('status', 'Aufgehoben');
$em->saveEntity($p);
check('abgelaufene Akte', $neu($p)->get('aufbewahrungBis'), '2022-12-31');
$job = $t->create(Loeschfristen::class);
$job->run();
$job->run();
$aufgaben = $em->getRDBRepository('Task')->where(['betreuterId' => $p->getId(), 'fristart' => Aufbewahrung::FRISTART])->find();
check('Aufgabe zur Freigabe einmal angelegt', [count($aufgaben), iterator_to_array($aufgaben)[0]?->get('name')], [1, 'Akte zur Löschung freigeben']);

// Daten der Akte
$pid = $p->getId();
$andere = $t->person(['lastName' => 'Bleibt']);
$inst = $em->createEntity('Account', ['name' => 'Test-Kasse Löschung']);
$tochter = $em->createEntity('Contact', ['firstName' => 'Tina', 'lastName' => 'Loeschtest', 'emailAddress' => 'tina.loeschtest@example.org']);
$nachbar = $em->createEntity('Contact', ['firstName' => 'Nils', 'lastName' => 'Nachbar-Loeschtest']);
$bet = $t->create(Beteiligte::class);
$bet->setzen($p, 'Account', $inst->getId(), ['rolle' => 'Krankenkasse']);
$bet->setzen($p, 'Contact', $tochter->getId(), ['rolle' => 'Angehörige', 'zusatz' => 'Tochter']);
$bet->setzen($p, 'Contact', $nachbar->getId(), ['rolle' => 'Nachbar']);
$bet->setzen($andere, 'Contact', $nachbar->getId(), ['rolle' => 'Nachbar']);
$em->createEntity('BetreuungMerkmal', ['betreuterId' => $pid, 'bereich' => 'wohnen', 'merkmal' => 'Wohnform, Vermieter / Einrichtung', 'istStand' => 'Heim']);
$konto = $em->createEntity('BetreuungVermoegen', ['name' => 'Girokonto Löschtest', 'art' => 'Girokonto', 'seite' => 'Vermögen', 'betreuterId' => $pid]);
$em->createEntity('BetreuungBuchung', ['postenId' => $konto->getId(), 'datum' => '2012-01-02', 'betrag' => -10, 'gegenseite' => 'Apotheke']);
$vg = $em->getRDBRepository('Case')->where(['betreuterId' => $pid, 'vorgangsart' => AbrechnungService::VORGANGSART])->findOne();
$em->createEntity('Task', ['name' => 'Aufgabe am Vorgang', 'status' => 'Completed', 'parentType' => 'Case', 'parentId' => $vg->getId()]);
$em->createEntity('Meeting', ['name' => 'Hausbesuch Löschtest', 'status' => 'Held', 'parentType' => 'Betreuter', 'parentId' => $pid,
    'dateStart' => '2012-01-03 09:00:00', 'dateEnd' => '2012-01-03 10:00:00']);
$em->createEntity('Note', ['type' => 'Post', 'parentType' => 'Betreuter', 'parentId' => $pid, 'post' => 'Notiz Löschtest']);
$mail = $em->createEntity('Email', ['name' => 'Mail Löschtest', 'from' => 'amt@example.org', 'status' => 'Archived', 'body' => 'x',
    'parentType' => 'Account', 'parentId' => $inst->getId(), 'betreuterId' => $pid]);
$att = $em->createEntity('Attachment', ['name' => 'nur.pdf', 'type' => 'application/pdf', 'role' => 'Attachment', 'contents' => '%PDF Löschtest']);
$nur = $em->createEntity('Document', ['name' => 'Nur Lotte', 'fileId' => $att->getId(), 'status' => 'Active', 'betreuteIds' => [$pid]]);
$beide = $em->createEntity('Document', ['name' => 'Lotte und andere', 'status' => 'Active', 'betreuteIds' => [$pid, $andere->getId()]]);
$abrechnung(['betreuterId' => $pid, 'vorgangId' => $vg->getId(), 'zeitraumBis' => '2012-05-31']);
$datei = 'data/upload/' . $att->getId();

$l = $t->create(Loeschung::class);
$u = $l->umfang($pid);
check('Umfang: Einträge und Kontaktpersonen nur dieser Akte', [$u['anzahl']['Task'] >= 2, $u['anzahl']['Document'], $u['anzahl']['BetreuungBuchung'],
    array_column($u['kontakte'], 'name'), $u['dokumenteBleiben']], [true, 1, 1, ['Tina Loeschtest'], 1]);

$nutzer = $em->createEntity('User', ['userName' => 'loeschtest-' . Util::generateId(), 'type' => 'regular', 'lastName' => 'Kein Admin']);
try {
    $t->create(InjectableFactory::class)->createWith(Loeschung::class, ['user' => $nutzer])->loeschen($pid);
    check('nur Admins dürfen löschen', 'gelöscht', 'Forbidden');
} catch (Forbidden) {
    check('nur Admins dürfen löschen', 'Forbidden', 'Forbidden');
}
try {
    $l->loeschen($andere->getId());
    check('nicht abgelaufene Akte wird nicht gelöscht', 'gelöscht', 'Forbidden');
} catch (Forbidden) {
    check('nicht abgelaufene Akte wird nicht gelöscht', 'Forbidden', 'Forbidden');
}

$prot = $l->loeschen($pid);
$pdo = $em->getPDO();
$zahl = fn (string $sql, array $w = []) => (function () use ($pdo, $sql, $w) { $s = $pdo->prepare($sql); $s->execute($w); return (int) $s->fetchColumn(); })();
check('Person endgültig gelöscht (auch nicht als gelöscht markiert)', $zahl('SELECT COUNT(*) FROM betreuter WHERE id = ?', [$pid]), 0);
check('Daten der Akte gelöscht', [
    $zahl('SELECT COUNT(*) FROM betreuung_merkmal WHERE betreuter_id = ?', [$pid]),
    $zahl('SELECT COUNT(*) FROM betreuung_buchung WHERE posten_id = ?', [$konto->getId()]),
    $zahl('SELECT COUNT(*) FROM `case` WHERE id = ?', [$vg->getId()]),
    $zahl("SELECT COUNT(*) FROM task WHERE parent_id = ? OR betreuter_id = ?", [$vg->getId(), $pid]),
    $zahl("SELECT COUNT(*) FROM meeting WHERE parent_id = ?", [$pid]),
    $zahl('SELECT COUNT(*) FROM email WHERE id = ?', [$mail->getId()]),
    $zahl("SELECT COUNT(*) FROM note WHERE parent_id = ? OR post = 'Notiz Löschtest'", [$pid]),
    $zahl('SELECT COUNT(*) FROM betreuung_abrechnung WHERE betreuter_id = ?', [$pid]),
    $zahl('SELECT COUNT(*) FROM betreuter_kontakt WHERE betreuter_id = ?', [$pid]),
], [0, 0, 0, 0, 0, 0, 0, 0, 0]);
check('Dokument nur dieser Person samt Datei gelöscht', [$zahl('SELECT COUNT(*) FROM document WHERE id = ?', [$nur->getId()]),
    $zahl('SELECT COUNT(*) FROM attachment WHERE id = ?', [$att->getId()]), file_exists($datei)], [0, 0, false]);
check('Dokument einer anderen Person bleibt, ohne Verknüpfung', [$zahl('SELECT COUNT(*) FROM document WHERE id = ? AND deleted = 0', [$beide->getId()]),
    $zahl('SELECT COUNT(*) FROM betreuter_dokument WHERE document_id = ?', [$beide->getId()])], [1, 1]);
check('Kontaktperson nur dieser Akte gelöscht, samt E-Mail-Adresse', [$zahl('SELECT COUNT(*) FROM contact WHERE id = ?', [$tochter->getId()]),
    $zahl("SELECT COUNT(*) FROM email_address WHERE lower = 'tina.loeschtest@example.org'"),
    $zahl("SELECT COUNT(*) FROM email_address WHERE lower = 'lotte.loeschtest@example.org'")], [0, 0, 0]);
check('Kontaktperson einer anderen Akte und Institution bleiben', [$zahl('SELECT COUNT(*) FROM contact WHERE id = ? AND deleted = 0', [$nachbar->getId()]),
    $zahl('SELECT COUNT(*) FROM account WHERE id = ? AND deleted = 0', [$inst->getId()])], [1, 1]);
$eintrag = $em->getEntityById('BetreuungLoeschung', $prot);
$alles = json_encode($eintrag?->getValueMap(), JSON_UNESCAPED_UNICODE);
check('Löschprotokoll ohne Namen', [$eintrag?->get('aktenzeichen'), $eintrag?->get('betreuungEnde'), $eintrag?->get('aufbewahrungBis'),
    str_contains($alles, 'Lotte'), str_contains($alles, 'Loeschtest'), str_contains((string) $eintrag?->get('umfang'), 'Dokumente: 1')],
    ['XVII 9/09', '2012-05-31', '2022-12-31', false, false, true]);

// paperless: Dokumente nur mit dem Tag der Person löschen, sonst nur den Tag entfernen
check('Plan für paperless', Loeschung::paperlessPlan([
    ['id' => 1, 'tags' => [7]],
    ['id' => 2, 'tags' => [7, 99]],
    ['id' => 3, 'tags' => [7, 8]],
    ['id' => 4, 'tags' => [8]],
], 7, [8]), ['loeschen' => [1, 2], 'tagEntfernen' => [3]]);

$t->ende();
fertig();
