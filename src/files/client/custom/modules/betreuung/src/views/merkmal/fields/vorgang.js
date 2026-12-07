/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Feld „Vorgang“ am Stammblatt-Merkmal: Auswahl auf die Vorgänge der betreuten Person vorgefiltert; „+“ legt einen neuen
 * Vorgang für diese Person an (das Thema setzt der Server beim Speichern des Merkmals).
 */
define('betreuung:views/merkmal/fields/vorgang', ['betreuung:views/fields/link'], function (LinkField) {

    return class extends LinkField {

        getSelectFilters() {
            const id = this.model.get('betreuterId');

            return id ? {betreuter: {type: 'equals', attribute: 'betreuterId', value: id,
                data: {type: 'is', nameValue: this.model.get('betreuterName')}}} : null;
        }

        getCreateAttributes() {
            return {betreuterId: this.model.get('betreuterId'), betreuterName: this.model.get('betreuterName'),
                status: 'Offen', name: this.model.get('merkmal') || ''};
        }
    };
});
