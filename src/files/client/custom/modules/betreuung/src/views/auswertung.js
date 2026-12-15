/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Auswertungen (Plan 14a): Zeitraum (Schnellwahl Jahr, Vorjahr, Quartal, 12 Monate oder frei), Stichtag ist das Ende.
 * Fallbelastung, Fristeneinhaltung, Vergütungen und persönliche Kontakte als Tabellen, je mit CSV-Export.
 * Admins und Büro sehen alle Mitarbeiter:innen, Betreuer:innen nur sich selbst (entscheidet der Server). Admins und Büro
 * können auf ein Team und eine Mitarbeiter:in eingrenzen und je Team statt je Mitarbeiter:in gliedern (Wunsch des
 * Nutzers, 15.12.2026; Suchfelder über betreuung:suchauswahl).
 */
define('betreuung:views/auswertung', ['view', 'betreuung:datum-eingabe', 'betreuung:suchauswahl'], function (View, Datum, Suche) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const euro = b => Number(b || 0).toLocaleString('de-DE', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' €';
    const prozent = q => q === null || q === undefined ? '–' : q + ' %';
    // Ortszeit (toISOString wäre UTC)
    const zwei = n => String(n).padStart(2, '0');
    const tag = d => `${d.getFullYear()}-${zwei(d.getMonth() + 1)}-${zwei(d.getDate())}`;

    /** Spalten je Abschnitt: [Schlüssel, Überschrift, Format] */
    const ABSCHNITTE = {
        fallbelastung: {titel: 'Fallbelastung', hinweis: 'Zum Stichtag geführte Akten je zuständiger Person; neu und beendet im Zeitraum.', spalten: [
            ['name', 'Mitarbeiter:in'], ['gefuehrt', 'Geführt'], ['mittellos', 'mittellos'], ['nichtMittellos', 'nicht mittellos'],
            ['ohneAngabe', 'ohne Angabe'], ['stationaer', 'stationär'], ['ambulant', 'andere Wohnform'], ['neu', 'neu'], ['beendet', 'beendet']]},
        fristen: {titel: 'Fristeneinhaltung', hinweis: 'Aufgaben mit Fälligkeit im Zeitraum (ohne abgebrochene). Quote: rechtzeitig erledigt unter den bis heute fälligen.',
            spalten: [['name', 'Mitarbeiter:in'], ['faellig', 'fällig'], ['rechtzeitig', 'rechtzeitig'], ['verspaetet', 'verspätet'],
                ['ueberfaellig', 'überfällig'], ['offen', 'noch offen'], ['quote', 'Quote', prozent]]},
        verguetungen: {titel: 'Vergütungen', hinweis: 'Beantragt, festgesetzt und bezahlt im Zeitraum (abgelehnte nur bei „beantragt“); offen: festgesetzt, zum Stichtag nicht bezahlt.',
            spalten: [['name', 'Mitarbeiter:in'], ['beantragt', 'beantragt', euro], ['festgesetzt', 'festgesetzt', euro], ['bezahlt', 'bezahlt', euro],
                ['staatskasse', 'davon Staatskasse', euro], ['betreuter', 'davon betreute Person', euro], ['offen', 'offen', euro],
                ['dauerTage', 'Ø Tage Antrag–Zahlung', v => v === null || v === undefined ? '–' : v]]},
        kontakte: {titel: 'Persönliche Kontakte', hinweis: 'Je zum Stichtag geführter Akte: Termine und Telefonate (gehalten) im Zeitraum; rot: kein Kontakt seit mehr als drei Monaten.',
            spalten: [['name', 'Akte'], ['userName', 'Mitarbeiter:in'], ['persoenlich', 'Termine'], ['telefonisch', 'Telefonate'], ['letzter', 'letzter Kontakt', datum]]},
    };

    return class extends View {

        templateContent = `
            <div class="page-header"><h3>Auswertungen</h3></div>
            <div class="bt-aw-kopf" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 12px">
                <input type="date" name="von" class="form-control input-sm" style="width: auto">
                <span>bis</span>
                <input type="date" name="bis" class="form-control input-sm" style="width: auto">
                <div class="btn-group">
                    <button type="button" class="btn btn-default btn-sm" data-wahl="jahr">Laufendes Jahr</button>
                    <button type="button" class="btn btn-default btn-sm" data-wahl="vorjahr">Vorjahr</button>
                    <button type="button" class="btn btn-default btn-sm" data-wahl="quartal">Letztes Quartal</button>
                    <button type="button" class="btn btn-default btn-sm" data-wahl="monate">12 Monate</button>
                </div>
                <span class="bt-aw-wer small text-muted"></span>
            </div>
            <div class="bt-aw-filter" hidden>
                <div class="btn-group bt-segment bt-aw-gliederung" role="tablist" aria-label="Gliederung">
                    <button type="button" class="btn btn-text active" data-gliederung="mitarbeiter">je Mitarbeiter:in</button>
                    <button type="button" class="btn btn-text" data-gliederung="team">je Team</button>
                </div>
                <select name="team" class="form-control input-sm" aria-label="Team"><option value="">alle Teams</option></select>
                <select name="benutzer" class="form-control input-sm" aria-label="Mitarbeiter:in"><option value="">alle Mitarbeiter:innen</option></select>
            </div>
            <div class="bt-aw"><span class="text-muted">Lade …</span></div>
            <style>.bt-aw .panel-body { overflow-x: auto; } .bt-aw td.zahl, .bt-aw th.zahl { text-align: right; white-space: nowrap; }
                .bt-aw tfoot th { border-top: 2px solid var(--default-border-color); } .bt-aw .bt-aw-rot td { color: var(--state-danger-text); }
                .bt-aw-filter:not([hidden]) { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 12px; }
                .bt-aw-filter .bt-segment { margin-bottom: 0; } .bt-aw-filter .bt-such { width: 16rem; max-width: 100%; }</style>`

        setup() {
            Datum.einrichten(this);
            const jetzt = new Date();
            this.von = `${jetzt.getFullYear()}-01-01`;
            this.bis = tag(jetzt);
            this.auswahl = {team: '', benutzer: '', gliederung: 'mitarbeiter'};
        }

        afterRender() {
            this.$el.find('[name="von"]').val(this.von).on('change', e => { this.von = e.currentTarget.value || this.von; this.laden(); });
            this.$el.find('[name="bis"]').val(this.bis).on('change', e => { this.bis = e.currentTarget.value || this.bis; this.laden(); });
            this.$el.find('[data-wahl]').on('click', e => this.waehle(e.currentTarget.dataset.wahl));
            this.$el.find('[data-gliederung]').on('click', e => {
                this.auswahl.gliederung = e.currentTarget.dataset.gliederung;
                this.$el.find('[data-gliederung]').removeClass('active').filter(e.currentTarget).addClass('active');
                this.laden();
            });
            this.$el.find('.bt-aw-filter select').on('change', e => {
                this.auswahl[e.currentTarget.name] = e.currentTarget.value;
                this.laden();
            });
            this.laden();
        }

        /** Auswahl für Team und Mitarbeiter:in einmal füllen und zu Suchfeldern machen (nur Admins und Büro) */
        filterEinrichten(optionen) {
            if (this.filterBereit) {
                return;
            }

            this.filterBereit = true;
            [['team', optionen.teams], ['benutzer', optionen.benutzer]].forEach(([name, liste]) => {
                const el = this.$el.find(`select[name="${name}"]`).get(0);

                liste.forEach(o => el.add(new Option(o.name, o.id)));
                Suche.init(el);
            });
            this.$el.find('.bt-aw-filter').prop('hidden', false);
        }

        /** Erste Spalte nach Gliederung: Mitarbeiter:in oder Team */
        spalten(a) {
            return this.daten?.auswahl?.gliederung === 'team' && a.spalten[0][1] === 'Mitarbeiter:in'
                ? [['name', 'Team'], ...a.spalten.slice(1)] : a.spalten;
        }

        waehle(wahl) {
            const j = new Date();
            const y = j.getFullYear();
            const q = Math.floor(j.getMonth() / 3);
            [this.von, this.bis] = {
                jahr: [`${y}-01-01`, tag(j)],
                vorjahr: [`${y - 1}-01-01`, `${y - 1}-12-31`],
                quartal: [tag(new Date(y, q * 3 - 3, 1)), tag(new Date(y, q * 3, 0))],
                monate: [tag(new Date(y - 1, j.getMonth(), j.getDate() + 1)), tag(j)],
            }[wahl];
            this.$el.find('[name="von"]').val(this.von);
            this.$el.find('[name="bis"]').val(this.bis);
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest('Betreuung/auswertung', {von: this.von, bis: this.bis, ...this.auswahl})
                .then(d => this.zeige(d))
                .catch(() => this.$el.find('.bt-aw').html('<span class="text-danger">Auswertung konnte nicht geladen werden.</span>'));
        }

        zeige(d) {
            this.daten = d;
            d.alle && this.filterEinrichten(d.optionen);
            this.$el.find('.bt-aw-wer').text(d.alle ? (d.auswahl.team || d.auswahl.benutzer ? 'eingegrenzt' : 'alle Mitarbeiter:innen')
                : 'nur deine Akten und Aufgaben');
            const mehrfach = d.auswahl.gliederung === 'team'
                ? ' Akten in mehreren Teams zählen in jedem Team; die Summe zählt jede Akte einmal.' : '';
            this.$el.find('.bt-aw').html(Object.entries(ABSCHNITTE).map(([k, a]) => {
                const teil = d[k];
                const summe = teil.summe ? {...teil.summe, name: 'Summe'} : null;
                const extra = k === 'fristen' ? this.tabelle([['fristart', 'Fristart'], ...a.spalten.slice(1)], teil.arten, null) : '';
                const zusatz = k === 'kontakte' ? `<p><strong>${teil.ohneKontakt}</strong> Akte(n) ohne Kontakt seit mehr als drei Monaten.</p>` : '';

                return `<div class="panel panel-default"><div class="panel-heading" style="display: flex; justify-content: space-between; align-items: center">
                        <h4 class="panel-title">${esc(a.titel)}</h4>
                        <button type="button" class="btn btn-default btn-xs" data-csv="${k}"><span class="fas fa-file-csv"></span> CSV</button></div>
                    <div class="panel-body"><p class="small text-muted">${esc(a.hinweis + (k === 'kontakte' ? '' : mehrfach))}</p>${zusatz}
                        ${this.tabelle(this.spalten(a), teil.zeilen, summe, k === 'kontakte')}${extra ? '<h5>Je Fristart</h5>' + extra : ''}</div></div>`;
            }).join(''));
            this.$el.find('[data-csv]').on('click', e => this.csv(e.currentTarget.dataset.csv));
        }

        tabelle(spalten, zeilen, summe, rot) {
            if (!zeilen.length) {
                return '<p class="text-muted">Keine Einträge im Zeitraum.</p>';
            }

            const zelle = (z, [s, , f], i) => {
                const w = f ? f(z[s]) : (z[s] ?? '');
                const inhalt = s === 'name' && z.personId ? `<a href="#Betreuter/view/${esc(z.personId)}">${esc(w)}</a>` : esc(w);

                return `<td class="${i ? 'zahl' : ''}">${inhalt}</td>`;
            };

            return `<table class="table table-condensed"><thead><tr>${spalten.map(([, t], i) => `<th class="${i ? 'zahl' : ''}">${esc(t)}</th>`).join('')}</tr></thead>
                <tbody>${zeilen.map(z => `<tr${rot && z.ohneKontakt ? ' class="bt-aw-rot"' : ''}>${spalten.map((s, i) => zelle(z, s, i)).join('')}</tr>`).join('')}</tbody>
                ${summe ? `<tfoot><tr>${spalten.map((s, i) => `<th class="${i ? 'zahl' : ''}">${esc(s[2] ? s[2](summe[s[0]]) : (summe[s[0]] ?? ''))}</th>`).join('')}</tr></tfoot>` : ''}</table>`;
        }

        csv(k) {
            const a = ABSCHNITTE[k];
            const teil = this.daten[k];
            const zahl = v => typeof v === 'number' ? String(v).replace('.', ',') : (v ?? '');
            const feld = v => /[;"\n]/.test(String(v)) ? `"${String(v).replace(/"/g, '""')}"` : String(v);
            const spalten = this.spalten(a);
            const zeilen = [spalten.map(s => s[1]), ...teil.zeilen.map(z => spalten.map(([s]) => zahl(z[s])))];
            teil.summe && zeilen.push(spalten.map(([s], i) => i ? zahl(teil.summe[s]) : 'Summe'));
            k === 'fristen' && zeilen.push([], ['Fristart', ...a.spalten.slice(1).map(s => s[1])],
                ...teil.arten.map(z => [z.fristart, ...a.spalten.slice(1).map(([s]) => zahl(z[s]))]));
            const blob = new Blob(['﻿' + zeilen.map(z => z.map(feld).join(';')).join('\r\n')], {type: 'text/csv;charset=utf-8'});
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `Auswertung_${a.titel.replace(/\s+/g, '_')}_${this.von}_${this.bis}.csv`;
            link.click();
            URL.revokeObjectURL(link.href);
        }
    };
});
