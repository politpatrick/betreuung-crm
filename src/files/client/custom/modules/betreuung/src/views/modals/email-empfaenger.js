/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Empfänger für eine E-Mail aus der Akte: die Person selbst und die Beteiligten mit E-Mail-Adresse (Rolle sichtbar);
 * weitere Adressen lassen sich danach im Schreibfenster ergänzen.
 */
define('betreuung:views/modals/email-empfaenger', ['views/modal'], function (ModalView) {

    const OFFICE = /\.(docx?|odt|rtf|xlsx?|ods|pptx?|odp)$/i;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends ModalView {

        templateContent = `<div class="bt-mail-an"></div>`

        setup() {
            this.headerText = 'E-Mail an …';
            this.buttonList = [{name: 'weiter', label: 'Weiter', style: 'primary'}, {name: 'cancel', label: 'Abbrechen'}];
        }

        afterRender() {
            const v = this.options.versand;
            const vor = this.options.vorgewaehlt.map(a => a.toLowerCase());

            this.$el.find('.bt-mail-an').html(`
                <p><strong>${esc(v.name)}</strong> – Betreff: ${esc(v.betreff)}</p>
                ${this.options.dokument ? `<p><span class="fas fa-paperclip"></span> ${esc(this.options.dokument.name)}
                    ${OFFICE.test(this.options.dokument.name) ? `<label style="font-weight: normal; margin-left: 12px"><input type="checkbox" name="pdf" checked>
                        als PDF anhängen</label>` : ''}</p>` : ''}
                ${v.empfaenger.length ? v.empfaenger.map((e, i) => `<div class="checkbox"><label>
                    <input type="checkbox" name="an" value="${i}" ${vor.includes(e.email.toLowerCase()) || vor.includes((e.eintrag || '').toLowerCase()) ? 'checked' : ''}>
                    ${esc(e.name)} <span class="text-muted">${esc(e.rolle)} · ${esc(e.email)}</span></label></div>`).join('')
                    : '<p class="text-muted">Keine Beteiligten mit E-Mail-Adresse – Empfänger im nächsten Schritt eintragen.</p>'}`);
        }

        actionWeiter() {
            const v = this.options.versand;
            const an = this.$el.find('[name="an"]:checked').get().map(el => v.empfaenger[el.value].email);
            const pdf = this.$el.find('[name="pdf"]').is(':checked');
            this.close();
            this.options.weiter(an, pdf);
        }
    };
});
