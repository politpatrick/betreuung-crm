<?php
/*
 * Tests: Finanzen im Stammblatt (Plan 2b.4) – B7 Konten mit Zugriff/P-Konto, B7a Einnahmen und Ausgaben je Position
 * mit Zahlweg, B7b Befreiungen, B7c Sicherung (Erstfristen mit Ergebnis), B8 Schulden mit Titel und Rate, B9 Verträge
 * mit Kündigungsfrist – alles aus der Akte, auch in der Vorlage „Stammblatt“.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/finanzen-stammblatt-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Brief\BriefService;

$t = EspoTest::start();
$em = $t->em();
$heute = date('Y-m-d');
$p = $t->person(['lastName' => 'Finanzen', 'aufgabenkreise' => ['Vermögenssorge'], 'bestellungsdatum' => $heute,
    'rundfunkbeitrag' => 'befreit', 'rundfunkbefreitBis' => date('Y-m-d', strtotime('+1 year'))]);
$bank = $em->createEntity('Account', ['name' => 'Test-Sparkasse']);
$inkasso = $em->createEntity('Account', ['name' => 'Test-Inkasso']);
$neu = fn (string $typ, array $w) => $em->createEntity($typ, $w + ['betreuterId' => $p->getId()]);

$giro = $neu('BetreuungVermoegen', ['name' => 'Girokonto', 'seite' => 'Vermögen', 'art' => 'Girokonto', 'institutId' => $bank->getId(),
    'nummer' => 'DE12 3456', 'pKonto' => true, 'zugriff' => 'Tochter (Kontovollmacht)']);
$neu('BetreuungVermoegensstand', ['postenId' => $giro->getId(), 'stichtag' => $heute, 'betrag' => 812.5]);
$schuld = $neu('BetreuungVermoegen', ['name' => 'Versandhaus', 'seite' => 'Verbindlichkeit', 'art' => 'Schulden', 'institutId' => $inkasso->getId(),
    'nummer' => '12/345', 'titel' => 'Vollstreckungsbescheid', 'rate' => 25, 'naechsterSchritt' => 'Ratenplan bestätigen lassen']);
$neu('BetreuungVermoegensstand', ['postenId' => $schuld->getId(), 'stichtag' => $heute, 'betrag' => 1200]);

$zahlung = fn (array $w) => $neu('BetreuungZahlung', $w + ['beginn' => date('Y-m-d', strtotime('-1 month')), 'turnus' => 'monatlich']);
$zahlung(['name' => 'Altersrente', 'richtung' => 'Einnahme', 'kategorie' => 'Lohn, Rente, Sozialleistungen', 'betrag' => 1100, 'zahlweg' => 'Gutschrift aufs Konto', 'faelligkeitstag' => 30]);
$zahlung(['name' => 'Miete', 'richtung' => 'Ausgabe', 'kategorie' => 'Miete oder Heimkosten', 'betrag' => 450, 'zahlweg' => 'Dauerauftrag', 'faelligkeitstag' => 1]);
$zahlung(['name' => 'Privathaftpflicht', 'richtung' => 'Ausgabe', 'kategorie' => 'Versicherungen', 'betrag' => 78, 'turnus' => 'jährlich',
    'zahlweg' => 'Lastschrift', 'vertragsnummer' => 'HP-1', 'kuendigungsfrist' => '3 Monate zum Jahresende', 'bewertung' => 'behalten']);
$zahlung(['name' => 'Zeitschrift', 'richtung' => 'Ausgabe', 'kategorie' => 'Mitgliedschaften, Abonnements', 'betrag' => 9.9, 'bewertung' => 'kündigen']);

// B7c: Prüfpunkte als Erstfristen, einer mit Ergebnis
$sicherung = iterator_to_array($em->getRDBRepository('Task')->where(['parentId' => $p->getId(), 'fristart' => 'Vermögenssicherung'])->find());
check('B7c-Prüfpunkte als Erstfristen', count($sicherung), 7);
$salden = array_values(array_filter($sicherung, fn ($a) => str_starts_with($a->get('name'), 'Saldenbestätigungen')))[0];
$em->saveEntity($salden->set(['status' => 'Completed', 'ergebnis' => 'Sparkasse: 812,50 €']));

$w = $t->create(BriefService::class)->platzhalter((object) ['betreuterId' => $p->getId(),
    'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
check('B7 Konten', $w['b7'][0] ?? null, ['name' => 'Girokonto', 'art' => 'Girokonto, P-Konto', 'institut' => 'Test-Sparkasse',
    'nummer' => 'DE12 3456', 'stand' => '812,50 € (' . date('d.m.Y') . ')', 'zugriff' => 'Tochter (Kontovollmacht)', 'nachweis' => '']);
check('B7a alle Positionen des Formulars', array_column($w['b7a'] ?? [], 'position'), ['Lohn, Rente, Sozialleistungen', 'Sonstige Einkünfte',
    'Miete oder Heimkosten', 'Energie', 'Telefon, Internet, Rundfunkbeitrag', 'Versicherungen', 'Mitgliedschaften, Abonnements', 'Sonstige Ausgaben']);
check('B7a Rente', array_values(array_filter($w['b7a'], fn ($z) => $z['position'] === 'Lohn, Rente, Sozialleistungen'))[0],
    ['position' => 'Lohn, Rente, Sozialleistungen', 'einnahme' => '1.100,00', 'ausgabe' => '', 'zahlweg' => 'Altersrente: Gutschrift aufs Konto, am 30.']);
check('B7a Versicherungen monatlich', array_values(array_filter($w['b7a'], fn ($z) => $z['position'] === 'Versicherungen'))[0]['ausgabe'], '6,50');
check('B7a Summen', [$w['b7a.einnahmen'] ?? null, $w['b7a.ausgaben'] ?? null], ['1.100,00', '466,40']);
check('B7b Rundfunk', array_values(array_filter($w['b7b'] ?? [], fn ($z) => $z['art'] === 'Rundfunkbeitrag'))[0]['bis'] ?? null,
    date('d.m.Y', strtotime('+1 year')));
check('B7c mit Ergebnis', array_values(array_filter($w['b7c'] ?? [], fn ($z) => str_starts_with($z['pruefpunkt'], 'Saldenbestätigungen')))[0] ?? null,
    ['pruefpunkt' => 'Saldenbestätigungen zum Bestellungsstichtag anfordern', 'erledigt' => date('d.m.Y'), 'ergebnis' => 'Sparkasse: 812,50 €']);
check('B8 Schulden', $w['b8'][0] ?? null, ['glaeubiger' => 'Test-Inkasso', 'aktenzeichen' => '12/345', 'forderung' => '1.200,00 € (' . date('d.m.Y') . ')',
    'titel' => 'Vollstreckungsbescheid', 'rate' => '25,00 €', 'naechsterSchritt' => 'Ratenplan bestätigen lassen']);
check('B9 Verträge', array_map(fn ($z) => [$z['vertrag'], $z['anbieter'], $z['beitrag'], $z['kuendigungsfrist'], $z['bewertung']], $w['b9'] ?? []),
    [['Privathaftpflicht', 'Nr. HP-1', '78,00 € jährlich', '3 Monate zum Jahresende', 'behalten'], ['Zeitschrift', '', '9,90 € monatlich', '', 'kündigen']]);

// Vorlage Stammblatt: B7–B9 aus der Akte
$tmp = tempnam(sys_get_temp_dir(), 'f');
file_put_contents($tmp, (new Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge())->merge(file_get_contents(__DIR__ . '/../src/scripts/bericht-stammblatt.docx'), $w));
$zip = new ZipArchive();
$zip->open($tmp);
$text = html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $zip->getFromName('word/document.xml'))));
$zip->close();
unlink($tmp);
check('Stammblatt: B7–B9 enthalten', [str_contains($text, 'B7a Monatliche Einnahmen und Ausgaben'), str_contains($text, 'Tochter (Kontovollmacht)'),
    str_contains($text, 'Vollstreckungsbescheid'), str_contains($text, '3 Monate zum Jahresende'), str_contains($text, '466,40')], [true, true, true, true, true]);
check('Stammblatt: keine offenen Platzhalter', preg_match_all('/\{\{[^}]*\}\}/', $text, $x) ? array_values(array_unique($x[0])) : [], []);

$t->ende();
fertig();
