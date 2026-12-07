/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Vorgang aus Vorlage“ an der betreuten Person.
 */
define('betreuung:handlers/vorgang-aus-vorlage', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        oeffnen() {
            this.view.createView('vorgangAusVorlage', 'betreuung:views/modals/vorgang-aus-vorlage', {
                personId: this.view.model.id,
            }, v => v.render());
        }
    };
});
