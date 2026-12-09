/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * #BetreuungAuswertung: Auswertungen (Plan 14a).
 */
define('betreuung:controllers/auswertung', ['controller'], function (Controller) {

    return class extends Controller {

        defaultAction = 'index'

        checkAccess() {
            return this.getAcl().checkScope('Betreuter');
        }

        actionIndex() {
            this.main('betreuung:views/auswertung');
        }
    };
});
