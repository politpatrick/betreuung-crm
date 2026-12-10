/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Bestandsliste (Mitwirkungspflichten): geführte Betreuungen zu einem Stichtag oder in einem Zeitraum mit Aktennummer,
 * Aktenzeichen, Amtsgericht, Beginn und Ende – anzeigen, als CSV speichern oder drucken (PDF über den Druckdialog).
 */
define('betreuung:views/bestandsliste/modal', ['views/modal', 'betreuung:datum-eingabe'], function (ModalView, Datum) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const heute = () => new Date().toLocaleDateString('sv-SE');

    return class extends ModalView {

        className = 'dialog dialog-record'
        templateContent = `
            <div class="bt-bestand">
                <div class="form-group">
                    <label class="radio-inline"><input type="radio" name="art" value="stichtag" checked> Stichtag</label>
                    <label class="radio-inline"><input type="radio" name="art" value="zeitraum"> Zeitraum</label>
                </div>
                <div class="row">
                    <div class="col-sm-4 bt-stichtag"><label>Stichtag</label><input type="date" class="form-control" name="stichtag"></div>
                    <div class="col-sm-4 bt-zeitraum hidden"><label>von</label><input type="date" class="form-control" name="von"></div>
                    <div class="col-sm-4 bt-zeitraum hidden"><label>bis</label><input type="date" class="form-control" name="bis"></div>
                </div>
                <div class="bt-ergebnis" style="margin-top: 15px"></div>
            </div>`

        setup() {
            Datum.einrichten(this);
            this.headerText = 'Bestandsliste';
            this.buttonList = [
                {name: 'anzeigen', label: 'Anzeigen', style: 'primary'},
                {name: 'csv', label: 'CSV speichern', disabled: true},
                {name: 'drucken', label: 'Drucken / PDF', disabled: true},
                {name: 'cancel', label: 'Schließen'},
            ];
            this.ergebnis = null;
        }

        afterRender() {
            const jahr = new Date().getFullYear();

            this.$el.find('[name="stichtag"]').val(new Date().getMonth() < 6 ? `${jahr - 1}-12-31` : `${jahr}-06-30`);
            this.$el.find('[name="von"]').val(`${jahr}-01-01`);
            this.$el.find('[name="bis"]').val(heute());
            this.$el.find('[name="art"]').on('change', e => {
                const zeitraum = e.currentTarget.value === 'zeitraum';

                this.$el.find('.bt-stichtag').toggleClass('hidden', zeitraum);
                this.$el.find('.bt-zeitraum').toggleClass('hidden', !zeitraum);
            });
        }

        actionAnzeigen() {
            const art = this.$el.find('[name="art"]:checked').val();
            const feld = n => this.$el.find(`[name="${n}"]`).val();
            const query = art === 'stichtag' ? {stichtag: feld('stichtag')} : {von: feld('von'), bis: feld('bis')};

            Espo.Ui.notify(' ... ');
            Espo.Ajax.getRequest('Betreuung/bestandsliste', query).then(r => {
                Espo.Ui.notify(false);
                this.ergebnis = r;
                this.zeige(r);
                this.enableButton('csv');
                this.enableButton('drucken');
            });
        }

        tabelle(r) {
            return `<table class="table table-bordered table-condensed">
                <thead><tr><th>Aktennummer</th><th>Aktenzeichen</th><th>Amtsgericht</th><th>Beginn</th><th>Ende</th></tr></thead>
                <tbody>${r.zeilen.map(z => `<tr><td>${esc(z.aktennummer)}</td><td>${esc(z.aktenzeichen)}</td>
                    <td>${esc(z.amtsgericht)}</td><td>${datum(z.beginn)}</td><td>${datum(z.ende)}</td></tr>`).join('')}</tbody>
            </table>`;
        }

        zeige(r) {
            this.$el.find('.bt-ergebnis').html(`<p><strong>${esc(r.titel)}</strong> – ${r.zeilen.length} Betreuung(en)</p>`
                + (r.zeilen.length ? this.tabelle(r) : '<p class="text-muted">Keine Betreuungen.</p>'));
        }

        actionCsv() {
            const r = this.ergebnis;
            const blob = new Blob(['﻿' + r.csv], {type: 'text/csv;charset=utf-8'});
            const a = document.createElement('a');

            a.href = URL.createObjectURL(blob);
            a.download = r.titel.replace(/[^\wäöüÄÖÜß.-]+/g, '_') + '.csv';
            a.click();
            URL.revokeObjectURL(a.href);
        }

        actionDrucken() {
            const r = this.ergebnis;
            const w = window.open('', '_blank');

            w.document.write(`<!doctype html><html lang="de"><head><meta charset="utf-8"><title>${esc(r.titel)}</title>
                <style>body{font:11pt Arial,sans-serif;margin:2cm}table{border-collapse:collapse;width:100%}
                th,td{border:1px solid #999;padding:4px 6px;text-align:left}th{background:#eee}</style></head>
                <body><h2>${esc(r.titel)}</h2><p>${r.zeilen.length} Betreuung(en), Stand ${datum(heute())}</p>
                ${this.tabelle(r)}</body></html>`);
            w.document.close();
            w.focus();
            w.print();
        }
    };
});
