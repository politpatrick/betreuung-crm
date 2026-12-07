/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Akte“ an der Aufgabe: der heutige Stand der zugehörigen Stammblatt-Zeile mit „Neuer Stand“, um Daten direkt
 * aus der Aufgabe in die Akte zu übernehmen; Verweis auf die Person. Das Ergebnis der Aufgabe wird beim Erledigen ohnehin
 * neuer Stand (Feld „Ergebnis ins Stammblatt übernehmen“).
 */
define('betreuung:views/task/panels/akte', ['views/record/panels/bottom', 'helpers/record-modal'], function (BottomPanel, RecordModal) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';

    return class extends BottomPanel {

        templateContent = `<div class="bt-aakte"><span class="text-muted">Lade …</span></div>`

        afterRender() {
            this.$el.find('.bt-aakte').on('click', '[data-neu-stand]', () => this.neuerStand());
            this.listenTo(this.model, 'sync', () => this.laden());
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        laden() {
            const person = this.model.get('betreuterId');
            const bereich = this.model.get('stammblattBereich');
            const merkmal = this.model.get('stammblattMerkmal');
            const $box = this.$el.find('.bt-aakte');
            const link = person ? `<a href="#Betreuter/view/${esc(person)}"><span class="fas fa-user fa-sm"></span>
                ${esc(this.model.get('betreuterName'))}</a>` : '';

            if (!person || !bereich || !merkmal) {
                $box.html(link ? `${link}<div class="text-muted small">Keine Stammblatt-Zeile zugeordnet – im Feld „Stammblatt-Zeile“
                    eintragen, dann lässt sich der Stand hier fortschreiben.</div>` : '<span class="text-muted">Keine betreute Person.</span>');

                return;
            }

            Espo.Ajax.getRequest(`Betreuung/person/${person}/merkmale`, {bereich: bereich}).then(r => {
                this.zeile = r.zeilen.find(z => z.merkmal === merkmal) || {merkmal: merkmal, id: null};
                const z = this.zeile;

                $box.html(`<div>${link} · <strong>${esc(merkmal)}</strong></div>
                    <div style="margin: 6px 0">${z.id ? `${esc(z.istStand) || '<span class="text-muted">ohne Ist-Stand</span>'}
                        <span class="text-muted small">${z.seit ? 'seit ' + datum(z.seit) : ''}</span>` : '<span class="text-muted">noch nicht erfasst</span>'}</div>
                    ${this.getAcl().check('BetreuungMerkmal', 'create') ? `<button type="button" class="btn btn-default btn-sm" data-neu-stand>
                        <span class="fas fa-forward fa-sm"></span> ${z.id ? 'Neuer Stand' : 'Stand erfassen'}</button>` : ''}`);
            });
        }

        async neuerStand() {
            const z = this.zeile;
            const attribute = {betreuterId: this.model.get('betreuterId'), betreuterName: this.model.get('betreuterName'),
                bereich: this.model.get('stammblattBereich'), merkmal: z.merkmal, gueltigAb: new Date().toISOString().slice(0, 10),
                istStand: this.model.get('ergebnis') || z.istStand || ''};

            if (z.id) {
                ['ressourcen', 'wunsch', 'ziel', 'quelle', 'status'].forEach(f => attribute[f] = z[f]);
                Object.assign(attribute, {vorgaengerId: z.id, vorgaengerName: z.merkmal});
            }

            await new RecordModal().showCreate(this, {entityType: 'BetreuungMerkmal', attributes: attribute, afterSave: () => this.laden()});
        }
    };
});
