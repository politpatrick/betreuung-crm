/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Haushaltsbuch“ an der betreuten Person (Plan 2c.14): je Konto bzw. Kasse Anfangsbestand, Einnahmen, Ausgaben,
 * Umbuchungen, Endbestand und Kontostand im Zeitraum; Einnahmen und Ausgaben nach Kategorien – dieselbe Rechnung wie die
 * Briefvorlage „Rechnungslegung“. Import und Zuordnung am jeweiligen Konto (Panel „Kontobewegungen“).
 */
define('betreuung:views/betreuter/panels/haushaltsbuch', ['views/record/panels/bottom', 'betreuung:datum-eingabe'],
    function (BottomPanel, Datum) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const euro = b => b === null || b === undefined ? '–' : Number(b).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' €';

    return class extends BottomPanel {

        templateContent = `
            <div style="margin-bottom: 8px; display: flex; flex-wrap: wrap; align-items: center; gap: 12px">
                <label class="small" style="font-weight: normal; margin: 0">von <input type="date" class="form-control input-sm" name="von"
                    style="display: inline-block; width: auto"></label>
                <label class="small" style="font-weight: normal; margin: 0">bis <input type="date" class="form-control input-sm" name="bis"
                    style="display: inline-block; width: auto"></label>
            </div>
            <div class="bt-hb"><span class="text-muted">Lade …</span></div>
            <style>.bt-hb .bt-betrag { text-align: right; white-space: nowrap; } .bt-hb .bt-sub { font-size: 12px; opacity: .75; }
                .bt-hb .bt-spalten { display: flex; flex-wrap: wrap; gap: 24px; } .bt-hb .bt-spalten > div { flex: 1 1 280px; }</style>`

        setup() {
            Datum.einrichten(this);
            super.setup();
            const jahr = new Date().getFullYear();

            this.von = `${jahr}-01-01`;
            this.bis = new Date().toLocaleDateString('sv-SE');
            this.buttonList = [{action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'}];
        }

        afterRender() {
            this.$el.find('[name="von"]').val(this.von).on('change', e => { this.von = e.currentTarget.value || this.von; this.laden(); });
            this.$el.find('[name="bis"]').val(this.bis).on('change', e => { this.bis = e.currentTarget.value || this.bis; this.laden(); });
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/haushaltsbuch`, {von: this.von, bis: this.bis})
                .then(r => this.zeige(r))
                .catch(() => this.$el.find('.bt-hb').html('<span class="text-danger">Haushaltsbuch konnte nicht geladen werden.</span>'));
        }

        zeige(r) {
            if (!r.konten.length) {
                this.$el.find('.bt-hb').html('<span class="text-muted">Kein Girokonto und keine Barkasse erfasst – Konten im Panel „Vermögen“ '
                    + 'anlegen, dann am Konto „Kontoauszug importieren“.</span>');

                return;
            }

            const gruppe = (titel, liste, summe) => `<div><table class="table table-condensed"><thead><tr><th>${titel}</th>
                <th class="bt-betrag">Betrag</th></tr></thead><tbody>${liste.map(g => `<tr><td>${g.kategorie === 'Nicht zugeordnet'
                    ? '<span class="label label-warning">nicht zugeordnet</span>' : esc(g.kategorie)}</td><td class="bt-betrag">${euro(g.betrag)}</td></tr>`).join('')
                    || '<tr><td colspan="2" class="text-muted">keine</td></tr>'}</tbody>
                <tfoot><tr><th>Summe</th><th class="bt-betrag">${euro(summe)}</th></tr></tfoot></table></div>`;

            this.$el.find('.bt-hb').html(`<table class="table table-condensed"><thead><tr><th>Konto / Kasse</th><th class="bt-betrag">Anfang</th>
                    <th class="bt-betrag">Einnahmen</th><th class="bt-betrag">Ausgaben</th><th class="bt-betrag">Umbuchungen</th>
                    <th class="bt-betrag">Ende (rechnerisch)</th><th class="bt-betrag">Kontostand</th></tr></thead><tbody>
                ${r.konten.map(k => `<tr><td><a href="#BetreuungVermoegen/view/${esc(k.id)}">${esc(k.bezeichnung)}</a>
                        <div class="bt-sub">${esc([k.art, k.nummer].filter(Boolean).join(' · '))}</div></td>
                    <td class="bt-betrag">${euro(k.anfang)}</td><td class="bt-betrag">${euro(k.einnahmen)}</td>
                    <td class="bt-betrag">${euro(k.ausgaben)}</td><td class="bt-betrag">${euro(k.umbuchungen)}</td>
                    <td class="bt-betrag"><strong>${euro(k.ende)}</strong></td>
                    <td class="bt-betrag">${k.kontostand === null ? '<span class="bt-sub">kein Stand im Zeitraum</span>' : euro(k.kontostand)
                        + (k.kontostandVom !== r.bis ? `<div class="bt-sub">vom ${k.kontostandVom.split('-').reverse().join('.')}</div>` : '')}
                        ${k.differenz ? `<div><span class="label label-danger">Differenz ${euro(k.differenz)}</span></div>`
                            : k.kontostand !== null ? '<div class="bt-sub"><span class="fas fa-check"></span> stimmt</div>' : ''}</td></tr>`).join('')}
                </tbody><tfoot><tr><th>Gesamt</th><th class="bt-betrag">${euro(r.anfang)}</th><th class="bt-betrag">${euro(r.summeEinnahmen)}</th>
                    <th class="bt-betrag">${euro(r.summeAusgaben)}</th><th class="bt-betrag">${euro(r.umbuchungen)}</th>
                    <th class="bt-betrag">${euro(r.ende)}</th><th></th></tr></tfoot></table>
                ${r.ohneKategorie ? `<p><span class="label label-warning">${r.ohneKategorie} Buchung(en) ohne Kategorie</span>
                    <span class="small text-muted">– am Konto im Panel „Kontobewegungen“ zuordnen.</span></p>` : ''}
                <div class="bt-spalten">${gruppe('Einnahmen', r.einnahmen, r.summeEinnahmen)}${gruppe('Ausgaben', r.ausgaben, r.summeAusgaben)}</div>
                <p class="small text-muted">Umbuchungen zwischen eigenen Konten und der Barkasse zählen nicht als Einnahme oder Ausgabe.
                    Rechnungslegung fürs Gericht: Panel „Dokumente“ › Neues Schreiben › „Rechnungslegung (§ 1865 BGB)“ mit dem letzten Tag als Stichtag.</p>`);
        }
    };
});
