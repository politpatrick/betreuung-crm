/*
 * Tests: Funktionen aus dem „…“-Menü sichtbarer einbinden (Wunsch des Nutzers, Gestaltung nach apple-design: „das
 * Übliche zuerst, Fortgeschrittenes eine Ebene tiefer“, Bedienelemente nahe dem, was sie betreffen). Was ein Panel
 * betrifft, steht in dessen Kopf; der Rest in beschrifteten Gruppen nach Zweck; im „…“ bleibt Seltenes.
 * Aufruf: node tests/js/aktionsleiste-test.cjs
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const fs = require('fs');
const path = require('path');

const basis = path.join(__dirname, '../../src/files');
let modul;
global.define = (name, deps, fabrik) => { modul = fabrik(); };
require(path.join(basis, 'client/custom/modules/betreuung/src/aktionsleiste-plan.js'));
const P = modul;
const defs = s => JSON.parse(fs.readFileSync(path.join(basis, 'custom/Espo/Modules/Betreuung/Resources/metadata/clientDefs', s + '.json'), 'utf8'));
let fehler = 0;
const check = (name, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += ok ? 0 : 1;
    console.log(`${ok ? '✓' : '✗'} ${name}`.padEnd(64), JSON.stringify(ist));
};

const konfig = {
    gruppen: [{label: 'Kontakt', namen: ['a', 'b']}, {label: 'Akte', namen: ['c']}, {label: 'Leer', namen: ['x']}],
    panels: [{name: 'd', panel: 'dokumente', label: 'Neues Schreiben'}, {name: 'y', panel: 'vorgaenge', label: 'Fehlt'}],
};
check('Plan: nur sichtbare Einträge, leere Gruppen entfallen, Einzelne als Knopf', P.plan(konfig, ['a', 'b', 'c', 'd', 'z']), {
    gruppen: [{label: 'Kontakt', namen: ['a', 'b'], einzeln: false}, {label: 'Akte', namen: ['c'], einzeln: true}],
    panels: [{name: 'd', panel: 'dokumente', label: 'Neues Schreiben'}],
    verschoben: ['a', 'b', 'c', 'd'],
});
check('Plan ohne Konfiguration: nichts verschoben', P.plan(null, ['a']), {gruppen: [], panels: [], verschoben: []});

// Konfiguration der Bereiche: jeder Name gibt es im „…“-Menü, keiner doppelt; im „…“ bleibt bei Personen nur Seltenes
const fehlerhaft = ['Betreuter', 'Case', 'Document', 'Email'].flatMap(s => {
    const d = defs(s);
    const namen = (d.detailActionList || []).map(i => i.name);
    const a = d.aktionen || {};
    const benutzt = [...(a.gruppen || []).flatMap(g => g.namen), ...(a.panels || []).map(p => p.name)];
    return [...benutzt.filter(n => !namen.includes(n)).map(n => `${s}: ${n} unbekannt`),
        ...benutzt.filter((n, i) => benutzt.indexOf(n) !== i).map(n => `${s}: ${n} doppelt`)];
});
check('Konfiguration: alle Namen vorhanden, keiner doppelt', fehlerhaft, []);
const person = defs('Betreuter');
const verteilt = [...person.aktionen.gruppen.flatMap(g => g.namen), ...person.aktionen.panels.map(p => p.name)];
check('Person: im „…“ bleiben nur Panels anordnen und Löschung', person.detailActionList.map(i => i.name).filter(n => !verteilt.includes(n)),
    ['panelsAnordnen', 'loeschung']);
check('Person: Schreiben, Vorgänge, Aufgaben am Panel', person.aktionen.panels.map(p => p.name + '→' + p.panel),
    ['neuesDokument→dokumente', 'vorgaengeAusStammdaten→vorgaenge', 'aufgabenAusVorlage→tasks']);
check('Startskript eingetragen', JSON.parse(fs.readFileSync(path.join(basis,
    'custom/Espo/Modules/Betreuung/Resources/metadata/app/client.json'), 'utf8')).scriptList.includes('client/custom/modules/betreuung/lib/aktionsleiste-start.js'), true);

console.log(fehler ? `\n${fehler} Test(s) fehlgeschlagen.` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
