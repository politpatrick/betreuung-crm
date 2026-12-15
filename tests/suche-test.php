<?php
/*
 * Tests (Wunsch des Nutzers, 14.12.2026): Das Suchfeld über den Listen sucht über alle Spalten – Text, verknüpfte Namen
 * (auch mehrere Personen), Absender/Empfänger und „Bezieht sich auf“ (wechselnder Bereich), Auswahlfelder über ihre
 * Bezeichnung, Datum als 24.11.2026, 11.2026 oder 2026; jedes Wort muss irgendwo vorkommen. Gegen EspoCRM, alles wird
 * zurückgerollt. Aufruf: php tests/suche-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

use Espo\Core\Select\SearchParams;
use Espo\Core\Select\SelectBuilderFactory;

$t = EspoTest::start();
$em = $t->em();

$treffer = function (string $scope, string $suche, string $id) use ($t, $em): bool {
    $query = $t->create(SelectBuilderFactory::class)->create()->from($scope)
        ->withSearchParams(SearchParams::create()->withTextFilter($suche))->build();
    $ids = array_map(fn ($e) => $e->getId(), iterator_to_array($em->getRDBRepository($scope)->clone($query)->find()));

    return in_array($id, $ids, true) && count($ids) === count(array_unique($ids));
};

$p = $t->person(['firstName' => 'Quirin', 'lastName' => 'Zettelmann']);
$amt = $em->createEntity('Account', ['name' => 'Wasserwerk Ostheim']);
$doc = $em->createEntity('Document', ['name' => 'Abschlag 2027', 'richtung' => 'Eingang', 'dokumentDatum' => '2026-11-24',
    'absenderType' => 'Account', 'absenderId' => $amt->getId(), 'betreuteIds' => [$p->getId()]]);

check('Dokument: Absender (wechselnder Bereich)', $treffer('Document', 'Wasserwerk', $doc->getId()), true);
check('Dokument: Person aus mehreren, ohne Dopplung', $treffer('Document', 'Zettelmann', $doc->getId()), true);
check('Dokument: Datum 24.11.2026 / 11.2026 / 2026', [$treffer('Document', '24.11.2026', $doc->getId()),
    $treffer('Document', '11.2026', $doc->getId()), $treffer('Document', '2026', $doc->getId())], [true, true, true]);
check('Dokument: Auswahlfeld über die Bezeichnung', $treffer('Document', 'eingang', $doc->getId()), true);
check('Dokument: mehrere Wörter in verschiedenen Spalten', $treffer('Document', 'Abschlag Ostheim', $doc->getId()), true);
check('Dokument: ein Wort passt nicht → kein Treffer', $treffer('Document', 'Abschlag Nirgendwo', $doc->getId()), false);

$vorgang = $em->createEntity('Case', ['name' => 'Wasser', 'betreuterId' => $p->getId(), 'status' => 'Ruhend']);
check('Vorgang: Person und Status', [$treffer('Case', 'Quirin', $vorgang->getId()), $treffer('Case', 'ruhend', $vorgang->getId())],
    [true, true]);

$aufgabe = $em->createEntity('Task', ['name' => 'Zählerstand melden', 'parentType' => 'Case', 'parentId' => $vorgang->getId(),
    'betreuterId' => $p->getId()]);
check('Aufgabe: „Bezieht sich auf“ (Vorgang) und Person', [$treffer('Task', 'Wasser', $aufgabe->getId()),
    $treffer('Task', 'Zettelmann', $aufgabe->getId())], [true, true]);

$kontakt = $em->createEntity('Contact', ['firstName' => 'Olga', 'lastName' => 'Brunnhuber', 'accountId' => $amt->getId()]);
check('Kontakt: Institution', $treffer('Contact', 'Ostheim', $kontakt->getId()), true);
check('Institution: Name in Teilen', $treffer('Account', 'werk', $amt->getId()), true);

$t->ende();
fertig();
