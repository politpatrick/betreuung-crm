/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Funktionen aus dem „…“-Menü sichtbar einbinden (betreuung:aktionsleiste): hängt sich an das Rendern der
 * Detailansicht von EspoCRM, damit jede Detailansicht – auch die mit eigener Ansicht – die Verteilung bekommt.
 * Beim Start geladen (metadata app/client).
 */
(function () {
    Espo.loader.require(['views/record/detail', 'betreuung:aktionsleiste'], (Detail, Leiste) => {
        const Klasse = Detail.default || Detail;
        const bisher = Klasse.prototype.afterRender;

        Klasse.prototype.afterRender = function () {
            const r = bisher.apply(this, arguments);

            try {
                Leiste.einrichten(this);
            } catch (e) {
                console.error('Aktionsleiste', e);
            }

            return r;
        };
    });
})();
