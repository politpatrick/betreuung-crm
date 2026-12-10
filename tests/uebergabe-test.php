<?php
/*
 * Tests (Plan 29): Übergabebericht einer Vertretung – was die Vertreter:in im Zeitraum in den Akten der vertretenen
 * Person getan hat (Aufgaben angelegt/erledigt, Kontaktnachweise, Dokumente, Änderungen an der Akte), je Akte;
 * nichts davor/danach, nichts von anderen, nichts aus fremden Akten. Beim Ende bekommt die vertretene Person eine
 * Benachrichtigung. Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/uebergabe-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Utils\Util;
use Espo\Modules\Betreuung\Tools\Vertretung\Uebergabe;
use Espo\Modules\Betreuung\Tools\Vertretung\Vertretungen;

$t = EspoTest::start();
$em = $t->em();
$pdo = $em->getPDO();
$tag = fn (int $n, string $zeit = '10:00:00') => date('Y-m-d', strtotime("$n days")) . ' ' . $zeit;
$nutzer = fn (string $n) => $em->createEntity('User', ['userName' => 'ue-' . $n . '-' . Util::generateId(), 'lastName' => $n, 'type' => 'regular']);
$anna = $nutzer('Anna');
$bert = $nutzer('Bert');
$p = $t->person(['lastName' => 'Übergabe', 'assignedUserId' => $anna->getId()]);
$fremd = $t->person(['lastName' => 'Fremdakte']);
$v = $em->createEntity('BetreuungVertretung', ['vertretenerId' => $anna->getId(), 'vertreterId' => $bert->getId(),
    'von' => substr($tag(-5), 0, 10), 'bis' => substr($tag(2), 0, 10), 'anlass' => 'Urlaub']);

// wer und wann: createdBy/createdAt direkt setzen (die Tests laufen als System)
$von = function ($e, $user, string $wann) use ($pdo) {
    $tabelle = Util::camelCaseToUnderscore(lcfirst($e->getEntityType()));
    $pdo->prepare("UPDATE `$tabelle` SET created_by_id = ?, created_at = ?, modified_by_id = ? WHERE id = ?")
        ->execute([$user->getId(), $wann, $user->getId(), $e->getId()]);
};
$von($em->createEntity('Task', ['name' => 'Rückruf Pflegekasse', 'status' => 'Not Started', 'parentType' => 'Betreuter',
    'parentId' => $p->getId(), 'dateEndDate' => substr($tag(4), 0, 10)]), $bert, $tag(-3));
$erledigt = $em->createEntity('Task', ['name' => 'Miete überweisen', 'status' => 'Completed', 'parentType' => 'Betreuter',
    'parentId' => $p->getId(), 'ergebnis' => 'überwiesen']);
$von($erledigt, $anna, $tag(-20));
$pdo->prepare('UPDATE task SET modified_by_id = ?, date_completed = ? WHERE id = ?')->execute([$bert->getId(), $tag(-2), $erledigt->getId()]);
$von($em->createEntity('Task', ['name' => 'Vorher angelegt', 'status' => 'Not Started', 'parentType' => 'Betreuter',
    'parentId' => $p->getId()]), $bert, $tag(-9));
$von($em->createEntity('Meeting', ['name' => 'Hausbesuch', 'kontaktart' => 'Hausbesuch', 'status' => 'Held', 'dateStart' => $tag(-1),
    'dateEnd' => $tag(-1, '11:00:00'), 'parentType' => 'Betreuter', 'parentId' => $p->getId()]), $bert, $tag(-1));
$von($em->createEntity('Meeting', ['name' => 'Von Anna selbst', 'status' => 'Held', 'dateStart' => $tag(-1), 'dateEnd' => $tag(-1),
    'parentType' => 'Betreuter', 'parentId' => $p->getId()]), $anna, $tag(-1));
$von($em->createEntity('Task', ['name' => 'Fremde Akte', 'status' => 'Not Started', 'parentType' => 'Betreuter',
    'parentId' => $fremd->getId()]), $bert, $tag(-1));
$doc = $em->createEntity('Document', ['name' => 'Bescheid Wohngeld', 'status' => 'Active']);
$em->getRDBRepository('Document')->getRelation($doc, 'betreute')->relateById($p->getId());
$von($doc, $bert, $tag(-2));
$von($em->createEntity('Note', ['type' => 'Update', 'parentType' => 'Betreuter', 'parentId' => $p->getId(),
    'data' => ['fields' => ['hausnotruf', 'wohnform'], 'attributes' => ['was' => [], 'became' => []]]]), $bert, $tag(-4));

$b = $t->create(Uebergabe::class)->bericht($em->getEntityById('BetreuungVertretung', $v->getId()));
$akte = $b['akten'][0] ?? null;
check('eine Akte – die der vertretenen Person', [count($b['akten']), $akte['name'] ?? null], [1, $p->get('name')]);
check('Einträge der Vertreter:in im Zeitraum, älteste zuerst', array_map(fn ($e) => [$e['art'], $e['text']], $akte['eintraege'] ?? []), [
    ['Akte geändert', 'Hausnotruf, Wohnform'],
    ['Aufgabe angelegt', 'Rückruf Pflegekasse (fällig ' . date('d.m.Y', strtotime('4 days')) . ')'],
    ['Aufgabe erledigt', 'Miete überweisen – überwiesen'],
    ['Dokument', 'Bescheid Wohngeld'],
    ['Kontaktnachweis', 'Hausbesuch: Hausbesuch'],
]);
check('Zahl der Einträge', $b['anzahl'], 5);
$html = $t->create(Uebergabe::class)->html($em->getEntityById('BetreuungVertretung', $v->getId()));
check('HTML für das PDF', [str_contains($html, 'Übergabebericht'), str_contains($html, 'Rückruf Pflegekasse'), str_contains($html, 'Fremde Akte')],
    [true, true, false]);

$t->create(Vertretungen::class)->beenden($em->getEntityById('BetreuungVertretung', $v->getId()));
$n = $em->getRDBRepository('Notification')->where(['userId' => $anna->getId(), 'type' => 'Message'])->order('createdAt', 'DESC')->findOne();
check('beendet: Benachrichtigung mit Übergabebericht an die vertretene Person', str_contains((string) $n?->get('message'), 'Übergabebericht'), true);

$t->ende();
fertig();
