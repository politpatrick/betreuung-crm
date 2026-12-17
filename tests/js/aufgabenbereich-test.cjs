/*
 * Tests: Aufgabenbereich, den eine Genehmigung voraussetzt (§ 1815 Abs. 2 BGB; Wunsch des Nutzers, 15.12.2026).
 * Aufruf: node tests/js/aufgabenbereich-test.cjs
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const fs = require('fs');
const path = require('path');

let modul;
global.define = (name, deps, fabrik) => { modul = fabrik(); };
require(path.join(__dirname, '../../src/files/client/custom/modules/betreuung/src/aufgabenbereich-pruefung.js'));
const P = modul;
const defs = p => JSON.parse(fs.readFileSync(path.join(__dirname, '../../src/files/custom/Espo/Modules/Betreuung/Resources/metadata/entityDefs', p)));
const arten = defs('BetreuungGenehmigung.json').fields.art.options;
const bereiche = defs('Betreuter.json').fields.aufgabenkreise.options;
let fehler = 0;
const check = (name, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += ok ? 0 : 1;
    console.log(`${ok ? '✓' : '✗'} ${name}`.padEnd(64), JSON.stringify(ist));
};

const art = teil => arten.find(a => a.includes(teil));

check('Unterbringung ohne Aufgabenbereich: Hinweis', P.fehlt(art('§ 1831 Abs. 1'), ['Gesundheitssorge']), 'Freiheitsentziehende Unterbringung');
check('Unterbringung mit Aufgabenbereich: kein Hinweis', P.fehlt(art('§ 1831 Abs. 1'), ['Freiheitsentziehende Unterbringung']), null);
check('Freiheitsentziehende Maßnahme', P.fehlt(art('§ 1831 Abs. 4'), []), 'Freiheitsentziehende Maßnahmen');
check('Ärztliche Zwangsmaßnahme braucht Gesundheitssorge', P.fehlt(art('§ 1832'), ['Vermögenssorge']), 'Gesundheitssorge');
check('Wohnungsaufgabe, Grundstück', [P.fehlt(art('§ 1833'), []), P.fehlt(art('§ 1850'), ['Vermögenssorge'])],
    ['Wohnungsangelegenheiten', null]);
check('Sonstige und leere Art: kein Hinweis', [P.fehlt('Sonstige', []), P.fehlt(null, null)], [null, null]);
check('Jeder geforderte Aufgabenbereich steht in der Auswahl der Person',
    arten.map(a => P.fehlt(a, [])).filter(Boolean).every(b => bereiche.includes(b)), true);
check('Auswahl nach § 1815 Abs. 2 und 3 BGB vollständig', ['Freiheitsentziehende Unterbringung', 'Freiheitsentziehende Maßnahmen',
    'Aufenthaltsbestimmung im Ausland', 'Umgangsbestimmung', 'Telekommunikation', 'Entgegennahme/Öffnen der Post', 'Kontrollbetreuung']
    .every(b => bereiche.includes(b)), true);
check('„Fernmeldeverkehr“ heißt jetzt „Telekommunikation“', bereiche.includes('Fernmeldeverkehr'), false);

console.log(fehler ? `${fehler} Test(s) fehlgeschlagen.` : 'Alle Tests bestanden.');
process.exit(fehler ? 1 : 0);
