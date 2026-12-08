/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktion „Erstgespräch“ an der betreuten Person (Menü ▾).
 */
define('betreuung:handlers/erstgespraech', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        isVerfuegbar() {
            return this.view.getAcl().checkModel(this.view.model, 'edit') && this.view.getAcl().check('Meeting', 'create');
        }

        oeffnen() {
            this.view.createView('erstgespraech', 'betreuung:views/modals/erstgespraech', {
                model: this.view.model,
                nachher: () => {
                    this.view.model.fetch();
                    this.view.model.trigger('bt-aufgaben');
                },
            }, v => v.render());
        }
    };
});
