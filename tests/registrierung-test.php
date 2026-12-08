<?php
/*
 * Tests: Registrierung nach BtOG (Plan 2c.10) – Aufgaben aus der Registrierung: Vorlage Führungszeugnis/Schuldnerauskunft
 * alle drei Jahre (§ 25 Abs. 2), Haftpflicht-Nachweis, Sachkunde-Frist (§ 23 Abs. 4), Mitteilung der VBVG-Feststellung
 * (§ 25 Abs. 3), halbjährliche Bestandsmeldung (§ 25 Abs. 1); Erledigen schreibt das Datum zurück.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/registrierung-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

$t = EspoTest::start();
$em = $t->em();
$u = $em->createEntity('User', ['userName' => 'test-reg-' . uniqid(), 'lastName' => 'Registriert', 'firstName' => 'Rita']);
$offen = fn ($r, $feld) => $em->getRDBRepository('Task')->where(['registrierungId' => $r->getId(), 'fristFeld' => $feld,
    'status!=' => ['Completed', 'Canceled']])->findOne();
$plus = fn (string $d, string $x) => date('Y-m-d', strtotime("$d $x"));

$heute = date('Y-m-d');
$reg = $plus($heute, '-2 years -10 months');
$r = $em->createEntity('BetreuungRegistrierung', ['betreuerId' => $u->getId(), 'registriertAm' => $reg, 'haftpflichtBis' => $plus($heute, '+3 months'),
    'sachkundeVorlaeufig' => true, 'vbvgFeststellungAm' => $plus($heute, '-3 days')]);
check('Name und Zuständigkeit', [$r->get('name'), $r->get('assignedUserId')], ['Registrierung (BtOG) – Rita Registriert', $u->getId()]);
check('nächste Vorlage drei Jahre nach Registrierung', $r->get('naechsteVorlageBis'), $plus($reg, '+3 years'));

$v = $offen($r, 'reg:vorlage');
check('Aufgabe Dreijahresvorlage, sechs Wochen vorher', [$v?->get('dateEndDate'), $v?->get('assignedUserId'), str_contains((string) $v?->get('name'), '§ 25 Abs. 2 BtOG')],
    [$plus($plus($reg, '+3 years'), '-6 weeks'), $u->getId(), true]);
check('Haftpflicht vier Wochen vor Verlängerung', $offen($r, 'reg:haftpflicht')?->get('dateEndDate'), $plus($plus($heute, '+3 months'), '-4 weeks'));
check('Sachkunde-Frist: zwei Monate vor einem Jahr ab Registrierung', $offen($r, 'reg:sachkunde')?->get('dateEndDate'), $plus($plus($reg, '+1 year'), '-2 months'));
check('VBVG-Feststellung mitteilen (14 Tage)', $offen($r, 'reg:vbvg')?->get('dateEndDate'), $plus($plus($heute, '-3 days'), '+14 days'));
check('halbjährliche Bestandsmeldung für die Person', (bool) $em->getRDBRepository('Task')->where(['fristart' => 'Meldung an die Stammbehörde',
    'assignedUserId' => $u->getId(), 'status!=' => ['Completed', 'Canceled']])->findOne(), true);

// Erledigen schreibt zurück
$em->saveEntity($v->set('status', 'Completed'));
$r = $em->getEntityById('BetreuungRegistrierung', $r->getId());
check('Vorlage erledigt → vorgelegt heute, nächste in drei Jahren', [$r->get('nachweisVorgelegtAm'), $r->get('naechsteVorlageBis')], [$heute, $plus($heute, '+3 years')]);
check('neue Aufgabe für den nächsten Zeitraum', $offen($r, 'reg:vorlage')?->get('dateEndDate'), $plus($plus($heute, '+3 years'), '-6 weeks'));
$em->saveEntity($offen($r, 'reg:vbvg')->set('status', 'Completed'));
check('VBVG erledigt → mitgeteilt heute', $em->getEntityById('BetreuungRegistrierung', $r->getId())->get('vbvgMitgeteiltAm'), $heute);

$r = $em->getEntityById('BetreuungRegistrierung', $r->getId());
$em->saveEntity($r->set(['sachkundeNachgewiesenAm' => $heute, 'haftpflichtBis' => null]));
check('Sachkunde nachgewiesen und ohne Verlängerung: Aufgaben abgebrochen', [$offen($r, 'reg:sachkunde'), $offen($r, 'reg:haftpflicht')], [null, null]);
$em->saveEntity($r->set('registriertAm', $plus($reg, '+1 month')));
check('Bestandsmeldung nicht doppelt', $em->getRDBRepository('Task')->where(['fristart' => 'Meldung an die Stammbehörde', 'assignedUserId' => $u->getId(),
    'status!=' => ['Completed', 'Canceled']])->count(), 1);

// Folgefrist der Bestandsmeldung je Person, auch bei gleichem Datum
$u2 = $em->createEntity('User', ['userName' => 'test-reg2-' . uniqid(), 'lastName' => 'Zweite']);
$em->createEntity('BetreuungRegistrierung', ['betreuerId' => $u2->getId(), 'registriertAm' => $heute]);
$meldung = fn ($user) => $em->getRDBRepository('Task')->where(['fristart' => 'Meldung an die Stammbehörde', 'assignedUserId' => $user->getId(),
    'status!=' => ['Completed', 'Canceled']])->findOne();
$m1 = $meldung($u);
$m2 = $meldung($u2);
$em->saveEntity($m1->set('status', 'Completed'));
$em->saveEntity($m2->set('status', 'Completed'));
check('Folgemeldung für beide Personen', [$meldung($u)?->get('dateEndDate'), $meldung($u2)?->get('dateEndDate')],
    [date('Y-m-d', strtotime($m1->get('dateEndDate') . ' +6 months')), date('Y-m-d', strtotime($m2->get('dateEndDate') . ' +6 months'))]);
check('Folgemeldung behält die Beschreibung', str_contains((string) $meldung($u2)?->get('description'), '§ 25 Abs. 1 BtOG'), true);

$t->ende();
fertig();
