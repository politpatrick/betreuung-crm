/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel „Beteiligte“ an der betreuten Person: Institutionen und Kontaktpersonen mit Rolle in der Akte, Zusatz,
 * Telefon/E-Mail, Aktenzeichen, Notfallkontakt, informiert am / Rückmeldung am, seit/bis und Nachweisen. Beendete
 * Rollen stehen blass am Ende (Verlauf). Klick auf eine Zeile ändert, „+“ fügt hinzu (auch neu im Adressbuch).
 */
define('betreuung:views/betreuter/panels/beteiligte', ['views/record/panels/bottom', 'helpers/record-modal'], function (BottomPanel, RecordModal) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const heute = () => new Date().toISOString().slice(0, 10);

    return class extends BottomPanel {

        templateContent = `<div class="bt-bet"><span class="text-muted">Lade …</span></div>
            <style>.bt-bet tr[data-zeile] { cursor: pointer; } .bt-bet .bt-sub { font-size: 12px; opacity: .75; }</style>`

        setup() {
            super.setup();
            this.darf = this.getAcl().checkModel(this.model, 'edit');
            this.listenTo(this.model, 'bt-beteiligte', () => this.isRendered() && this.laden());
            this.buttonList = this.darf ? [
                {action: 'neu', title: 'Beteiligte/n hinzufügen', iconHtml: '<span class="fas fa-plus"></span>'},
            ] : [];
        }

        afterRender() {
            this.$el.find('.bt-bet').on('click', 'tr[data-zeile]', e => {
                if ($(e.target).closest('[data-frist]').length) {
                    this.frist(this.liste[e.currentTarget.dataset.zeile]);
                } else if (!$(e.target).closest('a').length) {
                    this.oeffne(this.liste[e.currentTarget.dataset.zeile]);
                }
            });
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        actionNeu() {
            this.oeffne(null);
        }

        oeffne(eintrag) {
            if (!this.darf) {
                return;
            }

            this.createView('beteiligung', 'betreuung:views/modals/beteiligung', {
                personId: this.model.id,
                eintrag: eintrag,
                nachSpeichern: () => this.model.trigger('bt-beteiligte'),
            }, v => v.render());
        }

        /** Aufgabe vor dem Ende der Rolle (vier Wochen vorher, frühestens heute) – an Person und Beteiligtem sichtbar. */
        async frist(z) {
            const d = new Date(z.bis + 'T12:00:00');

            d.setDate(d.getDate() - 28);
            await new RecordModal().showCreate(this, {
                entityType: 'Task',
                attributes: {name: `Rolle endet: ${z.rolle || 'Beteiligte/r'} ${z.name} (bis ${datum(z.bis)})`,
                    dateEndDate: [d.toISOString().slice(0, 10), heute()].sort().pop(), status: 'Not Started', fristart: 'Sonstiges',
                    parentType: 'Betreuter', parentId: this.model.id, parentName: this.model.get('name'),
                    betreuterId: this.model.id, betreuterName: this.model.get('name'),
                    [z.typ === 'Account' ? 'institutionenIds' : 'kontakteIds']: [z.id],
                    [z.typ === 'Account' ? 'institutionenNames' : 'kontakteNames']: {[z.id]: z.name},
                    assignedUserId: this.model.get('assignedUserId'), assignedUserName: this.model.get('assignedUserName')},
                afterSave: () => this.model.trigger('bt-aufgaben'),
            });
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/beteiligte`)
                .then(r => this.zeige(r.liste))
                .catch(() => this.$el.find('.bt-bet').html('<span class="text-danger">Beteiligte konnten nicht geladen werden.</span>'));
        }

        zeige(liste) {
            this.liste = liste;

            this.$el.find('.bt-bet').html(liste.length ? `<table class="table table-condensed table-hover">
                <thead><tr><th>Rolle in der Akte</th><th>Name</th><th>Telefon / E-Mail</th><th>Aktenzeichen / Nachweise</th>
                    <th>Informiert / Rückmeldung</th></tr></thead>
                <tbody>${liste.map((z, i) => `<tr data-zeile="${i}" title="${this.darf ? 'Bearbeiten' : ''}"${z.aktiv ? '' : ' style="opacity: .5"'}>
                    <td>${esc(z.rolle) || '<span class="text-muted">–</span>'}${z.zusatz ? `<div class="bt-sub">${esc(z.zusatz)}</div>` : ''}
                        ${z.notfallkontakt ? '<div><span class="label label-danger">Notfallkontakt</span></div>' : ''}
                        ${z.seit || z.bis ? `<div class="bt-sub">${z.seit ? 'seit ' + datum(z.seit) : ''}${z.bis ? ' bis ' + datum(z.bis) : ''}</div>` : ''}
                        ${z.aktiv && z.bis && this.getAcl().check('Task', 'create') ? `<button type="button" class="btn btn-link btn-xs" data-frist
                            style="padding: 0" title="Aufgabe vor dem Ende der Rolle anlegen"><span class="fas fa-bell fa-sm"></span> Frist</button>` : ''}</td>
                    <td><a href="#${z.typ}/view/${esc(z.id)}">${esc(z.name)}</a>
                        <div class="bt-sub">${z.typ === 'Account' ? 'Institution' : 'Kontaktperson'}</div></td>
                    <td>${esc(z.telefon)}${z.email ? `<div class="bt-sub">${esc(z.email)}</div>` : ''}</td>
                    <td>${esc(z.aktenzeichen)}${z.nachweise.map(d => `<div class="bt-sub"><a href="#Document/view/${esc(d.id)}">
                        <span class="fas fa-paperclip fa-sm"></span> ${esc(d.name)}</a></div>`).join('')}</td>
                    <td>${datum(z.informiertAm)}${z.rueckmeldungAm ? `<div class="bt-sub">Rückmeldung ${datum(z.rueckmeldungAm)}</div>` : ''}</td>
                </tr>`).join('')}</tbody></table>` : '<span class="text-muted">Noch keine Beteiligten.</span>');
        }
    };
});
