/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Hausanschrift der Institution (eigene Ansicht in EspoCRM, „wie Postanschrift“ kopieren): dazu Kartenlinks.
 */
define('betreuung:views/account/fields/shipping-address', ['crm:views/account/fields/shipping-address', 'betreuung:karten'],
    function (Feld, Karten) {

    return class extends Feld {

        afterRender() {
            super.afterRender();
            Karten.anhaengen(this);
        }
    };
});
