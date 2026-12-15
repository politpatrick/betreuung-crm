/*
 * Tests: Knopf „Zurück“ auf den Detailseiten (Wunsch des Nutzers, 14.12.2026). Der Verlauf je Tab merkt sich die
 * Adressen; ein Schritt zurück im Browser nimmt den letzten Eintrag weg, ein neuer Aufruf hängt an.
 * Aufruf: node tests/js/zurueck-test.cjs
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const fs = require('fs');
const path = require('path');

const basis = path.join(__dirname, '../../src/files');
let modul;
global.define = (name, deps, fabrik) => { modul = fabrik(); };
require(path.join(basis, 'client/custom/modules/betreuung/src/zurueck-verlauf.js'));
const Z = modul;
let fehler = 0;
const check = (name, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += ok ? 0 : 1;
    console.log(`${ok ? '✓' : '✗'} ${name}`.padEnd(64), JSON.stringify(ist));
};

let v = Z.weiter([], '#Betreuter/view/1');
check('erster Aufruf: nichts davor', Z.vorigeIstDetail(v), false);
v = Z.weiter(v, '#Case/view/2');
check('nach dem Wechsel: vorige Ansicht vorhanden', Z.vorigeIstDetail(v), true);
v = Z.weiter(v, '#Betreuter/view/1');
check('zurück im Browser: letzter Eintrag entfällt', v, ['#Betreuter/view/1']);
v = Z.weiter(v, '#Betreuter/view/1');
check('gleiche Adresse erneut: keine Dopplung', v.length, 1);
// Wichtig ist der Knopf nur von Detailseite zu Detailseite (Wunsch 15.12.2026)
check('vorige Ansicht eine Detailseite', Z.vorigeIstDetail(['#Betreuter/view/1', '#Case/view/2']), true);
check('vorige Ansicht eine Liste: kein Knopf', Z.vorigeIstDetail(['#BetreuungVerzeichnis/index/reiter=aufgaben', '#Task/view/3']), false);
check('vorige Ansicht die Startseite: kein Knopf', Z.vorigeIstDetail(['#', '#Task/view/3']), false);
check('erster Aufruf: kein Knopf', Z.vorigeIstDetail(['#Task/view/3']), false);
let lang = [];
for (let i = 0; i < 60; i++) {
    lang = Z.weiter(lang, `#Case/view/${i}`);
}
check('höchstens 30 Einträge', [lang.length, lang[0]], [30, '#Case/view/30']);

const defs = s => JSON.parse(fs.readFileSync(path.join(basis,
    'custom/Espo/Modules/Betreuung/Resources/metadata/clientDefs', s + '.json'), 'utf8'));
check('Knopf auf den Detailseiten der Akte', ['Betreuter', 'Case', 'Account', 'Contact', 'Task', 'Meeting', 'Document']
    .filter(s => defs(s).betreuungZurueck !== true), []);

console.log(fehler ? `\n${fehler} Fehler.` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
