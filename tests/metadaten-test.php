<?php
/*
 * Tests: Metadaten der Erweiterung – Sichtbarkeitsregeln stehen in logicDefs (EspoCRM 10 liest clientDefs.dynamicLogic
 * nicht), jede Regel betrifft ein vorhandenes Feld bzw. Layout-Panel. Aufruf: php tests/metadaten-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

$md = dirname(__DIR__) . '/src/files/custom/Espo/Modules/Betreuung/Resources';
$falsch = $unbekannt = [];

foreach (glob("$md/metadata/clientDefs/*.json") as $p) {
    array_key_exists('dynamicLogic', json_decode((string) file_get_contents($p), true) ?: []) && $falsch[] = basename($p);
}

foreach (glob("$md/metadata/logicDefs/*.json") as $p) {
    $e = basename($p, '.json');
    $l = json_decode((string) file_get_contents($p), true);
    $eigene = json_decode((string) @file_get_contents("$md/metadata/entityDefs/$e.json"), true)['fields'] ?? [];
    $kern = glob(dirname(__DIR__, 2) . "/Sites/espocrm/application/Espo/{Modules/*/,}Resources/metadata/entityDefs/$e.json", GLOB_BRACE);
    $alle = array_merge($eigene, ...array_map(fn ($k) => json_decode((string) file_get_contents($k), true)['fields'] ?? [], $kern));
    $c = json_decode((string) @file_get_contents("$md/metadata/clientDefs/$e.json"), true) ?: [];
    $panels = array_merge(array_filter(array_column(json_decode((string) @file_get_contents("$md/layouts/$e/detail.json"), true) ?: [], 'name')),
        json_decode((string) @file_get_contents("$md/layouts/$e/relationships.json"), true) ?: [],
        ...array_map(fn ($k) => array_column(array_filter((array) ($c[$k]['detail'] ?? []), 'is_array'), 'name'), ['bottomPanels', 'sidePanels']));

    foreach (array_keys($l['fields'] ?? []) as $f) {
        isset($alle[$f]) || $unbekannt[] = "$e.$f";
    }

    foreach (array_keys($l['panels'] ?? []) as $f) {
        in_array($f, $panels, true) || $unbekannt[] = "$e (Panel $f)";
    }
}

check('keine Regeln in clientDefs.dynamicLogic', $falsch, []);
check('Regeln nur für vorhandene Felder und Panels', $unbekannt, []);
fertig();
