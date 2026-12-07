/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Seitenpanel „Institutionen und Kontakte“ an der betreuten Person: aktive Beteiligte mit Rolle in der Akte (Zusatz),
 * Telefon und Notfallkontakt – kompakt für den Reiter „Allgemein“. Klick auf die Rolle ändert, „+“ fügt hinzu; die
 * ausführliche Liste mit Verlauf steht im Reiter „Beteiligte“.
 */
define('betreuung:views/betreuter/panels/beteiligte-kurz', ['views/record/panels/side'], function (SidePanel) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends SidePanel {

        templateContent = `<div class="bt-bk"><span class="text-muted">Lade …</span></div>
            <style>.bt-bk .bt-bk-z { padding: 3px 0; } .bt-bk .bt-sub { font-size: 12px; opacity: .75; }
                .bt-bk h6 { margin: 8px 0 2px; font-size: 11px; text-transform: uppercase; opacity: .6; }</style>`

        setup() {
            super.setup();
            this.darf = this.getAcl().checkModel(this.model, 'edit');
            this.buttonList = this.darf ? [
                {action: 'neu', title: 'Institution oder Kontaktperson hinzufügen', iconHtml: '<span class="fas fa-plus"></span>'},
            ] : [];
            this.listenTo(this.model, 'bt-beteiligte update-all', () => this.isRendered() && this.laden());
        }

        afterRender() {
            this.$el.find('.bt-bk').on('click', '[data-zeile]', e => this.oeffne(this.liste[e.currentTarget.dataset.zeile]));
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        actionNeu() {
            this.oeffne(null);
        }

        oeffne(eintrag) {
            this.darf && this.createView('beteiligung', 'betreuung:views/modals/beteiligung', {
                personId: this.model.id,
                eintrag: eintrag,
                nachSpeichern: () => this.model.trigger('bt-beteiligte'),
            }, v => v.render());
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/beteiligte`)
                .then(r => this.zeige(r.liste.filter(z => z.aktiv)))
                .catch(() => this.$el.find('.bt-bk').html('<span class="text-muted">Nicht verfügbar.</span>'));
        }

        zeige(liste) {
            this.liste = liste;
            const gruppe = (titel, typ) => {
                const zeilen = liste.map((z, i) => [z, i]).filter(([z]) => z.typ === typ);

                return zeilen.length ? `<h6>${titel}</h6>` + zeilen.map(([z, i]) => `<div class="bt-bk-z">
                    <a href="#${z.typ}/view/${esc(z.id)}">${esc(z.name)}</a>
                    ${z.notfallkontakt ? '<span class="label label-danger" title="Notfallkontakt">Notfall</span>' : ''}
                    <div class="bt-sub"><a role="button" data-zeile="${i}" title="Rolle bearbeiten" style="color: inherit">
                        ${esc(z.rolle || 'ohne Rolle')}${z.zusatz ? ' (' + esc(z.zusatz) + ')' : ''}</a>${z.telefon ? ' · ' + esc(z.telefon) : ''}</div>
                    </div>`).join('') : '';
            };

            this.$el.find('.bt-bk').html(liste.length ? gruppe('Institutionen', 'Account') + gruppe('Kontaktpersonen', 'Contact')
                : '<span class="text-muted">Noch keine Institutionen oder Kontakte.</span>');
        }
    };
});
