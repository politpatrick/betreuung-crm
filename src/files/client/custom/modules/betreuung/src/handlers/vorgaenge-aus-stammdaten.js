/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktion „Vorgänge aus Stammdaten“ an der betreuten Person (Menü ▾).
 */
define('betreuung:handlers/vorgaenge-aus-stammdaten', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        isVerfuegbar() {
            return this.view.getAcl().check('Case', 'create') && this.view.getAcl().checkScope('BetreuungStandardvorgang');
        }

        oeffnen() {
            this.view.createView('vorgaengeAusStammdaten', 'betreuung:views/modals/vorgaenge-aus-stammdaten', {
                personId: this.view.model.id,
                nachher: () => this.view.model.trigger('update-all'),
            }, v => v.render());
        }
    };
});
