/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Spaltenfilter in allen Hauptlisten (betreuung:spaltenfilter): hängt sich an das Rendern der Listenansicht von EspoCRM,
 * damit jede Liste – auch die mit eigener Ansicht – die Filterzeile bekommt. Beim Start geladen (metadata app/client).
 */
(function () {
    Espo.loader.require(['views/record/list', 'betreuung:spaltenfilter', 'betreuung:spaltenfilter-bedingung'], (Liste, Filter, B) => {
        const Klasse = Liste.default || Liste;
        const bisher = Klasse.prototype.afterRender;
        const bisherDaten = Klasse.prototype.data;

        // Ohne Treffer zeichnet EspoCRM statt der Tabelle nur „Keine Daten“ – mit der Tabelle verschwände die Filterzeile.
        // Bei aktiven Spaltenfiltern bleibt die Tabelle (Kopf und Filterzeile) darum stehen.
        Klasse.prototype.data = function () {
            const d = bisherDaten.apply(this, arguments);

            if (d && !d.collectionLength && this.collection && B.aktiv(this.collection.btSpaltenfilter)) {
                d.collectionLength = -1;
            }

            return d;
        };

        Klasse.prototype.afterRender = function () {
            const r = bisher.apply(this, arguments);

            try {
                Filter.einrichten(this);
            } catch (e) {
                console.error('Spaltenfilter', e);
            }

            return r;
        };
    });
})();
