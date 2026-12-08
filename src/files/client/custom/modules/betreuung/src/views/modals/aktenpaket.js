/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Übergabepaket (ZIP) herunterladen: alle Daten als JSON, Aktenauszug, auf Wunsch die Dokumentdateien.
 */
define('betreuung:views/modals/aktenpaket', ['views/modal'], function (ModalView) {

    return class extends ModalView {

        templateContent = `<p>Das Paket enthält alle Daten der Akte als JSON (je Bereich eine Datei), einen lesbaren Aktenauszug
                (HTML) und eine Liesmich-Datei – für Abgabe, Betreuerwechsel oder Archiv.</p>
            <div class="checkbox"><label><input type="checkbox" name="dokumente" checked> Dokumentdateien einschließen</label></div>
            <p class="text-warning small"><span class="fas fa-shield-halved"></span> Enthält personenbezogene und Gesundheitsdaten: nur
                verschlüsselt weitergeben und nach Gebrauch löschen. Der Abruf wird im Verlauf der Person vermerkt.</p>`

        setup() {
            this.headerText = 'Übergabepaket – ' + this.model.get('name');
            this.buttonList = [{name: 'laden', label: 'Herunterladen', style: 'primary'}, {name: 'cancel', label: 'Abbrechen'}];
        }

        actionLaden() {
            const mit = this.$el.find('[name="dokumente"]').is(':checked') ? '1' : '0';

            window.location.href = `?entryPoint=betreuungAktenpaket&id=${encodeURIComponent(this.model.id)}&dokumente=${mit}`;
            this.close();
        }
    };
});
