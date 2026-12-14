/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Verteilung der „…“-Einträge einer Detailansicht (clientDefs.<Bereich>.aktionen): Gruppen nach Zweck oben,
 * Panel-Aktionen im Kopf ihres Panels. Berücksichtigt nur sichtbare Einträge (Rechte, Sichtbarkeitsregeln);
 * eine Gruppe mit einem einzigen Eintrag wird ein einfacher Knopf. Ohne Abhängigkeiten (tests/js/aktionsleiste-test.cjs).
 */
define('betreuung:aktionsleiste-plan', [], function () {
    return {
        /**
         * @param {?{gruppen?: {label: string, icon?: string, namen: string[]}[], panels?: {name: string, panel: string, label: string, icon?: string}[]}} konfig
         * @param {string[]} sichtbar Namen der sichtbaren Einträge im „…“-Menü
         */
        plan(konfig, sichtbar) {
            const da = new Set(sichtbar || []);
            const gruppen = ((konfig || {}).gruppen || [])
                .map(g => ({...g, namen: g.namen.filter(n => da.has(n))}))
                .filter(g => g.namen.length)
                .map(g => ({...g, einzeln: g.namen.length === 1}));
            const panels = ((konfig || {}).panels || []).filter(p => da.has(p.name));

            return {gruppen, panels, verschoben: [...gruppen.flatMap(g => g.namen), ...panels.map(p => p.name)]};
        },
    };
});
