/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Zahlungen“ an der betreuten Person: laufende Einnahmen und Ausgaben zum Stichtag mit Monatsbeträgen, Summen
 * und Überschuss/Fehlbetrag; auf Wunsch alle Zahlungen (auch beendete und künftige). „+“ legt eine Zahlung an.
 */
define('betreuung:views/betreuter/panels/zahlungen', ['views/record/panels/bottom', 'helpers/record-modal', 'betreuung:datum-eingabe'],
    function (BottomPanel, RecordModal, Datum) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const euro = b => Number(b || 0).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const heute = () => new Date().toLocaleDateString('sv-SE');

    return class extends BottomPanel {

        templateContent = `
            <div class="bt-zahl-kopf" style="margin-bottom: 8px; display: flex; flex-wrap: wrap; align-items: center; gap: 12px">
                <button type="button" class="btn btn-default btn-sm hidden" data-name="neu">
                    <span class="fas fa-plus"></span> Zahlung anlegen</button>
                <label class="small" style="font-weight: normal; margin: 0">Stichtag
                    <input type="date" class="form-control input-sm" name="stichtag" style="display: inline-block; width: auto"></label>
                <label class="small" style="font-weight: normal; margin: 0"><input type="checkbox" name="alle"> alle Zahlungen</label>
            </div>
            <div class="bt-zahl"><span class="text-muted">Lade …</span></div>
            <style>.bt-zahl table { margin-bottom: 8px; } .bt-zahl .bt-betrag { text-align: right; white-space: nowrap; }
                .bt-zahl .bt-sub { font-size: 12px; opacity: .75; } .bt-zahl tr.bt-vorbei { opacity: .55; }</style>`

        setup() {
            Datum.einrichten(this);
            super.setup();
            this.stichtag = heute();
            this.alle = false;
            this.buttonList = [
                {action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'},
            ];
        }

        afterRender() {
            this.$el.find('[data-name="neu"]').toggleClass('hidden', !this.getAcl().check('BetreuungZahlung', 'create'))
                .on('click', () => this.actionNeu());
            this.$el.find('[name="stichtag"]').val(this.stichtag).on('change', e => { this.stichtag = e.currentTarget.value || heute(); this.laden(); });
            this.$el.find('[name="alle"]').prop('checked', this.alle).on('change', e => { this.alle = e.currentTarget.checked; this.laden(); });
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        async actionNeu() {
            await new RecordModal().showCreate(this, {
                entityType: 'BetreuungZahlung',
                attributes: {betreuterId: this.model.id, betreuterName: this.model.get('name'), beginn: heute()},
                afterSave: () => { this.laden(); this.model.trigger('bt-finanzen'); },
            });
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/zahlungen`, {stichtag: this.stichtag, alle: this.alle})
                .then(r => this.zeige(r))
                .catch(() => this.$el.find('.bt-zahl').html('<span class="text-danger">Zahlungen konnten nicht geladen werden.</span>'));
        }

        zeile(z, mitRichtung) {
            const vorbei = z.ende && z.ende < this.stichtag || z.beginn > this.stichtag;

            return `<tr${vorbei ? ' class="bt-vorbei"' : ''}>
                <td><a href="#BetreuungZahlung/view/${esc(z.id)}">${esc(z.bezeichnung)}</a>
                    ${z.partner ? `<div class="bt-sub">${esc(z.partner)}</div>` : ''}</td>
                ${mitRichtung ? `<td>${esc(z.richtung)}</td>` : ''}
                <td class="bt-betrag">${euro(z.monatlich)} €${z.turnus !== 'monatlich' ? `<div class="bt-sub">${euro(z.betrag)} € ${esc(z.turnus)}</div>` : ''}</td>
                <td class="bt-sub">${datum(z.beginn)}${z.ende ? ' – ' + datum(z.ende) : ''}</td></tr>`;
        }

        tabelle(titel, liste, summe) {
            return `<table class="table table-condensed"><thead><tr><th>${titel}</th><th class="bt-betrag">monatlich</th><th>Zeitraum</th></tr></thead>
                <tbody>${liste.map(z => this.zeile(z)).join('') || '<tr><td colspan="3" class="text-muted">keine</td></tr>'}</tbody>
                <tfoot><tr><th>Summe</th><th class="bt-betrag">${euro(summe)} €</th><th></th></tr></tfoot></table>`;
        }

        zeige(r) {
            if (r.alle) {
                this.$el.find('.bt-zahl').html(r.alle.length ? `<table class="table table-condensed"><thead><tr><th>Zahlung</th>
                    <th>Art</th><th class="bt-betrag">monatlich</th><th>Zeitraum</th></tr></thead>
                    <tbody>${r.alle.map(z => this.zeile(z, true)).join('')}</tbody></table>` : '<span class="text-muted">Keine Zahlungen erfasst.</span>');

                return;
            }

            const saldo = r.saldo >= 0 ? `Überschuss ${euro(r.saldo)} €` : `Fehlbetrag ${euro(-r.saldo)} €`;

            this.$el.find('.bt-zahl').html(this.tabelle('Einnahmen', r.einnahmen, r.summeEinnahmen)
                + this.tabelle('Ausgaben', r.ausgaben, r.summeAusgaben)
                + `<p><strong>Monatlich: ${saldo}</strong> <span class="text-muted small">(Stand ${datum(r.stichtag)})</span></p>`);
        }
    };
});
