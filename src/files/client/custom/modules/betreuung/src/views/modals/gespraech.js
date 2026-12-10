/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Gesprächsführung Schritt für Schritt (Plan 26): je Bereich des Leitfadens ein Schritt mit den Feldern der Person und
 * der Einschätzung (Ist-Stand, Ressourcen, Wunsch), zum Schluss Zusammenfassung und Kontaktnachweis. Zurück/Weiter,
 * Fortschritt; der Entwurf bleibt im Browser (Abbrechen behält ihn, Speichern verwirft ihn). Gespeichert wird über
 * Betreuung/person/:id/gespraech/:leitfaden – nur geänderte Felder, Einschätzungen vergleicht der Server.
 * Leitfäden der Art „bericht“ (Jahresbericht-Gespräch, Plan 26b): je Abschnitt Hinweis, die vorgesehenen Perspektiven,
 * darunter die Vorjahresantwort („übernehmen“) und Angaben aus der Akte; im Abschluss die Empfehlung. Der Kontaktnachweis
 * trägt die Antworten und wird immer angelegt.
 */
define('betreuung:views/modals/gespraech', ['views/modal', 'betreuung:suchauswahl', 'betreuung:datum-eingabe'], function (ModalView, Suche, Datum) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const heute = () => new Date().toLocaleDateString('sv-SE');
    const LISTEN = {diagnose: 'Diagnosen', medikament: 'Medikamente', allergie: 'Allergien', hilfsmittel: 'Hilfsmittel'};
    const TEILE = [['istStand', 'Ist-Stand'], ['ressourcen', 'Ressourcen'], ['wunsch', 'Wunsch der Person']];

    return class extends ModalView {

        className = 'dialog dialog-record'

        setup() {
            Datum.einrichten(this);
            this.leitfadenName = this.options.leitfaden;
            this.schluessel = `bt-gespraech-${this.leitfadenName}-${this.model.id}`;
            this.schritt = 0;
            this.headerText = (this.options.titel || 'Gespräch') + ' – ' + this.model.get('name');
            this.buttonList = [
                {name: 'zurueck', label: 'Zurück'},
                {name: 'weiter', label: 'Weiter', style: 'primary'},
                {name: 'speichern', label: 'Speichern', style: 'primary', hidden: true},
                {name: 'cancel', label: 'Abbrechen'},
            ];
            // Inhalt erst nach dem Laden: der Dialog braucht sein Template beim Aufbau, darum ein Rahmen, der dann gefüllt wird
            this.templateContent = '<div class="bt-gs-rahmen"><span class="text-muted">Lade …</span></div>';
            this.geladen = Espo.Ajax.getRequest(`Betreuung/person/${this.model.id}/gespraech/${this.leitfadenName}`).then(l => {
                this.leitfaden = l;
                this.isRendered() && this.fuellen();
            });
        }

        /** Eingabe für ein Feld der Person nach seinem Typ in entityDefs. */
        eingabe(feld, wert) {
            const defs = this.getMetadata().get(['entityDefs', 'Betreuter', 'fields', feld]) || {};
            const option = o => this.getLanguage().translateOption(o, feld, 'Betreuter');

            switch (defs.type) {
                case 'enum':
                    return `<select class="form-control" data-feld="${esc(feld)}">${(defs.options || []).map(o =>
                        `<option value="${esc(o)}"${o === (wert ?? '') ? ' selected' : ''}>${esc(option(o))}</option>`).join('')}</select>`;
                case 'multiEnum':
                    return `<div data-feld="${esc(feld)}" data-mehrfach="1">${(defs.options || []).map(o => `<label class="checkbox-inline"
                        style="margin-left: 0; margin-right: 12px"><input type="checkbox" value="${esc(o)}"${(wert || []).includes(o) ? ' checked' : ''}>
                        ${esc(option(o))}</label>`).join('')}</div>`;
                case 'text':
                    return `<textarea class="form-control" rows="2" data-feld="${esc(feld)}">${esc(wert)}</textarea>`;
                case 'date':
                    return `<input type="date" class="form-control" style="width: auto" data-feld="${esc(feld)}" value="${esc(wert)}">`;
                case 'int':
                    return `<input type="number" class="form-control" style="width: 8em" data-feld="${esc(feld)}" value="${esc(wert)}">`;
                default:
                    return `<input class="form-control" data-feld="${esc(feld)}" value="${esc(wert)}">`;
            }
        }

        /** Schritt eines Bericht-Leitfadens: Abschnitte mit Perspektiven, Vorjahr und Akte. */
        berichtSchritt(s, i) {
            const l = this.leitfaden;

            return `<div class="bt-gs-schritt" data-schritt="${i}">${s.abschnitte.map(a => `<div class="panel panel-default bt-gs-abschnitt"
                data-nr="${esc(a.nr)}"><div class="panel-heading"><b>${esc(a.nr)} ${esc(a.titel)}</b></div><div class="panel-body">
                <div class="small text-muted" style="margin-bottom: 8px">${esc(a.hinweis)}</div>
                ${a.akte.length ? `<div class="well well-sm small" style="white-space: pre-line; margin-bottom: 8px">${a.akte.map(x =>
                    `<b>${esc(x.label)}:</b> ${esc(x.wert)}`).join('\n')}</div>` : ''}
                ${a.perspektiven.map(p => `<div class="form-group"><label class="control-label">${esc(l.perspektiven[p])}</label>
                    <textarea class="form-control" rows="2" data-persp="${p}"></textarea>
                    ${a.vorjahr[p] ? `<div class="small text-muted bt-gs-vorjahr">Vorjahr: <span>${esc(a.vorjahr[p])}</span>
                        <a role="button" data-uebernehmen="${p}">übernehmen</a></div>` : ''}</div>`).join('')}
                </div></div>`).join('')}</div>`;
        }

        inhalt() {
            const l = this.leitfaden;
            const bericht = l.art === 'bericht';
            const schritte = bericht ? l.schritte.map((s, i) => this.berichtSchritt(s, i)).join('') : l.schritte.map((s, i) => `<div class="bt-gs-schritt" data-schritt="${i}">
                ${s.zeilen.map(z => `<div class="panel panel-default"><div class="panel-heading"><b>${esc(z.merkmal)}</b></div><div class="panel-body">
                    ${z.felder.length ? `<div class="bt-gs-felder">${z.felder.map(f => `<div class="form-group">
                        <label class="control-label">${esc(this.translate(f, 'fields', 'Betreuter'))}</label>${this.eingabe(f, l.werte[f])}</div>`).join('')}</div>` : ''}
                    ${Object.keys(z.angaben || {}).length || z.beteiligte.length ? `<div class="text-muted small" style="margin-bottom: 8px">
                        ${Object.entries(z.angaben || {}).map(([k, n]) => `${n} ${esc(LISTEN[k] || k)}`).join(' · ')}
                        ${z.beteiligte.length ? (Object.keys(z.angaben || {}).length ? ' · ' : '') + esc(z.beteiligte.join(', ')) : ''}
                        <span class="text-muted">(bearbeiten in der Akte)</span></div>` : ''}
                    <div class="bt-gs-einsch" data-bereich="${esc(s.bereich)}" data-merkmal="${esc(z.merkmal)}">
                        ${TEILE.map(([t, lab]) => `<div class="form-group"><label class="control-label">${lab}</label>
                            <textarea class="form-control" rows="2" data-teil="${t}">${esc(z.einschaetzung[t])}</textarea></div>`).join('')}
                        ${z.einschaetzung.seit ? `<div class="small text-muted">Einschätzung seit ${esc(z.einschaetzung.seit.split('-').reverse().join('.'))}
                            – geänderte Angaben werden ein neuer Stand ab heute</div>` : ''}</div>
                </div></div>`).join('')}</div>`).join('');
            const arten = (this.getMetadata().get(['entityDefs', 'Meeting', 'fields', 'kontaktart', 'options']) || []).filter(Boolean);
            const empfehlung = bericht ? `<h5>Einschätzung (7.3)</h5>${l.empfehlung.optionen.map((o, i) => `<div class="radio"><label>
                <input type="radio" name="empfehlung" value="${i}"${l.empfehlung.vorjahr === i ? ' checked' : ''}> ${esc(o)}</label></div>`).join('')}
                ${l.vorjahrDatum ? `<div class="small text-muted">Vorbelegt aus dem Gespräch vom ${esc(l.vorjahrDatum.split('-').reverse().join('.'))}</div>` : ''}` : '';
            const abschluss = `<div class="bt-gs-schritt" data-schritt="${l.schritte.length}">
                <h5>Zusammenfassung</h5><div class="bt-gs-zusammen small" style="margin-bottom: 12px"></div>${empfehlung}
                ${this.options.kontaktnachweisId ? '<div class="text-muted small">Die Änderungen werden am Kontaktnachweis des Erstgesprächs vermerkt.</div>' : ''}
                <div class="checkbox${bericht || this.options.kontaktnachweisId ? ' hidden' : ''}"><label><input type="checkbox" name="kontakt"
                    ${this.options.kontaktnachweisId ? '' : 'checked'}> Gespräch als Kontaktnachweis festhalten</label></div>
                <div class="row bt-gs-kontakt">
                    <div class="col-sm-4 form-group"><label class="control-label">Art</label><select class="form-control" name="kontaktart">
                        ${arten.map(a => `<option${a === 'Hausbesuch' ? ' selected' : ''}>${esc(a)}</option>`).join('')}</select></div>
                    <div class="col-sm-3 form-group"><label class="control-label">Datum</label><input type="date" class="form-control" name="datum" value="${heute()}"></div>
                    <div class="col-sm-2 form-group"><label class="control-label">Uhrzeit</label><input class="form-control" name="uhrzeit" placeholder="10:00"></div>
                    <div class="col-sm-3 form-group"><label class="control-label">Dauer (Min.)</label><input type="number" class="form-control" name="dauer" value="45"></div>
                    <div class="col-sm-12 form-group"><label class="control-label">Ort</label><input class="form-control" name="ort"></div>
                    <div class="col-sm-12 form-group"><label class="control-label">Notiz zum Gespräch</label><textarea class="form-control" rows="3" name="notiz"></textarea></div>
                </div></div>`;

            return `<style>.bt-gs .bt-gs-schritt { display: none; } .bt-gs .bt-gs-schritt.aktiv { display: block; }
                    .bt-gs .bt-gs-felder { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 16px; }
                    .bt-gs .bt-gs-weg { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 12px; }
                    .bt-gs .bt-gs-weg .btn { padding: 2px 8px; font-size: 12px; }</style>
                <div class="bt-gs"><div class="bt-gs-weg">${[...l.schritte.map(s => s.label), 'Abschluss'].map((t, i) =>
                    `<button type="button" class="btn btn-default" data-gehe="${i}">${bericht ? '' : (i + 1) + '. '}${esc(t)}</button>`).join('')}</div>
                    <div class="bt-gs-entwurf hidden alert alert-info small"></div>${schritte}${abschluss}</div>`;
        }

        afterRender() {
            this.leitfaden && this.fuellen();
        }

        fuellen() {
            this.$el.find('.bt-gs-rahmen').html(this.inhalt());
            this.$el.find('select[data-feld], select[name="kontaktart"]').each((i, el) => Suche.init(el));
            this.$el.find('.bt-gs-weg').on('click', '[data-gehe]', e => this.gehe(+e.currentTarget.dataset.gehe));
            this.$el.find('[name="kontakt"]').on('change', e => this.$el.find('.bt-gs-kontakt').toggleClass('hidden', !e.currentTarget.checked));
            this.$el.find('.bt-gs-kontakt').toggleClass('hidden', !this.$el.find('[name="kontakt"]').is(':checked'));
            this.$el.find('[data-uebernehmen]').on('click', e => {
                const $f = $(e.currentTarget).closest('.form-group');

                $f.find('textarea').val($f.find('.bt-gs-vorjahr span').text()).trigger('input');
            });
            this.$el.find('.bt-gs').on('change input', () => this.entwurfSichern());
            this.entwurfAnbieten();
            this.gehe(this.schritt);
        }

        gehe(i) {
            const letzter = this.leitfaden.schritte.length;

            this.schritt = Math.max(0, Math.min(letzter, i));
            this.$el.find('.bt-gs-schritt').removeClass('aktiv').filter(`[data-schritt="${this.schritt}"]`).addClass('aktiv');
            this.$el.find('.bt-gs-weg .btn').removeClass('active btn-primary').filter(`[data-gehe="${this.schritt}"]`).addClass('active btn-primary');
            this.schritt === letzter ? (this.hideButton('weiter'), this.showButton('speichern')) : (this.showButton('weiter'), this.hideButton('speichern'));
            this.schritt === 0 ? this.disableButton('zurueck') : this.enableButton('zurueck');
            this.schritt === letzter && this.zusammenfassen();
            this.$el.closest('.modal-body').scrollTop(0);
        }

        actionWeiter() {
            this.gehe(this.schritt + 1);
        }

        actionZurueck() {
            this.gehe(this.schritt - 1);
        }

        /** Aktueller Stand der Eingaben. */
        stand() {
            const felder = {};

            this.$el.find('[data-feld]').each((i, el) => {
                const $el = $(el);

                felder[el.dataset.feld] = el.dataset.mehrfach ? $el.find('input:checked').get().map(x => x.value) : $el.val();
            });

            const einschaetzungen = this.$el.find('.bt-gs-einsch').get().map(el => Object.fromEntries([['bereich', el.dataset.bereich],
                ['merkmal', el.dataset.merkmal], ...TEILE.map(([t]) => [t, $(el).find(`[data-teil="${t}"]`).val()])]));

            const antworten = Object.fromEntries(this.$el.find('.bt-gs-abschnitt').get().map(el => [el.dataset.nr,
                Object.fromEntries($(el).find('[data-persp]').get().map(t => [t.dataset.persp, t.value]))]));
            const gewaehlt = this.$el.find('[name="empfehlung"]:checked').val();

            return {felder, einschaetzungen, antworten, empfehlung: gewaehlt === undefined ? null : +gewaehlt};
        }

        /** Nur geänderte Felder (Vergleich mit den geladenen Werten). */
        geaenderteFelder(felder) {
            const norm = v => Array.isArray(v) ? [...v].sort().join('|') : String(v ?? '');

            return Object.fromEntries(Object.entries(felder).filter(([f, v]) => norm(v) !== norm(this.leitfaden.werte[f])));
        }

        zusammenfassen() {
            const s = this.stand();

            if (this.leitfaden.art === 'bericht') {
                const gefuellt = Object.entries(s.antworten).filter(([nr, a]) => Object.values(a).some(v => v.trim())).map(([nr]) => nr);

                this.$el.find('.bt-gs-zusammen').html(gefuellt.length
                    ? `<b>Beantwortete Abschnitte (${gefuellt.length}):</b> ${esc(gefuellt.join(', '))}`
                    : '<span class="text-muted">Noch keine Antworten.</span>');

                return;
            }

            const felder = Object.keys(this.geaenderteFelder(s.felder)).map(f => this.translate(f, 'fields', 'Betreuter'));
            const vorher = Object.fromEntries(this.leitfaden.schritte.flatMap(x => x.zeilen.map(z => [x.bereich + '|' + z.merkmal, z.einschaetzung])));
            const einsch = s.einschaetzungen.filter(e => TEILE.some(([t]) => (e[t] || '').trim() !== ((vorher[e.bereich + '|' + e.merkmal] || {})[t] || '').trim()))
                .map(e => e.merkmal);

            this.$el.find('.bt-gs-zusammen').html(felder.length || einsch.length
                ? `${felder.length ? `<div><b>Geänderte Angaben:</b> ${esc(felder.join(', '))}</div>` : ''}
                    ${einsch.length ? `<div><b>Neue Einschätzungen:</b> ${esc(einsch.join(', '))}</div>` : ''}`
                : '<span class="text-muted">Keine Änderungen – alles bestätigt.</span>');
        }

        entwurfSichern() {
            try {
                localStorage.setItem(this.schluessel, JSON.stringify({zeit: Date.now(), schritt: this.schritt, ...this.stand()}));
            } catch (e) {}
        }

        entwurfAnbieten() {
            let e = null;

            try {
                e = JSON.parse(localStorage.getItem(this.schluessel) || 'null');
            } catch (x) {}

            if (!e) {
                return;
            }

            const $hinweis = this.$el.find('.bt-gs-entwurf').removeClass('hidden').html(`Es gibt einen nicht gespeicherten Entwurf vom
                ${new Date(e.zeit).toLocaleString('de-DE')}. <a role="button" data-entwurf="laden">Fortsetzen</a> ·
                <a role="button" data-entwurf="verwerfen">Verwerfen</a>`);

            $hinweis.on('click', '[data-entwurf]', ev => {
                ev.currentTarget.dataset.entwurf === 'laden' ? this.entwurfLaden(e) : this.entwurfLoeschen();
                $hinweis.addClass('hidden');
            });
        }

        entwurfLaden(e) {
            Object.entries(e.felder || {}).forEach(([f, v]) => {
                const $el = this.$el.find(`[data-feld="${f}"]`);

                if ($el.data('mehrfach')) {
                    $el.find('input').each((i, x) => x.checked = (v || []).includes(x.value));
                } else if ($el.is('select')) {
                    Suche.setValue($el.get(0), v ?? '');
                } else {
                    $el.val(v ?? '');
                }
            });
            Object.entries(e.antworten || {}).forEach(([nr, a]) => Object.entries(a).forEach(([p, v]) =>
                this.$el.find('.bt-gs-abschnitt').filter((i, el) => el.dataset.nr === nr).find(`[data-persp="${p}"]`).val(v)));
            e.empfehlung !== null && e.empfehlung !== undefined && this.$el.find(`[name="empfehlung"][value="${e.empfehlung}"]`).prop('checked', true);
            (e.einschaetzungen || []).forEach(x => {
                const $z = this.$el.find('.bt-gs-einsch').filter((i, el) => el.dataset.bereich === x.bereich && el.dataset.merkmal === x.merkmal);
                TEILE.forEach(([t]) => $z.find(`[data-teil="${t}"]`).val(x[t] ?? ''));
            });
            this.gehe(e.schritt || 0);
        }

        entwurfLoeschen() {
            try {
                localStorage.removeItem(this.schluessel);
            } catch (e) {}
        }

        actionSpeichern() {
            const s = this.stand();
            const w = n => (this.$el.find(`[name="${n}"]`).val() || '').trim();
            const daten = this.leitfaden.art === 'bericht' ? {antworten: s.antworten, empfehlung: s.empfehlung}
                : {felder: this.geaenderteFelder(s.felder), einschaetzungen: s.einschaetzungen};

            this.options.kontaktnachweisId && (daten.kontaktnachweisId = this.options.kontaktnachweisId);
            this.$el.find('[name="kontakt"]').is(':checked') && (daten.kontakt = {kontaktart: w('kontaktart'), datum: w('datum'),
                uhrzeit: w('uhrzeit'), dauer: parseInt(w('dauer'), 10) || 0, ort: w('ort'), notiz: w('notiz')});

            this.disableButton('speichern');
            Espo.Ajax.postRequest(`Betreuung/person/${this.model.id}/gespraech/${this.leitfadenName}`, daten).then(r => {
                this.entwurfLoeschen();
                Espo.Ui.success(this.leitfaden.art === 'bericht'
                    ? `Gespräch gespeichert – ${r.abschnitte} Abschnitt${r.abschnitte === 1 ? '' : 'e'} beantwortet; sie füllen den Jahresbericht`
                    : `Gespräch gespeichert – ${r.felder} Angabe${r.felder === 1 ? '' : 'n'}, ${r.einschaetzungen} Einschätzung`
                        + `${r.einschaetzungen === 1 ? '' : 'en'} geändert${r.kontaktnachweisId ? ', Kontaktnachweis angelegt' : ''}`);
                this.options.nachher && this.options.nachher(r);
                this.close();
            }).catch(() => this.enableButton('speichern'));
        }
    };
});
