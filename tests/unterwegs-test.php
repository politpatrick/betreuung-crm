<?php
/*
 * Tests: Unterwegs (Plan 2c.12) – Personensuche fürs Handy (ohne Suchbegriff: eigene Personen, längster Abstand zum
 * letzten Kontakt zuerst), kompakte Personendaten (Anschrift mit Kartenlink, Telefon, Notfallkontakte, wichtige Rollen,
 * Gesundheit, offene Aufgaben), Kontakt erfassen als abgehaltener Termin.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/unterwegs-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;
use Espo\Modules\Betreuung\Tools\Unterwegs\Unterwegs;

$t = EspoTest::start();
$em = $t->em();
$u = $t->create(Unterwegs::class);
$ich = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->getByClass(Espo\Entities\User::class);

$a = $t->person(['firstName' => 'Udo', 'lastName' => 'Unterwegs-Alt', 'aktenzeichen' => 'XVII 77/25', 'assignedUserId' => $ich->getId(),
    'addressStreet' => 'Hauptstraße 5', 'addressPostalCode' => '12345', 'addressCity' => 'Teststadt', 'phoneNumber' => '0170 1234567']);
$b = $t->person(['firstName' => 'Uta', 'lastName' => 'Unterwegs-Neu', 'assignedUserId' => $ich->getId()]);
$em->getPDO()->exec("UPDATE betreuter SET letzter_kontakt = '" . date('Y-m-d', strtotime('-200 days')) . "' WHERE id = '{$a->getId()}'");
$em->getPDO()->exec("UPDATE betreuter SET letzter_kontakt = '" . date('Y-m-d', strtotime('-2 days')) . "' WHERE id = '{$b->getId()}'");

$liste = array_column($u->suche(''), 'name');
check('ohne Suchbegriff: längster Abstand zuerst', array_search('Udo Unterwegs-Alt', $liste, true) < array_search('Uta Unterwegs-Neu', $liste, true), true);
// ohne eigene Akten (z. B. Vertretung): alle lesbaren
$em->getPDO()->exec("UPDATE betreuter SET assigned_user_id = NULL WHERE id IN ('{$a->getId()}', '{$b->getId()}')");
$ohneEigene = array_column($u->suche(''), 'name');
$em->getPDO()->exec("UPDATE betreuter SET assigned_user_id = '{$ich->getId()}' WHERE id IN ('{$a->getId()}', '{$b->getId()}')");
$eigeneDa = (bool) $em->getRDBRepository('Betreuter')->where(['assignedUserId' => $ich->getId(), 'id!=' => [$a->getId(), $b->getId()]])->findOne();
check('ohne eigene Akten: alle lesbaren', $eigeneDa || in_array('Udo Unterwegs-Alt', $ohneEigene, true), true);
check('Suche nach Wort und Aktenzeichen', [array_column($u->suche('unterwegs neu'), 'name'), array_column($u->suche('77/25'), 'name')],
    [['Uta Unterwegs-Neu'], ['Udo Unterwegs-Alt']]);

$bet = $t->create(Beteiligte::class);
$arzt = $em->createEntity('Contact', ['firstName' => 'Hanna', 'lastName' => 'Test-Ärztin', 'phoneNumber' => '0123 111']);
$tochter = $em->createEntity('Contact', ['firstName' => 'Tina', 'lastName' => 'Test-Tochter', 'phoneNumber' => '0170 222']);
$bet->setzen($a, 'Contact', $arzt->getId(), ['rolle' => 'Hausarzt/-ärztin']);
$bet->setzen($a, 'Contact', $tochter->getId(), ['rolle' => 'Angehörige/r', 'zusatz' => 'Tochter', 'notfallkontakt' => true]);
$em->createEntity('BetreuungAngabe', ['betreuterId' => $a->getId(), 'art' => 'allergie', 'name' => 'Penicillin']);
$em->createEntity('BetreuungAngabe', ['betreuterId' => $a->getId(), 'art' => 'diagnose', 'name' => 'Diabetes mellitus', 'code' => 'E11.9', 'notfall' => true]);
$em->createEntity('Task', ['name' => 'Rezept abholen', 'status' => 'Not Started', 'parentType' => 'Betreuter', 'parentId' => $a->getId(),
    'betreuterId' => $a->getId(), 'dateEndDate' => date('Y-m-d', strtotime('+2 days'))]);

$d = $u->person($a->getId());
check('Kopf', [$d['name'], $d['aktenzeichen'], $d['anschrift'], $d['telefon']], ['Udo Unterwegs-Alt', 'XVII 77/25', "Hauptstraße 5\n12345 Teststadt", '0170 1234567']);
check('Kartenlink', str_contains($d['karte'], 'Hauptstra%C3%9Fe%205%2C%2012345%20Teststadt'), true);
check('Notfallkontakt mit Telefon', $d['notfall'], [['name' => 'Tina Test-Tochter', 'rolle' => 'Angehörige/r (Tochter)', 'telefon' => '0170 222']]);
check('Hausarzt mit Telefon', array_values(array_filter($d['rollen'], fn ($r) => $r['rolle'] === 'Hausarzt/-ärztin'))[0]['telefon'] ?? null, '0123 111');
check('Gesundheit', [$d['gesundheit']['notfallDiagnosen'], $d['gesundheit']['allergien']], [['E11.9 Diabetes mellitus'], ['Penicillin']]);
check('offene Aufgaben', array_column($d['aufgaben'], 'name'), ['Rezept abholen']);
check('letzter Kontakt vor Tagen', $d['letzterKontaktTage'], 200);

$id = $u->kontakt($a->getId(), (object) ['art' => 'Hausbesuch', 'datum' => date('Y-m-d'), 'uhrzeit' => '10:30', 'dauer' => 45, 'notiz' => 'Wohnung ordentlich, Kühlschrank leer']);
$m = $em->getEntityById('Meeting', $id);
check('Kontakt als abgehaltener Termin', [$m->get('status'), $m->get('kontaktart'), $m->get('name'), $m->get('description'), $m->get('parentId')],
    ['Held', 'Hausbesuch', 'Hausbesuch', 'Wohnung ordentlich, Kühlschrank leer', $a->getId()]);
check('letzter Kontakt aktualisiert', $em->getEntityById('Betreuter', $a->getId())->get('letzterKontakt'), date('Y-m-d'));

$t->ende();
fertig();
