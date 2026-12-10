/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Erstgespräch nach dem Formular „Erstgespräch und Stammblatt“ (Teil A): Reiter A1 Eckdaten, A2 Ankommen, A3 Sicht der
 * Person, A4 Akutcheck, A5 Absprachen. Sicht, Verständigung und Absprachen sind vorbelegt aus der Akte und werden dort
 * gespeichert; dazu entstehen der Termin „Erstgespräch“, je Akut-Thema mit Bedarf eine Aufgabe und der nächste Termin.
 */
define('betreuung:views/modals/erstgespraech', ['views/modal', 'betreuung:datum-eingabe'], function (ModalView, Datum) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '–';
    const heute = () => new Date().toLocaleDateString('sv-SE');
    const REITER = [['a1', 'A1 Eckdaten'], ['a2', 'A2 Ankommen'], ['a3', 'A3 Sicht'], ['a4', 'A4 Akutcheck'], ['a5', 'A5 Absprachen']];
    const SICHT = ['sichtGut', 'sichtBelastung', 'sichtKoennen', 'sichtBleiben', 'sichtUnterstuetzung', 'sichtKeineEinmischung',
        'sichtPersonen', 'sichtBetreuung'];

    return class extends ModalView {

        className = 'dialog dialog-record'

        setup() {
            Datum.einrichten(this);
            this.headerText = 'Erstgespräch – ' + this.model.get('name');
            this.buttonList = [{name: 'speichern', label: 'Erstgespräch speichern', style: 'primary'}, {name: 'cancel', label: 'Abbrechen'}];
            this.katalog = this.getMetadata().get(['app', 'betreuungErstgespraech']) || {ankommen: [], akutcheck: []};
            // in setup() setzen: ein Getter würde vom Instanzfeld templateContent der Basisklasse verdeckt
            this.templateContent = this.inhalt();
        }

        feld(name) {
            return this.translate(name, 'fields', 'Betreuter');
        }

        inhalt() {
            const m = this.model;
            const plus3 = d => { if (!d) return ''; const x = new Date(d + 'T12:00:00'); x.setMonth(x.getMonth() + 3); return x.toISOString().slice(0, 10); };
            const optionen = this.getMetadata().get(['entityDefs', 'Betreuter', 'fields', 'verstaendigung', 'options']) || [];
            const ta = (name, wert, zeilen = 2) => `<textarea class="form-control" name="${name}" rows="${zeilen}">${esc(wert)}</textarea>`;
            const zeile = (label, inhalt) => `<div class="form-group"><label class="control-label">${esc(label)}</label>${inhalt}</div>`;

            return `<style>.bt-eg .bt-eg-teil { display: none; } .bt-eg .bt-eg-teil.aktiv { display: block; }
                    .bt-eg .bt-eg-reiter { margin-bottom: 12px; display: flex; flex-wrap: wrap; gap: 4px; }
                    .bt-eg table td { vertical-align: middle; } .bt-eg .bt-eg-eck td:first-child { opacity: .7; width: 45%; }</style>
                <div class="bt-eg">
                <div class="bt-eg-reiter btn-group">${REITER.map(([k, l], i) => `<button type="button" class="btn btn-default btn-sm${i ? '' : ' active'}"
                    data-teil="${k}">${l}</button>`).join('')}</div>

                <div class="bt-eg-teil aktiv" data-teil="a1">
                    <div class="row"><div class="col-sm-4">${zeile('Datum', `<input type="date" class="form-control" name="datum" value="${heute()}">`)}</div>
                        <div class="col-sm-4">${zeile('Uhrzeit', '<input type="time" class="form-control" name="uhrzeit">')}</div>
                        <div class="col-sm-4">${zeile('Dauer (Minuten)', '<input type="number" min="0" step="5" class="form-control" name="dauer">')}</div></div>
                    <div class="row"><div class="col-sm-6">${zeile('Ort', `<input class="form-control" name="ort" list="bt-eg-orte">
                        <datalist id="bt-eg-orte"><option>Hausbesuch</option><option>Im Büro</option><option>Klinik/Heim</option><option>Video</option></datalist>`)}</div>
                        <div class="col-sm-6">${zeile('Weitere Anwesende (auf wessen Wunsch?)', '<input class="form-control" name="anwesende">')}</div></div>
                    <table class="table table-condensed bt-eg-eck"><tbody>
                        <tr><td>Gericht / Aktenzeichen</td><td>${esc(m.get('betreuungsgerichtName') || '–')} / ${esc(m.get('aktenzeichen') || '–')}</td></tr>
                        <tr><td>Datum der Bestellung</td><td>${datum(m.get('bestellungsdatum'))}</td></tr>
                        <tr><td>Anfangsbericht fällig (3 Monate, § 1863 Abs. 1 BGB)</td><td>${datum(plus3(m.get('bestellungsdatum')))}</td></tr>
                        <tr><td>Überprüfung der Betreuung bis</td><td>${datum(m.get('ueberpruefungBis'))}</td></tr>
                        <tr><td>Aufgabenbereiche (laut Beschluss)</td><td>${esc((m.get('aufgabenkreise') || []).join(', ') || '–')}</td></tr>
                        <tr><td>Einwilligungsvorbehalt</td><td>${m.get('einwilligungsvorbehalt') ? 'ja' + (m.get('einwilligungsvorbehaltUmfang') ? ', für: ' + esc(m.get('einwilligungsvorbehaltUmfang')) : '') : 'nein'}</td></tr>
                    </tbody></table>
                    <p class="small text-muted">Eckdaten änderst du an der Person (Bereich „Betreuung“).</p>
                    ${zeile('Verständigung', optionen.map(o => `<label class="checkbox-inline"><input type="checkbox" name="verstaendigung" value="${esc(o)}"
                        ${(m.get('verstaendigung') || []).includes(o) ? 'checked' : ''}> ${esc(o)}</label>`).join(' '))}
                    ${zeile(this.feld('sprache'), `<input class="form-control" name="sprache" value="${esc(m.get('sprache'))}">`)}
                </div>

                <div class="bt-eg-teil" data-teil="a2">${this.katalog.ankommen.map(a => `<div class="checkbox"><label>
                    <input type="checkbox" name="ankommen" value="${esc(a)}"> ${esc(a)}</label></div>`).join('')}</div>

                <div class="bt-eg-teil" data-teil="a3"><p class="small text-muted">In den Worten der Person (§ 1821 Abs. 2 BGB) – wird in der Akte gespeichert.</p>
                    ${SICHT.map(f => zeile(this.feld(f), ta(f, m.get(f)))).join('')}</div>

                <div class="bt-eg-teil" data-teil="a4"><table class="table table-condensed"><thead><tr><th>Thema</th><th>Handlungsbedarf</th>
                    <th>Nächster Schritt</th><th style="width: 140px">bis</th></tr></thead><tbody>
                    ${this.katalog.akutcheck.map((a, i) => `<tr data-akut="${i}"><td>${esc(a.thema)}</td>
                        <td style="white-space: nowrap"><label class="radio-inline"><input type="radio" name="akut${i}" value="ja"> ja</label>
                            <label class="radio-inline"><input type="radio" name="akut${i}" value="nein"> nein</label></td>
                        <td><input class="form-control input-sm" name="schritt${i}"></td>
                        <td><input type="date" class="form-control input-sm" name="frist${i}"></td></tr>`).join('')}</tbody></table>
                    <p class="small text-muted">Je „ja“ entsteht eine Aufgabe mit hoher Priorität (ohne Datum in drei Tagen), an der passenden
                        Stammblatt-Zeile und im Themen-Vorgang. „nein“ wird im Termin als geprüft festgehalten.</p></div>

                <div class="bt-eg-teil" data-teil="a5">
                    ${zeile('Erreichbarkeit und bevorzugte Kontaktform', ta('erreichbarkeit', m.get('erreichbarkeit')))}
                    ${zeile('Häufigkeit und Ort der Kontakte', ta('kontaktvereinbarung', m.get('kontaktvereinbarung')))}
                    ${zeile('Was erledige ich bis wann?', ta('zusagen', ''))}
                    ${zeile('Was übernimmt die Person selbst?', ta('selbstUebernimmt', m.get('selbstUebernimmt')))}
                    <div class="row"><div class="col-sm-6">${zeile('Nächster Termin', '<input type="date" class="form-control" name="naechsterDatum">')}</div>
                        <div class="col-sm-6">${zeile('Uhrzeit', '<input type="time" class="form-control" name="naechsterZeit">')}</div></div>
                    ${zeile('Mein persönlicher Eindruck (Beobachtung, getrennt von Deutung)', ta('eindruck', '', 3))}
                </div>
                <div class="checkbox" style="margin-top: 12px"><label><input type="checkbox" name="stammdatenDanach" checked>
                    Danach die Stammdaten erfassen (Schritt für Schritt; hängt am Kontaktnachweis des Erstgesprächs)</label></div></div>`;
        }

        afterRender() {
            this.$el.find('.bt-eg-reiter').on('click', 'button', e => {
                const teil = e.currentTarget.dataset.teil;

                this.$el.find('.bt-eg-reiter button').removeClass('active').filter(`[data-teil="${teil}"]`).addClass('active');
                this.$el.find('.bt-eg-teil').removeClass('aktiv').filter(`[data-teil="${teil}"]`).addClass('aktiv');
            });
        }

        actionSpeichern() {
            const $ = sel => this.$el.find(sel);

            // ohne dargestelltes Formular nichts speichern (leere Werte würden die Akte überschreiben)
            if (!$('.bt-eg [name="datum"]').length) {
                return;
            }

            const wert = n => ($(`[name="${n}"]`).val() || '').trim();
            const person = {verstaendigung: $('[name="verstaendigung"]:checked').get().map(e => e.value), sprache: wert('sprache')};

            [...SICHT, 'erreichbarkeit', 'kontaktvereinbarung', 'selbstUebernimmt'].forEach(f => person[f] = wert(f));

            const akut = this.katalog.akutcheck.map((a, i) => {
                const antwort = $(`[name="akut${i}"]:checked`).val();

                return antwort ? {thema: a.thema, bedarf: antwort === 'ja', schritt: wert('schritt' + i), frist: wert('frist' + i) || null} : null;
            }).filter(Boolean);
            const naechster = wert('naechsterDatum') ? (wert('naechsterDatum') + (wert('naechsterZeit') ? ' ' + wert('naechsterZeit') : '')) : '';

            this.disableButton('speichern');
            Espo.Ajax.postRequest(`Betreuung/person/${this.model.id}/erstgespraech`, {
                datum: wert('datum'), uhrzeit: wert('uhrzeit'), dauer: parseInt(wert('dauer'), 10) || 0, ort: wert('ort'),
                anwesende: wert('anwesende'), ankommen: $('[name="ankommen"]:checked').get().map(e => e.value),
                person, akut, zusagen: wert('zusagen'), eindruck: wert('eindruck'), naechsterTermin: naechster,
            }).then(r => {
                r.stammdatenDanach = $('[name="stammdatenDanach"]').is(':checked');
                Espo.Ui.success('Erstgespräch gespeichert' + (r.aufgaben ? ` – ${r.aufgaben} Akut-Aufgabe${r.aufgaben > 1 ? 'n' : ''} angelegt` : ''));
                this.options.nachher && this.options.nachher(r);
                this.close();
            }).catch(() => this.enableButton('speichern'));
        }
    };
});
