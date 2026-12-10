/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * IBAN eines Kontos (Plan 28): in Detail und Liste in Vierergruppen.
 */
define('betreuung:views/fields/iban', ['views/fields/varchar'], function (Feld) {

    return class extends Feld {

        getValueForDisplay() {
            const v = super.getValueForDisplay();

            return this.isEditMode() || !v ? v : String(v).replace(/(.{4})/g, '$1 ').trim();
        }
    };
});
