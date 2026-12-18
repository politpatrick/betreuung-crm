/*
 * Tests: welche Seite in welchen Tab der Mac-App gehört (Wunsch des Nutzers, 15.12.2026).
 * Aufruf: node tests/js/app-reiter-test.cjs
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const path = require('path');

global.window = {};
let modul;
global.define = (name, deps, fabrik) => { modul = fabrik(); };
require(path.join(__dirname, '../../src/files/client/custom/modules/betreuung/src/app-reiter.js'));
const A = modul;
let fehler = 0;
const check = (name, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += ok ? 0 : 1;
    console.log(`${ok ? '✓' : '✗'} ${name}`.padEnd(64), JSON.stringify(ist));
};
const z = h => { const r = A.ziel(h); return [r.schluessel, r.hash, r.immer]; };

check('Startseite → Büro', ['', '#', '#Home'].map(h => A.schluessel(h)), ['buero', 'buero', 'buero']);
check('Posteingang', A.schluessel('#BetreuungPosteingang'), 'posteingang');
check('E-Mail-Liste und einzelne E-Mail → E-Mail', [z('#Email'), z('#Email/view/abc')],
    [['email', '#Email', true], ['email', '#Email/view/abc', false]]);
check('Liste der Personen', [A.schluessel('#Betreuter'), A.schluessel('#Betreuter/list')], ['personen', 'personen']);
check('Person: eigener Tab', z('#Betreuter/view/6e0ae6b758b2f6bb0'), ['person:6e0ae6b758b2f6bb0', '#Betreuter/view/6e0ae6b758b2f6bb0', true]);
check('Person bearbeiten bleibt im Tab', A.schluessel('#Betreuter/edit/6e0ae6b758b2f6bb0'), null);
check('Kalender', [A.schluessel('#Calendar'), A.schluessel('#Calendar/show/mode=month')], ['kalender', 'kalender']);
check('Unterwegs: fester Tab, auch mit Person', [A.schluessel('#BetreuungUnterwegs'),
    A.schluessel('#BetreuungUnterwegs/index/id=6e0ae6b758b2f6bb0')], ['unterwegs', 'unterwegs']);
check('Editor: eigener Tab je Dokument', A.schluessel('#BetreuungEditor/edit/41cd03f6db572681b'), 'editor:41cd03f6db572681b');
check('Liste der Aufgaben („alle 13“) → Reiter im Verzeichnis', z('#Task'),
    ['verzeichnis', '#BetreuungVerzeichnis/index/reiter=aufgaben', true]);
check('Listen von Vorgängen, Institutionen, Kontakten', ['#Case/list', '#Account', '#Contact'].map(h => A.ziel(h).hash),
    ['#BetreuungVerzeichnis/index/reiter=vorgaenge', '#BetreuungVerzeichnis/index/reiter=institutionen',
        '#BetreuungVerzeichnis/index/reiter=personen']);
check('Vorgang, Aufgabe, Dokument → Verzeichnis (nicht aus der Akte)', ['#Case/view/1', '#Task/view/2', '#Document/view/3'].map(z),
    [['verzeichnis', '#Case/view/1', false], ['verzeichnis', '#Task/view/2', false], ['verzeichnis', '#Document/view/3', false]]);
check('Vergütung → Organisation (Liste als Reiter)', [z('#BetreuungAbrechnung'), z('#BetreuungAbrechnung/view/9')],
    [['organisation', '#BetreuungOrganisation/index/reiter=verguetung', true], ['organisation', '#BetreuungAbrechnung/view/9', false]]);
check('Briefvorlagen → Vorlagen', z('#BetreuungBriefvorlage'), ['vorlagen', '#BetreuungVorlagen/index/reiter=BetreuungBriefvorlage', true]);
check('Verzeichnis, Organisation, Vorlagen selbst', ['#BetreuungVerzeichnis', '#BetreuungOrganisation/index/reiter=verguetung',
    '#BetreuungVorlagen'].map(h => A.schluessel(h)), ['verzeichnis', 'organisation', 'vorlagen']);
check('Archiv: fester Tab, auch mit Dokument', [A.schluessel('#BetreuungArchiv'), A.schluessel('#BetreuungArchiv/index/id=14')],
    ['archiv', 'archiv']);
check('Unbekanntes bleibt im Tab', [A.schluessel('#Admin'), A.schluessel('#User/view/1')], [null, null]);
check('ohne App kein Tab', [A.inApp(), A.oeffnen('#Betreuter')], [false, false]);

console.log(fehler ? `${fehler} Test(s) fehlgeschlagen.` : 'Alle Tests bestanden.');
process.exit(fehler ? 1 : 0);
