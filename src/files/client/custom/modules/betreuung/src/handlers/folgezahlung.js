/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Folgezahlung“ an einer Zahlung: neue Zahlung mit denselben Angaben ab einem neuen Beginn anlegen; die bisherige
 * endet beim Speichern am Vortag (Server).
 */
define('betreuung:handlers/folgezahlung', ['action-handler', 'helpers/record-modal'], function (ActionHandler, RecordModal) {

    return class extends ActionHandler {

        async anlegen() {
            const m = this.view.model;
            const tag = d => { const x = new Date(d + 'T12:00:00'); x.setDate(x.getDate() + 1); return x.toISOString().slice(0, 10); };
            const felder = ['name', 'richtung', 'partnerType', 'partnerId', 'partnerName', 'betrag', 'turnus', 'weiterbewilligung',
                'betreuterId', 'betreuterName', 'assignedUserId', 'assignedUserName', 'teamsIds', 'teamsNames'];
            const attribute = {};

            felder.forEach(f => attribute[f] = m.get(f));
            Object.assign(attribute, {
                vorgaengerId: m.id,
                vorgaengerName: m.get('name'),
                beginn: m.get('ende') ? tag(m.get('ende')) : new Date().toLocaleDateString('sv-SE'),
                ende: null,
            });

            await new RecordModal().showCreate(this.view, {
                entityType: 'BetreuungZahlung',
                attributes: attribute,
                afterSave: () => m.fetch(),
            });
        }
    };
});
