/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Dokumenttyp am Dokument: Suchfeld mit den Typen aus paperless (betreuung:views/fields/enum); ein neu getippter Typ
 * wird in paperless angelegt. Gespeichert wird der Name; der Abgleich mit paperless läuft auf dem Server
 * (DokumenttypAbgleich). Die Typenliste wird je Sitzung einmal geladen.
 */
define('betreuung:views/fields/dokumenttyp', ['betreuung:views/fields/enum'], function (Feld) {

    let laden = null;
    const typen = () => laden ??= Espo.Ajax.getRequest('Betreuung/paperless/dokumenttypen')
        .then(r => r.typen || [])
        .catch(() => (laden = null, []));

    return class extends Feld {

        setup() {
            this.params.options = [''];
            super.setup();
            this.wait(typen().then(liste => this.optionenSetzen(liste)));
        }

        optionenSetzen(liste) {
            const wert = this.model.get(this.name);
            const optionen = ['', ...liste];

            // Ein Typ, den paperless (noch) nicht kennt, bleibt sichtbar und wählbar
            wert && !optionen.includes(wert) && optionen.push(wert);
            this.params.options = optionen;
            this.translatedOptions = Object.fromEntries(optionen.map(o => [o, o]));
        }

        istErweiterbar() {
            return this.getAcl().checkScope('Document', 'edit');
        }

        wertAnlegen(text) {
            Espo.Ui.notify(' ... ');

            return Espo.Ajax.postRequest('Betreuung/paperless/dokumenttypen', {name: text}).then(r => {
                Espo.Ui.notify(false);
                laden = null;
                this.params.options.includes(r.name) || this.params.options.push(r.name);
                this.translatedOptions[r.name] = r.name;
                Espo.Ui.success('„' + r.name + '“ in paperless angelegt.');

                return r.name;
            });
        }
    };
});
