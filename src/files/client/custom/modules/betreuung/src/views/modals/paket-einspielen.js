/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Übergabepaket einspielen: ZIP wählen (Upload in Teilen), Vorschau mit Umfang, möglichen Doppelten und je Beteiligtem
 * „vorhandenen Eintrag verwenden“ oder „neu anlegen“; dann entsteht eine neue Akte, die sich anschließend öffnet.
 */
define('betreuung:views/modals/paket-einspielen', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const datum = d => d ? d.split('-').reverse().join('.') : '';
    const TEIL = 4 * 1024 * 1024;
    const BEREICHE = [['merkmale', 'Stammblatt-Zeilen'], ['angaben', 'Angaben'], ['ziele', 'Ziele'], ['zahlungen', 'Zahlungen'],
        ['vermoegen', 'Vermögensposten'], ['genehmigungen', 'Genehmigungen'], ['vorgaenge', 'Vorgänge'], ['aufgaben', 'Aufgaben'],
        ['kontakte', 'Kontakte'], ['dokumente', 'Dokumente']];

    const base64 = blob => new Promise((ok, fehler) => {
        const r = new FileReader();
        r.onload = () => ok(String(r.result).replace(/^data:[^,]*,/, ''));
        r.onerror = () => fehler(r.error);
        r.readAsDataURL(blob);
    });

    return class extends ModalView {

        templateContent = `
            <div class="bt-paket-wahl">
                <p>Übergabepaket (ZIP, über „Akte ausgliedern“ erstellt) wählen. Daraus entsteht eine <strong>neue Akte</strong>;
                    vorhandene Akten werden nie geändert.</p>
                <input type="file" accept=".zip,application/zip" name="datei" class="form-control">
                <div class="bt-paket-status small text-muted" style="margin-top: 8px"></div>
            </div>
            <div class="bt-paket-vorschau"></div>`

        setup() {
            this.headerText = 'Übergabepaket einspielen';
            this.buttonList = [
                {name: 'einspielen', label: 'Einspielen', style: 'primary', hidden: true},
                {name: 'cancel', label: 'Abbrechen'},
            ];
            this.kennung = null;
        }

        afterRender() {
            this.$el.find('[name="datei"]').on('change', e => e.currentTarget.files[0] && this.hochladen(e.currentTarget.files[0]));
        }

        status(text, fehler) {
            this.$el.find('.bt-paket-status').toggleClass('text-danger', !!fehler).toggleClass('text-muted', !fehler).text(text);
        }

        async hochladen(datei) {
            this.kennung = null;
            this.hideActionItem('einspielen');
            this.$el.find('.bt-paket-vorschau').empty();

            try {
                for (let pos = 0; pos < datei.size || pos === 0; pos += TEIL) {
                    this.status(`Lade hoch … ${Math.round(Math.min(pos, datei.size) / Math.max(datei.size, 1) * 100)} %`);
                    const r = await Espo.Ajax.postRequest('Betreuung/aktenpaket/teil',
                        {kennung: this.kennung, daten: await base64(datei.slice(pos, pos + TEIL))});
                    this.kennung = r.kennung;
                }

                this.status('Prüfe das Paket …');
                this.zeige(await Espo.Ajax.postRequest('Betreuung/aktenpaket/vorschau', {kennung: this.kennung}));
                this.status('');
            } catch (e) {
                this.kennung = null;
                this.status(e?.xhr?.getResponseHeader('X-Status-Reason') || 'Das Paket ließ sich nicht lesen.', true);
                e.errorIsHandled = true;
            }
        }

        zeige(v) {
            const p = v.person;
            const umfang = BEREICHE.filter(([k]) => v.anzahl[k]).map(([k, l]) => `${l}: ${v.anzahl[k]}`).join(' · ')
                + (v.anzahl.dokumente ? ` (davon mit Datei: ${v.anzahl.dokumentdateien})` : '');
            const zeile = b => `<tr>
                <td>${esc(b.name)}<div class="small text-muted">${esc([b.rolle, b.ort].filter(Boolean).join(' · '))}</div></td>
                <td>${b.vorschlag
                    ? `<div class="radio" style="margin: 0"><label><input type="radio" name="w-${esc(b.alteId)}" value="${esc(b.vorschlag.id)}" checked>
                            vorhandenen verwenden: <a href="#${esc(b.typ)}/view/${esc(b.vorschlag.id)}" target="_blank">${esc(b.vorschlag.name)}</a></label></div>
                        <div class="radio" style="margin: 0"><label><input type="radio" name="w-${esc(b.alteId)}" value="neu"> neu anlegen</label></div>`
                    : `<input type="hidden" name="w-${esc(b.alteId)}" value="neu"><span class="text-muted">wird im Adressbuch neu angelegt</span>`}</td></tr>`;

            this.$el.find('.bt-paket-vorschau').html(`
                <h4 style="margin-top: 16px">${esc(p.name)}${p.geburtsdatum ? ', geb. ' + datum(p.geburtsdatum) : ''}</h4>
                <p class="small">${[p.aktenzeichen ? 'Aktenzeichen ' + esc(p.aktenzeichen) : '', p.aktennummer ? 'bisher Akte ' + esc(p.aktennummer) : '',
                    p.status ? esc(p.status) : ''].filter(Boolean).join(' · ')}</p>
                <p>${esc(umfang) || 'Nur Stammdaten.'}</p>
                ${v.hinweise.map(h => `<p class="text-warning small">${esc(h)}</p>`).join('')}
                ${v.doppelt.length ? `<div class="alert alert-warning">Diese Person gibt es vielleicht schon:
                    ${v.doppelt.map(d => `<a href="#Betreuter/view/${esc(d.id)}" target="_blank">${esc(d.name)}</a>`).join(', ')}
                    <div class="checkbox" style="margin-bottom: 0"><label><input type="checkbox" name="trotzDoppelt">
                        trotzdem eine neue Akte anlegen</label></div></div>` : ''}
                ${v.beteiligte.length ? `<table class="table table-condensed"><thead><tr><th>Beteiligte</th><th>im Adressbuch</th></tr></thead>
                    <tbody>${v.beteiligte.map(zeile).join('')}</tbody></table>` : ''}
                <p class="small text-muted">Offene Aufgaben werden dir zugewiesen. Automatische Fristen und Standardvorgänge werden nicht
                    zusätzlich angelegt – sie kommen aus dem Paket. Dokumente kannst du danach wie gewohnt in paperless ablegen.</p>`);

            this.doppelt = v.doppelt.length > 0;
            this.beteiligte = v.beteiligte;
            this.showActionItem('einspielen');
        }

        actionEinspielen() {
            const trotz = this.$el.find('[name="trotzDoppelt"]').is(':checked');

            if (this.doppelt && !trotz) {
                Espo.Ui.warning('Bitte bestätigen, dass trotzdem eine neue Akte entstehen soll.');

                return;
            }

            const wahl = {};
            this.beteiligte.forEach(b => {
                const $f = this.$el.find(`[name="w-${b.alteId}"]`);
                wahl[b.alteId] = ($f.filter(':checked').val() ?? $f.val()) || 'neu';
            });

            this.disableButton('einspielen');
            Espo.Ui.notify('Spiele ein …');
            Espo.Ajax.postRequest('Betreuung/aktenpaket/einspielen', {kennung: this.kennung, wahl, trotzDoppelt: trotz})
                .then(r => {
                    Espo.Ui.success('Akte eingespielt');
                    this.close();
                    this.getRouter().navigate(`#Betreuter/view/${r.id}`, {trigger: true});
                })
                .catch(() => this.enableButton('einspielen'));
        }
    };
});
