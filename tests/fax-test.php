<?php
/*
 * Tests (Plan 34): „Als Fax senden“ über Mail-zu-Fax – die Faxnummer wird nach dem Muster des Anbieters zur Adresse
 * ({nummer} international ohne +, {national} mit führender 0); Empfänger sind die aktiven Beteiligten mit einer
 * Telefonnummer der Art „Fax“. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/fax-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\BadRequest;
use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Email\Fax;

$t = EspoTest::start();
$em = $t->em();

check('Muster: international und national', [
    Fax::adresse('{nummer}@fax.anbieter.example', '030 1234-567'),
    Fax::adresse('{nummer}@fax.anbieter.example', '+49 (30) 1234567'),
    Fax::adresse('{nummer}@fax.anbieter.example', '0049 30 1234567'),
    Fax::adresse('fax+{national}@anbieter.example', '+49 30 1234567'),
    Fax::adresse('{nummer}@fax.anbieter.example', '+43 1 234567'),
], ['49301234567@fax.anbieter.example', '49301234567@fax.anbieter.example', '49301234567@fax.anbieter.example',
    'fax+0301234567@anbieter.example', '431234567@fax.anbieter.example']);

$abgelehnt = function (string $muster, string $nummer): string {
    try {
        Fax::adresse($muster, $nummer);

        return 'angenommen';
    } catch (BadRequest $e) {
        return 'abgelehnt';
    }
};
check('ohne Platzhalter, ohne @ oder zu kurze Nummer: abgelehnt', [$abgelehnt('fax@anbieter.example', '0301234567'),
    $abgelehnt('{nummer}', '0301234567'), $abgelehnt('{nummer}@anbieter.example', '12 34')], ['abgelehnt', 'abgelehnt', 'abgelehnt']);

$p = $t->person(['lastName' => 'Faxtest']);
$gericht = $em->createEntity('Account', ['name' => 'Amtsgericht Faxtest', 'phoneNumberData' => [
    (object) ['phoneNumber' => '+49 30 1111111', 'type' => 'Office', 'primary' => true],
    (object) ['phoneNumber' => '+49 30 2222222', 'type' => 'Fax', 'primary' => false]]]);
$ohneFax = $em->createEntity('Account', ['name' => 'Jobcenter ohne Fax', 'phoneNumber' => '+49 30 3333333']);
$bet = $t->create(Beteiligte::class);
$bet->setzen($p, 'Account', $gericht->getId(), ['rolle' => 'Betreuungsgericht']);
$bet->setzen($p, 'Account', $ohneFax->getId(), ['rolle' => 'Jobcenter']);

$v = $t->create(Fax::class)->versand($p->getId(), '{nummer}@fax.anbieter.example');
check('Empfänger: nur Beteiligte mit Faxnummer, Adresse nach Muster', array_map(fn ($e) => [$e['name'], $e['email'], $e['eintrag']], $v['empfaenger']),
    [['Amtsgericht Faxtest', '49302222222@fax.anbieter.example', 'Account:' . $gericht->getId()]]);
check('Betreff mit Aktenzeichen bzw. Akte wie bei E-Mails', str_starts_with($v['betreff'], 'Betreuung '), true);

$t->ende();
fertig();
