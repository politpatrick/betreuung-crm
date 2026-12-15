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
                return JSON.parse(sessionStorage.getItem(SCHLUESSEL) || 'null');
            } catch (e) {
                return null;
            }
        };
        const schreiben = v => {
            try {
                sessionStorage.setItem(SCHLUESSEL, JSON.stringify(v));
            } catch (e) {}
        };
        // Position im Browserverlauf am Eintrag selbst merken; ein neuer Eintrag hat noch keine
        const merken = () => {
            const zustand = history.state && typeof history.state === 'object' ? history.state : {};
            const stand = Verlauf.weiter(lesen(), location.hash || '#', zustand.btPosition ?? null);

            if (zustand.btPosition !== stand.pos) {
                history.replaceState({...zustand, btPosition: stand.pos}, '');
            }

            schreiben(stand);
        };

        merken();
        window.addEventListener('hashchange', merken);

        const Klasse = Detail.default || Detail;
        const bisher = Klasse.prototype.afterRender;

        Klasse.prototype.afterRender = function () {
            const r = bisher.apply(this, arguments);

            try {
                // Kommt der Datensatz schon aus der Liste mit, zeichnet EspoCRM vor unserem hashchange (Fehler
                // 15.12.2026: zweites Dokument ohne Knopf) – daher hier zuerst den Verlauf nachziehen
                merken();

                const $knoepfe = this.$el.find('.detail-button-container.record-buttons .sub-container').first();

                if (Verlauf.vorigeIstDetail(lesen() || {verlauf: [], pos: 0}) && this.getMetadata().get(['clientDefs', this.scope, 'betreuungZurueck'])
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
