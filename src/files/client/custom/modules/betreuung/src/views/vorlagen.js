/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seite „Vorlagen“: je Reiter die gewohnte EspoCRM-Liste einer Vorlagenart (Suche, Anlegen, Öffnen). Reiter stehen in
 * clientDefs.BetreuungVorlagen.reiter; angezeigt werden nur die, die der Benutzer lesen darf. Der gewählte Reiter bleibt
 * in der Sitzung erhalten.
 */
define('betreuung:views/vorlagen', ['view', 'betreuung:seitenkopf'], function (View, Seitenkopf) {

    const SCHLUESSEL = 'betreuungVorlagenReiter';

    return class extends View {

        templateContent = `
            {{{kopf}}}
            <div class="btn-group bt-segment bt-vorlagen-reiter" style="margin-bottom: 14px"></div>
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 10px">
                <button type="button" class="btn btn-default hidden" data-name="anlegen"><span class="fas fa-plus fa-sm"></span>
                    <span class="bt-anlegen-text"></span></button>
                <span class="text-muted bt-vorlagen-text"></span></div>
            <div class="bt-vorlagen-liste"></div>
            <style>.bt-vorlagen-liste .page-header, .bt-vorlagen-liste .search-container { display: none; }</style>`

        data() {
            return {kopf: Seitenkopf.html(this, 'BetreuungVorlagen', 'Vorlagen', {knoepfe: `<button type="button" class="btn btn-default"
                data-name="platzhalter" title="Alle Platzhalter mit den Werten einer Beispielperson"><span class="fas fa-code fa-sm"></span>
                <span>Platzhalter</span></button>`})};
        }

        setup() {
            this.reiter = (this.getMetadata().get(['clientDefs', 'BetreuungVorlagen', 'reiter']) || [])
                .filter(r => this.getAcl().checkScope(r.scope));
            let gemerkt = null;

            try {
                gemerkt = sessionStorage.getItem(SCHLUESSEL);
            } catch (e) {}

            const wunsch = this.options.reiter || gemerkt;

            this.aktuell = this.reiter.some(r => r.scope === wunsch) ? wunsch : (this.reiter[0] || {}).scope;
        }

        afterRender() {
            const $leiste = this.$el.find('.bt-vorlagen-reiter');

            this.$el.find('[data-name="platzhalter"]').on('click', () => this.platzhalter());

            $leiste.html(this.reiter.map(r => `<button type="button" class="btn btn-text" data-scope="${r.scope}"></button>`).join(''));
            $leiste.find('button').each((i, el) => {
                $(el).text(this.translate(this.reiter[i].scope, 'scopeNamesPlural'));
            });
            $leiste.on('click', 'button', e => this.zeige(e.currentTarget.dataset.scope));
            this.$el.find('[data-name="anlegen"]').on('click', () => this.getRouter().navigate(`#${this.aktuell}/create`, {trigger: true}));
            this.aktuell && this.zeige(this.aktuell);
        }

        zeige(scope) {
            const r = this.reiter.find(x => x.scope === scope);

            this.aktuell = scope;
            this.$el.find('.bt-vorlagen-reiter button').removeClass('active').filter(`[data-scope="${scope}"]`).addClass('active');
            this.$el.find('.bt-vorlagen-text').text(r.text || '');
            this.$el.find('[data-name="anlegen"]').toggleClass('hidden', !this.getAcl().check(scope, 'create'));
            this.$el.find('.bt-anlegen-text').text(this.translate('Create ' + scope, 'labels', scope));

            try {
                sessionStorage.setItem(SCHLUESSEL, scope);
            } catch (e) {}

            this.getCollectionFactory().create(scope).then(collection => {
                if (this.aktuell !== scope) {
                    return;
                }

                collection.maxSize = this.getConfig().get('recordsPerPage') || 20;
                this.createView('liste', 'views/list', {
                    scope: scope,
                    collection: collection,
                    selector: '.bt-vorlagen-liste',
                    params: {},
                }, v => v.render());
            });
        }

        /** Beispielperson wählen, dann die Platzhalter-Übersicht mit ihren Werten. */
        platzhalter() {
            this.createView('auswahl', 'views/modals/select-records', {
                entityType: 'Betreuter',
                multiple: false,
                createButton: false,
                headerText: 'Beispielperson für die Platzhalter',
                onSelect: models => {
                    const m = models[0];

                    m && this.createView('platzhalter', 'betreuung:views/modals/platzhalter',
                        {betreuterId: m.id, name: m.get('name')}, v => v.render());
                },
            }, v => v.render());
        }
    };
});
