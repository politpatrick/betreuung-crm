/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seite „Verzeichnis“ (Wunsch des Nutzers, 14.12.2026): die Listen von Vorgängen, Aufgaben, Kontakten, Dokumenten,
 * Institutionen und Personen auf einer Seite mit Reitern (betreuung:views/reiter-seite). Die einzelnen Listenadressen
 * (#Case …) führen hierher (lib/verzeichnis-start.js). Die Suche jeder Liste kann auch im Volltext suchen (Wunsch 15.12.2026).
 */
define('betreuung:views/verzeichnis', ['betreuung:views/reiter-seite'], function (ReiterSeite) {

    return class extends ReiterSeite {

        seite = 'BetreuungVerzeichnis'
        titel = 'Verzeichnis'
        volltext = true
    };
});
