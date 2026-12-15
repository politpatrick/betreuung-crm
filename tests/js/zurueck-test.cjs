/*
 * Tests: Knopf „Zurück“ auf den Detailseiten (Wunsch des Nutzers, 14.12.2026). Der Verlauf je Tab merkt sich die
 * Adressen nach ihrer Position im Browserverlauf (history.state); so zählt ein Link zur vorigen Seite als neuer Aufruf.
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

// stand = {verlauf, pos}; index = Position aus history.state (null: neuer Eintrag im Browserverlauf)
let s = Z.weiter(null, '#Betreuter/view/1', null);
check('erster Aufruf: nichts davor', [s.pos, Z.vorigeIstDetail(s)], [0, false]);
s = Z.weiter(s, '#Case/view/2', null);
check('Link zur nächsten Detailseite: Knopf', [s.pos, Z.vorigeIstDetail(s)], [1, true]);
s = Z.weiter(s, '#Betreuter/view/1', null);
check('per Link zurück zur ersten Seite: auch Knopf (Fehler 15.12.2026)', [s.pos, Z.vorigeIstDetail(s)], [2, true]);
s = Z.weiter(s, '#Case/view/2', null);
check('und wieder zum Vorgang: Knopf', [s.pos, Z.vorigeIstDetail(s)], [3, true]);
s = Z.weiter(s, '#Betreuter/view/1', 2);
check('Schritt zurück im Browser: Position aus dem Verlauf', [s.pos, Z.vorigeIstDetail(s)], [2, true]);
s = Z.weiter(s, '#Case/view/2', 3);
check('Schritt vor im Browser', s.pos, 3);
s = Z.weiter(Z.weiter(s, '#Betreuter/view/1', 0), '#Task/view/9', null);
check('neuer Aufruf nach Schritten zurück verwirft die späteren', s.verlauf, ['#Betreuter/view/1', '#Task/view/9']);
// Wichtig ist der Knopf nur von Detailseite zu Detailseite (Wunsch 15.12.2026)
check('vorige Ansicht eine Liste: kein Knopf', Z.vorigeIstDetail({verlauf: ['#BetreuungVerzeichnis/index/reiter=aufgaben', '#Task/view/3'], pos: 1}), false);
check('vorige Ansicht die Startseite: kein Knopf', Z.vorigeIstDetail({verlauf: ['#', '#Task/view/3'], pos: 1}), false);
check('kaputter Speicher: neu anfangen', Z.weiter({verlauf: 'x'}, '#Task/view/3', null), {verlauf: ['#Task/view/3'], pos: 0});

const defs = s => JSON.parse(fs.readFileSync(path.join(basis,
    'custom/Espo/Modules/Betreuung/Resources/metadata/clientDefs', s + '.json'), 'utf8'));
check('Knopf auf den Detailseiten der Akte', ['Betreuter', 'Case', 'Account', 'Contact', 'Task', 'Meeting', 'Document']
    .filter(s => defs(s).betreuungZurueck !== true), []);

console.log(fehler ? `\n${fehler} Fehler.` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
