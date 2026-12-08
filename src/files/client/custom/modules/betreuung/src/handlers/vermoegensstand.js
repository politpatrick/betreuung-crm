/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Stand erfassen“ an einem Vermögensposten: neuen Stand (heute) für diesen Posten anlegen.
 */
define('betreuung:handlers/vermoegensstand', ['action-handler', 'helpers/record-modal'], function (ActionHandler, RecordModal) {

    return class extends ActionHandler {

        async erfassen() {
            const m = this.view.model;

            await new RecordModal().showCreate(this.view, {
                entityType: 'BetreuungVermoegensstand',
                attributes: {postenId: m.id, postenName: m.get('name'), stichtag: new Date().toLocaleDateString('sv-SE')},
                afterSave: () => m.fetch(),
            });
        }
    };
});
