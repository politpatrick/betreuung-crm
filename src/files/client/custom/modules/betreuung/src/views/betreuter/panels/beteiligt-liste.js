/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Listen Institutionen/Kontaktpersonen unter „Allgemein“ mit der Rolle in der Akte; „Rolle in der Akte“ im Zeilenmenü
 * öffnet den Dialog „Beteiligte/n bearbeiten“, „Frist vor Rollenende“ legt eine Aufgabe vier Wochen vor „bis“ an, „+“ den Dialog „Beteiligte/n hinzufügen“ (mit Rolle). Ändern sich Beteiligte anderswo (Stammblatt-Karten), lädt die Liste neu.
 */
define('betreuung:views/betreuter/panels/beteiligt-liste', ['views/record/panels/relationship', 'helpers/record-modal'],
    function (Dep, RecordModal) {

    const datum = d => d ? d.split('-').reverse().join('.') : '';

    return class extends Dep {

        setup() {
            super.setup();
            this.listenTo(this.model, 'bt-beteiligte', () => this.collection && this.collection.fetch());
        }

        /** „+“: Beteiligte/n mit Rolle hinzufügen (Institution oder Kontaktperson wählen oder neu anlegen). */
        actionCreateRelated() {
            this.createView('beteiligung', 'betreuung:views/modals/beteiligung', {
                personId: this.model.id,
                nachSpeichern: () => this.model.trigger('bt-beteiligte'),
            }, v => v.render());
        }

        /** Aufgabe vor dem Ende der Rolle (vier Wochen vorher, frühestens heute) – an Person und Beteiligtem sichtbar. */
        async actionBtFrist(data) {
            const x = this.collection.get(data.id);
            const bis = x.get('betreuterBis');
            const d = new Date(bis + 'T12:00:00');
            const typ = this.link === 'institutionen' ? 'Account' : 'Contact';

            d.setDate(d.getDate() - 28);
            await new RecordModal().showCreate(this, {
                entityType: 'Task',
                attributes: {name: `Rolle endet: ${x.get('betreuterRolle') || 'Beteiligte/r'} ${x.get('name')} (bis ${datum(bis)})`,
                    dateEndDate: [d.toISOString().slice(0, 10), new Date().toLocaleDateString('sv-SE')].sort().pop(),
                    status: 'Not Started', fristart: 'Sonstiges', parentType: 'Betreuter', parentId: this.model.id,
                    parentName: this.model.get('name'), betreuterId: this.model.id, betreuterName: this.model.get('name'),
                    [typ === 'Account' ? 'institutionenIds' : 'kontakteIds']: [x.id],
                    [typ === 'Account' ? 'institutionenNames' : 'kontakteNames']: {[x.id]: x.get('name')},
                    assignedUserId: this.model.get('assignedUserId'), assignedUserName: this.model.get('assignedUserName')},
                afterSave: () => this.model.trigger('bt-aufgaben'),
            });
        }

        actionBtRolle(data) {
            const typ = this.link === 'institutionen' ? 'Account' : 'Contact';

            Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/beteiligte`).then(r => {
                const eintrag = r.liste.find(z => z.typ === typ && z.id === data.id) || {typ, id: data.id,
                    name: this.collection.get(data.id)?.get('name')};

                this.createView('beteiligung', 'betreuung:views/modals/beteiligung', {
                    personId: this.model.id,
                    eintrag,
                    nachSpeichern: () => this.model.trigger('bt-beteiligte'),
                }, v => v.render());
            });
        }
    };
});
