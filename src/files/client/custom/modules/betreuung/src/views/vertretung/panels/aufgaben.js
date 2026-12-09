/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Panel an der Vertretung (Plan 14d): offene Aufgaben der vertretenen Person, fällig bis zum Ende der Vertretung
 * (überfällige zuerst). Die Zuständigkeit bleibt bei der vertretenen Person.
 */
define('betreuung:views/vertretung/panels/aufgaben', ['views/record/panels/bottom', 'betreuung:views/vertretung/aufgabenliste'],
    function (BottomPanel, Liste) {

    return class extends BottomPanel {

        templateContent = `<div class="bt-vt-aufgaben"><span class="text-muted">Lade …</span></div>`

        setup() {
            super.setup();
            this.buttonList = [{action: 'refresh', title: 'Aktualisieren', iconHtml: '<span class="fas fa-sync-alt"></span>'}];
        }

        afterRender() {
            this.laden();
        }

        actionRefresh() {
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest(`Betreuung/vertretung/${this.model.id}/aufgaben`)
                .then(l => this.$el.find('.bt-vt-aufgaben').html(Liste.html(l)))
                .catch(() => this.$el.find('.bt-vt-aufgaben').html('<span class="text-danger">Aufgaben konnten nicht geladen werden.</span>'));
        }
    };
});
