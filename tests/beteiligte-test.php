<?php
/*
 * Tests: Rollen in der Akte – Rolle, Zusatz (Qualifier), Aktenzeichen, Notfallkontakt, informiert/Rückmeldung an der
 * Verknüpfung Person↔Institution/Kontakt; derselbe Arzt mit verschiedenen Rollen bei zwei Personen; Beteiligte in den
 * Stammblatt-Zeilen nach Rolle; Platzhalter je Rolle und Notfallkontakte. Gegen EspoCRM, wird zurückgerollt.
 * Aufruf: php tests/beteiligte-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Brief\BriefService;
use Espo\Modules\Betreuung\Tools\Onlyoffice\DocxMerge;
use Espo\Modules\Betreuung\Tools\Stammblatt\Stammblatt;

$t = EspoTest::start();
$em = $t->em();
$b = $t->create(Beteiligte::class);

$a = $t->person(['lastName' => 'Beteiligt A']);
$c = $t->person(['lastName' => 'Beteiligt B']);
$arzt = $em->createEntity('Contact', ['firstName' => 'Mia', 'lastName' => 'Test-Meier', 'phoneNumber' => '0123 456']);
$kurz = $em->createEntity('Contact', ['firstName' => 'Kai', 'lastName' => 'Test-Kurz']);
$tochter = $em->createEntity('Contact', ['firstName' => 'Lea', 'lastName' => 'Test-Tochter', 'phoneNumber' => '0170 1']);
$kasse = $em->createEntity('Account', ['name' => 'Test-Krankenkasse']);

$b->setzen($a, 'Contact', $arzt->getId(), ['rolle' => 'Hausarzt/-ärztin']);
$b->setzen($a, 'Contact', $kurz->getId(), ['rolle' => 'Facharzt/-ärztin', 'zusatz' => 'Neurologie']);
$b->setzen($a, 'Contact', $tochter->getId(), ['rolle' => 'Angehörige/r', 'zusatz' => 'Tochter', 'notfallkontakt' => true]);
$b->setzen($a, 'Account', $kasse->getId(), ['rolle' => 'Krankenkasse', 'aktenzeichen' => 'KV-77', 'informiertAm' => '2026-12-01']);
$b->setzen($c, 'Contact', $arzt->getId(), ['rolle' => 'Facharzt/-ärztin', 'zusatz' => 'Innere']);

$liste = $b->liste($a->getId());
$von = fn (string $name) => array_values(array_filter($liste, fn ($z) => $z['name'] === $name))[0] ?? null;
check('vier Beteiligte', count($liste), 4);
check('Rolle und Zusatz', [$von('Kai Test-Kurz')['rolle'], $von('Kai Test-Kurz')['zusatz']], ['Facharzt/-ärztin', 'Neurologie']);
check('Institution mit Aktenzeichen, informiert', [$von('Test-Krankenkasse')['typ'], $von('Test-Krankenkasse')['aktenzeichen'],
    $von('Test-Krankenkasse')['informiertAm']], ['Account', 'KV-77', '2026-12-01']);
check('derselbe Arzt, andere Rolle bei Person B', [$von('Mia Test-Meier')['rolle'], $b->liste($c->getId())[0]['rolle'],
    $b->liste($c->getId())[0]['zusatz']], ['Hausarzt/-ärztin', 'Facharzt/-ärztin', 'Innere']);

$b->setzen($a, 'Contact', $arzt->getId(), ['zusatz' => 'seit 2020']);
check('Ändern behält die Rolle', [$b->liste($a->getId())[array_search('Mia Test-Meier', array_column($b->liste($a->getId()), 'name'))]['rolle']],
    ['Hausarzt/-ärztin']);

// Verknüpfung ohne Rolle (z. B. aus einem Dokument) erscheint mit leerer Rolle
$em->getRDBRepository('Betreuter')->getRelation($a, 'institutionen')->relate($em->createEntity('Account', ['name' => 'Test-Ohne-Rolle']));
check('Verknüpfung ohne Rolle', array_values(array_filter($b->liste($a->getId()), fn ($z) => $z['name'] === 'Test-Ohne-Rolle'))[0]['rolle'], '');

// Stammblatt: Beteiligte erscheinen in der Zeile, deren Rollen passen
$s = $t->create(Stammblatt::class);
$zeile = array_values(array_filter($s->zeilen($a->getId(), 'gesundheit'), fn ($z) => $z['merkmal'] === 'Hausarzt, Fachärzte, Therapien'))[0];
check('Zeile kennt ihre Rollen', $zeile['rollen'], ['Hausarzt/-ärztin', 'Facharzt/-ärztin', 'Therapeut/in']);
check('Zeile zeigt Beteiligte mit Qualifier', array_map(fn ($x) => $x['anzeige'], $zeile['beteiligte']),
    ['Hausarzt/-ärztin (seit 2020): Mia Test-Meier', 'Facharzt/-ärztin (Neurologie): Kai Test-Kurz']);
$w = $s->platzhalter($a);
$z2 = array_values(array_filter($w['merkmale.gesundheit'], fn ($z) => $z['merkmal'] === 'Kranken- und Pflegekasse, Zuzahlungsbefreiung'))[0];
check('Platzhalter der Zeile', $z2['beteiligte'], 'Krankenkasse: Test-Krankenkasse (Az. KV-77)');

$p = $b->platzhalter($a);
check('Platzhalter je Rolle', [$p['rolle.hausarzt'], $p['rolle.krankenkasse']], ['Mia Test-Meier (seit 2020), Tel. 0123 456', 'Test-Krankenkasse (Az. KV-77)']);
check('Notfallkontakte', $p['notfallkontakte.text'], 'Lea Test-Tochter (Angehörige/r, Tochter), Tel. 0170 1');
check('Liste aller Beteiligten', count($p['beteiligte']), 5);
// Listen Institutionen/Kontaktpersonen an der Person tragen die Rolle in der Akte (Spalte „Rolle in der Akte“)
$rollen = [];
foreach (['institutionen', 'kontakte'] as $l) {
    foreach ($em->getRDBRepository('Betreuter')->getRelation($a, $l)->find() as $x) {
        $rollen[$x->get('name')] = [$x->get('betreuterRolle'), $x->get('betreuterZusatz')];
    }
}
check('Rolle in den Listen an der Person', $rollen['Lea Test-Tochter'] ?? null, ['Angehörige/r', 'Tochter']);
check('unbesetzte Rolle leer', $p['rolle.pflegedienst'], '');

// Vorlagen Notfallübersicht und Stammblatt aus der Akte
$a->set(['krankenversichertennummer' => 'A99']);
$em->saveEntity($a);
$em->createEntity('BetreuungAngabe', ['betreuterId' => $a->getId(), 'art' => 'allergie', 'name' => 'Penicillin']);
$werte = $t->create(BriefService::class)->platzhalter((object) ['betreuterId' => $a->getId(),
    'absender' => 'Betreuter:' . $a->getId(), 'empfaenger' => 'Betreuter:' . $a->getId()]);
$text = function (string $datei) use ($werte) {
    $tmp = tempnam(sys_get_temp_dir(), 'b');
    file_put_contents($tmp, (new DocxMerge())->merge(file_get_contents(__DIR__ . '/../src/scripts/' . $datei), $werte));
    $zip = new ZipArchive();
    $zip->open($tmp);
    $x = html_entity_decode(strip_tags(str_replace(['</w:p>', '<w:br/>'], "\n", $zip->getFromName('word/document.xml')
        . $zip->getFromName('word/header1.xml') . $zip->getFromName('word/footer1.xml'))));
    $zip->close();
    unlink($tmp);

    return $x;
};
$offen = fn (string $x) => preg_match_all('/\{\{[^}]*\}\}/', $x, $m) ? array_unique($m[0]) : [];
$n = $text('bericht-notfall.docx');
check('Notfallübersicht: keine offenen Platzhalter', $offen($n), []);
check('Notfallübersicht: Notfallkontakt, Hausarzt, Kasse, Allergie', [str_contains($n, 'Lea Test-Tochter (Angehörige/r, Tochter), Tel. 0170 1'),
    str_contains($n, 'Mia Test-Meier (seit 2020), Tel. 0123 456'), str_contains($n, 'Test-Krankenkasse (Az. KV-77)'), str_contains($n, 'A99'),
    str_contains($n, 'Penicillin')], [true, true, true, true, true]);
$sb = $text('bericht-stammblatt.docx');
check('Stammblatt: keine offenen Platzhalter', $offen($sb), []);
check('Stammblatt: Beteiligte in Zeile und Tabelle', [str_contains($sb, 'Hausarzt/-ärztin (seit 2020): Mia Test-Meier'),
    str_contains($sb, 'Facharzt/-ärztin (Neurologie)'), str_contains($sb, '01.12.2026')], [true, true, true]);

$b->entfernen($a, 'Contact', $kurz->getId());
check('Entfernen löst die Verknüpfung', count($b->liste($a->getId())), 4);

$t->ende();
fertig();
