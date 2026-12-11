<?php
/*
 * Tests (Plan 2): Zugang absichern – jede Rolle regelt alle Bereiche mit Rechteprüfung (im strengen Modus wäre ein
 * fehlender Bereich gesperrt); „Nur lesen“ sieht nur Akten des eigenen Teams und ändert nichts; strenger Rechtemodus
 * und Zwei-Faktor-Anmeldung (TOTP, Pflicht für Passwort-Anmeldungen) sind eingeschaltet.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/zugang-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\AclManager;
use Espo\Core\Utils\Config;

$t = EspoTest::start();
$em = $t->em();
$container = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer();
$md = $container->get('metadata');

$bereiche = [];
foreach ($md->get('scopes') as $s => $d) {
    if (!empty($d['acl']) && empty($d['disabled']) && (($d['module'] ?? '') === 'Betreuung' || !empty($d['tab'])
        || in_array($s, ['Betreuter', 'Case', 'Task', 'Meeting', 'Call', 'Document', 'Email', 'Account', 'Contact'], true))) {
        $bereiche[] = $s;
    }
}

$luecken = [];
foreach (['Betreuer/in', 'Büro/Verwaltung', 'Nur lesen (Vertretung/Praktikum)'] as $name) {
    $rolle = $em->getRDBRepository('Role')->where(['name' => $name])->findOne();
    $fehlt = $rolle ? array_values(array_diff($bereiche, array_keys((array) $rolle->get('data')))) : ['(Rolle fehlt)'];
    $fehlt && $luecken[$name] = $fehlt;
}
check('jede Rolle regelt alle ' . count($bereiche) . ' Bereiche', $luecken, []);

$cfg = $container->getByClass(Config::class);
check('strenger Rechtemodus, Zwei-Faktor (TOTP) Pflicht', [$cfg->get('aclStrictMode'), $cfg->get('auth2FA'), $cfg->get('auth2FAForced'),
    in_array('Totp', (array) $cfg->get('auth2FAMethodList'), true)], [true, true, true, true]);

// „Nur lesen“ in Team A: eigene Team-Akte lesen, fremde nicht, nichts ändern oder anlegen
$teamA = $em->createEntity('Team', ['name' => 'Zugangstest A']);
$teamB = $em->createEntity('Team', ['name' => 'Zugangstest B']);
$rolle = $em->getRDBRepository('Role')->where(['name' => 'Nur lesen (Vertretung/Praktikum)'])->findOne();
$u = $em->createEntity('User', ['userName' => 'zugangstest-' . uniqid(), 'lastName' => 'Praktikum', 'type' => 'regular', 'isActive' => true,
    'teamsIds' => [$teamA->getId()], 'rolesIds' => [$rolle->getId()]]);
$u = $em->getEntityById('User', $u->getId());
$eigen = $t->person(['lastName' => 'Zugang-A', 'teamsIds' => [$teamA->getId()]]);
$fremd = $t->person(['lastName' => 'Zugang-B', 'teamsIds' => [$teamB->getId()]]);
$acl = $container->getByClass(AclManager::class);
check('Nur lesen: eigenes Team lesen, fremdes nicht, nicht bearbeiten, keine Aufgabe anlegen', [
    $acl->checkEntityRead($u, $eigen), $acl->checkEntityRead($u, $fremd), $acl->checkEntityEdit($u, $eigen),
    $acl->checkScope($u, 'Task', 'create'), $acl->checkScope($u, 'Calendar'), $acl->checkScope($u, 'User', 'read'),
], [true, false, false, false, true, true]);

$t->ende();
fertig();
