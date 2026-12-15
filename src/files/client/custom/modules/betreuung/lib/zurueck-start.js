/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Zurück“ auf den Detailseiten (Wunsch des Nutzers, 14./15.12.2026; Bereiche mit clientDefs.<Bereich>.
 * betreuungZurueck): nur wenn die vorige Ansicht eine Detailseite war (betreuung:zurueck-verlauf), als eigener Knopf
 * links neben „Bearbeiten“. Der Klick geht im Browserverlauf zurück (Scrollposition bleibt). Nicht in Dialogen.
 * Beim Start geladen (metadata app/client).
 */
(function () {
    Espo.loader.require(['views/record/detail', 'betreuung:zurueck-verlauf'], (Detail, Verlauf) => {
        const SCHLUESSEL = 'betreuungZurueck';
        const lesen = () => {
            try {
                return JSON.parse(sessionStorage.getItem(SCHLUESSEL) || '[]');
            } catch (e) {
                return [];
            }
        };
        const schreiben = v => {
            try {
                sessionStorage.setItem(SCHLUESSEL, JSON.stringify(v));
            } catch (e) {}
        };
        const merken = () => schreiben(Verlauf.weiter(lesen(), location.hash || '#'));

        merken();
        window.addEventListener('hashchange', merken);

        const Klasse = Detail.default || Detail;
        const bisher = Klasse.prototype.afterRender;

        Klasse.prototype.afterRender = function () {
            const r = bisher.apply(this, arguments);

            try {
                const $knoepfe = this.$el.find('.detail-button-container.record-buttons .sub-container').first();

                if (Verlauf.vorigeIstDetail(lesen()) && this.getMetadata().get(['clientDefs', this.scope, 'betreuungZurueck'])
                    && !this.$el.closest('.modal').length && $knoepfe.length && !$knoepfe.find('.bt-zurueck').length) {
                    $knoepfe.prepend(`<div class="btn-group bt-zurueck-gruppe"><button type="button" class="btn btn-default bt-zurueck"
                        title="Zurück zur vorigen Detailseite"><span class="fas fa-chevron-left" aria-hidden="true"></span> Zurück</button></div>`);
                    $knoepfe.find('.bt-zurueck').on('click', () => history.back());
                }
            } catch (e) {
                console.error('Zurück', e);
            }

            return r;
        };
    });
})();
