/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seite Dokumente mit Volltextsuche (Wunsch des Nutzers): eine zweite Suchzeile über der Liste sucht im erkannten Text
 * aller Dokumente in paperless (betreuung:volltext). Die Liste darunter bleibt unverändert (Spaltenfilter, Suche von
 * EspoCRM).
 */
define('betreuung:views/document/list', ['views/list', 'betreuung:volltext'], function (ListView, Volltext) {

    return class extends ListView {

        afterRender() {
            super.afterRender();

            if (!this.$el.find('.bt-vt').length) {
                Volltext.einbauen(this.$el.find('.list-container').first());
            }
        }
    };
});
