/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktionen „Akte drucken“, „Übergabepaket (ZIP)“ (Plan 2c.9) und „Kontakte als vCard“ (Plan 2c.13) an der betreuten Person (Menü ▾).
 */
define('betreuung:handlers/akte', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        darfDrucken() {
            return this.view.getAcl().check('Document', 'create');
        }

        darfPaket() {
            return this.view.getAcl().checkModel(this.view.model, 'edit');
        }

        drucken() {
            this.view.createView('akteDrucken', 'betreuung:views/modals/akte-drucken', {model: this.view.model}, v => v.render());
        }

        vcard() {
            window.location.href = '?entryPoint=betreuungVcard&id=' + encodeURIComponent(this.view.model.id);
        }

        paket() {
            this.view.createView('aktenpaket', 'betreuung:views/modals/aktenpaket', {model: this.view.model}, v => v.render());
        }
    };
});
