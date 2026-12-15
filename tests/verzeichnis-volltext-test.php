<?php
/*
 * Tests: Volltext im Verzeichnis (Wunsch des Nutzers, 15.12.2026) – Umschalter „Spalten | Volltext“ an der Suche; im
 * Volltext zählen alle langen Textfelder des Datensatzes und sein Verlauf. Ergebnis
 * sind die Datensätze der Liste, je Treffer die Stelle mit markiertem Suchwort. Nur, was der Benutzer lesen darf.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/verzeichnis-volltext-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\AclManager;
use Espo\Core\InjectableFactory;
use Espo\Modules\Betreuung\Tools\Verzeichnis\Volltext;

$t = EspoTest::start();
$em = $t->em();
$container = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer();
$vt = $t->create(Volltext::class);

$p = $t->person();
$vorgang = $em->createEntity('Case', ['name' => 'Pflegegrad', 'betreuterId' => $p->getId(),
    'description' => 'Widerspruch gegen den Bescheid der Pflegekasse Zebrafink vom 03.11.']);
$em->createEntity('Note', ['type' => 'Post', 'parentType' => 'Case', 'parentId' => $vorgang->getId(),
    'post' => 'Telefonat mit der Vermieterin Krautwickel wegen der Nebenkosten.']);
$aufgabe = $em->createEntity('Task', ['name' => 'Antrag stellen', 'betreuterId' => $p->getId(),
    'description' => 'Formular <script>alert(1)</script> Glitzerkleber besorgen']);

$r = $vt->suche('Case', 'zebrafink widerspruch');
check('Vorgang über die Beschreibung, alle Wörter, Groß-/Kleinschreibung egal', in_array($vorgang->getId(), $r['ids'], true), true);
check('Stelle mit Feldname und markiertem Wort', (bool) preg_match('/^Beschreibung: .*<mark>Zebrafink<\/mark>/u',
    $r['stellen'][$vorgang->getId()] ?? ''), true);
check('Wortteil genügt (Pflegekass)', in_array($vorgang->getId(), $vt->suche('Case', 'Pflegekass')['ids'], true), true);
check('jedes Wort muss vorkommen', in_array($vorgang->getId(), $vt->suche('Case', 'Zebrafink Xylophonquark')['ids'], true), false);

$r = $vt->suche('Case', 'Krautwickel');
check('Vorgang über einen Eintrag im Verlauf', [in_array($vorgang->getId(), $r['ids'], true),
    str_starts_with($r['stellen'][$vorgang->getId()] ?? '', 'Verlauf: ')], [true, true]);
check('Wörter aus Beschreibung und Verlauf zusammen', in_array($vorgang->getId(), $vt->suche('Case', 'Zebrafink Krautwickel')['ids'], true), true);

$r = $vt->suche('Task', 'Glitzerkleber');
check('Aufgabe: HTML im Text maskiert', [in_array($aufgabe->getId(), $r['ids'], true),
    str_contains($r['stellen'][$aufgabe->getId()] ?? '', '&lt;script&gt;'), str_contains($r['stellen'][$aufgabe->getId()] ?? '', '<script>')],
    [true, true, false]);

$institution = $em->createEntity('Account', ['name' => 'Volltest Sozialdienst', 'description' => 'Zuständig für Schuldnerberatung Kranichweg']);
check('Institution über die Beschreibung', in_array($institution->getId(), $vt->suche('Account', 'Kranichweg')['ids'], true), true);
$r = $vt->suche('Account', 'Volltest Kranichweg');
check('Name und Beschreibung zusammen, Stelle aus dem langen Text', [in_array($institution->getId(), $r['ids'], true),
    str_starts_with($r['stellen'][$institution->getId()] ?? '', 'Beschreibung: ')], [true, true]);

check('Verlauf ohne Markdown-Zeichen', Volltext::ohneMarkdown('Schriftstück zugeordnet: **Bescheid** `x`'), 'Schriftstück zugeordnet: Bescheid x');
check('zu kurze Suche: nichts', $vt->suche('Case', ' z ')['ids'], []);
$falsch = false;
try {
    $vt->suche('User', 'Zebrafink');
} catch (Espo\Core\Exceptions\BadRequest) {
    $falsch = true;
}
check('nur die Bereiche des Verzeichnisses', $falsch, true);
check('Dokumente ohne paperless: Hinweis statt Fehler', $vt->suche('Document', 'Zebrafink')['enabled'], false);

// Rechte: „Nur lesen“ in einem anderen Team findet den Vorgang nicht und sieht auch keine Stelle
$team = $em->createEntity('Team', ['name' => 'Volltexttest']);
$rolle = $em->getRDBRepository('Role')->where(['name' => 'Nur lesen (Vertretung/Praktikum)'])->findOne();
$u = $em->createEntity('User', ['userName' => 'volltexttest-' . uniqid(), 'lastName' => 'Praktikum', 'type' => 'regular',
    'isActive' => true, 'teamsIds' => [$team->getId()], 'rolesIds' => [$rolle->getId()]]);
$u = $em->getEntityById('User', $u->getId());
$fremd = $container->getByClass(InjectableFactory::class)->createWith(Volltext::class,
    ['user' => $u, 'acl' => $container->getByClass(AclManager::class)->createUserAcl($u)]);
$r = $fremd->suche('Case', 'Zebrafink');
check('fremder Vorgang: kein Treffer, keine Stelle', [in_array($vorgang->getId(), $r['ids'], true), isset($r['stellen'][$vorgang->getId()])],
    [false, false]);

$t->ende();
fertig();
