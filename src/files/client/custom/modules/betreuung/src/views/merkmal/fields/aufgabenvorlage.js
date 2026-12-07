/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Feld „Aufgaben aus Vorlage anlegen“ am Stammblatt-Merkmal: die Auswahl ist auf Vorlagen dieser Stammblatt-Zeile
 * vorgefiltert (Filter lässt sich in der Auswahl entfernen, um alle zu sehen).
 */
define('betreuung:views/merkmal/fields/aufgabenvorlage', ['betreuung:views/fields/link'], function (LinkField) {

    return class extends LinkField {

        getSelectFilters() {
            const merkmal = this.model.get('merkmal');

            return merkmal ? {stammblattMerkmal: {type: 'equals', value: merkmal, data: {type: 'equals'}}} : null;
        }
    };
});
