/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Paket einspielen“ in der Liste der betreuten Personen.
 */
define('betreuung:handlers/paket-einspielen', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        oeffnen() {
            this.view.createView('paketEinspielen', 'betreuung:views/modals/paket-einspielen', {}, view => view.render());
        }
    };
});
