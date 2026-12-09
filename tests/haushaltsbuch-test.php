<?php
/*
 * Tests: Haushaltsbuch (Plan 2c.14) – Kontoauszüge lesen (CAMT.053, CSV Sparkasse, CSV Volksbank, beliebige CSV mit
 * Spaltenzuordnung), Import an einem Vermögensposten ohne Doppelte, Kategorie aus regelmäßiger Zahlung, früheren
 * Zuordnungen, Stichwörtern und eigenen Konten (Umbuchung), Saldo als Vermögensstand, Kassenbuch mit Bestand,
 * Rechnungslegung (Anfangsbestand, Einnahmen/Ausgaben nach Kategorien, Endbestand = Kontostand).
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/haushaltsbuch-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Buchungen;
use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Kontoauszug;
use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Rechnungslegung;

$t = EspoTest::start();
$em = $t->em();
$ka = new Kontoauszug();

// --- Lesen
$camt = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.08"><BkToCstmrStmt><Stmt>
 <Acct><Id><IBAN>DE02120300000000202051</IBAN></Id></Acct>
 <Bal><Tp><CdOrPrtry><Cd>OPBD</Cd></CdOrPrtry></Tp><Amt Ccy="EUR">1000.00</Amt><CdtDbtInd>CRDT</CdtDbtInd><Dt><Dt>2025-12-31</Dt></Dt></Bal>
 <Bal><Tp><CdOrPrtry><Cd>CLBD</Cd></CdOrPrtry></Tp><Amt Ccy="EUR">1489.70</Amt><CdtDbtInd>CRDT</CdtDbtInd><Dt><Dt>2026-01-31</Dt></Dt></Bal>
 <Ntry><Amt Ccy="EUR">1250.00</Amt><CdtDbtInd>CRDT</CdtDbtInd><Sts><Cd>BOOK</Cd></Sts><BookgDt><Dt>2026-01-02</Dt></BookgDt><ValDt><Dt>2026-01-02</Dt></ValDt>
  <AcctSvcrRef>REF-1</AcctSvcrRef><NtryDtls><TxDtls><RltdPties><Dbtr><Pty><Nm>Deutsche Rentenversicherung</Nm></Pty></Dbtr>
  <DbtrAcct><Id><IBAN>DE11500000000000000001</IBAN></Id></DbtrAcct></RltdPties><RmtInf><Ustrd>RV-Rente 01.26</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>
 <Ntry><Amt Ccy="EUR">650.00</Amt><CdtDbtInd>DBIT</CdtDbtInd><Sts><Cd>BOOK</Cd></Sts><BookgDt><Dt>2026-01-03</Dt></BookgDt>
  <AcctSvcrRef>REF-2</AcctSvcrRef><NtryDtls><TxDtls><RltdPties><Cdtr><Nm>Wohnbau Teststadt GmbH</Nm></Cdtr>
  <CdtrAcct><Id><IBAN>DE22500000000000000002</IBAN></Id></CdtrAcct></RltdPties><RmtInf><Ustrd>Miete Januar</Ustrd><Ustrd>Whg 3</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>
 <Ntry><Amt Ccy="EUR">10.30</Amt><CdtDbtInd>DBIT</CdtDbtInd><Sts><Cd>PDNG</Cd></Sts><BookgDt><Dt>2026-01-31</Dt></BookgDt></Ntry>
</Stmt></BkToCstmrStmt></Document>
XML;
$r = $ka->lesen($camt);
check('CAMT: Format, IBAN, Saldo', [$r['format'], $r['iban'], $r['saldo']], ['camt053', 'DE02120300000000202051', ['datum' => '2026-01-31', 'betrag' => 1489.70]]);
check('CAMT: gebuchte Umsätze', array_map(fn ($z) => [$z['datum'], $z['betrag'], $z['gegenseite'], $z['zweck'], $z['referenz']], $r['zeilen']), [
    ['2026-01-02', 1250.0, 'Deutsche Rentenversicherung', 'RV-Rente 01.26', 'REF-1'],
    ['2026-01-03', -650.0, 'Wohnbau Teststadt GmbH', 'Miete Januar Whg 3', 'REF-2']]);
check('CAMT: IBAN der Gegenseite', $r['zeilen'][1]['iban'], 'DE22500000000000000002');

$spk = mb_convert_encoding("\"Auftragskonto\";\"Buchungstag\";\"Valutadatum\";\"Buchungstext\";\"Verwendungszweck\";\"Glaeubiger ID\";\"Mandatsreferenz\";\"Kundenreferenz (End-to-End)\";\"Sammlerreferenz\";\"Lastschrift Ursprungsbetrag\";\"Auslagenersatz Ruecklastschrift\";\"Beguenstigter/Zahlungspflichtiger\";\"Kontonummer/IBAN\";\"BIC (SWIFT-Code)\";\"Betrag\";\"Waehrung\";\"Info\"\r\n"
    . "\"DE02120300000000202051\";\"05.01.26\";\"05.01.26\";\"FOLGELASTSCHRIFT\";\"Strom Abschlag Jan\";\"\";\"\";\"\";\"\";\"\";\"\";\"Stadtwerke Teststadt\";\"DE33500000000000000003\";\"\";\"-1.045,50\";\"EUR\";\"Umsatz gebucht\"\r\n"
    . "\"DE02120300000000202051\";\"06.01.26\";\"06.01.26\";\"BARGELDAUSZAHLUNG\";\"GA 1234 Sparkasse\";\"\";\"\";\"\";\"\";\"\";\"\";\"\";\"\";\"\";\"-50,00\";\"EUR\";\"Umsatz gebucht\"\r\n", 'Windows-1252', 'UTF-8');
$r = $ka->lesen($spk);
check('Sparkasse-CSV (Windows-1252, zweistelliges Jahr, Tausenderpunkt)', [$r['format'], $r['iban'],
    array_map(fn ($z) => [$z['datum'], $z['betrag'], $z['gegenseite'], $z['zweck']], $r['zeilen'])],
    ['sparkasse', 'DE02120300000000202051', [['2026-01-05', -1045.5, 'Stadtwerke Teststadt', 'Strom Abschlag Jan'],
        ['2026-01-06', -50.0, '', 'BARGELDAUSZAHLUNG GA 1234 Sparkasse']]]);

$vr = "Bezeichnung Auftragskonto;IBAN Auftragskonto;BIC Auftragskonto;Bankname Auftragskonto;Buchungstag;Valutadatum;Name Zahlungsbeteiligter;IBAN Zahlungsbeteiligter;BIC (SWIFT-Code) Zahlungsbeteiligter;Buchungstext;Verwendungszweck;Betrag;Waehrung;Saldo nach Buchung;Bemerkung;Kategorie;Steuerrelevant;Glaeubiger ID;Mandatsreferenz\n"
    . "Girokonto;DE44500000000000000044;GENODEF1;VR Bank;12.01.2026;12.01.2026;Allianz Versicherung;DE55500000000000000005;;Lastschrift;Haftpflicht 2026;-89,90;EUR;1.200,10;;;;;\n"
    . "Girokonto;DE44500000000000000044;GENODEF1;VR Bank;10.01.2026;10.01.2026;Amt für Soziales;DE66500000000000000006;;Gutschrift;Grundsicherung;400,00;EUR;1.290,00;;;;;\n";
$r = $ka->lesen($vr);
check('Volksbank-CSV mit Saldo', [$r['format'], $r['iban'], count($r['zeilen']), $r['zeilen'][0]['betrag'], $r['saldo']],
    ['volksbank', 'DE44500000000000000044', 2, -89.9, ['datum' => '2026-01-12', 'betrag' => 1200.10]]);

$frei = "Datum,Empfänger,Zweck,Betrag\n2026-01-20,Bäckerei,Brot,\"-3.50\"\n";
$r = $ka->lesen($frei);
check('unbekannte CSV: Zuordnung nötig', [$r['format'], $r['spalten'], $r['zeilen']], ['csv', ['Datum', 'Empfänger', 'Zweck', 'Betrag'], []]);
$r = $ka->lesen($frei, ['datum' => 'Datum', 'betrag' => 'Betrag', 'gegenseite' => 'Empfänger', 'zweck' => 'Zweck']);
check('CSV mit Zuordnung (Komma, Punkt als Dezimaltrenner)', array_map(fn ($z) => [$z['datum'], $z['betrag'], $z['gegenseite']], $r['zeilen']),
    [['2026-01-20', -3.5, 'Bäckerei']]);

// --- Import
$p = $t->person(['firstName' => 'Hanne', 'lastName' => 'Haushalt']);
$giro = $em->createEntity('BetreuungVermoegen', ['name' => 'Girokonto Test', 'art' => 'Girokonto', 'seite' => 'Vermögen',
    'nummer' => 'DE02 1203 0000 0000 2020 51', 'betreuterId' => $p->getId()]);
$kasse = $em->createEntity('BetreuungVermoegen', ['name' => 'Barkasse', 'art' => 'Bargeld', 'seite' => 'Vermögen', 'betreuterId' => $p->getId()]);
$spar = $em->createEntity('BetreuungVermoegen', ['name' => 'Sparbuch', 'art' => 'Sparkonto', 'seite' => 'Vermögen',
    'nummer' => 'DE77500000000000000077', 'betreuterId' => $p->getId()]);
$em->createEntity('BetreuungZahlung', ['name' => 'Altersrente', 'richtung' => 'Einnahme', 'betrag' => 1250, 'turnus' => 'monatlich',
    'beginn' => '2020-01-01', 'kategorie' => 'Lohn, Rente, Sozialleistungen', 'betreuterId' => $p->getId()]);
$em->createEntity('BetreuungVermoegensstand', ['postenId' => $giro->getId(), 'stichtag' => '2025-12-31', 'betrag' => 1000]);
$b = $t->create(Buchungen::class);

$camt2 = str_replace('</Stmt>', '<Ntry><Amt Ccy="EUR">200.00</Amt><CdtDbtInd>DBIT</CdtDbtInd><Sts><Cd>BOOK</Cd></Sts><BookgDt><Dt>2026-01-15</Dt></BookgDt>'
    . '<AcctSvcrRef>REF-3</AcctSvcrRef><NtryDtls><TxDtls><RltdPties><Cdtr><Nm>Hanne Haushalt</Nm></Cdtr><CdtrAcct><Id><IBAN>DE77500000000000000077</IBAN></Id></CdtrAcct></RltdPties>'
    . '<RmtInf><Ustrd>Sparen</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>'
    . '<Ntry><Amt Ccy="EUR">110.30</Amt><CdtDbtInd>CRDT</CdtDbtInd><Sts><Cd>BOOK</Cd></Sts><BookgDt><Dt>2026-01-20</Dt></BookgDt>'
    . '<AcctSvcrRef>REF-4</AcctSvcrRef><NtryDtls><TxDtls><RltdPties><Dbtr><Nm>Unbekannt</Nm></Dbtr></RltdPties></TxDtls></NtryDtls></Ntry></Stmt>', $camt);
$e = $b->import($giro->getId(), $camt2);
check('Import: neu, Saldo als Stand', [$e['neu'], $e['doppelt'], $e['saldo']], [4, 0, '31.01.2026: 1.489,70 €']);
check('zweiter Import: alles doppelt', [$b->import($giro->getId(), $camt2)['neu'], $b->import($giro->getId(), $camt2)['doppelt']], [0, 4]);
$falsch = str_replace('DE02120300000000202051', 'DE99999999999999999999', $camt);
check('fremde IBAN abgelehnt', (function () use ($b, $giro, $falsch) { try { $b->import($giro->getId(), $falsch); return 'kein Fehler'; }
    catch (\Throwable $x) { return str_contains($x->getMessage(), 'DE99') ? 'abgelehnt' : $x->getMessage(); } })(), 'abgelehnt');

$kat = fn ($zweck) => $em->getRDBRepository('BetreuungBuchung')->where(['postenId' => $giro->getId(), 'verwendungszweck*' => "%$zweck%"])->findOne();
check('Kategorie aus regelmäßiger Zahlung', [$kat('RV-Rente')->get('kategorie'), (bool) $kat('RV-Rente')->get('zahlungId')], ['Lohn, Rente, Sozialleistungen', true]);
check('Kategorie aus Stichwort', $kat('Miete')->get('kategorie'), 'Miete oder Heimkosten');
check('Umbuchung auf eigenes Konto', $kat('Sparen')->get('kategorie'), 'Umbuchung (eigene Konten, Barkasse)');
check('ohne Treffer leer', $em->getRDBRepository('BetreuungBuchung')->where(['postenId' => $giro->getId(), 'gegenseite' => 'Unbekannt'])->findOne()->get('kategorie'), '');
check('Name und Person von Posten', [$kat('Miete')->get('name'), $kat('Miete')->get('betreuterId')], ['Wohnbau Teststadt GmbH', $p->getId()]);

// frühere Zuordnung lernt: gleiche IBAN wie korrigierte Buchung
$u = $em->getRDBRepository('BetreuungBuchung')->where(['gegenseite' => 'Unbekannt'])->findOne();
$u->set(['kategorie' => 'Sonstige Einkünfte', 'iban' => 'DE88500000000000000088']);
$em->saveEntity($u);
$csv = "Datum;Gegenseite;IBAN;Zweck;Betrag\n25.01.2026;Andere Schreibweise;DE88500000000000000088;Erstattung;12,00\n";
$b->import($giro->getId(), $csv, ['datum' => 'Datum', 'betrag' => 'Betrag', 'gegenseite' => 'Gegenseite', 'iban' => 'IBAN', 'zweck' => 'Zweck']);
check('Kategorie aus früherer Zuordnung (IBAN)', $kat('Erstattung')->get('kategorie'), 'Sonstige Einkünfte');
check('Zuordnung am Posten gemerkt', (array) $em->getEntityById('BetreuungVermoegen', $giro->getId())->get('importZuordnung'),
    ['datum' => 'Datum', 'betrag' => 'Betrag', 'gegenseite' => 'Gegenseite', 'iban' => 'IBAN', 'zweck' => 'Zweck']);

// --- Kassenbuch
$em->createEntity('BetreuungVermoegensstand', ['postenId' => $kasse->getId(), 'stichtag' => '2025-12-31', 'betrag' => 20]);
$b->kasse($kasse->getId(), (object) ['datum' => '2026-01-06', 'betrag' => 50, 'zweck' => 'Abhebung Girokonto', 'kategorie' => 'Umbuchung (eigene Konten, Barkasse)']);
$q = $b->kasse($kasse->getId(), (object) ['datum' => '2026-01-07', 'betrag' => -40, 'zweck' => 'Taschengeld Januar', 'kategorie' => 'Persönlicher Bedarf, Taschengeld']);
check('Kassenbestand', [$b->bestand($kasse->getId(), '2026-01-06'), $b->bestand($kasse->getId(), '2026-01-31')], [70.0, 30.0]);
check('Kassenbuchung', [$em->getEntityById('BetreuungBuchung', $q)->get('herkunft'), $em->getEntityById('BetreuungBuchung', $q)->get('betrag')], ['Kasse', -40.0]);
check('Bestand rückwärts von späterem Stand', $b->bestand($giro->getId(), '2025-12-15'), 1000.0);

// --- Liste am Posten (Panel) und Quittung
$l = $b->liste($kasse->getId(), '2026-01-01', '2026-01-31');
check('Liste: Anfang, Ende, Zeilen neueste zuerst', [$l['anfang'], $l['ende'], array_column($l['buchungen'], 'betrag')], [20.0, 30.0, [-40.0, 50.0]]);
check('Liste: Kasse erkannt', $l['kasse'], true);
$html = $t->create(Espo\Modules\Betreuung\Tools\Haushaltsbuch\Quittung::class)->html($em->getEntityById('BetreuungBuchung', $q));
check('Quittung', [str_contains($html, '40,00 €'), str_contains($html, 'Taschengeld Januar'), str_contains($html, 'Hanne Haushalt'),
    str_contains($html, '07.01.2026'), str_contains($html, 'Unterschrift')], [true, true, true, true, true]);

// --- Rechnungslegung
$rl = $t->create(Rechnungslegung::class)->daten($p->getId(), '2026-01-01', '2026-01-31');
$konto = fn ($name) => array_values(array_filter($rl['konten'], fn ($k) => $k['bezeichnung'] === $name))[0];
check('Girokonto: Anfang, Ende, Kontostand', [$konto('Girokonto Test')['anfang'], $konto('Girokonto Test')['ende'], $konto('Girokonto Test')['kontostand'],
    $konto('Girokonto Test')['differenz']], [1000.0, 1522.3, 1489.7, 32.6]);
check('Kasse', [$konto('Barkasse')['anfang'], $konto('Barkasse')['ende']], [20.0, 30.0]);
$rl2 = $t->create(Rechnungslegung::class)->daten($p->getId(), '2026-01-01', '2026-02-15');
$g2 = array_values(array_filter($rl2['konten'], fn ($k) => $k['bezeichnung'] === 'Girokonto Test'))[0];
check('Kontostand: letzter Stand im Zeitraum, Abgleich zum Tag des Stands', [$g2['kontostand'], $g2['kontostandVom'], $g2['differenz']],
    [1489.7, '2026-01-31', 32.6]);
check('Einnahmen nach Kategorie', array_column($rl['einnahmen'], 'betrag', 'kategorie'),
    ['Lohn, Rente, Sozialleistungen' => 1250.0, 'Sonstige Einkünfte' => 122.3]);
check('Ausgaben nach Kategorie', array_column($rl['ausgaben'], 'betrag', 'kategorie'),
    ['Miete oder Heimkosten' => 650.0, 'Persönlicher Bedarf, Taschengeld' => 40.0]);
check('Umbuchungen saldiert, Gesamt', [$rl['umbuchungen'], $rl['anfang'], $rl['ende'], $rl['ohneKategorie']], [-150.0, 1020.0, 1552.3, 0]);
check('Gesamt geht auf', round($rl['anfang'] + $rl['summeEinnahmen'] - $rl['summeAusgaben'] + $rl['umbuchungen'], 2), $rl['ende']);
check('Einzelaufstellung', count($rl['buchungen']), 7);
$ph = $t->create(Rechnungslegung::class)->platzhalter($p, '2026-01-31');
check('Platzhalter Rechnungslegung', [$ph['rechnung.zeitraum'], $ph['rechnung.ende'], count($ph['rechnung.buchungen']), $ph['rechnung.konten'][0]['bezeichnung'],
    str_contains($ph['rechnung.hinweise'], 'weicht um 32,60 €')], ['01.02.2025 bis 31.01.2026', '1.552,30', 7, 'Barkasse', true]);

// Vorlage „Rechnungslegung“ mit den echten Platzhaltern füllen
$werte = $t->create(Espo\Modules\Betreuung\Tools\Brief\BriefService::class)->platzhalter((object) ['betreuterId' => $p->getId(),
    'stichtag' => '2026-01-31', 'absender' => 'Betreuter:' . $p->getId(), 'empfaenger' => 'Betreuter:' . $p->getId()]);
$tmp = tempnam(sys_get_temp_dir(), 'r');
file_put_contents($tmp, (new Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge())->merge(file_get_contents(__DIR__ . '/../src/scripts/bericht-rechnung.docx'), $werte));
$zip = new ZipArchive();
$zip->open($tmp);
$rtext = html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $zip->getFromName('word/document.xml') . $zip->getFromName('word/header1.xml'))));
$zip->close();
unlink($tmp);
if (getenv('ZEIGEN')) { echo $rtext; }
check('Vorlage: keine offenen Platzhalter', preg_match_all('/\{\{[^}]*\}\}/', $rtext, $m) ? $m[0] : [], []);
check('Vorlage: gefüllt', [str_contains($rtext, 'Girokonto Test'), str_contains($rtext, '1.552,30'), str_contains($rtext, 'Wohnbau Teststadt GmbH'),
    str_contains($rtext, 'Miete oder Heimkosten'), str_contains($rtext, '01.02.2025 bis 31.01.2026')], [true, true, true, true, true]);

$t->ende();
fertig();
