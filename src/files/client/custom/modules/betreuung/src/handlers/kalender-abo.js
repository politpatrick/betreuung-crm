/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Kalender-Abo“ in den Listen Termine und Aufgaben (Plan 2c.13).
 */
define('betreuung:handlers/kalender-abo', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        oeffnen() {
            this.view.createView('kalenderAbo', 'betreuung:views/modals/kalender-abo', {}, v => v.render());
        }
    };
});
