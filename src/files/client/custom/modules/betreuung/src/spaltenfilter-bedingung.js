/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Spaltenfilter (Wunsch des Nutzers): aus Feldart und Eingabe eine Filterbedingung für EspoCRM (where-Eintrag).
 * Text in Teilen, Datum in Teilen (2026, 12.2026, 10.12.2026, 10.12., mit > < >= <=), Zahlen mit Vergleich, Auswahl,
 * Ja/Nein. Verknüpfungen filtert EspoCRM nicht über den Namen – dafür übergibt der Aufrufer die IDs der Datensätze,
 * deren Name passt. Ohne Abhängigkeiten, damit es in Node testbar ist (tests/js/spaltenfilter-test.cjs).
 */
define('betreuung:spaltenfilter-bedingung', [], function () {

    const TEXT = ['varchar', 'personName', 'email', 'phone', 'url', 'text', 'wysiwyg', 'barcode'];
    const ZAHL = ['int', 'float', 'currency', 'autoincrement', 'number'];
    const zwei = n => String(n).padStart(2, '0');
    const iso = (j, m, t) => `${j}-${zwei(m)}-${zwei(t)}`;
    const letzter = (j, m) => new Date(j, m, 0).getDate();
    const verschiebe = (d, tage) => {
        const x = new Date(d + 'T12:00:00');

        x.setDate(x.getDate() + tage);

        return x.toLocaleDateString('sv-SE');
    };

    /** Zeitraum aus einer Datumsangabe in Teilen: [von, bis] (JJJJ-MM-TT) oder null */
    const zeitraum = (t, heute) => {
        let m;

        if ((m = t.match(/^(\d{4})$/))) {
            return [iso(+m[1], 1, 1), iso(+m[1], 12, 31)];
        }

        if ((m = t.match(/^(\d{1,2})\.(\d{4})$/)) || (m = t.match(/^(\d{4})-(\d{1,2})$/))) {
            const [j, mo] = m[1].length === 4 ? [+m[1], +m[2]] : [+m[2], +m[1]];

            return mo >= 1 && mo <= 12 ? [iso(j, mo, 1), iso(j, mo, letzter(j, mo))] : null;
        }

        if ((m = t.match(/^(\d{1,2})\.(\d{1,2})\.(\d{2}|\d{4})?$/))) {
            const j = m[3] ? (m[3].length === 2 ? 2000 + +m[3] : +m[3]) : +heute.slice(0, 4);
            const tag = iso(j, +m[2], +m[1]);

            return +m[2] >= 1 && +m[2] <= 12 && +m[1] >= 1 && +m[1] <= letzter(j, +m[2]) ? [tag, tag] : null;
        }

        if ((m = t.match(/^(\d{4})-(\d{2})-(\d{2})$/))) {
            return [t, t];
        }

        return null;
    };

    return {
        /** Ist mindestens ein Spaltenfilter ausgefüllt? (Zustand: Feld → Eingabe) */
        aktiv(zustand) {
            return Object.values(zustand || {}).some(w => String(w ?? '').trim() !== '');
        },

        /** Filterart je Feldart; null = nicht filterbar */
        art(defs) {
            const t = (defs || {}).type;

            return TEXT.includes(t) ? 'text'
                : ZAHL.includes(t) ? 'zahl'
                : t === 'enum' ? 'auswahl'
                : ['multiEnum', 'array', 'checklist'].includes(t) ? 'mehrfach'
                : t === 'bool' ? 'bool'
                : t === 'date' ? 'datum'
                : ['datetime', 'datetimeOptional'].includes(t) ? 'zeit'
                : ['link', 'linkOne'].includes(t) ? 'link'
                : t === 'linkMultiple' ? 'linkMultiple'
                : t === 'linkParent' ? 'linkParent'
                : null;
        },

        /** Datum in Teilen mit optionalem Vergleich: ['between', von, bis] | ['after', tag] | ['before', tag] | null */
        datumBereich(eingabe, heute) {
            const m = String(eingabe || '').trim().match(/^(>=|<=|>|<)?\s*(.+)$/);
            const r = m ? zeitraum(m[2].trim(), heute) : null;

            if (!r) {
                return null;
            }

            switch (m[1]) {
                case '>': return ['after', r[1]];
                case '>=': return ['after', verschiebe(r[0], -1)];
                case '<': return ['before', r[0]];
                case '<=': return ['before', verschiebe(r[1], 1)];
                default: return ['between', r[0], r[1]];
            }
        },

        /**
         * @param {string} art aus art()
         * @param {string} feld Feldname
         * @param {string} wert Eingabe bzw. gewählter Wert
         * @param {{heute?: string, zeitzone?: string, ids?: string[]}} [extra]
         * @return {Object|null}
         */
        bedingung(art, feld, wert, extra = {}) {
            const w = String(wert ?? '').trim();

            if (!w) {
                return null;
            }

            switch (art) {
                case 'text':
                    return {type: 'contains', attribute: feld, value: w};
                case 'auswahl':
                    return {type: 'equals', attribute: feld, value: w};
                case 'mehrfach':
                    return {type: 'arrayAnyOf', attribute: feld, value: [w]};
                case 'bool':
                    return {type: w === 'ja' ? 'isTrue' : 'isFalse', attribute: feld};
                case 'zahl': {
                    const m = w.match(/^(>=|<=|>|<|=)?\s*(-?\d+(?:[.,]\d+)?)$/);
                    const typ = {'>': 'greaterThan', '>=': 'greaterThanOrEquals', '<': 'lessThan', '<=': 'lessThanOrEquals'};

                    return m ? {type: typ[m[1]] || 'equals', attribute: feld, value: parseFloat(m[2].replace(',', '.'))} : null;
                }
                case 'datum':
                case 'zeit': {
                    const b = this.datumBereich(w, extra.heute || new Date().toLocaleDateString('sv-SE'));

                    if (!b) {
                        return null;
                    }

                    const r = {type: b[0], attribute: feld, value: b[0] === 'between' ? [b[1], b[2]] : b[1]};

                    return art === 'zeit' ? {...r, dateTime: true, timeZone: extra.zeitzone || 'Europe/Berlin'} : r;
                }
                case 'link':
                case 'linkMultiple':
                case 'linkParent': {
                    const ids = extra.ids || [];

                    if (!ids.length) {
                        return {type: 'in', attribute: 'id', value: ['--keiner--']};
                    }

                    return art === 'link' ? {type: 'in', attribute: feld + 'Id', value: ids}
                        : art === 'linkMultiple' ? {type: 'linkedWith', attribute: feld, value: ids}
                        : {type: 'in', attribute: feld + 'Id', value: ids};
                }
            }

            return null;
        },
    };
});
