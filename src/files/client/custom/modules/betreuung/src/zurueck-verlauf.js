/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Verlauf der Ansichten je Tab für den Knopf „Zurück“ (lib/zurueck-start.js): wichtig nur von Detailseite zu
 * Detailseite (Wunsch des Nutzers, 15.12.2026) – sonst führen Menü und Brotkrumen.
 * Jede Adresse steht an ihrer Position im Browserverlauf (history.state, gesetzt in lib/zurueck-start.js): Schritte
 * zurück/vor im Browser bringen ihre Position mit, ein Link legt einen neuen Eintrag hinter der aktuellen Position an –
 * auch wenn er zur vorigen Seite führt (Fehler 15.12.2026: der Knopf fehlte nach Person → Vorgang → Person).
 * Test: tests/js/zurueck-test.cjs
 */
define('betreuung:zurueck-verlauf', [], function () {

    return {
        /**
         * @param {?{verlauf: string[], pos: number}} stand bisher (aus sessionStorage, kann fehlen oder kaputt sein)
         * @param {string} hash neue Adresse
         * @param {?number} index Position aus history.state; null bei einem neuen Eintrag
         * @return {{verlauf: string[], pos: number}}
         */
        weiter(stand, hash, index) {
            const gueltig = stand && Array.isArray(stand.verlauf) && Number.isInteger(stand.pos);
            const verlauf = gueltig ? stand.verlauf.slice() : [];

            if (Number.isInteger(index) && index >= 0) {
                verlauf[index] = hash;

                return {verlauf: Array.from(verlauf, h => h ?? ''), pos: index};
            }

            const pos = gueltig ? stand.pos + 1 : 0;

            return {verlauf: verlauf.slice(0, pos).concat(hash), pos};
        },

        /** War die Ansicht vor der aktuellen eine Detailseite (#Bereich/view/…)? */
        vorigeIstDetail(stand) {
            return stand.pos > 0 && /^#[A-Za-z]+\/view\//.test(stand.verlauf[stand.pos - 1] || '');
        },
    };
});
