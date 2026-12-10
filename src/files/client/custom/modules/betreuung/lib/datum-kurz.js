/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Kurze Zeitangabe im Verlauf und in Benachrichtigungen (views/fields/datetime-short) ohne „lesbares Datum“: statt
 * „7 Dez“ bzw. „10 Sep, 25“ das Datum im Format des CRM (07.12.2026), heute nur die Uhrzeit. Gilt, wenn das lesbare
 * Datum abgeschaltet ist (Einstellung readableDateFormatDisabled, setzt die Installation). Beim Start geladen
 * (metadata app/client scriptList), weil EspoCRM diese Ansicht fest einbindet.
 */
Espo.loader.require(['views/fields/datetime-short', 'moment'], function (Kurz, moment) {

    const bisher = Kurz.prototype.getDateStringValue;

    Kurz.prototype.getDateStringValue = function () {
        const wert = this.toApplyShort() ? this.model.get(this.name) : null;

        if (!wert || !this.getConfig().get('readableDateFormatDisabled')) {
            return bisher.call(this);
        }

        const dt = this.getDateTime();
        const m = dt.toMoment(wert);

        return m.isSame(moment().tz(dt.timeZone || 'UTC'), 'day') ? m.format(dt.timeFormat) : m.format(dt.getDateFormat());
    };
});
