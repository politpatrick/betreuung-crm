/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Serienbrief“ in der Liste der betreuten Personen; markierte Personen werden als Auswahl übernommen.
 */
define('betreuung:handlers/serienbrief', ['action-handler'], function (ActionHandler) {

    return class extends ActionHandler {

        oeffnen() {
            const liste = this.view.getView('list');
            const markiert = liste && liste.checkedList ? [...liste.checkedList] : [];
            this.view.createView('serienbrief', 'betreuung:views/modals/serienbrief', {markiert}, v => v.render());
        }
    };
});
