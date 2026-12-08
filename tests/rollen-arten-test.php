<?php
/*
 * Tests: Rollen nach Institutionsart und Löschsperre (Plan 2c.6) – jede Institutionsart einer Rolle gibt es in der
 * Auswahlliste; Institutionen/Kontakte mit Rolle in einer Akte oder als Betreuungsgericht lassen sich nicht löschen.
 * Gegen EspoCRM, alles wird zurückgerollt. Aufruf: php tests/rollen-arten-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Modules\Betreuung\Tools\Beteiligte\Beteiligte;

$t = EspoTest::start();
$em = $t->em();
$md = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->get('metadata');
$arten = $md->get(['entityDefs', 'Account', 'fields', 'institutionsart', 'options']);
$rollen = $md->get(['app', 'betreuungRollen', 'rollen']);

check('alle Arten der Rollen in der Auswahlliste', array_values(array_diff(array_merge(...array_map(fn ($r) => $r['institutionsarten'] ?? [], $rollen)), $arten)), []);
check('Krankenkasse → Art Krankenkasse', array_values(array_filter($rollen, fn ($r) => $r['name'] === 'krankenkasse'))[0]['institutionsarten'] ?? null, ['Krankenkasse']);
check('Hausarzt → Arztpraxis/Klinik', array_values(array_filter($rollen, fn ($r) => $r['name'] === 'hausarzt'))[0]['institutionsarten'] ?? null, ['Arztpraxis/Klinik']);

$p = $t->person(['lastName' => 'Sperre']);
$b = $t->create(Beteiligte::class);
$kasse = $em->createEntity('Account', ['name' => 'Test-Kasse Sperre']);
$tochter = $em->createEntity('Contact', ['firstName' => 'Lea', 'lastName' => 'Test-Sperre']);
$b->setzen($p, 'Account', $kasse->getId(), ['rolle' => 'Krankenkasse']);
$b->setzen($p, 'Contact', $tochter->getId(), ['rolle' => 'Angehörige/r', 'bis' => date('Y-m-d', strtotime('-1 year'))]);
$gericht = $em->createEntity('Account', ['name' => 'Test-Amtsgericht Sperre', 'institutionsart' => 'Betreuungsgericht']);
$q = $t->person(['lastName' => 'Gericht', 'betreuungsgerichtId' => $gericht->getId()]);
$frei = $em->createEntity('Account', ['name' => 'Test-ohne-Rolle']);

$loeschen = function ($e) use ($em) {
    try {
        $em->removeEntity($e);

        return 'gelöscht';
    } catch (Throwable $x) {
        return get_class($x) . ': ' . $x->getMessage();
    }
};
$k = $loeschen($kasse);
check('Institution mit Rolle gesperrt', [str_contains($k, 'Forbidden'), str_contains($k, $p->get('name')), str_contains($k, 'Krankenkasse')], [true, true, true]);
check('Kontakt mit beendeter Rolle gesperrt (Verlauf)', str_contains($loeschen($tochter), 'Forbidden'), true);
check('Betreuungsgericht gesperrt', str_contains($loeschen($gericht), $q->get('name')), true);
check('ohne Rolle löschbar', $loeschen($frei), 'gelöscht');
check('gesperrte bleibt erhalten', (bool) $em->getEntityById('Account', $kasse->getId()), true);

// Zusammenführen: Rolle mit allen Angaben und Betreuungsgericht wandern zum Ziel, der doppelte Eintrag ist danach löschbar
$doppelt = $em->createEntity('Account', ['name' => 'Test-Kasse doppelt']);
$b->setzen($p, 'Account', $doppelt->getId(), ['rolle' => 'Pflegekasse', 'zusatz' => 'Pflege', 'aktenzeichen' => 'PK-9',
    'notfallkontakt' => true, 'seit' => '2024-01-01', 'informiertAm' => '2024-01-05']);
$gericht2 = $em->createEntity('Account', ['name' => 'Test-Amtsgericht doppelt']);
$r = $t->person(['lastName' => 'Gericht2', 'betreuungsgerichtId' => $gericht2->getId()]);
// wie der Knopf „Zusammenführen“: über die Aktionsfabrik (recordDefs Account actions.merge)
$aktion = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->getByClass(Espo\Core\InjectableFactory::class)->create(Espo\Core\Action\ActionFactory::class)->create('merge', 'Account');
$aktion->process(new Espo\Core\Action\Params('Account', $kasse->getId()), Espo\Core\Action\Data::fromRaw((object) ['sourceIdList' => [$doppelt->getId()], 'attributes' => (object) []]));
$aktion->process(new Espo\Core\Action\Params('Account', $gericht->getId()), Espo\Core\Action\Data::fromRaw((object) ['sourceIdList' => [$gericht2->getId()], 'attributes' => (object) []]));
$z = array_values(array_filter($b->liste($p->getId()), fn ($x) => $x['rolle'] === 'Pflegekasse'))[0] ?? [];
check('Zusammenführen: Rolle mit allen Angaben übertragen', [$z['id'] ?? null, $z['zusatz'] ?? null, $z['aktenzeichen'] ?? null,
    $z['notfallkontakt'] ?? null, $z['seit'] ?? null, $z['informiertAm'] ?? null], [$kasse->getId(), 'Pflege', 'PK-9', true, '2024-01-01', '2024-01-05']);
check('Zusammenführen: Betreuungsgericht übertragen', $em->getEntityById('Betreuter', $r->getId())->get('betreuungsgerichtId'), $gericht->getId());
check('Zusammenführen: Doppelter Eintrag gelöscht', $em->getEntityById('Account', $doppelt->getId()), null);

$t->ende();
fertig();
