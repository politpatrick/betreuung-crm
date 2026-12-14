// Tests: Spaltenfilter in Listen (Wunsch des Nutzers) – aus Feldart und Eingabe wird eine Filterbedingung für EspoCRM:
// Text in Teilen, Datum in Teilen (2026, 12.2026, 10.12.2026, auch mit > <), Zahlen mit Vergleich, Auswahl, Ja/Nein,
// Verknüpfungen über die IDs der passenden Datensätze. Dazu: alle Spalten der eigenen Listen sind sortierbar.
// Aufruf: node tests/js/spaltenfilter-test.cjs
// SPDX-License-Identifier: AGPL-3.0-or-later
const fs = require('fs');
const path = require('path');
const basis = path.join(__dirname, '/../../src/files');
let modul;
global.define = (name, deps, fabrik) => { modul = fabrik(); };
require(path.join(basis, 'client/custom/modules/betreuung/src/spaltenfilter-bedingung.js'));
const B = modul;
let fehler = 0;
const check = (l, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += !ok;
    console.log((ok ? '✓ ' : '✗ ') + l + (ok ? '' : `\n    ist:  ${JSON.stringify(ist)}\n    soll: ${JSON.stringify(soll)}`));
};

check('Feldarten', ['varchar', 'personName', 'email', 'phone', 'url', 'text', 'link', 'linkMultiple', 'linkParent', 'enum', 'multiEnum',
    'array', 'bool', 'date', 'datetime', 'datetimeOptional', 'int', 'float', 'currency', 'autoincrement', 'attachmentMultiple'].map(t => B.art({type: t})),
['text', 'text', 'text', 'text', 'text', 'text', 'link', 'linkMultiple', 'linkParent', 'auswahl', 'mehrfach', 'mehrfach', 'bool', 'datum',
    'zeit', 'zeit', 'zahl', 'zahl', 'zahl', 'zahl', null]);

const heute = '2026-12-11';
check('Datum in Teilen', ['2026', '12.2026', '2026-12', '10.12.2026', '10.12.', '1.2.26'].map(t => B.datumBereich(t, heute)), [
    ['between', '2026-01-01', '2026-12-31'], ['between', '2026-12-01', '2026-12-31'], ['between', '2026-12-01', '2026-12-31'],
    ['between', '2026-12-10', '2026-12-10'], ['between', '2026-12-10', '2026-12-10'], ['between', '2026-02-01', '2026-02-01']]);
check('Datum mit Vergleich, Ungültiges', ['> 10.12.2026', '<12.2026', '>=2026', 'Dezember'].map(t => B.datumBereich(t, heute)), [
    ['after', '2026-12-10'], ['before', '2026-12-01'], ['after', '2025-12-31'], null]);

check('Text in Teilen', B.bedingung('text', 'name', 'Akten'), {type: 'contains', attribute: 'name', value: 'Akten'});
check('Auswahl, Mehrfachauswahl, Ja/Nein', [B.bedingung('auswahl', 'status', 'Aktiv'), B.bedingung('mehrfach', 'aufgabenkreise', 'Gesundheitssorge'),
    B.bedingung('bool', 'einwilligungsvorbehalt', 'ja'), B.bedingung('bool', 'einwilligungsvorbehalt', 'nein')], [
    {type: 'equals', attribute: 'status', value: 'Aktiv'}, {type: 'arrayAnyOf', attribute: 'aufgabenkreise', value: ['Gesundheitssorge']},
    {type: 'isTrue', attribute: 'einwilligungsvorbehalt'}, {type: 'isFalse', attribute: 'einwilligungsvorbehalt'}]);
check('Zahl mit Vergleich', ['5', '> 100', '<=3,5', 'x'].map(t => B.bedingung('zahl', 'betrag', t)), [
    {type: 'equals', attribute: 'betrag', value: 5}, {type: 'greaterThan', attribute: 'betrag', value: 100},
    {type: 'lessThanOrEquals', attribute: 'betrag', value: 3.5}, null]);
check('Datum und Zeitpunkt', [B.bedingung('datum', 'dokumentDatum', '12.2026', {heute}), B.bedingung('zeit', 'dateEnd', '2026', {heute, zeitzone: 'Europe/Berlin'})], [
    {type: 'between', attribute: 'dokumentDatum', value: ['2026-12-01', '2026-12-31']},
    {type: 'between', attribute: 'dateEnd', value: ['2026-01-01', '2026-12-31'], dateTime: true, timeZone: 'Europe/Berlin'}]);
check('Verknüpfungen über IDs, keine Treffer = leere Liste', [
    B.bedingung('link', 'betreuter', 'Erika', {ids: ['a1', 'a2']}),
    B.bedingung('linkMultiple', 'betreute', 'Erika', {ids: ['a1']}),
    B.bedingung('linkParent', 'parent', 'Erika', {ids: ['a1'], typen: ['Betreuter', 'Account']}),
    B.bedingung('link', 'betreuter', 'Niemand', {ids: []})], [
    {type: 'in', attribute: 'betreuterId', value: ['a1', 'a2']},
    {type: 'linkedWith', attribute: 'betreute', value: ['a1']},
    {type: 'in', attribute: 'parentId', value: ['a1']},
    {type: 'in', attribute: 'id', value: ['--keiner--']}]);
// Aktive Filter: die Tabelle bleibt auch ohne Treffer stehen, sonst verschwindet mit ihr die Filterzeile (Fehlerbericht)
check('Filter aktiv?', [B.aktiv({}), B.aktiv({name: '', status: '  '}), B.aktiv({zeitraumVon: '01.01.2020'}), B.aktiv(undefined)],
    [false, false, true, false]);
check('leere Eingabe: keine Bedingung', [B.bedingung('text', 'name', '  '), B.bedingung('auswahl', 'status', '')], [null, null]);

// Eigene Listenlayouts: keine Spalte gesperrt
const layouts = path.join(basis, 'custom/Espo/Modules/Betreuung/Resources/layouts');
const gesperrt = fs.readdirSync(layouts).flatMap(e => ['list.json'].filter(f => fs.existsSync(path.join(layouts, e, f)))
    .flatMap(f => JSON.parse(fs.readFileSync(path.join(layouts, e, f), 'utf8')).filter(s => s.notSortable).map(s => `${e}.${s.name}`)));
check('eigene Listen: alle Spalten sortierbar', gesperrt, []);
// Die Name-Spalte (ohne feste Breite) bekommt mindestens ein Fünftel: übrige Spalten zusammen höchstens 80 %
const zuBreit = fs.readdirSync(layouts).filter(e => fs.existsSync(path.join(layouts, e, 'list.json'))).map(e => [e,
    JSON.parse(fs.readFileSync(path.join(layouts, e, 'list.json'), 'utf8')).reduce((n, s) => n + (s.width || 0), 0)]).filter(([, n]) => n > 80);
check('eigene Listen: Platz für die Name-Spalte', zuBreit, []);
// Filterzeile: Eingabe- und Auswahlfelder gleich hoch (Hinweis des Nutzers: Auswahl war schmaler als die Suchfelder)
const sfStil = fs.readFileSync(path.join(basis, 'client/custom/modules/betreuung/src/spaltenfilter.js'), 'utf8');
check('Filterzeile: Text und Auswahl gleich hoch', /\.bt-sf \.form-control \{[^}]*height: var\(--30px\) !important;[^}]*min-height: var\(--30px\) !important/.test(sfStil), true);

console.log(fehler ? `\n${fehler} Fehler` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
