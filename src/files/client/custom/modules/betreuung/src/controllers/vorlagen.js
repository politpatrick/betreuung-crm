/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * #BetreuungVorlagen: alle Vorlagen an einem Ort, mit Reitern (Standardvorgänge, Aufgaben-, Brief-, Abrechnungsvorlagen).
 */
define('betreuung:controllers/vorlagen', ['controller'], function (Controller) {

    return class extends Controller {

        defaultAction = 'index'

        checkAccess() {
            const reiter = this.getMetadata().get(['clientDefs', 'BetreuungVorlagen', 'reiter']) || [];

            return reiter.some(r => this.getAcl().checkScope(r.scope));
        }

        actionIndex(params) {
            this.main('betreuung:views/vorlagen', {reiter: (params || {}).reiter});
        }
    };
});
