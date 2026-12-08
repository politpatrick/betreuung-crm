/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * #BetreuungUnterwegs: Handy-Seite für Hausbesuche (Plan 2c.12); #BetreuungUnterwegs/index/id=… öffnet gleich die Person.
 */
define('betreuung:controllers/unterwegs', ['controller'], function (Controller) {

    return class extends Controller {

        defaultAction = 'index'

        checkAccess() {
            return this.getAcl().checkScope('Betreuter');
        }

        actionIndex(params) {
            this.main('betreuung:views/unterwegs', {id: (params || {}).id || null});
        }
    };
});
