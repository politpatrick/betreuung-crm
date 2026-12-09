/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * „E-Mails zuordnen“ (Plan 12): eingehende Mails der letzten 90 Tage ohne Akte, je mit Vorschlägen zum Zuordnen per
 * Klick oder „Andere …“ (Person suchen, Vorgang).
 */
define('betreuung:views/modals/email-offen', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const zeit = d => d ? new Date(d.replace(' ', 'T') + 'Z').toLocaleString('de-DE', {dateStyle: 'short', timeStyle: 'short'}) : '';

    return class extends ModalView {

        templateContent = `<div class="bt-mail-offen"><span class="text-muted">Lade …</span></div>`
        className = 'dialog dialog-record'

        setup() {
            this.headerText = 'E-Mails zuordnen';
            this.buttonList = [{name: 'cancel', label: 'Schließen'}];
        }

        afterRender() {
            this.laden();
        }

        laden() {
            Espo.Ajax.getRequest('Betreuung/email/offen').then(liste => {
                this.liste = liste;
                this.$el.find('.bt-mail-offen').html(liste.length ? `<table class="table table-condensed"><tbody>${liste.map((m, i) => `<tr>
                    <td style="white-space: nowrap" class="small">${esc(zeit(m.datum))}</td>
                    <td><a href="#Email/view/${esc(m.id)}">${esc(m.betreff || '(ohne Betreff)')}</a>
                        <div class="small text-muted">${esc(m.von)}${m.anhaenge ? ` · <span class="fas fa-paperclip"></span> ${m.anhaenge}` : ''}</div></td>
                    <td style="text-align: right">${m.vorschlaege.map(v => `<button type="button" class="btn btn-default btn-xs" data-mail="${i}"
                        data-person="${esc(v.personId)}" title="${esc(v.grund)}">→ ${esc(v.name)}</button>`).join(' ')}
                        <button type="button" class="btn btn-link btn-xs" data-andere="${i}">Andere …</button></td></tr>`).join('')}</tbody></table>`
                    : '<p class="text-muted">Alle eingegangenen E-Mails sind zugeordnet.</p>');
                this.$el.find('[data-person]').on('click', e => this.zuordnen(this.liste[e.currentTarget.dataset.mail], e.currentTarget.dataset.person));
                this.$el.find('[data-andere]').on('click', e => {
                    const m = this.liste[e.currentTarget.dataset.andere];
                    this.createView('zuordnen', 'betreuung:views/modals/email-zuordnen', {emailId: m.id, betreff: m.betreff, vorschlaege: m.vorschlaege},
                        v => { v.render(); this.listenToOnce(v, 'zugeordnet', () => this.laden()); });
                });
            });
        }

        zuordnen(m, betreuterId) {
            Espo.Ajax.postRequest(`Betreuung/email/${m.id}/zuordnen`, {betreuterId}).then(() => {
                Espo.Ui.success('Zugeordnet – wird in paperless abgelegt');
                this.laden();
            });
        }
    };
});
