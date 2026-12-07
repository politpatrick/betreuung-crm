/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Beteiligte/n einer Person erfassen oder ändern (Rolle in der Akte): Institution oder Kontaktperson wählen bzw. neu
 * anlegen, Rolle (Vorschläge passend zur Stammblatt-Zeile zuerst), Zusatz als Qualifier (z. B. „Neurologie“,
 * „Tochter“), Aktenzeichen, Notfallkontakt, informiert am, Rückmeldung am. Optionen: personId, eintrag (vorhanden),
 * rollen (Vorschläge), nachSpeichern.
 */
define('betreuung:views/modals/beteiligung', ['views/modal'], function (ModalView) {

    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));

    return class extends ModalView {

        templateContent = `<div class="bt-beteiligung">
            <div class="form-group"><label>Institution oder Kontaktperson</label>
                <div class="bt-wer" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap"></div></div>
            <div class="row">
                <div class="form-group col-sm-6"><label>Rolle in der Akte</label>
                    <input class="form-control" name="rolle" list="bt-rollen" maxlength="100" autocomplete="off">
                    <datalist id="bt-rollen"></datalist></div>
                <div class="form-group col-sm-6"><label>Zusatz <span class="text-muted small">(z. B. Fachrichtung, „Tochter“)</span></label>
                    <input class="form-control" name="zusatz" maxlength="150"></div>
            </div>
            <div class="row">
                <div class="form-group col-sm-6"><label>Aktenzeichen / Kundennummer</label>
                    <input class="form-control" name="aktenzeichen" maxlength="100"></div>
                <div class="form-group col-sm-6"><label>&nbsp;</label>
                    <div class="checkbox" style="margin-top: 6px"><label><input type="checkbox" name="notfallkontakt"> Notfallkontakt</label></div></div>
            </div>
            <div class="row">
                <div class="form-group col-sm-6"><label>Über die Betreuung informiert am</label>
                    <input type="date" class="form-control" name="informiertAm"></div>
                <div class="form-group col-sm-6"><label>Rückmeldung am</label>
                    <input type="date" class="form-control" name="rueckmeldungAm"></div>
            </div></div>`

        setup() {
            const e = this.options.eintrag || {};

            this.wahl = e.id ? {typ: e.typ, id: e.id, name: e.name} : null;
            this.headerText = e.id ? 'Beteiligte/n bearbeiten' : 'Beteiligte/n hinzufügen';
            this.buttonList = [
                {name: 'speichern', label: 'Speichern', style: 'primary'},
                ...(e.id ? [{name: 'entfernen', label: 'Aus der Akte entfernen'}] : []),
                {name: 'cancel', label: 'Abbrechen'},
            ];
        }

        afterRender() {
            const e = this.options.eintrag || {};
            const alle = (this.getMetadata().get(['app', 'betreuungRollen', 'rollen']) || []).map(r => r.label);
            const vorschlag = this.options.rollen || [];

            this.$el.find('#bt-rollen').html([...vorschlag, ...alle.filter(r => !vorschlag.includes(r))]
                .map(r => `<option value="${esc(r)}">`).join(''));
            this.$el.find('[name="rolle"]').val(e.rolle ?? vorschlag[0] ?? '');
            ['zusatz', 'aktenzeichen', 'informiertAm', 'rueckmeldungAm'].forEach(f => this.$el.find(`[name="${f}"]`).val(e[f] || ''));
            this.$el.find('[name="notfallkontakt"]').prop('checked', !!e.notfallkontakt);
            this.zeigeWahl();
        }

        zeigeWahl() {
            const $wer = this.$el.find('.bt-wer');
            const fest = !!(this.options.eintrag || {}).id;

            $wer.html((this.wahl ? `<strong>${esc(this.wahl.name)}</strong>
                    <span class="text-muted small">${this.wahl.typ === 'Account' ? 'Institution' : 'Kontaktperson'}</span>` : '')
                + (fest ? '' : `<button type="button" class="btn btn-default btn-sm" data-typ="Account">
                        <span class="fas fa-building"></span> Institution wählen …</button>
                    <button type="button" class="btn btn-default btn-sm" data-typ="Contact">
                        <span class="fas fa-user"></span> Kontaktperson wählen …</button>`));
            $wer.find('[data-typ]').on('click', e => this.waehle(e.currentTarget.dataset.typ));
        }

        waehle(typ) {
            this.createView('auswahl', 'views/modals/select-records', {
                scope: typ,
                entityType: typ,
                createButton: true,
                multiple: false,
                onSelect: modelle => {
                    const m = modelle[0];

                    if (m) {
                        this.wahl = {typ: typ, id: m.id, name: m.get('name')};
                        this.zeigeWahl();
                    }
                },
            }, v => v.render());
        }

        senden(methode, daten) {
            Espo.Ui.notify(' ... ');
            const pfad = `Betreuung/person/${this.options.personId}/beteiligte`;
            const anfrage = methode === 'DELETE'
                ? Espo.Ajax.deleteRequest(pfad + '?' + $.param(daten))
                : Espo.Ajax.postRequest(pfad, daten);

            return anfrage.then(r => {
                Espo.Ui.notify(false);
                this.options.nachSpeichern && this.options.nachSpeichern(r.liste);
                this.close();
            });
        }

        actionSpeichern() {
            if (!this.wahl) {
                Espo.Ui.warning('Bitte eine Institution oder Kontaktperson wählen.');

                return;
            }

            const wert = n => this.$el.find(`[name="${n}"]`).val();

            this.senden('POST', {
                typ: this.wahl.typ,
                id: this.wahl.id,
                rolle: wert('rolle'),
                zusatz: wert('zusatz'),
                aktenzeichen: wert('aktenzeichen'),
                notfallkontakt: this.$el.find('[name="notfallkontakt"]').is(':checked'),
                informiertAm: wert('informiertAm') || null,
                rueckmeldungAm: wert('rueckmeldungAm') || null,
            });
        }

        actionEntfernen() {
            this.confirm(`${this.wahl.name} aus der Akte entfernen? Der Eintrag im Adressbuch bleibt.`, () =>
                this.senden('DELETE', {typ: this.wahl.typ, id: this.wahl.id}));
        }
    };
});
