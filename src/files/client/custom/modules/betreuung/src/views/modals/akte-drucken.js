/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Akte drucken: Bereiche und Stichtag wählen; der Auszug entsteht als PDF-Dokument bei der Person und öffnet sich.
 */
define('betreuung:views/modals/akte-drucken', ['views/modal', 'betreuung:datum-eingabe'], function (ModalView, Datum) {

    const BEREICHE = [['stammdaten', 'Stammdaten und Betreuung'], ['stammblatt', 'Stammblatt'], ['beteiligte', 'Beteiligte'],
        ['ziele', 'Ziele und Maßnahmen'], ['finanzen', 'Finanzen'], ['vorgaenge', 'Vorgänge und Aufgaben'],
        ['kontakte', 'Persönliche Kontakte'], ['dokumente', 'Dokumentenliste']];

    return class extends ModalView {

        templateContent = `<p class="text-muted">Nur ausgefüllte Angaben; das PDF wird als internes Dokument bei der Person abgelegt.</p>
            ${BEREICHE.map(([k, l]) => `<div class="checkbox"><label><input type="checkbox" name="bereich" value="${k}" checked> ${l}</label></div>`).join('')}
            <div class="form-group" style="margin-top: 10px"><label>Stand zum</label>
                <input type="date" class="form-control" name="stichtag" style="width: auto" value="${new Date().toLocaleDateString('sv-SE')}"></div>`

        setup() {
            Datum.einrichten(this);
            this.headerText = 'Akte drucken – ' + this.model.get('name');
            this.buttonList = [{name: 'erstellen', label: 'PDF erstellen', style: 'primary'}, {name: 'cancel', label: 'Abbrechen'}];
        }

        actionErstellen() {
            const bereiche = this.$el.find('[name="bereich"]:checked').get().map(e => e.value);

            if (!bereiche.length) {
                Espo.Ui.warning('Bitte mindestens einen Bereich wählen.');

                return;
            }

            this.disableButton('erstellen');
            Espo.Ui.notify('Erstelle PDF …');
            Espo.Ajax.postRequest(`Betreuung/person/${this.model.id}/aktenauszug`,
                {bereiche, stichtag: this.$el.find('[name="stichtag"]').val()})
                .then(r => {
                    Espo.Ui.notify(false);
                    this.close();
                    this.getRouter().navigate(`#BetreuungEditor/edit/${r.id}`, {trigger: true});
                })
                .catch(() => {
                    Espo.Ui.notify(false);
                    this.enableButton('erstellen');
                });
        }
    };
});
