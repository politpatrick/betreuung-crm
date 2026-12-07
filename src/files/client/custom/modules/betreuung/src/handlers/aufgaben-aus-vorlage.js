/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktion „Aufgaben aus Vorlage“ an der betreuten Person bzw. am Vorgang (Menü ▾); im Vorgang landen die Aufgaben dort.
 */
define('betreuung:handlers/aufgaben-aus-vorlage', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        isVerfuegbar() {
            const person = this.view.model.entityType === 'Case' ? this.view.model.get('betreuterId') : this.view.model.id;

            return !!person && this.view.getAcl().check('Task', 'create') && this.view.getAcl().checkScope('BetreuungAufgabenvorlage');
        }

        oeffnenImVorgang() {
            const m = this.view.model;

            this.view.createView('aufgabenAusVorlage', 'betreuung:views/modals/aufgaben-aus-vorlage', {
                personId: m.get('betreuterId'),
                vorgangId: m.id,
                vorgangName: m.get('name'),
                standardvorgangId: m.get('standardvorgangId'),
                vorgangsart: m.get('vorgangsart'),
                nachher: () => m.trigger('update-all'),
            }, v => v.render());
        }

        oeffnen() {
            this.view.createView('aufgabenAusVorlage', 'betreuung:views/modals/aufgaben-aus-vorlage', {
                personId: this.view.model.id,
                nachher: () => this.view.model.trigger('bt-aufgaben'),
            }, v => v.render());
        }
    };
});
