/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Knopf „Kalender-Abo“ (Plan 2c.13) in der Kopfleiste der Kalenderseite, links neben der Ansichtswahl; nicht im
 * Kalender auf dem Dashboard. Beim Start geladen (metadata app/client scriptList), weil EspoCRM die Kalenderansicht
 * fest einbindet und keine eigenen Knöpfe vorsieht.
 */
Espo.loader.require(['crm:views/calendar/calendar'], function (Kalender) {

    const bisher = Kalender.prototype.afterRender;

    Kalender.prototype.afterRender = function () {
        const ergebnis = bisher.apply(this, arguments);
        const $gruppe = this.$el.find('.mode-buttons').first();

        if ($gruppe.length && !this.$el.closest('.dashlet').length && !this.$el.find('[data-name="bt-kalender-abo"]').length) {
            // neben (nicht in) der Ansichtswahl – EspoCRM baut diese beim Wechsel der Ansicht neu auf
            $('<div class="btn-group pull-right" style="margin-right: 4px"><button type="button" class="btn btn-text" data-name="bt-kalender-abo" '
                + 'title="Kalender auf Handy oder in Outlook abonnieren"><span class="fas fa-calendar-plus"></span> Kalender-Abo</button></div>')
                .on('click', 'button', () => this.createView('btKalenderAbo', 'betreuung:views/modals/kalender-abo', {}, v => v.render()))
                .insertAfter($gruppe);
        }

        return ergebnis;
    };
});
