<?php
/*
 * Tests: Vertretung (Plan 14d) – befristete Mitgliedschaft der Vertreter:in in den Teams der vertretenen Person
 * (Beginn, Ende, Verschieben, Löschen, überlappende Vertretungen), nur selbst hinzugefügte Teams werden wieder entfernt,
 * Benachrichtigung, offene Aufgaben der vertretenen Person bis zum Ende, Prüfungen beim Anlegen.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/vertretung-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Exceptions\BadRequest;
use Espo\Core\Exceptions\Forbidden;
use Espo\Core\Utils\Util;
use Espo\Modules\Betreuung\Tools\Vertretung\Vertretungen;

$t = EspoTest::start();
$em = $t->em();
$tag = fn (int $d) => date('Y-m-d', strtotime("$d days"));
$team = fn (string $n) => $em->createEntity('Team', ['name' => $n . ' ' . Util::generateId()]);
$nutzer = fn (string $n, array $teams, string $typ = 'regular') => $em->createEntity('User', ['userName' => 'vt-' . strtolower($n) . '-' . Util::generateId(),
    'lastName' => $n, 'type' => $typ, 'teamsIds' => array_map(fn ($x) => $x->getId(), $teams)]);
$teamsVon = fn ($u) => array_map(fn ($x) => $x->getId(), iterator_to_array($em->getRDBRepository('User')->getRelation($u, 'teams')->find()));
$hat = fn ($u, $team) => in_array($team->getId(), $teamsVon($u), true);
$neu = fn ($v) => $em->getEntityById('BetreuungVertretung', $v->getId());

$t1 = $team('Team Anna');
$t2 = $team('Team gemeinsam');
$anna = $nutzer('Anna', [$t1, $t2]);
$bert = $nutzer('Bert', [$t2]);
$carla = $nutzer('Carla', [$t1]);
$vt = $t->create(Vertretungen::class);

// Beginn
$v1 = $em->createEntity('BetreuungVertretung', ['vertretenerId' => $anna->getId(), 'vertreterId' => $bert->getId(), 'von' => $tag(-1), 'bis' => $tag(5),
    'anlass' => 'Urlaub']);
$v1 = $neu($v1);
check('laufende Vertretung: aktiv, Vertreter im Team der vertretenen Person', [$v1->get('status'), $hat($bert, $t1), $v1->get('hinzugefuegteTeams')],
    ['Aktiv', true, [$t1->getId()]]);
check('Name und Zuständigkeit', [str_contains((string) $v1->get('name'), 'Anna'), str_contains((string) $v1->get('name'), 'Bert'),
    $v1->get('assignedUserId')], [true, true, $anna->getId()]);
$nachricht = $em->getRDBRepository('Notification')->where(['userId' => $bert->getId(), 'type' => 'Message'])->findOne();
check('Benachrichtigung an die Vertretung', str_contains((string) $nachricht?->get('message'), 'Anna'), true);

// zweite, überlappende Vertretung (Carla, ebenfalls in Team Anna) durch Bert
$v2 = $em->createEntity('BetreuungVertretung', ['vertretenerId' => $carla->getId(), 'vertreterId' => $bert->getId(), 'von' => $tag(0), 'bis' => $tag(10)]);
check('Team schon da: nicht erneut hinzugefügt', $neu($v2)->get('hinzugefuegteTeams'), []);
$v1->set('bis', $tag(-1));
$em->saveEntity($v1);
check('Ende der ersten Vertretung: Team bleibt, solange die zweite es braucht',
    [$neu($v1)->get('status'), $hat($bert, $t1), $neu($v2)->get('hinzugefuegteTeams')], ['Beendet', true, [$t1->getId()]]);
$em->removeEntity($neu($v2));
check('Löschen der laufenden Vertretung: Team entfernt, eigenes Team bleibt', [$hat($bert, $t1), $hat($bert, $t2)], [false, true]);

// geplant, dann per Job begonnen und beendet
$v3 = $em->createEntity('BetreuungVertretung', ['vertretenerId' => $anna->getId(), 'vertreterId' => $bert->getId(), 'von' => $tag(3), 'bis' => $tag(4),
    'anlass' => 'Krankheit']);
check('künftige Vertretung: geplant, noch kein Zugriff', [$neu($v3)->get('status'), $hat($bert, $t1)], ['Geplant', false]);
$vt->abgleichen($tag(3));
check('Job am ersten Tag: aktiv', [$neu($v3)->get('status'), $hat($bert, $t1)], ['Aktiv', true]);
$vt->abgleichen($tag(5));
check('Job nach dem letzten Tag: beendet, Zugriff weg', [$neu($v3)->get('status'), $hat($bert, $t1)], ['Beendet', false]);

// offene Aufgaben der vertretenen Person bis zum Ende
$aufgabe = fn (string $n, ?string $faellig, string $status = 'Not Started') => $em->createEntity('Task', ['name' => $n, 'status' => $status,
    'assignedUserId' => $anna->getId(), 'dateEndDate' => $faellig]);
$aufgabe('überfällig', $tag(-2));
$aufgabe('im Zeitraum', $tag(3));
$aufgabe('danach', $tag(20));
$aufgabe('erledigt', $tag(1), 'Completed');
$v4 = $em->createEntity('BetreuungVertretung', ['vertretenerId' => $anna->getId(), 'vertreterId' => $bert->getId(), 'von' => $tag(0), 'bis' => $tag(7)]);
check('offene Aufgaben bis zum Ende, überfällige zuerst', array_map(fn ($a) => $a->get('name'), $vt->aufgaben($neu($v4))),
    ['überfällig', 'im Zeitraum']);
check('Dashlet: aktive Vertretungen der angemeldeten Person', array_column($vt->fuer($bert), 'id'), [$v4->getId()]);
$dora = $nutzer('Dora', []);
$v4 = $neu($v4);
$v4->set('vertreterId', $dora->getId());
$em->saveEntity($v4);
check('andere Vertretung eingetragen: bisherige verliert, neue bekommt den Zugang', [$hat($bert, $t1), $hat($dora, $t1), $hat($dora, $t2),
    $neu($v4)->get('vertreterId'), $neu($v4)->get('status')], [false, true, true, $dora->getId(), 'Aktiv']);

// Prüfungen beim Anlegen
$fehler = function (callable $f) {
    try {
        $f();

        return 'ok';
    } catch (BadRequest|Forbidden $e) {
        return (new ReflectionClass($e))->getShortName();
    }
};
check('Ende vor Beginn abgelehnt', $fehler(fn () => $em->createEntity('BetreuungVertretung', ['vertretenerId' => $anna->getId(),
    'vertreterId' => $bert->getId(), 'von' => $tag(5), 'bis' => $tag(1)])), 'BadRequest');
check('sich selbst vertreten abgelehnt', $fehler(fn () => $em->createEntity('BetreuungVertretung', ['vertretenerId' => $anna->getId(),
    'vertreterId' => $anna->getId(), 'von' => $tag(1), 'bis' => $tag(2)])), 'BadRequest');
$entwurf = $em->getNewEntity('BetreuungVertretung');
$entwurf->set(['vertretenerId' => $anna->getId(), 'vertreterId' => $bert->getId()]);
check('ohne Admin-Recht nur die eigene Vertretung', [$fehler(fn () => Vertretungen::darfAnlegen($bert, $entwurf)),
    $fehler(fn () => Vertretungen::darfAnlegen($anna, $entwurf))], ['Forbidden', 'ok']);

$t->ende();
fertig();
