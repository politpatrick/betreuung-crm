/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Vermögen“ an der betreuten Person: Konten, Vermögenswerte und Verbindlichkeiten mit dem letzten Stand bis zum
 * Stichtag, Summen und Reinvermögen. Je Posten „Stand erfassen“; Posten ohne Stand sind markiert.
 */
define('betreuung:views/betreuter/panels/vermoegen', ['views/record/panels/bottom', 'helpers/record-modal', 'betreuung:datum-eingabe'],
    function (BottomPanel, RecordModal, Datum) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const euro = b => Number(b || 0).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const heute = () => new Date().toLocaleDateString('sv-SE');

    return class extends BottomPanel {

        templateContent = `
            <div style="margin-bottom: 8px; display: flex; flex-wrap: wrap; align-items: center; gap: 12px">
                <button type="button" class="btn btn-default btn-sm hidden" data-name="neu">
                    <span class="fas fa-plus"></span> Vermögensposten anlegen</button>
                <label class="small" style="font-weight: normal; margin: 0">Stichtag
                    <input type="date" class="form-control input-sm" name="stichtag" style="display: inline-block; width: auto"></label>
            </div>
            <div class="bt-verm"><span class="text-muted">Lade …</span></div>
            <style>.bt-verm table { margin-bottom: 8px; } .bt-verm .bt-betrag { text-align: right; white-space: nowrap; }
                .bt-verm .bt-sub { font-size: 12px; opacity: .75; } .bt-verm td.bt-aktion { width: 1%; white-space: nowrap; }</style>`

        setup() {
            Datum.einrichten(this);
            super.setup();
            this.stichtag = heute();
            this.buttonList = [
                {action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'},
            ];
        }

        afterRender() {
            this.$el.find('[data-name="neu"]').toggleClass('hidden', !this.getAcl().check('BetreuungVermoegen', 'create'))
                .on('click', () => this.actionNeu());
            this.$el.find('[name="stichtag"]').val(this.stichtag).on('change', e => { this.stichtag = e.currentTarget.value || heute(); this.laden(); });
            this.$el.find('.bt-verm').on('click', '[data-stand]', e => this.standErfassen(e.currentTarget.dataset.stand, e.currentTarget.dataset.titel));
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        async actionNeu() {
            await new RecordModal().showCreate(this, {
                entityType: 'BetreuungVermoegen',
                attributes: {betreuterId: this.model.id, betreuterName: this.model.get('name')},
                afterSave: () => { this.laden(); this.model.trigger('bt-finanzen'); },
            });
        }

        async standErfassen(id, name) {
            await new RecordModal().showCreate(this, {
                entityType: 'BetreuungVermoegensstand',
                attributes: {postenId: id, postenName: name, stichtag: this.stichtag},
                afterSave: () => { this.laden(); this.model.trigger('bt-finanzen'); },
            });
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/vermoegen`, {stichtag: this.stichtag})
                .then(r => this.zeige(r))
                .catch(() => this.$el.find('.bt-verm').html('<span class="text-danger">Vermögen konnte nicht geladen werden.</span>'));
        }

        zeile(z) {
            const darf = this.getAcl().check('BetreuungVermoegensstand', 'create');
            const sub = [z.art, z.institut, z.nummer].filter(Boolean).map(esc).join(' · ');

            return `<tr><td><a href="#BetreuungVermoegen/view/${esc(z.id)}">${esc(z.bezeichnung)}</a>
                    ${sub ? `<div class="bt-sub">${sub}</div>` : ''}</td>
                <td class="bt-betrag">${z.betrag === null ? '<span class="label label-warning">kein Stand</span>' : euro(z.betrag) + ' €'}
                    ${z.standVom ? `<div class="bt-sub">vom ${datum(z.standVom)}</div>` : ''}</td>
                <td class="bt-aktion">${darf ? `<button type="button" class="btn btn-default btn-xs" data-stand="${esc(z.id)}"
                    data-titel="${esc(z.bezeichnung)}" title="Stand erfassen"><span class="fas fa-plus fa-sm"></span> Stand</button>` : ''}</td></tr>`;
        }

        tabelle(titel, liste, summe) {
            return `<table class="table table-condensed"><thead><tr><th>${titel}</th><th class="bt-betrag">Stand</th><th></th></tr></thead>
                <tbody>${liste.map(z => this.zeile(z)).join('') || '<tr><td colspan="3" class="text-muted">keine</td></tr>'}</tbody>
                <tfoot><tr><th>Summe</th><th class="bt-betrag">${euro(summe)} €</th><th></th></tr></tfoot></table>`;
        }

        zeige(r) {
            const hinweis = r.ohneStand ? ` <span class="text-warning small">${r.ohneStand} Posten ohne Stand zum Stichtag</span>` : '';

            this.$el.find('.bt-verm').html(this.tabelle('Vermögen', r.vermoegen, r.summeVermoegen)
                + (r.verbindlichkeiten.length ? this.tabelle('Verbindlichkeiten', r.verbindlichkeiten, r.summeVerbindlichkeiten) : '')
                + `<p><strong>Reinvermögen: ${euro(r.rein)} €</strong> <span class="text-muted small">(Stand ${datum(r.stichtag)})</span>${hinweis}</p>`);
        }
    };
});
