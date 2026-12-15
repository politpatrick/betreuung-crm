/*
 * Tests: Detailseite des Dokuments (Wunsch des Nutzers, 14.12.2026) – links das Dokument selbst als PDF, rechts die
 * Panels (Felder, Institutionen, Zuständig). Quelle: das Archiv-PDF aus paperless, sonst ein PDF-Anhang; Word-Dateien
 * und Dokumente ohne Datei bekommen einen Hinweis statt einer leeren Fläche.
 * Aufruf: node tests/js/dokument-ansicht-test.cjs
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const fs = require('fs');
const path = require('path');

const basis = path.join(__dirname, '../../src/files');
let modul;
global.define = (name, deps, fabrik) => { modul = fabrik(); };
require(path.join(basis, 'client/custom/modules/betreuung/src/dokument-vorschau.js'));
const V = modul;
let fehler = 0;
const check = (name, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += ok ? 0 : 1;
    console.log(`${ok ? '✓' : '✗'} ${name}`.padEnd(64), JSON.stringify(ist));
};

check('in paperless: Archiv-PDF über die Vorschau des CRM',
    V.quelle({paperlessId: 14, fileId: 'a1', fileName: 'brief.docx'}),
    {art: 'pdf', url: '?entryPoint=betreuungPaperlessVorschau&id=14'});
check('PDF-Anhang ohne paperless: Datei selbst',
    V.quelle({paperlessId: null, fileId: 'a1', fileName: 'Bescheid.PDF'}),
    {art: 'pdf', url: '?entryPoint=download&id=a1'});
check('Word-Datei ohne paperless: Hinweis mit Dateiname',
    V.quelle({fileId: 'a2', fileName: 'Schreiben.docx'}),
    {art: 'hinweis', text: 'Schreiben.docx lässt sich hier nicht anzeigen – nach „In paperless ablegen“ erscheint das PDF.'});
check('ohne Datei: Hinweis',
    V.quelle({}),
    {art: 'hinweis', text: 'Zu diesem Dokument gibt es keine Datei.'});
check('Kennung wird nicht ungeprüft in die Adresse übernommen',
    V.quelle({fileId: 'a1&entryPoint=x', fileName: 'x.pdf'}),
    {art: 'hinweis', text: 'Zu diesem Dokument gibt es keine Datei.'});

const defs = JSON.parse(fs.readFileSync(path.join(basis,
    'custom/Espo/Modules/Betreuung/Resources/metadata/clientDefs/Document.json'), 'utf8'));
check('Detailansicht des Dokuments eingetragen', defs.recordViews?.detail, 'betreuung:views/document/record/detail');

console.log(fehler ? `\n${fehler} Fehler.` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
