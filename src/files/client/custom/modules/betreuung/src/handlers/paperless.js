/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktion „Im Archiv öffnen“ am Dokument: das Dokument im Archiv des CRM (Fassungen, alle Angaben; ADR 0024).
 */
define('betreuung:handlers/paperless', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        isVerfuegbar() {
            return !!this.view.model.get('paperlessId') && !!this.view.getHelper().getAppParam('betreuungPaperlessUrl');
        }

        oeffnen() {
            this.view.getRouter().navigate(`#BetreuungArchiv/index/id=${this.view.model.get('paperlessId')}`, {trigger: true});
        }
    };
});
