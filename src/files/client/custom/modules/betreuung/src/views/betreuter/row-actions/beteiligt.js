/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Zeilenmenü der Listen Institutionen/Kontaktpersonen an der Person: zuerst „Rolle in der Akte“ (Rolle, Zusatz,
 * seit/bis, Notfallkontakt, Aktenzeichen, Nachweise), bei Rollen mit „bis“ „Frist vor Rollenende“, dann die Aktionen von
 * EspoCRM.
 */
define('betreuung:views/betreuter/row-actions/beteiligt', ['views/record/row-actions/relationship'], function (Dep) {

    return class extends Dep {

        getActionList() {
            const liste = super.getActionList();

            return this.options.acl.edit !== false || this.getAcl().checkScope('Betreuter', 'edit')
                ? [{action: 'btRolle', label: 'Rolle in der Akte', data: {id: this.model.id}},
                    ...(this.model.get('betreuterBis') && this.getAcl().check('Task', 'create')
                        ? [{action: 'btFrist', label: 'Frist vor Rollenende', data: {id: this.model.id}}] : []), ...liste] : liste;
        }
    };
});
