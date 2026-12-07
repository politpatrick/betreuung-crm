// Tests: Reiter über der Detailseite – Zuordnung (panel-anordnung.reiter) und Verteilung (reiter-leiste.verteilung).
// Aufruf: node tests/js/reiter-test.cjs
// SPDX-License-Identifier: AGPL-3.0-or-later
const fs = require('fs');
const basis = __dirname + '/../../src/files';
const mods = {};
global.define = (n, d, f) => { mods[n] = f(...d.map(x => mods[x])); };
eval(fs.readFileSync(basis + '/client/custom/modules/betreuung/src/panel-anordnung.js', 'utf8'));
eval(fs.readFileSync(basis + '/client/custom/modules/betreuung/src/reiter-leiste.js', 'utf8'));
const PA = mods['betreuung:panel-anordnung'];
const RL = mods['betreuung:reiter-leiste'];
const defs = JSON.parse(fs.readFileSync(basis + '/custom/Espo/Modules/Betreuung/Resources/metadata/clientDefs/Betreuter.json', 'utf8')).betreuungReiter;
const view = prefs => ({scope: 'Betreuter',
    getMetadata: () => ({get: k => (Array.isArray(k) && k[2] === 'betreuungReiter') ? defs : null}),
    getPreferences: () => ({get: () => prefs})});
let fehler = 0;
const check = (l, a, b) => { const ok = JSON.stringify(a) === JSON.stringify(b); fehler += !ok; console.log((ok ? '✓ ' : '✗ ') + l + ' ' + JSON.stringify(a) + (ok ? '' : ' erwartet ' + JSON.stringify(b))); };

const haupt = ['fristen', 'vorgaenge', 'schriftstuecke', 'dokumente', 'zahlungen', 'abrechnungen', 'institutionen', 'kontakte', 'genehmigungen', 'stream', 'meetings'];
const seite = ['default', 'activities', 'history', 'tasks'];

let v = RL.verteilung(PA.reiter(view({})), haupt, seite);
check('Reiter (Weitere nur bei Bedarf)', v.map(r => r.label), ['Allgemein', 'Vorgänge & Aufgaben', 'Dokumente', 'Finanzen', 'Weitere']);
check('Allgemein: Felder, Zuständig, Adressbuch', [v[0].felder, v[0].haupt, v[0].seite], [true, ['institutionen', 'kontakte'], ['default']]);
check('Vorgänge & Aufgaben beidseitig', [v[1].haupt, v[1].seite], [['fristen', 'vorgaenge', 'genehmigungen', 'stream'], ['activities', 'history', 'tasks']]);
check('Finanzen ohne Seitenspalte', [v[3].haupt, v[3].seite], [['zahlungen', 'abrechnungen'], []]);
check('Unbekanntes in Weitere', v[4].haupt, ['meetings']);

v = RL.verteilung(PA.reiter(view({Betreuter: {reiter: {zahlungen: 'allgemein', history: 'dokumente'}}})), haupt.slice(0, 6), seite);
check('eigene Zuordnung', [v[0].haupt, v[2].seite], [['zahlungen'], ['history']]);
check('leerer Reiter entfällt nicht, solange Inhalt', v.map(r => r.name), ['allgemein', 'vorgaenge', 'dokumente', 'finanzen']);

v = RL.verteilung(PA.reiter(view({})), ['vorgaenge'], ['default']);
check('Reiter ohne Panels entfallen', v.map(r => r.name), ['allgemein', 'vorgaenge']);

v = RL.verteilung(PA.reiter(view({Betreuter: {reiter: {zahlungen: 'akte', vorgaenge: 'gibtsnicht'}}})), ['zahlungen', 'vorgaenge'], []);
check('unbekannter gespeicherter Reiter → Standard', [v.find(r => r.name === 'finanzen').haupt, v.find(r => r.name === 'vorgaenge').haupt], [['zahlungen'], ['vorgaenge']]);

check('Bereich ohne Reiter', PA.reiter({scope: 'X', getMetadata: () => ({get: () => null}), getPreferences: () => ({get: () => ({})})}), null);
console.log(fehler ? `\n${fehler} Fehler` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
