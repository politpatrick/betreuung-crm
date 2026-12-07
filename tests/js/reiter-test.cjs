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
const r = name => v.find(x => x.name === name);
check('Reiter ohne Feldbereiche (Weitere nur bei Bedarf)', v.map(x => x.label),
    ['Allgemein', 'Finanzen', 'Beteiligte', 'Vorgänge & Aufgaben', 'Dokumente', 'Weitere']);
check('Allgemein: Zuständig', [r('allgemein').haupt, r('allgemein').seite], [[], ['default']]);
check('Behörden: Adressbuch', r('behoerden').haupt, ['institutionen', 'kontakte']);
check('Vorgänge & Aufgaben beidseitig', [r('vorgaenge').haupt, r('vorgaenge').seite], [['fristen', 'vorgaenge', 'genehmigungen', 'stream'], ['activities', 'history', 'tasks']]);
check('Finanzen ohne Seitenspalte', [r('finanzen').haupt, r('finanzen').seite], [['zahlungen', 'abrechnungen'], []]);
check('Unbekanntes in Weitere', r('weitere').haupt, ['meetings']);

v = RL.verteilung(PA.reiter(view({Betreuter: {reiter: {zahlungen: 'allgemein', history: 'dokumente'}}})), haupt.slice(0, 6), seite);
check('eigene Zuordnung', [r('allgemein').haupt, r('dokumente').seite], [['zahlungen'], ['history']]);
check('Reiter mit Inhalt bleiben, Reihenfolge aus den Metadaten', v.map(x => x.name), ['allgemein', 'finanzen', 'vorgaenge', 'dokumente']);

v = RL.verteilung(PA.reiter(view({})), ['vorgaenge'], ['default']);
check('Reiter ohne Panels entfallen', v.map(x => x.name), ['allgemein', 'vorgaenge']);

v = RL.verteilung(PA.reiter(view({Betreuter: {reiter: {zahlungen: 'akte', vorgaenge: 'gibtsnicht'}}})), ['zahlungen', 'vorgaenge'], []);
check('unbekannter gespeicherter Reiter → Standard', [v.find(r => r.name === 'finanzen').haupt, v.find(r => r.name === 'vorgaenge').haupt], [['zahlungen'], ['vorgaenge']]);

// Feldbereiche je Reiter: Namen aus den Metadaten, „*“ nimmt unbekannte Bereiche (z. B. aus dem Layout-Manager)
const mitte = ['person', 'betreuung', 'verfahren', 'notizen', 'verstaendigung', 'sicht', 'biografie', 'gesundheit', 'vorsorge', 'wohnen', 'finanzen', 'panel-9'];
v = RL.verteilung(PA.reiter(view({})), ['zahlungen', 'institutionen', 'fristen', 'schriftstuecke'], ['default', 'history'], mitte);
check('Reiter mit Feldbereichen', v.map(r => r.label), ['Allgemein', 'Person & Wünsche', 'Gesundheit & Vorsorge', 'Wohnen', 'Finanzen',
    'Beteiligte', 'Vorgänge & Aufgaben', 'Dokumente']);
check('Allgemein: eigene Bereiche und unbekannte', v[0].mitte, ['person', 'betreuung', 'verfahren', 'notizen', 'panel-9']);
check('Person & Wünsche: nur Felder', [v[1].mitte, v[1].haupt, v[1].seite], [['verstaendigung', 'sicht', 'biografie'], [], []]);
check('Finanzen: Feldbereich und Panels', [v[4].mitte, v[4].haupt], [['finanzen'], ['zahlungen']]);
check('Behörden: nur Panels', [v[5].mitte, v[5].haupt], [[], ['institutionen']]);
v = RL.verteilung({reiter: [{name: 'a', label: 'A', felder: true, panels: []}, {name: 'b', label: 'B', panels: ['x']}], von: n => n === 'x' ? 'b' : 'a'}, ['x'], [], ['p1', 'p2']);
check('felder: true nimmt alle Bereiche (wie bisher)', v[0].mitte, ['p1', 'p2']);

check('Bereich ohne Reiter', PA.reiter({scope: 'X', getMetadata: () => ({get: () => null}), getPreferences: () => ({get: () => ({})})}), null);
console.log(fehler ? `\n${fehler} Fehler` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
