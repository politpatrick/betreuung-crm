/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktion „Standardvorgang daraus bilden“ am eigenen Feld: legt einen Standardvorgang mit dem Feld als Hinweis, seiner
 * Zeile der Themenkarte und dem Feld in der Beschreibung an und öffnet ihn zum Nacharbeiten (Rollen, Name).
 */
define('betreuung:handlers/feld', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        isVerfuegbar() {
            return this.view.getUser().isAdmin() && !!this.view.model.get('feld');
        }

        standardvorgang() {
            Espo.Ui.notify(' … ');
            Espo.Ajax.postRequest(`Betreuung/feld/${this.view.model.id}/standardvorgang`)
                .then(r => {
                    Espo.Ui.success('Standardvorgang angelegt – Rollen und Name hier ergänzen.');
                    this.view.getRouter().navigate(`#BetreuungStandardvorgang/view/${r.id}`, {trigger: true});
                });
        }
    };
});
