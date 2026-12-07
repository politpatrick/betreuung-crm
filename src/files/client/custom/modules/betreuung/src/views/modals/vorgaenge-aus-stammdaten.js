/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Vorgänge aus Stammdaten (ADR 0012): welche Themen-Vorgänge die Akte nahelegt – mit Begründung (Beteiligte, Stammblatt,
 * Felder, Zahlungen, Vermögen); vorhandene sind markiert, empfohlene angehakt. Option kennungen: nur diese Standardvorgänge
 * (z. B. aus einer Stammblatt-Zeile).
 */
define('betreuung:views/modals/vorgaenge-aus-stammdaten', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends ModalView {

        templateContent = `<p class="text-muted">Vorgänge sind die Themen der Akte. Vorgeschlagen ist, was die Stammdaten nahelegen;
            angelegt wird mit Institution und Kontakten aus den Beteiligten und einer Beschreibung aus der Akte.</p>
            <div class="bt-vs"><span class="text-muted">Lade …</span></div>
            <style>.bt-vs label { font-weight: normal; display: block; margin: 0; } .bt-vs .list-group-item { padding: 8px 12px; }
                .bt-vs .bt-grund { font-size: 12px; opacity: .8; } .bt-vs details { margin-top: 10px; }</style>`

        setup() {
            this.headerText = 'Vorgänge aus Stammdaten';
            this.buttonList = [{name: 'anlegen', label: 'Vorgänge anlegen', style: 'primary'}, {name: 'cancel', label: 'Abbrechen'}];
        }

        afterRender() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.options.personId}/vorgaenge`).then(r => this.zeige(r.liste));
        }

        zeile(v) {
            return `<div class="list-group-item"><label>
                ${v.vorhanden ? '<span class="fas fa-check text-success"></span>' : `<input type="checkbox" value="${esc(v.id)}"${v.empfohlen ? ' checked' : ''}>`}
                <strong>${esc(v.name)}</strong> <span class="text-muted small">${esc(v.vorgangsart)}</span>
                ${v.vorhanden ? ` – vorhanden: <a href="#Case/view/${esc(v.vorhanden.id)}">${esc(v.vorhanden.name)}</a> (${esc(v.vorhanden.status)})` : ''}
                ${v.gruende.length ? `<div class="bt-grund">${v.gruende.map(esc).join(' · ')}</div>` : ''}</label></div>`;
        }

        zeige(liste) {
            const nur = this.options.kennungen;
            const auswahl = nur ? liste.filter(v => nur.includes(v.kennung)) : liste;
            const oben = auswahl.filter(v => nur || v.empfohlen || v.vorhanden || v.gruende.length);
            const rest = auswahl.filter(v => !oben.includes(v));

            if (nur && auswahl.length === 1 && !auswahl[0].vorhanden) {
                auswahl[0].empfohlen = true;
            }

            this.$el.find('.bt-vs').html(`<div class="list-group">${oben.map(v => this.zeile(v)).join('')
                    || '<div class="list-group-item text-muted">Die Stammdaten legen noch keinen Vorgang nahe.</div>'}</div>
                ${rest.length ? `<details><summary>Weitere Standardvorgänge (${rest.length})</summary>
                    <div class="list-group" style="margin-top: 6px">${rest.map(v => this.zeile(v)).join('')}</div></details>` : ''}`);
        }

        actionAnlegen() {
            const ids = this.$el.find('.bt-vs input:checked').map((_, el) => el.value).get();

            if (!ids.length) {
                this.close();

                return;
            }

            Espo.Ui.notify(' ... ');
            Espo.Ajax.postRequest(`Betreuung/person/${this.options.personId}/vorgaenge`, {standardvorgangIds: ids}).then(r => {
                Espo.Ui.success(r.angelegt.length === 1 ? `Vorgang „${r.angelegt[0].name}“ angelegt` : `${r.angelegt.length} Vorgänge angelegt`);
                this.options.nachher && this.options.nachher(r);
                this.close();
            });
        }
    };
});
