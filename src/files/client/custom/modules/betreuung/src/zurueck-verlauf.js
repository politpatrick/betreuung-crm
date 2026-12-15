/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Verlauf der Ansichten je Tab für den Knopf „Zurück“ (lib/zurueck-start.js): wichtig nur von Detailseite zu
 * Detailseite (Wunsch des Nutzers, 15.12.2026) – sonst führen Menü und Brotkrumen.
 * Führt ein Wechsel auf die vorletzte Adresse, war es ein Schritt zurück – dann entfällt der letzte Eintrag.
 * Test: tests/js/zurueck-test.cjs
 */
define('betreuung:zurueck-verlauf', [], function () {

    const MAX = 30;

    return {
        /**
         * @param {string[]} verlauf Adressen
         * @return {string[]} neuer Verlauf
         */
        weiter(verlauf, hash) {
            const liste = verlauf.slice();

            if (liste.length && liste[liste.length - 1] === hash) {
                return liste;
            }

            if (liste.length > 1 && liste[liste.length - 2] === hash) {
                liste.pop();

                return liste;
            }

            liste.push(hash);

            return liste.slice(-MAX);
        },

        /** War die Ansicht vor der aktuellen eine Detailseite (#Bereich/view/…)? */
        vorigeIstDetail(verlauf) {
            return verlauf.length > 1 && /^#[A-Za-z]+\/view\//.test(verlauf[verlauf.length - 2]);
        },
    };
});
