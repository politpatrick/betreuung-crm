/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * IBAN-Liste an Institution und Kontakt (Plan 28): angezeigt in Vierergruppen, gespeichert kompakt (prüft der Server).
 */
define('betreuung:views/fields/ibans', ['views/fields/array'], function (Feld) {

    const gruppen = v => String(v ?? '').replace(/\s+/g, '').toUpperCase().replace(/(.{4})/g, '$1 ').trim();

    return class extends Feld {

        data() {
            this.translatedOptions = Object.fromEntries((this.model.get(this.name) || []).map(v => [v, gruppen(v)]));

            return super.data();
        }
    };
});
