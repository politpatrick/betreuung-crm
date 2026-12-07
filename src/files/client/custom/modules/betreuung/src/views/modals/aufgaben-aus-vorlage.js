/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aufgaben aus Vorlage (ADR 0001/0011): 1. Vorlage wählen (passende zur Stammblatt-Zeile oben; Optionen bereich, merkmal),
 * 2. Vorgang wählen, in den die Aufgaben kommen – vorgeschlagen wird der offene Vorgang zum Thema; ein neuer
 * Themen-Vorgang nur auf Wunsch, sonst an der Person. Es entstehen Aufgaben, kein Vorgang je Verfahren. Aus einem
 * Vorgang heraus (Option vorgangId) landen die Aufgaben direkt dort; passende Vorlagen (Standardvorgang) stehen oben.
 */
define('betreuung:views/modals/aufgaben-aus-vorlage', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends ModalView {

        templateContent = `<div class="bt-schritt1">
                <p class="text-muted">Legt die Aufgaben der Vorlage mit Fristen an – mit Beteiligten aus der zuständigen Rolle und
                    einer Beschreibung aus der Akte. Die Aufgaben kommen in einen bestehenden Vorgang (Thema).</p>
                <input class="form-control" name="suche" placeholder="Vorlage suchen …" style="margin-bottom: 10px">
                <div class="bt-vorlagen"><span class="text-muted">Lade …</span></div></div>
            <div class="bt-schritt2 hidden"></div>
            <style>.bt-vorlagen .list-group-item { cursor: pointer; } .bt-vorlagen h5 { margin: 12px 0 6px; }</style>`

        setup() {
            this.headerText = 'Aufgaben aus Vorlage';
            this.buttonList = [{name: 'cancel', label: 'Abbrechen'}];
        }

        afterRender() {
            Espo.Ajax.getRequest('Betreuung/aufgabenvorlagen').then(r => {
                this.liste = r.liste;
                this.zeige('');
            });
            this.$el.find('[name="suche"]').on('input', e => this.zeige(e.currentTarget.value.toLowerCase()));
            this.$el.find('.bt-vorlagen').on('click', '[data-id]', e => this.waehle(this.liste.find(v => v.id === e.currentTarget.dataset.id)));
        }

        zeige(suche) {
            const passt = v => this.options.vorgangId
                ? (this.options.standardvorgangId ? v.standardvorgangId === this.options.standardvorgangId : v.vorgangsart === this.options.vorgangsart)
                : v.stammblattBereich === this.options.bereich && v.stammblattMerkmal === this.options.merkmal;
            const treffer = this.liste.filter(v => !suche || (v.name + ' ' + v.vorgangsart + ' ' + v.aufgaben.join(' ')).toLowerCase().includes(suche));
            const gruppen = {};
            const eintrag = v => `<a class="list-group-item" data-id="${esc(v.id)}"><strong>${esc(v.name)}</strong>
                ${v.rolle ? `<span class="text-muted small"> · ${esc(v.rolle)}</span>` : ''}
                <div class="small text-muted">${v.aufgaben.map(esc).join(' · ')}</div></a>`;

            treffer.filter(v => !passt(v)).forEach(v => (gruppen[v.vorgangsart || 'Sonstiges'] ??= []).push(v));
            const oben = treffer.filter(passt);

            this.$el.find('.bt-vorlagen').html((oben.length ? `<h5>Passend zu „${esc(this.options.vorgangName || this.options.merkmal)}“</h5>
                    <div class="list-group">${oben.map(eintrag).join('')}</div>` : '')
                + Object.keys(gruppen).sort().map(g => `<h5>${esc(g)}</h5><div class="list-group">${gruppen[g].map(eintrag).join('')}</div>`).join('')
                || '<span class="text-muted">Keine Vorlage gefunden.</span>');
        }

        waehle(v) {
            this.vorlage = v;

            if (this.options.vorgangId) {
                this.anlegen(this.options.vorgangId, false);

                return;
            }

            Espo.Ajax.getRequest(`Betreuung/person/${this.options.personId}/aufgaben`, {vorlageId: v.id}).then(r => {
                const neu = v.vorgangName || v.vorgangsart || v.name;

                this.$el.find('.bt-schritt1').addClass('hidden');
                this.$el.find('.bt-schritt2').removeClass('hidden').html(`
                    <p><strong>${esc(v.name)}</strong><br><span class="small text-muted">${v.aufgaben.map(esc).join(' · ')}</span></p>
                    <div class="form-group"><label>In welchen Vorgang?</label>
                        <select class="form-control" name="ziel">
                            ${r.vorgaenge.map(c => `<option value="${esc(c.id)}"${c.id === r.vorschlag ? ' selected' : ''}>${esc(c.name)}${c.vorgangsart ? ' (' + esc(c.vorgangsart) + ')' : ''}</option>`).join('')}
                            <option value="neu"${!r.vorschlag ? ' selected' : ''}>Neuer Vorgang „${esc(neu)}“</option>
                            <option value="person">Ohne Vorgang (an der Person)</option>
                        </select>
                        <div class="small text-muted">${r.vorschlag ? 'Vorgeschlagen: offener Vorgang zum Thema.' : 'Die Person hat noch keinen Vorgang zu diesem Thema.'}</div></div>`);
                this.addButton({name: 'anlegen', label: 'Aufgaben anlegen', style: 'primary'}, true);
                this.addButton({name: 'zurueck', label: 'Zurück'});
            });
        }

        actionZurueck() {
            this.removeButton('anlegen');
            this.removeButton('zurueck');
            this.$el.find('.bt-schritt2').addClass('hidden');
            this.$el.find('.bt-schritt1').removeClass('hidden');
        }

        actionAnlegen() {
            const ziel = this.$el.find('[name="ziel"]').val();

            this.anlegen(['neu', 'person'].includes(ziel) ? null : ziel, ziel === 'neu');
        }

        anlegen(vorgangId, neuerVorgang) {
            Espo.Ui.notify(' ... ');
            Espo.Ajax.postRequest(`Betreuung/person/${this.options.personId}/aufgaben`, {
                vorlageId: this.vorlage.id,
                vorgangId: vorgangId,
                neuerVorgang: neuerVorgang,
            }).then(r => {
                Espo.Ui.success(`${r.aufgaben.length} Aufgaben angelegt`);
                this.options.nachher && this.options.nachher(r);
                this.close();
            });
        }
    };
});
