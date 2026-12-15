/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Dokument in ONLYOFFICE öffnen (#BetreuungEditor/edit/<Dokument-ID>). In der Mac-App als eigener Tab, damit die Akte
 * daneben offen bleibt (Wunsch des Nutzers, 15.12.2026; betreuung:app-reiter); im Browser wie bisher auf derselben Seite.
 */
define('betreuung:editor', ['betreuung:app-reiter'], function (AppReiter) {

    const adresse = id => `#BetreuungEditor/edit/${encodeURIComponent(id)}`;

    return {
        adresse,

        oeffnen(router, id) {
            AppReiter.oeffnen(adresse(id)) || router.navigate(adresse(id), {trigger: true});
        },
    };
});
