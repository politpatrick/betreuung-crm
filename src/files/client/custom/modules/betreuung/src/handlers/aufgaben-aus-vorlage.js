/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktion „Aufgaben aus Vorlage“ an der betreuten Person (Menü ▾).
 */
define('betreuung:handlers/aufgaben-aus-vorlage', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        isVerfuegbar() {
            return this.view.getAcl().check('Task', 'create') && this.view.getAcl().checkScope('BetreuungAufgabenvorlage');
        }

        oeffnen() {
            this.view.createView('aufgabenAusVorlage', 'betreuung:views/modals/aufgaben-aus-vorlage', {
                personId: this.view.model.id,
                nachher: () => this.view.model.trigger('bt-aufgaben'),
            }, v => v.render());
        }
    };
});
