/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Stammdaten“ am Vorgang: was die Akte zum Thema des Vorgangs weiß – Stammblatt-Zeilen seines Standardvorgangs
 * (heutiger Stand mit Zeitraum, Nachweise; „Neuer Stand“ bzw. „Erfassen“ direkt hier), die passenden Felder der Person und die
 * Beteiligten in den zuständigen Rollen. Immer aktuell (anders als die Beschreibung, die beim Anlegen gefüllt wurde).
 */
define('betreuung:views/case/panels/stammdaten', ['views/record/panels/bottom', 'helpers/record-modal', 'betreuung:symbol'], function (BottomPanel, RecordModal, Symbole) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const text = s => esc(s).replace(/\n/g, '<br>');

    return class extends BottomPanel {

        templateContent = `<div class="bt-vsd"><span class="text-muted">Lade …</span></div>
            <style>.bt-vsd h6 { margin: 10px 0 4px; font-size: 11px; text-transform: uppercase; opacity: .6; }
                .bt-vsd .bt-sub { font-size: 12px; opacity: .75; } .bt-vsd td { vertical-align: top; }</style>`

        setup() {
            super.setup();
            this.listenTo(this.model, 'sync', () => this.isRendered() && this.laden());
        }

        afterRender() {
            this.$el.find('.bt-vsd').on('click', '[data-stand]', e => this.stand(this.daten.zeilen[e.currentTarget.dataset.stand]));
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/vorgang/${this.model.id}/stammdaten`)
                .then(r => this.zeige(r))
                .catch(() => this.$el.find('.bt-vsd').html('<span class="text-muted">Stammdaten nicht verfügbar.</span>'));
        }

        async stand(z) {
            const attribute = {betreuterId: this.model.get('betreuterId'), betreuterName: this.model.get('betreuterName'),
                bereich: z.bereich, merkmal: z.merkmal, gueltigAb: new Date().toLocaleDateString('sv-SE'),
                vorgangId: this.model.id, vorgangName: this.model.get('name')};

            if (z.id) {
                ['istStand', 'ressourcen', 'wunsch', 'quelle', 'status'].forEach(f => attribute[f] = z[f]);
                Object.assign(attribute, {vorgaengerId: z.id, vorgaengerName: z.merkmal});
            }

            await new RecordModal().showCreate(this, {entityType: 'BetreuungMerkmal', attributes: attribute, afterSave: () => this.laden()});
        }

        zeige(r) {
            this.daten = r;
            const $box = this.$el.find('.bt-vsd');
            const person = this.model.get('betreuterId');

            if (!r.standardvorgang) {
                $box.html(`<span class="text-muted">Diesem Vorgang ist kein Standardvorgang zugeordnet. Im Feld „Standardvorgang“
                    das Thema wählen – dann stehen hier die zugehörigen Stammdaten der Person.</span>`);

                return;
            }

            const darf = this.getAcl().check('BetreuungMerkmal', 'create');
            const abschnitte = z => [['istStand', 'Ist-Stand'], ['ressourcen', 'Ressourcen / Selbstständigkeit'], ['wunsch', 'Wunsch der Person'],
                ['ziel', 'Ziele']].filter(([f]) => (z[f] || '').trim()).map(([f, titel]) => `<div style="margin-bottom: 4px">
                    <div class="bt-sub" style="text-transform: uppercase; font-size: 11px">${titel}</div>${text(z[f])}</div>`).join('')
                || '<span class="text-muted">noch keine Einschätzung</span>';
            // Zeitraum wie im Verlauf: „01.01.2026 – offen“ bzw. „… – 31.12.2026“
            const zeitraum = z => z.seit || z.bis ? `<div class="bt-sub">${z.seit ? datum(z.seit) : '…'} – ${z.bis ? datum(z.bis) : 'offen'}</div>` : '';
            const zeilen = r.zeilen.length ? `<table class="table table-condensed"><thead><tr><th style="width: 30%">Stammblatt</th>
                    <th>Ist-Stand · Ressourcen · Wunsch · Ziel</th><th></th></tr></thead><tbody>${r.zeilen.map((z, i) => `<tr>
                    <td>${esc(z.merkmal)}<div class="bt-sub">${esc(z.bereichLabel)}</div></td>
                    <td>${z.id ? abschnitte(z) : '<span class="text-muted">noch nicht erfasst</span>'}
                        ${zeitraum(z)}
                        ${z.nachweise.map(d => `<div class="bt-sub"><a href="#Document/view/${esc(d.id)}"><span class="fas fa-paperclip fa-sm"></span>
                            ${esc(d.name)}</a></div>`).join('')}</td>
                    <td style="width: 1%; white-space: nowrap">${darf ? `<button type="button" class="btn btn-default btn-xs" data-stand="${i}">
                        <span class="fas fa-forward fa-sm"></span> ${z.id ? 'Neuer Stand' : 'Erfassen'}</button>` : ''}</td>
                </tr>`).join('')}</tbody></table>` : '';
            const felder = r.felder.length ? `<h6>Daten der Person</h6>${r.felder.map(f => `<div><span class="text-muted">${esc(f.label)}:</span>
                ${esc(f.wert) || '<span class="text-muted">–</span>'}</div>`).join('')}` : '';
            const beteiligte = r.beteiligte.length ? `<h6>Beteiligte</h6>${r.beteiligte.map(b => `<div>
                <a href="#${b.typ}/view/${esc(b.id)}">${Symbole.html(this, b.typ)}${esc(b.name)}</a> <span class="bt-sub">${esc(b.rolle)}${b.zusatz ? ' (' + esc(b.zusatz) + ')' : ''}
                ${b.aktenzeichen ? ' · Az. ' + esc(b.aktenzeichen) : ''}${b.telefon ? ' · ' + esc(b.telefon) : ''}</span></div>`).join('')}` : '';

            $box.html(`<div class="bt-sub" style="margin-bottom: 6px">Thema: <a href="#BetreuungStandardvorgang/view/${esc(r.standardvorgang.id)}">
                    ${esc(r.standardvorgang.name)}</a>${person ? ` · <a href="#Betreuter/view/${esc(person)}">zur Akte</a>` : ''}</div>
                ${zeilen}<div class="row"><div class="col-sm-6">${felder}</div><div class="col-sm-6">${beteiligte}</div></div>`
                || '<span class="text-muted">Keine Stammdaten zu diesem Thema.</span>');
        }
    };
});
