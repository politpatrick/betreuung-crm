/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Serienbrief (Plan 13c) in drei Schritten: Vorlage, Betreff, Empfänger (betreute Personen oder Beteiligte einer Rolle)
 * und Akten wählen – Vorschau der Paare (ohne Anschrift abgewählt, „per E-Mail“ wo eine Adresse da ist) – Erstellen in
 * Portionen: je Brief ein Dokument in der Akte, ein Sammel-PDF zum Drucken, E-Mail-Entwürfe zum Senden.
 */
define('betreuung:views/modals/serienbrief', ['views/modal', 'betreuung:suchauswahl'], function (ModalView, Suche) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const PORTION = 3;

    return class extends ModalView {

        templateContent = `<div class="bt-sb"><span class="text-muted">Lade …</span></div>`
        className = 'dialog dialog-record'

        setup() {
            this.headerText = 'Serienbrief';
            this.buttonList = [
                {name: 'vorschau', label: 'Vorschau', style: 'primary'},
                {name: 'erstellen', label: 'Erstellen', style: 'primary', hidden: true},
                {name: 'senden', label: 'E-Mails senden', style: 'danger', hidden: true},
                {name: 'cancel', label: 'Schließen'},
            ];
            this.wait(Espo.Ajax.getRequest('Betreuung/serienbrief/optionen').then(o => this.optionen = o));
        }

        afterRender() {
            const o = this.optionen;
            const markiert = this.options.markiert.length;
            this.$el.find('.bt-sb').html(`
                <div class="row"><div class="col-sm-6 form-group"><label>Briefvorlage</label>
                    <select name="vorlageId" class="form-control">${o.vorlagen.map(v => `<option value="${esc(v.id)}">${esc(v.name)}</option>`).join('')}</select></div>
                <div class="col-sm-6 form-group"><label>Betreff</label><input name="betreff" class="form-control" placeholder="z. B. Kontoauszüge zum Jahresende"></div></div>
                <div class="form-group"><label>Text</label><textarea name="text" class="form-control" rows="5"
                    placeholder="Steht im Standardbrief zwischen Anrede und Grußformel; eigene Vorlagen: Platzhalter {{brief.text}}"></textarea></div>
                ${o.profile.length ? `<div class="form-group"><label>Briefkopf</label><select name="profilId" class="form-control"><option value="">Standard</option>
                    ${o.profile.map(p => `<option value="${esc(p.id)}">${esc(p.name)}</option>`).join('')}</select></div>` : ''}
                <div class="form-group"><label>An</label>
                    <div class="radio"><label><input type="radio" name="ziel" value="person" checked> die betreuten Personen selbst (Rundschreiben)</label></div>
                    <div class="radio"><label><input type="radio" name="ziel" value="rolle"> Beteiligte mit der Rolle …</label></div>
                    <select name="rolle" class="form-control"><option value=""></option>${o.rollen.map(r => `<option>${esc(r)}</option>`).join('')}</select></div>
                <div class="form-group"><label>Akten</label>
                    <div class="radio"><label><input type="radio" name="auswahl" value="aktiv" ${markiert ? '' : 'checked'}> alle laufenden, die ich sehe</label></div>
                    <div class="radio"><label><input type="radio" name="auswahl" value="meine"> nur meine</label></div>
                    ${markiert ? `<div class="radio"><label><input type="radio" name="auswahl" value="liste" checked> die ${markiert} markierten</label></div>` : ''}</div>
                <div class="bt-sb-vorschau"></div><div class="bt-sb-stand"></div>`);
            ['vorlageId', 'profilId', 'rolle'].forEach(n => this.$el.find(`select[name="${n}"]`).each((i, el) => Suche.init(el)));
            this.$el.find('select[name="rolle"]').on('change', () => this.$el.find('[name="ziel"][value="rolle"]').prop('checked', true));
        }

        wert(n) {
            return this.$el.find(`[name="${n}"]`).filter((i, el) => el.type !== 'radio' || el.checked).val();
        }

        async actionVorschau() {
            const d = {ziel: this.wert('ziel'), rolle: this.wert('rolle'), auswahl: this.wert('auswahl'), personIds: this.options.markiert};
            this.paare = await Espo.Ajax.postRequest('Betreuung/serienbrief/vorschau', d);
            const ohne = this.paare.filter(p => !p.anschrift).length;
            this.$el.find('.bt-sb-vorschau').html(this.paare.length ? `<h5>${this.paare.length} Briefe${ohne ? ` – ${ohne} ohne Anschrift (abgewählt)` : ''}</h5>
                <table class="table table-condensed"><thead><tr><th></th><th>Akte</th><th>Empfänger</th><th>Anschrift</th>
                    ${this.optionen.email ? '<th>per E-Mail</th>' : ''}</tr></thead><tbody>${this.paare.map((p, i) => `<tr>
                    <td><input type="checkbox" name="paar" value="${i}" ${p.anschrift || p.email ? 'checked' : ''}></td>
                    <td>${esc(p.personName)}</td><td>${esc(p.empfaengerName)}</td>
                    <td>${p.anschrift ? '<span class="fas fa-check text-success"></span>' : '<span class="text-danger">fehlt</span>'}</td>
                    ${this.optionen.email ? `<td>${p.email ? `<label style="font-weight: normal"><input type="checkbox" name="mail" value="${i}" ${p.anschrift ? '' : 'checked'}>
                        ${esc(p.email)}</label>` : ''}</td>` : ''}</tr>`).join('')}</tbody></table>`
                : '<p class="text-muted">Keine passenden Akten bzw. Beteiligten.</p>');
            this.paare.length ? this.showActionItem('erstellen') : this.hideActionItem('erstellen');
        }

        async actionErstellen() {
            const mail = new Set(this.$el.find('[name="mail"]:checked').get().map(el => +el.value));
            const auswahl = this.$el.find('[name="paar"]:checked').get().map(el => +el.value)
                .map(i => ({personId: this.paare[i].personId, empfaenger: this.paare[i].empfaenger, email: mail.has(i) ? this.paare[i].email : null}));

            if (!auswahl.length) {
                Espo.Ui.warning('Bitte mindestens einen Brief auswählen.');

                return;
            }

            const vorlage = this.$el.find('select[name="vorlageId"] option:selected').text();
            const kopf = {vorlageId: this.wert('vorlageId'), betreff: this.wert('betreff'), text: this.wert('text'), profilId: this.wert('profilId') || null};
            const $stand = this.$el.find('.bt-sb-stand');
            this.hideActionItem('vorschau');
            this.hideActionItem('erstellen');
            this.$el.find('.bt-sb-vorschau, .row, .form-group').hide();
            this.ergebnisse = [];
            this.fehler = [];

            for (let i = 0; i < auswahl.length; i += PORTION) {
                $stand.html(`<p>Erstelle Briefe … ${i} von ${auswahl.length}</p>`);
                const r = await Espo.Ajax.postRequest('Betreuung/serienbrief/briefe', {...kopf, paare: auswahl.slice(i, i + PORTION)}, {timeout: 0});
                this.ergebnisse.push(...r.ergebnisse);
                this.fehler.push(...r.fehler);
            }

            const pdfIds = this.ergebnisse.map(e => e.pdfId).filter(Boolean);
            this.emailIds = this.ergebnisse.map(e => e.emailId).filter(Boolean);
            let sammel = null;

            if (pdfIds.length) {
                $stand.html('<p>Füge das Sammel-PDF zusammen …</p>');
                sammel = await Espo.Ajax.postRequest('Betreuung/serienbrief/sammeln', {pdfIds, name: kopf.betreff || vorlage}, {timeout: 0});
            }

            $stand.html(`<p><strong>${this.ergebnisse.length} Briefe</strong> liegen als Dokument in den Akten.</p>
                ${sammel ? `<p><a href="?entryPoint=download&id=${esc(sammel.fileId)}" target="_blank"><span class="fas fa-file-pdf"></span>
                    Sammel-PDF zum Drucken (${pdfIds.length} Briefe)</a> · <a href="#Document/view/${esc(sammel.dokumentId)}">Dokument</a></p>` : ''}
                ${this.emailIds.length ? `<p>${this.emailIds.length} E-Mail-Entwürfe mit dem Brief als PDF – zum Prüfen unter E-Mails › Entwürfe;
                    „E-Mails senden“ verschickt alle über dein Postfach.</p>` : ''}
                ${this.fehler.length ? `<div class="alert alert-warning">Nicht erstellt:<ul>${this.fehler.map(f => `<li>${esc(f.empfaenger)}: ${esc(f.fehler)}</li>`).join('')}</ul></div>` : ''}`);
            this.emailIds.length && this.showActionItem('senden');
        }

        actionSenden() {
            this.confirm(`${this.emailIds.length} E-Mails jetzt senden?`, async () => {
                this.disableButton('senden');
                const r = await Espo.Ajax.postRequest('Betreuung/serienbrief/senden', {emailIds: this.emailIds}, {timeout: 0});
                this.$el.find('.bt-sb-stand').append(`<p><strong>${r.gesendet} E-Mails gesendet.</strong></p>
                    ${r.fehler.length ? `<div class="alert alert-warning">${r.fehler.map(esc).join('<br>')}</div>` : ''}`);
                this.hideActionItem('senden');
            });
        }
    };
});
