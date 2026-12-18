/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Aktion „In ONLYOFFICE öffnen“ am Dokument – auch ohne Datei im Büro, wenn es in paperless liegt (die Datei holt der
 * Editor von dort; PDFs lassen sich ausfüllen und kommentieren).
 */
define('betreuung:handlers/onlyoffice', ['action-handler', 'betreuung:editor'], function (ActionHandler, Editor) {

    const TYPEN = ['docx', 'doc', 'odt', 'rtf', 'txt', 'xlsx', 'xls', 'ods', 'csv', 'pptx', 'ppt', 'odp', 'pdf'];

    return class extends ActionHandler {

        isVerfuegbar() {
            const name = (this.view.model.get('fileName') || '').toLowerCase();

            return TYPEN.includes(name.split('.').pop()) || !name && !!this.view.model.get('paperlessId');
        }

        oeffnen() {
            Editor.oeffnen(this.view.getRouter(), this.view.model.id);
        }
    };
});
