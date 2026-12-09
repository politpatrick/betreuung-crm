/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * „Zur Löschung freigeben“ an der betreuten Person (Menü ▾, Plan 14b): nur für Admins und nur, wenn die Akte beendet
 * und „Aufbewahrung bis“ abgelaufen ist.
 */
define('betreuung:handlers/loeschung', ['action-handler'], function (ActionHandler) {

    const BEENDET = ['Aufgehoben', 'Abgegeben', 'Verstorben', 'Archiviert'];

    return class extends ActionHandler {

        isFaellig() {
            const bis = this.view.model.get('aufbewahrungBis');

            return this.view.getUser().isAdmin() && BEENDET.includes(this.view.model.get('status'))
                && !!bis && bis < new Date().toLocaleDateString('sv-SE');
        }

        freigeben() {
            this.view.createView('loeschung', 'betreuung:views/modals/loeschung', {model: this.view.model}, v => v.render());
        }
    };
});
