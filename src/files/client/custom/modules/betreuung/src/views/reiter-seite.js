/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seite mit Reitern (Verzeichnis, Organisation): Seitenkopf, darunter die Reiter aus clientDefs.<Seite>.reiter und der
 * Inhalt des gewählten Reiters. Ein Reiter mit „view“ zeigt diese Ansicht, sonst die vollständige Listenansicht seines
 * Bereichs (mit volltext = true samt Umschalter „Spalten | Volltext“ an der Suche) in der Reihenfolge Suchfelder, Knöpfe, Liste; deren
 * Überschrift entfällt, die nennt der Reiter. Nur Reiter, deren Bereich der Benutzer lesen darf; der gewählte bleibt in
 * der Sitzung und steht in der Adresse (#<Seite>/index/reiter=<name>). Unterklassen setzen seite und titel.
 */
define('betreuung:views/reiter-seite', ['view', 'betreuung:seitenkopf', 'betreuung:volltext-liste'],
    function (View, Seitenkopf, VolltextListe) {

    return class extends View {

        /** Bereich der Seite (clientDefs.<seite>.reiter) und Titel im Seitenkopf */
        seite = ''
        titel = ''
        /** Umschalter „Spalten | Volltext“ an der Suche der Listen (betreuung:volltext-liste) */
        volltext = false

        templateContent = `
            {{{kopf}}}
            <div class="btn-group bt-segment bt-rs-reiter" role="tablist"></div>
            <div class="bt-rs-inhalt"></div>`

        data() {
            return {kopf: Seitenkopf.html(this, this.seite, this.titel)};
        }

        setup() {
            this.reiter = (this.getMetadata().get(['clientDefs', this.seite, 'reiter']) || [])
                .filter(r => this.getAcl().checkScope(r.scope));
            let gemerkt = null;

            try {
                gemerkt = sessionStorage.getItem(this.schluessel());
            } catch (e) {}

            const wunsch = this.options.reiter || gemerkt;

            this.aktuell = this.reiter.some(r => r.name === wunsch) ? wunsch : (this.reiter[0] || {}).name;
        }

        schluessel() {
            return 'betreuungReiterSeite.' + this.seite;
        }

        afterRender() {
            const $leiste = this.$el.find('.bt-rs-reiter').attr('aria-label', this.titel);

            $leiste.html(this.reiter.map(r => `<button type="button" class="btn btn-text" role="tab" data-reiter="${r.name}"></button>`)
                .join(''));
            $leiste.find('button').each((i, el) => $(el).text(this.reiter[i].label));
            $leiste.on('click', 'button', e => this.zeige(e.currentTarget.dataset.reiter));
            this.aktuell && this.zeige(this.aktuell);
        }

        zeige(name) {
            const r = this.reiter.find(x => x.name === name);

            this.aktuell = name;
            this.$el.find('.bt-rs-reiter button').removeClass('active').attr('aria-selected', 'false')
                .filter(`[data-reiter="${name}"]`).addClass('active').attr('aria-selected', 'true');
            this.getRouter().navigate(`#${this.seite}/index/reiter=${name}`, {trigger: false});

            try {
                sessionStorage.setItem(this.schluessel(), name);
            } catch (e) {}

            this.clearView('inhalt');

            if (r.view) {
                this.createView('inhalt', r.view, {selector: '.bt-rs-inhalt', eingebettet: true}, v => v.render());

                return;
            }

            this.getCollectionFactory().create(r.scope).then(collection => {
                if (this.aktuell !== name) {
                    return;
                }

                collection.maxSize = this.getConfig().get('recordsPerPage') || 20;

                const ansicht = this.getMetadata().get(['clientDefs', r.scope, 'views', 'list']) || 'views/list';

                this.createView('inhalt', ansicht, {scope: r.scope, collection: collection, selector: '.bt-rs-inhalt', params: {}},
                    async v => {
                        // Die Liste hängt ihren Kopf fest an „#main > .page-header“ – hier wäre das der Kopf dieser Seite, und
                        // die Knöpfe (Anlegen, Datei hochladen …) fänden keinen Platz. Darum den Kopf in der Liste anlegen.
                        await v.createView('header', v.headerView, {collection: v.collection, scope: v.scope, isXsSingleRow: true,
                            fullSelector: '.bt-rs-inhalt > .page-header'});
                        await v.render();
                        this.volltext && VolltextListe.einrichten(v);
                    });
            });
        }
    };
});
