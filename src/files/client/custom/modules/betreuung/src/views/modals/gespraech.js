/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Gesprächsführung Schritt für Schritt (Plan 26): je Bereich des Leitfadens ein Schritt mit den Feldern der Person und
 * der Einschätzung (Ist-Stand, Ressourcen, Wunsch), zum Schluss Zusammenfassung und Kontaktnachweis. Zurück/Weiter,
 * Fortschritt; der Entwurf bleibt im Browser (Abbrechen behält ihn, Speichern verwirft ihn). Gespeichert wird über
 * Betreuung/person/:id/gespraech/:leitfaden – nur geänderte Felder, Einschätzungen vergleicht der Server.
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

        inhalt() {
            const l = this.leitfaden;
            const schritte = l.schritte.map((s, i) => `<div class="bt-gs-schritt" data-schritt="${i}">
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
            const abschluss = `<div class="bt-gs-schritt" data-schritt="${l.schritte.length}">
                <h5>Zusammenfassung</h5><div class="bt-gs-zusammen small" style="margin-bottom: 12px"></div>
                <div class="checkbox"><label><input type="checkbox" name="kontakt" checked> Gespräch als Kontaktnachweis festhalten</label></div>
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
                    `<button type="button" class="btn btn-default" data-gehe="${i}">${i + 1}. ${esc(t)}</button>`).join('')}</div>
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

            return {felder, einschaetzungen};
        }

        /** Nur geänderte Felder (Vergleich mit den geladenen Werten). */
        geaenderteFelder(felder) {
            const norm = v => Array.isArray(v) ? [...v].sort().join('|') : String(v ?? '');

            return Object.fromEntries(Object.entries(felder).filter(([f, v]) => norm(v) !== norm(this.leitfaden.werte[f])));
        }

        zusammenfassen() {
            const s = this.stand();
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
            const daten = {felder: this.geaenderteFelder(s.felder), einschaetzungen: s.einschaetzungen};

            this.$el.find('[name="kontakt"]').is(':checked') && (daten.kontakt = {kontaktart: w('kontaktart'), datum: w('datum'),
                uhrzeit: w('uhrzeit'), dauer: parseInt(w('dauer'), 10) || 0, ort: w('ort'), notiz: w('notiz')});

            this.disableButton('speichern');
            Espo.Ajax.postRequest(`Betreuung/person/${this.model.id}/gespraech/${this.leitfadenName}`, daten).then(r => {
                this.entwurfLoeschen();
                Espo.Ui.success(`Gespräch gespeichert – ${r.felder} Angabe${r.felder === 1 ? '' : 'n'}, ${r.einschaetzungen} Einschätzung`
                    + `${r.einschaetzungen === 1 ? '' : 'en'} geändert${r.kontaktnachweisId ? ', Kontaktnachweis angelegt' : ''}`);
                this.options.nachher && this.options.nachher(r);
                this.close();
            }).catch(() => this.enableButton('speichern'));
        }
    };
});
