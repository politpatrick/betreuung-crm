/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Kalender-Abo: eigene Termine und offene Fristen als Abo-Link für Handy/Outlook. Der Link ist nur direkt nach dem
 * Erzeugen sichtbar (gespeichert wird nur ein Hash); neu erzeugen widerruft den alten. Anzeige der Person wählbar.
 */
define('betreuung:views/modals/kalender-abo', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const ANZEIGEN = [
        ['aktenzeichen', 'Aktenzeichen', '„Hausbesuch – XVII 101/25“; ohne Aktenzeichen Initialen'],
        ['initialen', 'Initialen und Aktenzeichen', '„Hausbesuch – E. B. (XVII 101/25)“'],
        ['name', 'Name', '„Hausbesuch – Erika Beispiel“, mit Ort – Kalenderanbieter sehen dann Namen'],
    ];

    return class extends ModalView {

        templateContent = `<div class="bt-abo"><span class="text-muted">Lade …</span></div>`

        setup() {
            this.headerText = 'Kalender-Abo';
            this.buttonList = [{name: 'cancel', label: 'Schließen'}];
            this.link = null;
        }

        afterRender() {
            Espo.Ajax.getRequest('Betreuung/kalenderAbo').then(s => this.zeige(s));
        }

        senden(daten) {
            return Espo.Ajax.postRequest('Betreuung/kalenderAbo', daten).then(s => {
                this.link = s.link || null;
                this.zeige(s);
            });
        }

        zeige(s) {
            const $b = this.$el.find('.bt-abo');

            $b.html(`<p>Deine Termine (60 Tage zurück bis ein Jahr voraus) und offenen Aufgaben mit Frist als Abo – für den
                    Kalender auf dem Handy, in Outlook oder Thunderbird. Nur lesen; Notizen stehen nie im Abo.</p>
                <div class="form-group"><label>Betreute Person anzeigen als</label>
                    ${ANZEIGEN.map(([w, l, h]) => `<div class="radio"><label><input type="radio" name="anzeige" value="${w}"
                        ${s.anzeige === w ? 'checked' : ''}> ${l} <span class="text-muted small">– ${esc(h)}</span></label></div>`).join('')}</div>
                ${this.link ? `<div class="form-group"><label>Dein Abo-Link</label>
                    <div class="input-group"><input class="form-control" readonly value="${esc(this.link)}" data-link>
                        <span class="input-group-btn"><button type="button" class="btn btn-default" data-kopieren title="Kopieren">
                            <span class="far fa-copy"></span></button></span></div>
                    <div class="small text-muted" style="margin-top: 6px">Jetzt kopieren – der Link wird nicht gespeichert und später nicht mehr
                        angezeigt. In Outlook: Kalender hinzufügen › Aus dem Internet; am iPhone: Einstellungen › Kalender › Accounts ›
                        Kalenderabo; oder <a href="${esc(this.link.replace(/^https?:/, 'webcal:'))}">direkt öffnen</a>. Wer den Link hat,
                        sieht den Kalender – nicht weitergeben. Das Handy muss die Adresse erreichen können (nicht „localhost“).</div></div>`
                    : `<p><strong>${s.aktiv ? 'Ein Abo-Link ist aktiv.' : 'Noch kein Abo-Link.'}</strong></p>`}
                <button type="button" class="btn btn-primary" data-neu>${s.aktiv ? 'Neuen Link erzeugen' : 'Link erzeugen'}</button>
                ${s.aktiv ? '<button type="button" class="btn btn-default" data-aus>Abo beenden</button>' : ''}
                ${s.aktiv && !this.link ? '<div class="small text-muted" style="margin-top: 6px">Ein neuer Link macht den bisherigen ungültig.</div>' : ''}`);

            $b.find('[name="anzeige"]').on('change', e => this.senden({aktion: 'anzeige', anzeige: e.currentTarget.value})
                .then(() => Espo.Ui.success('Gespeichert')));
            $b.find('[data-neu]').on('click', () => this.senden({aktion: 'neu'}));
            $b.find('[data-aus]').on('click', () => this.confirm('Abo beenden? Der Link funktioniert danach nicht mehr.',
                () => this.senden({aktion: 'aus'})));
            $b.find('[data-kopieren]').on('click', () => navigator.clipboard.writeText(this.link)
                .then(() => Espo.Ui.success('Kopiert'), () => $b.find('[data-link]').trigger('select')));
        }
    };
});
