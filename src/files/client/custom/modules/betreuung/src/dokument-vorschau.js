/*
 * Betreuung – EspoCRM-Erweiterung für die rechtliche Betreuung
 * Copyright (c) 2026 Patrick
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Was die Detailseite eines Dokuments links anzeigt: das Archiv-PDF aus paperless (über die Vorschau des CRM, also mit
 * dessen Rechteprüfung), sonst einen PDF-Anhang, sonst einen Hinweis. Test: tests/js/dokument-ansicht-test.cjs
 */
define('betreuung:dokument-vorschau', [], function () {

    const kennung = /^[A-Za-z0-9]+$/;

    return {
        /**
         * @param {{paperlessId?: number|string|null, fileId?: string|null, fileName?: string|null}} a Attribute
         * @return {{art: 'pdf', url: string}|{art: 'hinweis', text: string}}
         */
        quelle(a) {
            const paperless = parseInt(a.paperlessId, 10);

            if (paperless > 0) {
                return {art: 'pdf', url: `?entryPoint=betreuungPaperlessVorschau&id=${paperless}`};
            }

            if (!a.fileId || !kennung.test(a.fileId)) {
                return {art: 'hinweis', text: 'Zu diesem Dokument gibt es keine Datei.'};
            }

            if (/\.pdf$/i.test(a.fileName || '')) {
                return {art: 'pdf', url: `?entryPoint=download&id=${a.fileId}`};
            }

            return {art: 'hinweis', text: `${a.fileName || 'Die Datei'} lässt sich hier nicht anzeigen – nach „In paperless ablegen“ erscheint das PDF.`};
        },
    };
});
