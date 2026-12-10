/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * #BetreuungOrganisation: Büro-Organisation mit Reitern (Plan 33); #BetreuungOrganisation/index/reiter=<name>.
 */
define('betreuung:controllers/organisation', ['controller'], function (Controller) {

    return class extends Controller {

        defaultAction = 'index'

        checkAccess() {
            const reiter = this.getMetadata().get(['clientDefs', 'BetreuungOrganisation', 'reiter']) || [];

            return reiter.some(r => this.getAcl().checkScope(r.scope));
        }

        actionIndex(params) {
            this.main('betreuung:views/organisation', {reiter: (params || {}).reiter});
        }
    };
});
