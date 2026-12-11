/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * E-Mail in der Akte (Plan 12): „E-Mail schreiben“ an der Person, „Per E-Mail senden“ am Dokument, „Akte zuordnen“ an
 * der E-Mail und „E-Mails zuordnen“ in der E-Mail-Liste.
 */
define('betreuung:handlers/email', ['action-handler', 'betreuung:email-versand'], function (ActionHandler, Versand) {

    return class extends ActionHandler {

        darfSenden() {
            return this.view.getAcl().check('Email', 'create');
        }

        darfDokumentSenden() {
            return this.darfSenden() && !!this.view.model.get('fileId');
        }

        /** „Per Fax senden“ nur mit Mail-zu-Fax-Adresse in den Einstellungen (Plan 34) */
        darfFax() {
            return this.darfDokumentSenden() && !!this.view.getConfig().get('betreuungFaxVersand');
        }

        darfZuordnen() {
            return this.view.getAcl().checkModel(this.view.model, 'edit') && this.view.model.get('status') === 'Archived';
        }

        schreiben() {
            Versand.oeffnen(this.view, {personId: this.view.model.id});
        }

        dokumentSenden() {
            const personId = (this.view.model.get('betreuteIds') || [])[0];

            if (!personId) {
                Espo.Ui.warning('Bitte das Dokument zuerst einer betreuten Person zuordnen.');

                return;
            }

            Versand.oeffnen(this.view, {personId, dokument: {id: this.view.model.id, name: this.view.model.get('fileName') || this.view.model.get('name')}});
        }

        faxSenden() {
            const personId = (this.view.model.get('betreuteIds') || [])[0];

            if (!personId) {
                Espo.Ui.warning('Bitte das Dokument zuerst einer betreuten Person zuordnen.');

                return;
            }

            Versand.oeffnen(this.view, {personId, fax: true, dokument: {id: this.view.model.id, name: this.view.model.get('fileName') || this.view.model.get('name')}});
        }

        zuordnen() {
            this.view.createView('emailZuordnen', 'betreuung:views/modals/email-zuordnen',
                {emailId: this.view.model.id, betreff: this.view.model.get('name')},
                v => { v.render(); this.view.listenToOnce(v, 'zugeordnet', () => this.view.model.fetch()); });
        }

        offene() {
            this.view.createView('emailOffen', 'betreuung:views/modals/email-offen', {}, v => v.render());
        }
    };
});
