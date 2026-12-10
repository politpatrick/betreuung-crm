/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Datumsfelder in eigenen Masken im Format des CRM (31.12.2026) statt im Format der Browsersprache: Jedes
 * <input type="date"> einer Ansicht wird zum Textfeld mit dem Kalender von EspoCRM. Der Code der Masken bleibt
 * unverändert – value/val() liefern und nehmen weiter ISO (2026-12-31), angezeigt und getippt wird TT.MM.JJJJ
 * (auch 1.2.26). Felder, die später ins HTML kommen (Zeilen, Rückfragen), werden ebenfalls umgestellt.
 * Aufruf im setup() der Ansicht: Datum.einrichten(this).
 */
define('betreuung:datum-eingabe', ['moment'], function (moment) {

    const ISO = 'YYYY-MM-DD';
    const nativ = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

    const lesen = (text, format) => {
        const s = String(text || '').trim();

        if (!s) {
            return '';
        }

        const m = moment(s, [format, 'D.M.YYYY', 'D.M.YY', ISO], true);

        return m.isValid() ? m.format(ISO) : '';
    };

    const sprache = view => {
        const lang = view.getConfig().get('language');
        const dates = $.fn.datepicker.dates;

        if (!(lang in dates)) {
            const l = view.getLanguage();
            dates[lang] = {
                days: l.get('Global', 'lists', 'dayNames'), daysShort: l.get('Global', 'lists', 'dayNamesShort'),
                daysMin: l.get('Global', 'lists', 'dayNamesMin'), months: l.get('Global', 'lists', 'monthNames'),
                monthsShort: l.get('Global', 'lists', 'monthNamesShort'), today: l.translate('Today'), clear: l.translate('Clear'),
            };
        }

        return lang;
    };

    const umstellen = (el, view) => {
        const format = view.getDateTime().dateFormat || 'DD.MM.YYYY';
        const iso = nativ.get.call(el);

        el.type = 'text';
        el.autocomplete = 'off';
        el.placeholder = el.placeholder || 'TT.MM.JJJJ';
        el.size = 10;
        el.dataset.btDatum = '1';

        // Nach außen ISO, im Feld TT.MM.JJJJ; der Setter nimmt beides (der Kalender schreibt ISO, s. format unten).
        Object.defineProperty(el, 'value', {
            configurable: true,
            get() {
                return lesen(nativ.get.call(this), format);
            },
            set(v) {
                const i = lesen(v, format);
                nativ.set.call(this, i ? moment(i, ISO).format(format) : '');
            },
        });
        el.value = iso;

        const modal = el.closest('.modal-body');

        $(el).datepicker({
            autoclose: true, todayHighlight: true, keyboardNavigation: true, forceParse: false, todayBtn: 'linked',
            weekStart: view.getDateTime().weekStart, orientation: 'bottom auto', maxViewMode: 2,
            container: modal ? $(modal) : 'body', language: sprache(view),
            templates: {leftArrow: '<span class="fas fa-chevron-left fa-sm"></span>', rightArrow: '<span class="fas fa-chevron-right fa-sm"></span>'},
            format: {
                toDisplay: d => moment.utc(d).format(ISO),
                toValue: s => {
                    const i = lesen(s, format);

                    return i ? moment.utc(i, ISO).toDate() : null;
                },
            },
        }).on('click', () => $(el).datepicker('show'));
    };

    const alle = (root, view) => root && root.querySelectorAll('input[type="date"]').forEach(el => umstellen(el, view));

    return {
        einrichten(view) {
            let beobachter = null;

            view.on('after:render', () => {
                alle(view.element, view);

                if (!beobachter && view.element) {
                    beobachter = new MutationObserver(() => alle(view.element, view));
                    beobachter.observe(view.element, {childList: true, subtree: true});
                }
            });

            view.once('remove', () => beobachter && beobachter.disconnect());
        },

        /** Für Tests: Text im Feld → ISO. */
        lesen,
    };
});
