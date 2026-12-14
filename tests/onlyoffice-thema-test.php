<?php
/*
 * Tests: Farbthema „Betreuung“ für ONLYOFFICE (Designvorgabe des Nutzers) – je Thema eine Datei für den Document Server,
 * hell und dunkel mit den Farben der Vorgabe; auf der hellen Kopfleiste dunkle Symbole. Im Editor wählbar unter Anzeigen →
 * Thema der Benutzeroberfläche (ONLYOFFICE 10 wendet ein eigenes Thema beim Öffnen nicht von selbst an).
 * Ohne Datenbank. Aufruf: php tests/onlyoffice-thema-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

$t = EspoTest::start();

// Je Thema eine Datei mit einem einzelnen Thema (nicht {"themes": […]}): der Document Server reicht jede Datei als einen Eintrag durch
$themen = [];

foreach (['hell', 'dunkel'] as $art) {
    $thema = json_decode((string) @file_get_contents(__DIR__ . "/../tools/dienste/onlyoffice/betreuung-$art.json"), true) ?: [];
    $themen[$thema['id'] ?? $art] = $thema;
}

check('Themen-Datei: beide Themen mit den Farben der Vorgabe', [
    $themen['theme-betreuung-hell']['type'] ?? null, $themen['theme-betreuung-dunkel']['type'] ?? null,
    $themen['theme-betreuung-hell']['colors']['background-accent-button'] ?? null,
    $themen['theme-betreuung-hell']['colors']['text-normal'] ?? null,
    $themen['theme-betreuung-hell']['colors']['border-toolbar'] ?? null,
    $themen['theme-betreuung-hell']['colors']['text-toolbar-header-on-background-pdf'] ?? null,
    $themen['theme-betreuung-dunkel']['colors']['background-normal'] ?? null,
], ['light', 'dark', '#0071e3', '#1d1d1f', '#d2d2d7', '#1d1d1f', '#1d1d1f']);

$t->ende();
fertig();
