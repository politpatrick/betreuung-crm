/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktionen „Stammdaten aktualisieren“ (und weitere Leitfäden) an der betreuten Person: Gesprächsführung Schritt für
 * Schritt (Plan 26).
 */
define('betreuung:handlers/gespraech', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        isVerfuegbar() {
            return this.view.getAcl().checkModel(this.view.model, 'edit') && this.view.getAcl().check('BetreuungMerkmal', 'create');
        }

        stammdaten() {
            this.oeffnen('stammdaten', 'Stammdaten aktualisieren');
        }

        jahresbericht() {
            this.oeffnen('jahresbericht', 'Jahresbericht-Gespräch');
        }

        oeffnen(leitfaden, titel) {
            this.view.createView('gespraech', 'betreuung:views/modals/gespraech', {
                model: this.view.model,
                leitfaden,
                titel,
                nachher: () => {
                    this.view.model.fetch();
                    this.view.model.trigger('bt-aufgaben');
                },
            }, v => v.render());
        }
    };
});
