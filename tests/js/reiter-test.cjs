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

const haupt = ['fristen', 'vorgaenge', 'dokumente', 'zahlungen', 'abrechnungen', 'stammblattBehoerden', 'genehmigungen', 'stream', 'meetings'];
const seite = ['default', 'activities', 'history', 'tasks'];

let v = RL.verteilung(PA.reiter(view({})), haupt, seite);
const r = name => v.find(x => x.name === name);
check('Reiter ohne Feldbereiche (Weitere nur bei Bedarf)', v.map(x => x.label),
    ['Allgemein', 'Vorgänge & Aufgaben', 'Finanzen', 'Rechtliches', 'Dokumente', 'Weitere']);
check('Allgemein: Zuständig', [r('allgemein').haupt, r('allgemein').seite], [[], ['default']]);
check('Reiter Rechtliches', r('behoerden').haupt, ['stammblattBehoerden']);
check('Vorgänge & Aufgaben beidseitig', [r('vorgaenge').haupt, r('vorgaenge').seite], [['fristen', 'vorgaenge', 'genehmigungen', 'stream'], ['activities', 'history', 'tasks']]);
check('Finanzen ohne Seitenspalte', [r('finanzen').haupt, r('finanzen').seite], [['zahlungen', 'abrechnungen'], []]);
check('Unbekanntes in Weitere', r('weitere').haupt, ['meetings']);

v = RL.verteilung(PA.reiter(view({Betreuter: {reiter: {zahlungen: 'allgemein', history: 'dokumente'}}})), haupt.slice(0, 5), seite);
check('eigene Zuordnung', [r('allgemein').haupt, r('dokumente').seite], [['zahlungen'], ['history']]);
check('Reiter mit Inhalt bleiben, Reihenfolge aus den Metadaten', v.map(x => x.name), ['allgemein', 'vorgaenge', 'finanzen', 'dokumente']);

v = RL.verteilung(PA.reiter(view({})), ['vorgaenge'], ['default']);
check('Reiter ohne Panels entfallen', v.map(x => x.name), ['allgemein', 'vorgaenge']);

v = RL.verteilung(PA.reiter(view({Betreuter: {reiter: {zahlungen: 'akte', vorgaenge: 'gibtsnicht'}}})), ['zahlungen', 'vorgaenge'], []);
check('unbekannter gespeicherter Reiter → Standard', [v.find(r => r.name === 'finanzen').haupt, v.find(r => r.name === 'vorgaenge').haupt], [['zahlungen'], ['vorgaenge']]);

// Feldbereiche je Reiter: Namen aus den Metadaten, „*“ nimmt unbekannte Bereiche (z. B. aus dem Layout-Manager)
// Gesundheit & Vorsorge, Wohnen, Biografie und Behörden haben keine Feldbereiche mehr (Themenkarten, ADR 0013)
const mitte = ['person', 'betreuung', 'verfahren', 'notizen', 'verstaendigung', 'sicht', 'finanzen', 'panel-9'];
v = RL.verteilung(PA.reiter(view({})), ['zahlungen', 'stammblattBehoerden', 'fristen', 'dokumente'], ['default', 'history'], mitte);
check('Reiter mit Feldbereichen', v.map(r => r.label), ['Allgemein', 'Vorgänge & Aufgaben', 'Person & Wünsche',
    'Finanzen', 'Rechtliches', 'Dokumente']);
check('Allgemein: eigene Bereiche und unbekannte', v[0].mitte, ['person', 'betreuung', 'verfahren', 'notizen', 'panel-9']);
check('Person & Wünsche: nur Felder', [r('wuensche').mitte, r('wuensche').haupt, r('wuensche').seite], [['verstaendigung', 'sicht'], [], []]);
check('Finanzen: Feldbereich und Panels', [r('finanzen').mitte, r('finanzen').haupt], [['finanzen'], ['zahlungen']]);
check('Rechtliches: nur Panels', [r('behoerden').mitte, r('behoerden').haupt], [[], ['stammblattBehoerden']]);
v = RL.verteilung({reiter: [{name: 'a', label: 'A', felder: true, panels: []}, {name: 'b', label: 'B', panels: ['x']}], von: n => n === 'x' ? 'b' : 'a'}, ['x'], [], ['p1', 'p2']);
check('felder: true nimmt alle Bereiche (wie bisher)', v[0].mitte, ['p1', 'p2']);

// Themenkarten: Reiter ohne Feldbereiche, im Bearbeiten trotzdem anklickbar
v = RL.verteilung(PA.reiter(view({})), [...haupt, 'stammblattGesundheit'], seite, mitte);
check('Reiter mit Karten im Bearbeiten anklickbar', v.filter(r => r.imBearbeiten).map(r => r.name), ['wuensche', 'gesundheit', 'behoerden']);

check('Bereich ohne Reiter', PA.reiter({scope: 'X', getMetadata: () => ({get: () => null}), getPreferences: () => ({get: () => ({})})}), null);
// „Panels anordnen“ getrennt nach Reitern: Pfeile tauschen mit dem nächsten Panel desselben Reiters in derselben Spalte
const liste = [{name: 'a', reiter: 'x'}, {name: 'b', reiter: 'y'}, {name: 'c', reiter: 'x'}, {name: 'd', reiter: 'x'}];
check('Nachbar nach unten überspringt andere Reiter', PA.nachbar(liste, 0, 1, 'x'), 2);
check('Nachbar nach oben überspringt andere Reiter', PA.nachbar(liste, 2, -1, 'x'), 0);
check('kein Nachbar am Ende des Reiters', PA.nachbar(liste, 3, 1, 'x'), -1);
check('ohne Reiter: direkter Nachbar', PA.nachbar(liste, 1, -1, null), 0);
console.log(fehler ? `\n${fehler} Fehler` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
