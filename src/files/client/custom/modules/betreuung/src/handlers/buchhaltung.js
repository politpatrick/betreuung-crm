/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Export für die Buchhaltung“ in der Liste der Vergütungsabrechnungen (Plan 2c.11).
 */
define('betreuung:handlers/buchhaltung', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        oeffnen() {
            this.view.createView('buchhaltung', 'betreuung:views/modals/buchhaltung', {}, v => v.render());
        }
    };
});
