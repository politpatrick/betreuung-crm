/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Vorgang aus Vorlage: aktive Vorgangsvorlagen nach Vorgangsart, passende zur Stammblatt-Zeile zuerst (Optionen bereich,
 * merkmal); Klick legt den Vorgang mit Aufgaben und vorbefüllter Beschreibung an und öffnet ihn.
 */
define('betreuung:views/modals/vorgang-aus-vorlage', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends ModalView {

        templateContent = `<p class="text-muted">Der Vorgang übernimmt Vorgangsart, zuständige Institution (aus den Beteiligten),
            Aufgaben mit Fristen und eine Beschreibung mit den Daten der Person.</p>
            <input class="form-control" name="suche" placeholder="Vorlage suchen …" style="margin-bottom: 10px">
            <div class="bt-vorlagen"><span class="text-muted">Lade …</span></div>
            <style>.bt-vorlagen .list-group-item { cursor: pointer; } .bt-vorlagen h5 { margin: 12px 0 6px; }</style>`

        setup() {
            this.headerText = 'Vorgang aus Vorlage';
            this.buttonList = [{name: 'cancel', label: 'Abbrechen'}];
        }

        afterRender() {
            Espo.Ajax.getRequest('Betreuung/vorgangsvorlagen').then(r => {
                this.liste = r.liste;
                this.zeige('');
            });
            this.$el.find('[name="suche"]').on('input', e => this.zeige(e.currentTarget.value.toLowerCase()));
            this.$el.find('.bt-vorlagen').on('click', '[data-id]', e => this.anlegen(e.currentTarget.dataset.id));
        }

        zeige(suche) {
            const passt = v => v.stammblattBereich === this.options.bereich && v.stammblattMerkmal === this.options.merkmal;
            const treffer = this.liste.filter(v => !suche || (v.name + ' ' + v.vorgangsart).toLowerCase().includes(suche));
            const gruppen = {};
            const eintrag = v => `<a class="list-group-item" data-id="${esc(v.id)}"><strong>${esc(v.name)}</strong>
                ${v.rolle ? `<span class="text-muted small"> · ${esc(v.rolle)}</span>` : ''}
                ${v.hinweise ? `<div class="small text-muted">${esc(v.hinweise)}</div>` : ''}</a>`;

            treffer.filter(v => !passt(v)).forEach(v => (gruppen[v.vorgangsart || 'Sonstiges'] ??= []).push(v));
            const oben = treffer.filter(passt);

            this.$el.find('.bt-vorlagen').html((oben.length ? `<h5>Passend zu „${esc(this.options.merkmal)}“</h5>
                    <div class="list-group">${oben.map(eintrag).join('')}</div>` : '')
                + Object.keys(gruppen).sort().map(g => `<h5>${esc(g)}</h5><div class="list-group">${gruppen[g].map(eintrag).join('')}</div>`).join('')
                || '<span class="text-muted">Keine Vorlage gefunden.</span>');
        }

        anlegen(id) {
            Espo.Ui.notify(' ... ');
            Espo.Ajax.postRequest(`Betreuung/person/${this.options.personId}/vorgang`, {vorlageId: id}).then(r => {
                Espo.Ui.success('Vorgang angelegt');
                this.close();
                this.getRouter().navigate(`#Case/view/${r.id}`, {trigger: true});
            });
        }
    };
});
