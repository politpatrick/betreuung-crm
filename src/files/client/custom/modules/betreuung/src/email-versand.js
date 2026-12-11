/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Versand aus der Akte (Plan 12): Empfänger aus den Beteiligten wählen, dann das Schreibfenster von EspoCRM mit Betreff
 * (Aktenzeichen – Antworten finden so in die Akte zurück), Bezug zur Person und gegebenenfalls einem Anhang öffnen.
 * Mit {fax: true} dasselbe als Fax (Plan 34): Empfänger mit Faxnummer, Adresse für Mail-zu-Fax, Anhang immer als PDF.
 */
define('betreuung:email-versand', [], function () {

    return {
        /**
         * @param {Object} view Ansicht, an der das Schreibfenster hängt
         * @param {{personId: string, dokument?: {id: string, name: string}, vorgewaehlt?: string[], fax?: boolean}} o Dokument wird als
         *     Anhang kopiert (Office-Dateien auf Wunsch als PDF)
         */
        async oeffnen(view, o) {
            Espo.Ui.notify(' … ');
            let versand;

            try {
                versand = await Espo.Ajax.getRequest(`Betreuung/person/${o.personId}/${o.fax ? 'faxversand' : 'versand'}`);
            } catch (e) {
                Espo.Ui.notify(false);

                return;
            }

            Espo.Ui.notify(false);
            view.createView('emailEmpfaenger', 'betreuung:views/modals/email-empfaenger', {versand, dokument: o.dokument, vorgewaehlt: o.vorgewaehlt || [], fax: !!o.fax,
                weiter: async (an, pdf) => this.schreiben(view, versand, an, o.dokument
                    ? await Espo.Ajax.postRequest(`Betreuung/dokument/${o.dokument.id}/mailanhang`, {pdf}) : null)}, m => m.render());
        },

        schreiben(view, versand, an, anhang) {
            const attributes = {status: 'Draft', to: an.join(';'), name: versand.betreff, isHtml: true, body: '',
                parentType: 'Betreuter', parentId: versand.personId, parentName: versand.name};

            if (anhang) {
                attributes.attachmentsIds = [anhang.id];
                attributes.attachmentsNames = {[anhang.id]: anhang.name};
            }

            view.createView('emailSchreiben', 'views/modals/compose-email', {attributes}, m => m.render());
        },
    };
});
