/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Eine E-Mail einer Akte zuordnen (Plan 12): Vorschläge (Aktenzeichen im Betreff, Absender), sonst Person suchen;
 * optional ein Vorgang der Person. Danach wird die Mail samt Anhängen in paperless abgelegt (Job).
 */
define('betreuung:views/modals/email-zuordnen', ['views/modal', 'betreuung:suchauswahl'], function (ModalView, Suche) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends ModalView {

        templateContent = `<div class="bt-mail-zu"><span class="text-muted">Lade …</span></div>`

        setup() {
            this.headerText = 'Akte zuordnen';
            this.buttonList = [{name: 'zuordnen', label: 'Zuordnen', style: 'primary'}, {name: 'cancel', label: 'Abbrechen'}];
        }

        async afterRender() {
            const [vorschlaege, personen] = await Promise.all([
                this.options.vorschlaege ? Promise.resolve(this.options.vorschlaege)
                    : Espo.Ajax.getRequest(`Betreuung/email/${this.options.emailId}/vorschlaege`).then(r => r.vorschlaege),
                Espo.Ajax.getRequest('Betreuter', {select: 'id,name', orderBy: 'name', maxSize: 200}).then(r => r.list),
            ]);
            const $b = this.$el.find('.bt-mail-zu');

            $b.html(`<p><strong>${esc(this.options.betreff || '')}</strong></p>
                ${vorschlaege.length ? `<p class="small text-muted">Vorschläge: ${vorschlaege.map(v => `${esc(v.name)} (${esc(v.grund)})`).join(', ')}</p>` : ''}
                <div class="form-group"><label>Betreute Person</label>
                    <select name="person" class="form-control"><option value=""></option>
                        ${personen.map(p => `<option value="${esc(p.id)}">${esc(p.name)}</option>`).join('')}</select></div>
                <div class="form-group"><label>Vorgang (optional)</label>
                    <select name="vorgang" class="form-control"><option value=""></option></select></div>`);

            const $person = $b.find('[name="person"]');
            vorschlaege[0] && $person.val(vorschlaege[0].personId);
            Suche.init($person.get(0));
            Suche.init($b.find('[name="vorgang"]').get(0));
            $person.on('change', () => this.vorgaenge($person.val()));
            this.vorgaenge($person.val());
        }

        async vorgaenge(personId) {
            const $v = this.$el.find('[name="vorgang"]');
            $v.html('<option value=""></option>');

            if (personId) {
                const r = await Espo.Ajax.getRequest('Case', {select: 'id,name', orderBy: 'name', maxSize: 200,
                    where: [{type: 'equals', attribute: 'betreuterId', value: personId}]});
                $v.append(r.list.map(c => `<option value="${esc(c.id)}">${esc(c.name)}</option>`).join(''));
            }

            $v.trigger('change');
        }

        actionZuordnen() {
            const betreuterId = this.$el.find('[name="person"]').val();

            if (!betreuterId) {
                Espo.Ui.warning('Bitte eine Person wählen.');

                return;
            }

            this.disableButton('zuordnen');
            Espo.Ajax.postRequest(`Betreuung/email/${this.options.emailId}/zuordnen`, {betreuterId, vorgangId: this.$el.find('[name="vorgang"]').val() || null})
                .then(() => {
                    Espo.Ui.success('Zugeordnet – wird in paperless abgelegt');
                    this.trigger('zugeordnet', betreuterId);
                    this.close();
                })
                .catch(() => this.enableButton('zuordnen'));
        }
    };
});
