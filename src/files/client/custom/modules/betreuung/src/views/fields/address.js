/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Adressfeld (global, metadata/fields/address): in der Detailansicht Links zu Google Maps und Apple Karten.
 */
define('betreuung:views/fields/address', ['views/fields/address', 'betreuung:karten'], function (Feld, Karten) {

    return class extends Feld {

        afterRender() {
            super.afterRender();
            Karten.anhaengen(this);
        }
    };
});
