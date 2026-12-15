/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * #BetreuungVerzeichnis: Vorgänge, Aufgaben, Kontaktnachweise, Dokumente, Institutionen und Kontakte auf einer Seite mit
 * Reitern (Wunsch des Nutzers, 14.12.2026); #BetreuungVerzeichnis/index/reiter=<name>.
 */
define('betreuung:controllers/verzeichnis', ['controller'], function (Controller) {

    return class extends Controller {

        defaultAction = 'index'

        checkAccess() {
            const reiter = this.getMetadata().get(['clientDefs', 'BetreuungVerzeichnis', 'reiter']) || [];

            return reiter.some(r => this.getAcl().checkScope(r.scope));
        }

        actionIndex(params) {
            this.main('betreuung:views/verzeichnis', {reiter: (params || {}).reiter});
        }
    };
});
