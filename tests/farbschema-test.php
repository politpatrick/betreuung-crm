<?php
/*
 * Tests: festes Farbschema je Bereich (Wunsch des Nutzers) – jeder Menüpunkt und jedes Objekt der Erweiterung hat eine
 * Farbe aus Apples Systemfarben, gleiche Aspekte haben gleiche Farben (Institutionen gelb, Kontakte hellblau,
 * Posteingang rot …), und die Panels der Startseite nutzen Symbol und Farbe ihres Bereichs.
 * Ohne Datenbank. Aufruf: php tests/farbschema-test.php
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
require __DIR__ . '/lib/espo-test.php';

$t = EspoTest::start();
$md = (new ReflectionProperty($t, 'app'))->getValue($t)->getContainer()->get('metadata');
$farbe = fn (string $scope) => strtoupper((string) $md->get(['clientDefs', $scope, 'color']));

$palette = ['#FF3B30', '#FF9500', '#FFCC00', '#34C759', '#00C7BE', '#5AC8FA', '#32ADE6', '#007AFF', '#5856D6', '#AF52DE', '#FF2D55',
    '#A2845E', '#8E8E93'];
$tabs = array_filter((array) $md->get(['app', 'betreuungMenue', 'tabs']) ?: ['BetreuungPosteingang', 'Betreuter', 'BetreuungUnterwegs',
    'BetreuungVerzeichnis', 'BetreuungOrganisation', 'Calendar', 'Email', 'BetreuungVorlagen']);
$ohne = array_values(array_filter($tabs, fn ($s) => !in_array($farbe($s), $palette, true)));
check('jeder Menüpunkt hat eine Farbe aus der Palette', $ohne, []);

check('Vorgaben des Nutzers: Institutionen gelb, Kontakte hellblau, Posteingang rot', [$farbe('Account'), $farbe('Contact'),
    $farbe('BetreuungPosteingang')], ['#FFCC00', '#5AC8FA', '#FF3B30']);
check('gleiche Aspekte, gleiche Farbe', [
    $farbe('Meeting') === $farbe('Calendar') && $farbe('Calendar') === $farbe('Call'),
    $farbe('BetreuungAbrechnung') === $farbe('BetreuungVermoegen') && $farbe('BetreuungVermoegen') === $farbe('BetreuungBuchung')
        && $farbe('BetreuungBuchung') === $farbe('BetreuungZahlung'),
    $farbe('Case') === $farbe('BetreuungGenehmigung'),
    $farbe('BetreuungOrganisation') === $farbe('BetreuungVertretung') && $farbe('BetreuungVertretung') === $farbe('BetreuungRegistrierung'),
    // Sammelseiten mit Reitern: neutrales Grau (die Bereiche darin behalten ihre Farben)
    $farbe('BetreuungVerzeichnis') === $farbe('BetreuungOrganisation'),
], [true, true, true, true, true]);
check('verschiedene Aspekte, verschiedene Farben', count(array_unique(array_map($farbe, ['BetreuungPosteingang', 'Betreuter',
    'BetreuungUnterwegs', 'Case', 'Task', 'Meeting', 'Email', 'Account', 'Contact', 'Document', 'BetreuungVorlagen', 'BetreuungAbrechnung',
    'BetreuungOrganisation']))), 13);

$bereich = array_map(fn ($n) => $md->get(['dashlets', $n, 'bereich']), ['BetreuungUeberfaellig', 'BetreuungBald', 'BetreuungTermine',
    'BetreuungBerichte', 'BetreuungOhneKontakt', 'BetreuungEmails']);
check('Panels der Startseite gehören zu einem Bereich mit Farbe', array_map(fn ($s) => $s && in_array($farbe($s), $palette, true), $bereich),
    array_fill(0, 6, true));

$t->ende();
fertig();
