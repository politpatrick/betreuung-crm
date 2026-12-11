/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seite „Organisation“ (Plan 33): Registrierung, Meldepflichten, Vergütungsabrechnungen, Auswertung, Vertretung als
 * Reiter (clientDefs.BetreuungOrganisation.reiter). Ein Reiter ist eine eigene Ansicht (view) oder die gewohnte
 * EspoCRM-Liste seines Objekts (liste). Angezeigt werden nur Reiter, deren Bereich der Benutzer lesen darf; der gewählte
 * Reiter bleibt in der Sitzung erhalten und steht in der Adresse.
 */
define('betreuung:views/organisation', ['view', 'betreuung:seitenkopf'], function (View, Seitenkopf) {

    const SCHLUESSEL = 'betreuungOrganisationReiter';

    return class extends View {

        templateContent = `
            {{{kopf}}}
            <div class="btn-group bt-segment bt-org-reiter" style="margin-bottom: 14px"></div>
            <div class="bt-org-inhalt"></div>
            <style>.bt-org-inhalt > .page-header, .bt-org-inhalt .search-container { display: none; }</style>`

        data() {
            return {kopf: Seitenkopf.html(this, 'BetreuungOrganisation', 'Organisation')};
        }

        setup() {
            this.reiter = (this.getMetadata().get(['clientDefs', 'BetreuungOrganisation', 'reiter']) || [])
                .filter(r => this.getAcl().checkScope(r.scope));
            let gemerkt = null;

            try {
                gemerkt = sessionStorage.getItem(SCHLUESSEL);
            } catch (e) {}

            const wunsch = this.options.reiter || gemerkt;

            this.aktuell = this.reiter.some(r => r.name === wunsch) ? wunsch : (this.reiter[0] || {}).name;
        }

        afterRender() {
            const $leiste = this.$el.find('.bt-org-reiter');

            $leiste.html(this.reiter.map(r => `<button type="button" class="btn btn-text" data-reiter="${r.name}"></button>`).join(''));
            $leiste.find('button').each((i, el) => $(el).text(this.reiter[i].label));
            $leiste.on('click', 'button', e => this.zeige(e.currentTarget.dataset.reiter));
            this.aktuell && this.zeige(this.aktuell);
        }

        zeige(name) {
            const r = this.reiter.find(x => x.name === name);

            this.aktuell = name;
            this.$el.find('.bt-org-reiter button').removeClass('active').filter(`[data-reiter="${name}"]`).addClass('active');
            this.getRouter().navigate(`#BetreuungOrganisation/index/reiter=${name}`, {trigger: false});

            try {
                sessionStorage.setItem(SCHLUESSEL, name);
            } catch (e) {}

            this.clearView('inhalt');

            if (!r.liste) {
                this.createView('inhalt', r.view, {selector: '.bt-org-inhalt', eingebettet: true}, v => v.render());

                return;
            }

            this.getCollectionFactory().create(r.scope).then(collection => {
                if (this.aktuell !== name) {
                    return;
                }

                collection.maxSize = this.getConfig().get('recordsPerPage') || 20;
                this.createView('inhalt', 'views/list', {scope: r.scope, collection: collection, selector: '.bt-org-inhalt', params: {}},
                    v => v.render());
            });
        }
    };
});
