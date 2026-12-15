/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seite „Organisation“ (Plan 33): Büro-Organisation mit Reitern wie das Verzeichnis (betreuung:views/reiter-seite) –
 * Registrierung, Meldepflichten und Auswertung als eigene Ansichten, Vergütungsabrechnungen und Vertretungen als Listen
 * mit Suchfeldern und Knöpfen (z. B. „Vertretung anlegen“).
 */
define('betreuung:views/organisation', ['betreuung:views/reiter-seite'], function (ReiterSeite) {

    return class extends ReiterSeite {

        seite = 'BetreuungOrganisation'
        titel = 'Organisation'
    };
});
