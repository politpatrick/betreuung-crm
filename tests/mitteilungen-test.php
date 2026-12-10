<?php
/*
 * Tests (Plan 33b): Mitteilungen an die Stammbehörde (§ 25 BtOG) – eine offene Mitteilung (eingetreten, noch nicht
 * mitgeteilt) erzeugt die Aufgabe, unverzüglich (7 Tage); Erledigen setzt „mitgeteilt am“, „mitgeteilt am“ erledigt die
 * Aufgabe, Löschen bricht sie ab. Erledigte Pflichtaufgaben der Registrierung (Nachweise, VBVG, Bestandsmeldung)
 * erscheinen als Mitteilung im Verlauf. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/mitteilungen-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Fristen\Berichtsfristen;

$t = EspoTest::start();
$em = $t->em();
$heute = date('Y-m-d');

$u = $em->createEntity('User', ['userName' => 'test-mitteilung', 'lastName' => 'Mitteilend', 'type' => 'regular']);
$r = $em->createEntity('BetreuungRegistrierung', ['betreuerId' => $u->getId(), 'registriertAm' => '2024-03-01']);
$aufgabe = fn ($m) => $em->getRDBRepository('Task')->where(['registrierungId' => $r->getId(), 'fristFeld' => 'mit:' . $m->getId()])->findOne();
$neu = fn (array $w) => $em->createEntity('BetreuungMitteilung', $w + ['registrierungId' => $r->getId()]);

$m = $neu(['anlass' => 'Ermittlungs- oder Strafverfahren', 'eingetretenAm' => '2026-12-01']);
$a = $aufgabe($m);
check('Name der Mitteilung', $em->getEntityById('BetreuungMitteilung', $m->getId())->get('name'), 'Ermittlungs- oder Strafverfahren – 01.12.2026');
check('offene Mitteilung: Aufgabe an die Betreuerin, binnen 7 Tagen',
    [$a?->get('status'), $a?->get('dateEndDate'), $a?->get('assignedUserId'), str_contains((string) $a?->get('name'), 'Ermittlungs- oder Strafverfahren')],
    ['Not Started', '2026-12-08', $u->getId(), true]);

$a->set('status', 'Completed');
$em->saveEntity($a);
check('Aufgabe erledigt → mitgeteilt heute', $em->getEntityById('BetreuungMitteilung', $m->getId())->get('mitgeteiltAm'), $heute);

$m2 = $neu(['anlass' => 'Insolvenzverfahren', 'eingetretenAm' => '2026-11-20']);
$m2 = $em->getEntityById('BetreuungMitteilung', $m2->getId());
$m2->set('mitgeteiltAm', '2026-11-22');
$em->saveEntity($m2);
check('mitgeteilt eingetragen → Aufgabe erledigt', $aufgabe($m2)->get('status'), 'Completed');

$m3 = $neu(['anlass' => 'Wegfall der Berufshaftpflicht', 'eingetretenAm' => '2026-12-05']);
$em->removeEntity($em->getEntityById('BetreuungMitteilung', $m3->getId()));
check('Mitteilung gelöscht → Aufgabe abgebrochen', $aufgabe($m3)->get('status'), 'Canceled');

$m4 = $neu(['anlass' => 'Sonstiges', 'description' => 'nur Notiz']);
check('ohne „eingetreten am“ keine Aufgabe', $aufgabe($m4), null);

// erledigte Pflichtaufgaben im Verlauf
$verlauf = fn (string $anlass) => $em->getRDBRepository('BetreuungMitteilung')
    ->where(['registrierungId' => $r->getId(), 'anlass' => $anlass, 'mitgeteiltAm' => $heute])->count();
$vorlage = $em->getRDBRepository('Task')->where(['registrierungId' => $r->getId(), 'fristFeld' => 'reg:vorlage', 'status!=' => 'Completed'])->findOne();
$vorlage->set('status', 'Completed');
$em->saveEntity($vorlage);
check('Nachweise vorgelegt → Mitteilung im Verlauf', $verlauf('Nachweise (alle drei Jahre)'), 1);

$meldung = $em->getRDBRepository('Task')->where(['fristart' => Berichtsfristen::STAMMBEHOERDE, 'assignedUserId' => $u->getId(),
    'status!=' => 'Completed'])->findOne();
$meldung->set('status', 'Completed');
$em->saveEntity($meldung);
check('Bestandsmeldung erledigt → Mitteilung im Verlauf', $verlauf('Bestandsmeldung'), 1);

$t->ende();
fertig();
