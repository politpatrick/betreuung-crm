/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * #BetreuungArchiv[/index/id=<paperless-Nummer>]: Archiv (Dokumente in paperless) im CRM.
 */
define('betreuung:controllers/archiv', ['controller'], function (Controller) {

    return class extends Controller {

        defaultAction = 'index'

        checkAccess() {
            return this.getAcl().checkScope('Betreuter', 'read') && this.getAcl().checkScope('Document', 'read');
        }

        actionIndex(params) {
            this.main('betreuung:views/archiv', {id: parseInt((params || {}).id, 10) || null});
        }
    };
});
