<?php
/*
 * Tests (Plan 28): IBANs an Institutionen und Kontakten (Liste, Prüfziffer, einheitlich gespeichert), IBAN am Konto der
 * Person (aus „Nummer“ übernommen), Zuordnung der Gegenseite im Kontoimport über die IBAN (eindeutig: Institution,
 * Kontakt oder Konto einer betreuten Person). Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/iban-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\BadRequest;
use Espo\Modules\Betreuung\Tools\Finanzen\Iban;
use Espo\Modules\Betreuung\Tools\Finanzen\IbanZuordnung;
use Espo\Modules\Betreuung\Tools\Haushaltsbuch\Buchungen;

$t = EspoTest::start();
$em = $t->em();

check('Iban: kompakt, Prüfziffer, Anzeige', [Iban::kompakt(' de89 3704-0044 0532 0130 00 '), Iban::gueltig('DE89370400440532013000'),
    Iban::gueltig('DE89370400440532013001'), Iban::kompakt('keine IBAN'), Iban::anzeige('DE89370400440532013000')],
    ['DE89370400440532013000', true, false, '', 'DE89 3704 0044 0532 0130 00']);

$drv = $em->createEntity('Account', ['name' => 'Rentenversicherung IBAN-Test', 'ibans' => ['de89 3704 0044 0532 0130 00', 'DE75512108001245126199']]);
check('Institution: mehrere IBANs, einheitlich gespeichert', $em->getEntityById('Account', $drv->getId())->get('ibans'),
    ['DE89370400440532013000', 'DE75512108001245126199']);
try {
    $em->createEntity('Account', ['name' => 'Falsche IBAN', 'ibans' => ['DE89370400440532013001']]);
    $falsch = 'gespeichert';
} catch (BadRequest $e) {
    $falsch = $e->getMessage();
}
check('ungültige Prüfziffer: abgelehnt mit Hinweis', str_contains($falsch, 'DE89 3704 0044 0532 0130 01'), true);
$vermieter = $em->createEntity('Contact', ['firstName' => 'Vera', 'lastName' => 'Vermieterin', 'ibans' => ['DE12500105170648489890']]);

$p = $t->person(['lastName' => 'IBAN']);
$q = $t->person(['lastName' => 'IBAN-Nachbar']);
$konto = $em->createEntity('BetreuungVermoegen', ['name' => 'Girokonto', 'art' => 'Girokonto', 'seite' => 'Vermögen', 'betreuterId' => $p->getId(),
    'nummer' => 'DE02 1203 0000 0000 2020 51']);
check('Konto: IBAN aus „Nummer“ übernommen', $em->getEntityById('BetreuungVermoegen', $konto->getId())->get('iban'), 'DE02120300000000202051');
$em->createEntity('BetreuungVermoegen', ['name' => 'Sparbuch Nachbar', 'art' => 'Sparkonto', 'seite' => 'Vermögen', 'betreuterId' => $q->getId(),
    'iban' => 'DE44500105175407324931']);

$z = $t->create(IbanZuordnung::class);
check('Zuordnung: Institution, Kontakt, Konto einer Person, unbekannt', [
    $z->finde('DE75 5121 0800 1245 1261 99')['id'] ?? null, $z->finde('DE12500105170648489890')['typ'] ?? null,
    $z->finde('DE44500105175407324931')['id'] ?? null, $z->finde('DE11500000000000000001')], [$drv->getId(), 'Contact', $q->getId(), null]);
$em->createEntity('Contact', ['lastName' => 'Doppelt', 'ibans' => ['DE89370400440532013000']]);
check('mehrdeutig: keine Zuordnung', $z->finde('DE89370400440532013000'), null);

$camt = '<?xml version="1.0"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.02"><BkToCstmrStmt><Stmt>
<Acct><Id><IBAN>DE02120300000000202051</IBAN></Id></Acct>
<Ntry><Amt Ccy="EUR">1200.00</Amt><CdtDbtInd>CRDT</CdtDbtInd><BookgDt><Dt>2026-11-01</Dt></BookgDt><ValDt><Dt>2026-11-01</Dt></ValDt>
 <NtryDtls><TxDtls><Refs><AcctSvcrRef>IBANTEST1</AcctSvcrRef></Refs><RltdPties><Dbtr><Nm>Deutsche Rentenversicherung</Nm></Dbtr>
 <DbtrAcct><Id><IBAN>DE75512108001245126199</IBAN></Id></DbtrAcct></RltdPties><RmtInf><Ustrd>Rente 11.26</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>
<Ntry><Amt Ccy="EUR">600.00</Amt><CdtDbtInd>DBIT</CdtDbtInd><BookgDt><Dt>2026-11-03</Dt></BookgDt><ValDt><Dt>2026-11-03</Dt></ValDt>
 <NtryDtls><TxDtls><Refs><AcctSvcrRef>IBANTEST2</AcctSvcrRef></Refs><RltdPties><Cdtr><Nm>V. Vermieterin</Nm></Cdtr>
 <CdtrAcct><Id><IBAN>DE12500105170648489890</IBAN></Id></CdtrAcct></RltdPties><RmtInf><Ustrd>Miete November</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>
<Ntry><Amt Ccy="EUR">9.99</Amt><CdtDbtInd>DBIT</CdtDbtInd><BookgDt><Dt>2026-11-04</Dt></BookgDt><ValDt><Dt>2026-11-04</Dt></ValDt>
 <NtryDtls><TxDtls><Refs><AcctSvcrRef>IBANTEST3</AcctSvcrRef></Refs><RltdPties><Cdtr><Nm>Streamingdienst</Nm></Cdtr>
 <CdtrAcct><Id><IBAN>DE11500000000000000001</IBAN></Id></CdtrAcct></RltdPties><RmtInf><Ustrd>Abo</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>
</Stmt></BkToCstmrStmt></Document>';
$t->create(Buchungen::class)->import($konto->getId(), $camt);
$gegen = array_map(fn ($b) => [$b->get('gegenseite'), $b->get('partnerType'), $b->get('partnerId')], iterator_to_array(
    $em->getRDBRepository('BetreuungBuchung')->where(['postenId' => $konto->getId()])->order('datum')->find()));
check('Import: Gegenseite über die IBAN verknüpft, unbekannte bleibt Text', $gegen, [
    ['Deutsche Rentenversicherung', 'Account', $drv->getId()], ['V. Vermieterin', 'Contact', $vermieter->getId()], ['Streamingdienst', null, null]]);

$neu = $em->createEntity('Account', ['name' => 'Netzbetreiber IBAN-Test']);
$b = $em->getRDBRepository('BetreuungBuchung')->where(['postenId' => $konto->getId(), 'gegenseite' => 'Streamingdienst'])->findOne();
$em->getPDO()->prepare('UPDATE betreuung_buchung SET iban = ? WHERE id = ?')->execute(['DE44 5001 0517 5407 3249 31', $b->getId()]);
$em->getPDO()->prepare('UPDATE betreuung_vermoegen SET iban = NULL WHERE iban = ?')->execute(['DE44500105175407324931']);
check('unbekannte IBAN zuordnen: am Eintrag hinterlegt, Buchung verknüpft', [$z->zuordnen('DE44500105175407324931', $neu),
    $em->getEntityById('Account', $neu->getId())->get('ibans'), $em->getEntityById('BetreuungBuchung', $b->getId())->get('partnerId')],
    [1, ['DE44500105175407324931'], $neu->getId()]);

$t->ende();
fertig();
