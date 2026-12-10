<?php
/*
 * Tests: Serienbrief (Plan 13c) – Vorschau der Paare Person/Empfänger (an die betreuten Personen selbst oder an
 * Beteiligte einer Rolle je Akte; ohne Anschrift markiert, E-Mail-Adresse erkannt), je Paar ein Dokument in der Akte,
 * E-Mail-Entwurf für Empfänger „per E-Mail“, Sammel-PDF mit qpdf. Die PDF-Umwandlung über ONLYOFFICE ist hier aus
 * (ONLYOFFICE sieht die zurückgerollten Testdaten nicht); sie ist im Browser geprüft.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/serienbrief-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Brief\Serienbrief;
use Espo\Modules\Betreuung\Tools\Formulare\PdfFormular;

$t = EspoTest::start();
$em = $t->em();
$sb = $t->create(Serienbrief::class);
$bet = $t->create(Beteiligte::class);
$p1 = $t->person(['firstName' => 'Sina', 'lastName' => 'Serie', 'addressStreet' => 'Hauptstr. 1', 'addressPostalCode' => '12345', 'addressCity' => 'Musterstadt']);
$p2 = $t->person(['firstName' => 'Sven', 'lastName' => 'Serie']);
$bank1 = $em->createEntity('Account', ['name' => 'Serienbank Eins', 'billingAddressStreet' => 'Bankweg 1', 'billingAddressCity' => 'Musterstadt']);
$bank2 = $em->createEntity('Account', ['name' => 'Serienbank Zwei', 'emailAddress' => 'post@serienbank-zwei.example.org']);
$kasse = $em->createEntity('Account', ['name' => 'Serienkasse', 'billingAddressStreet' => 'Kassenweg 2']);
$bet->setzen($p1, 'Account', $bank1->getId(), ['rolle' => 'Bank']);
$bet->setzen($p1, 'Account', $bank2->getId(), ['rolle' => 'Bank']);
$bet->setzen($p2, 'Account', $kasse->getId(), ['rolle' => 'Krankenkasse']);
$bet->setzen($p2, 'Account', $bank1->getId(), ['rolle' => 'Bank', 'bis' => '2020-12-31']);
$ids = [$p1->getId(), $p2->getId()];

$an = $sb->vorschau((object) ['ziel' => 'person', 'auswahl' => 'liste', 'personIds' => $ids]);
check('Rundschreiben: je Person ein Brief an sie selbst, Anschrift geprüft', array_map(fn ($z) => [$z['personName'], $z['empfaenger'], $z['anschrift']], $an),
    [['Sina Serie', 'Betreuter:' . $p1->getId(), true], ['Sven Serie', 'Betreuter:' . $p2->getId(), false]]);
$banken = $sb->vorschau((object) ['ziel' => 'rolle', 'rolle' => 'Bank', 'auswahl' => 'liste', 'personIds' => $ids]);
check('Anfrage an eine Rolle: nur aktive Beteiligte dieser Rolle, E-Mail erkannt', array_map(fn ($z) => [$z['personName'], $z['empfaengerName'],
    $z['anschrift'], $z['email']], $banken), [['Sina Serie', 'Serienbank Eins', true, null], ['Sina Serie', 'Serienbank Zwei', false, 'post@serienbank-zwei.example.org']]);

$vorlage = $em->getRDBRepository('BetreuungBriefvorlage')->where(['name' => 'Standardbrief (DIN 5008)'])->findOne();
$r = $sb->briefe((object) ['vorlageId' => $vorlage->getId(), 'betreff' => 'Kontoauszüge zum Jahresende',
    'text' => "bitte senden Sie uns die Kontoauszüge zum 31.12.\nVielen Dank.", 'paare' => [
    (object) ['personId' => $p1->getId(), 'empfaenger' => 'Account:' . $bank1->getId()],
    (object) ['personId' => $p1->getId(), 'empfaenger' => 'Account:' . $bank2->getId(), 'email' => 'post@serienbank-zwei.example.org'],
]], false);
$docs = array_map(fn ($e) => $em->getEntityById('Document', $e['dokumentId']), $r['ergebnisse']);
check('je Paar ein Dokument in der Akte', array_map(fn ($d) => [$d?->get('empfaengerId'), $d?->getLinkMultipleIdList('betreute')], $docs),
    [[$bank1->getId(), [$p1->getId()]], [$bank2->getId(), [$p1->getId()]]]);
$zip = new ZipArchive();
$tmp = tempnam(sys_get_temp_dir(), 'sb');
file_put_contents($tmp, $em->getRDBRepository('Attachment')->getContents($em->getEntityById('Attachment', $docs[0]->get('fileId'))));
$zip->open($tmp);
$xml = (string) $zip->getFromName('word/document.xml');
$zip->close();
unlink($tmp);
check('Text des Serienbriefs im Brief, Zeilenumbruch erhalten', [str_contains($xml, 'bitte senden Sie uns die Kontoauszüge zum 31.12.'),
    str_contains($xml, '<w:br/><w:t xml:space="preserve">Vielen Dank.')], [true, true]);
check('Titel mit Betreff und Empfänger', str_starts_with((string) $docs[0]?->get('name'), 'Kontoauszüge zum Jahresende – Serienbank Eins'), true);
$entwurf = $em->getEntityById('Email', (string) ($r['ergebnisse'][1]['emailId'] ?? ''));
check('per E-Mail: Entwurf an die Adresse, Bezug Person, Brief im Anhang', [$entwurf?->get('status'), implode(';', $entwurf?->getToAddressList() ?? []), $entwurf?->get('parentId'),
    count($entwurf?->getLinkMultipleIdList('attachments') ?? []), $r['ergebnisse'][0]['emailId'] ?? null],
    ['Draft', 'post@serienbank-zwei.example.org', $p1->getId(), 1, null]);
check('Betreff der E-Mail mit Aktenzeichen bzw. Akte', str_starts_with((string) $entwurf?->get('name'), 'Kontoauszüge zum Jahresende – Betreuung Sina Serie'), true);

if ($t->create(PdfFormular::class)->qpdf()) {
    $seite = fn (string $text) => "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
        . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 100]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n"
        . "4 0 obj<</Length " . (strlen($text) + 30) . ">>stream\nBT /F1 12 Tf 10 50 Td ($text) Tj ET\nendstream endobj\n"
        . "5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    $a = $em->createEntity('Attachment', ['name' => 'a.pdf', 'type' => 'application/pdf', 'role' => 'Attachment', 'contents' => $seite('Brief A')]);
    $b = $em->createEntity('Attachment', ['name' => 'b.pdf', 'type' => 'application/pdf', 'role' => 'Attachment', 'contents' => $seite('Brief B')]);
    $s = $sb->sammeln((object) ['pdfIds' => [$a->getId(), $b->getId()], 'name' => 'Kontoauszüge zum Jahresende']);
    $sammel = $em->getEntityById('Document', $s['dokumentId']);
    $pdf = $em->getRDBRepository('Attachment')->getContents($em->getEntityById('Attachment', $sammel->get('fileId')));
    check('Sammel-PDF mit allen Seiten, Einzel-PDFs entfernt', [preg_match_all('/\/Type\s*\/Page[^s]/', $pdf), str_contains((string) $sammel->get('name'), 'Sammel-PDF'),
        $em->getEntityById('Attachment', $a->getId())], [2, true, null]);
}

$t->ende();
fertig();
