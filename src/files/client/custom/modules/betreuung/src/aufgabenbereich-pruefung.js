/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Welcher Aufgabenbereich muss für eine Genehmigung angeordnet sein? Unterbringung und freiheitsentziehende Maßnahmen
 * darf der Betreuer nur entscheiden, wenn das Gericht sie ausdrücklich als Aufgabenbereich angeordnet hat (§ 1815
 * Abs. 2 Nr. 1 und 2 BGB); ärztliche Maßnahmen setzen die Gesundheitssorge voraus, Wohnungsaufgabe die
 * Wohnungsangelegenheiten, Grundstück und Erbschaft die Vermögenssorge. Werte wie entityDefs.BetreuungGenehmigung.art
 * und Betreuter.aufgabenkreise. Test: tests/js/aufgabenbereich-test.cjs
 */
define('betreuung:aufgabenbereich-pruefung', [], function () {

    const NOETIG = [
        [/§ 1831 Abs\. 1/, 'Freiheitsentziehende Unterbringung'],
        [/§ 1831 Abs\. 4/, 'Freiheitsentziehende Maßnahmen'],
        [/§ 1832|§ 1829/, 'Gesundheitssorge'],
        [/§ 1833/, 'Wohnungsangelegenheiten'],
        [/§ 1850|§ 1851/, 'Vermögenssorge'],
    ];

    return {
        /**
         * @param {?string} art Art der Genehmigung
         * @param {?string[]} aufgabenkreise der betreuten Person
         * @return {?string} der fehlende Aufgabenbereich, sonst null
         */
        fehlt(art, aufgabenkreise) {
            const eintrag = NOETIG.find(([muster]) => muster.test(String(art || '')));

            return eintrag && !(aufgabenkreise || []).includes(eintrag[1]) ? eintrag[1] : null;
        },
    };
});
