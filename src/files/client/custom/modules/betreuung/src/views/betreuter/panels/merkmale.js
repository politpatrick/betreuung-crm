/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Stammblatt-Merkmale“ eines Bereichs (clientDefs: bereich): alle Katalogzeilen mit Ist-Stand, Ressourcen,
 * Wunsch, Ziel/Maßnahme, Quelle und Status; unerfasste Zeilen blass. Klick auf eine Zeile erfasst bzw. bearbeitet sie,
 * „+ eigenes Merkmal“ legt eine Zeile außerhalb des Katalogs an. Zeilen mit Rollen (z. B. Hausarzt, Vermieter) zeigen die
 * Beteiligten der Person in diesen Rollen („Rolle (Zusatz): Name“); „+“ in der Zeile verknüpft weitere.
 */
define('betreuung:views/betreuter/panels/merkmale', ['views/record/panels/bottom', 'helpers/record-modal'],
    function (BottomPanel, RecordModal) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const zeichen = {'bestätigt': '✓', 'offen': '?', 'nicht erforderlich': '–'};
    const text = s => esc(s).replace(/\n/g, '<br>');

    return class extends BottomPanel {

        templateContent = `
            <div class="bt-merk"><span class="text-muted">Lade …</span></div>
            <style>.bt-merk table { margin-bottom: 4px; table-layout: fixed; } .bt-merk td, .bt-merk th { vertical-align: top; }
                .bt-merk tr[data-zeile] { cursor: pointer; } .bt-merk tr.bt-leer td:not(:first-child) { opacity: .5; }
                .bt-merk tr.bt-leer td:first-child { opacity: .75; }
                .bt-merk tr.bt-leer td:first-child .bt-bet-zeile { opacity: 1; } .bt-merk .bt-qs { white-space: nowrap; }</style>`

        setup() {
            super.setup();
            this.bereich = this.defs.bereich;
            this.darf = this.getAcl().check('BetreuungMerkmal', 'create');
            this.listenTo(this.model, 'bt-beteiligte', () => this.isRendered() && this.laden());
            this.buttonList = this.darf ? [
                {action: 'eigenes', title: 'Eigenes Merkmal', iconHtml: '<span class="fas fa-plus"></span>'},
            ] : [];
        }

        afterRender() {
            this.$el.find('.bt-merk').on('click', 'tr[data-zeile]', e => {
                const $ziel = $(e.target);

                if ($ziel.closest('a').length) {
                    return;
                }

                const z = this.zeilen[e.currentTarget.dataset.zeile];

                $ziel.closest('[data-beteiligt]').length ? this.beteiligte(z) : this.oeffne(z);
            });
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        actionEigenes() {
            this.oeffne({id: null, merkmal: ''});
        }

        async oeffne(z) {
            const helfer = new RecordModal();

            if (z.id) {
                await helfer.showDetail(this, {entityType: 'BetreuungMerkmal', id: z.id, afterSave: () => this.laden(),
                    afterDestroy: () => this.laden()});

                return;
            }

            if (!this.darf) {
                return;
            }

            await helfer.showCreate(this, {
                entityType: 'BetreuungMerkmal',
                attributes: {betreuterId: this.model.id, betreuterName: this.model.get('name'), bereich: this.bereich,
                    merkmal: z.merkmal},
                afterSave: () => this.laden(),
            });
        }

        beteiligte(z) {
            this.createView('beteiligung', 'betreuung:views/modals/beteiligung', {
                personId: this.model.id,
                rollen: z.rollen,
                // alle Panels mit Beteiligten (andere Bereiche, „Beteiligte“) neu laden
                nachSpeichern: () => this.model.trigger('bt-beteiligte'),
            }, v => v.render());
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/merkmale`, {bereich: this.bereich})
                .then(r => this.zeige(r.zeilen))
                .catch(() => this.$el.find('.bt-merk').html('<span class="text-danger">Merkmale konnten nicht geladen werden.</span>'));
        }

        zeige(zeilen) {
            this.zeilen = zeilen;
            const bearbeiten = this.getAcl().checkModel(this.model, 'edit');
            const beteiligte = z => (z.beteiligte.length || z.rollen.length) ? `<div class="bt-bet-zeile small" style="margin-top: 4px">
                ${z.beteiligte.map(b => `<div><a href="#${b.typ}/view/${esc(b.id)}">${esc(b.anzeige)}</a></div>`).join('')}
                ${z.rollen.length && bearbeiten ? `<button type="button" class="btn btn-link btn-xs" data-beteiligt
                    style="padding: 0" title="${esc(z.rollen.join(', '))} verknüpfen"><span class="fas fa-plus fa-sm"></span>
                    ${esc(z.rollen[0])}${z.rollen.length > 1 ? ' …' : ''}</button>` : ''}</div>` : '';
            const erfasst = zeilen.filter(z => z.id).length;

            this.$el.find('.bt-merk').html(`<table class="table table-condensed table-hover">
                <colgroup><col style="width: 19%"><col><col><col><col><col style="width: 9%"></colgroup>
                <thead><tr><th>Merkmal</th><th>Ist-Stand</th><th>Ressourcen / Selbstständigkeit</th><th>Wunsch der Person</th>
                    <th>Ziel / Maßnahme</th><th>Quelle · Status</th></tr></thead>
                <tbody>${zeilen.map((z, i) => `<tr data-zeile="${i}" class="${z.id ? '' : 'bt-leer'}"
                    title="${z.id ? 'Öffnen' : (this.darf ? 'Erfassen' : '')}">
                    <td>${esc(z.merkmal)}${beteiligte(z)}</td><td>${text(z.istStand)}</td><td>${text(z.ressourcen)}</td><td>${text(z.wunsch)}</td>
                    <td>${text(z.ziel)}</td><td class="bt-qs">${esc(z.quelle.join(', '))}${z.status ? ' · ' + esc(zeichen[z.status] || z.status) : ''}</td>
                </tr>`).join('')}</tbody></table>
                <div class="small text-muted">${erfasst} von ${zeilen.length} erfasst · Quelle: P Person, D Dokument, Dr Dritte,
                    B eigene Beobachtung · Status: ✓ bestätigt, ? offen, – nicht erforderlich</div>`);
        }
    };
});
