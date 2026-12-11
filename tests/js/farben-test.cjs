/*
 * Tests (Plan 36): eigene Masken ohne feste Farben – Farben kommen aus den CSS-Variablen des Themas, damit hell und
 * dunkel stimmen. Jede verwendete Variable muss es im EspoCRM-Thema oder im Thema „Betreuung“ geben (sonst greift
 * still der Ersatzwert). Ausnahme: Druckansichten in eigenem Fenster. Aufruf: node tests/js/farben-test.cjs
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const fs = require('fs');
const os = require('os');
const path = require('path');

const modul = path.join(__dirname, '../../src/files/client/custom/modules/betreuung');
const espo = path.join(os.homedir(), 'Sites/espocrm/client/css/espo/light.css');
let fehler = 0;
const check = (name, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += ok ? 0 : 1;
    console.log(`${ok ? '✓' : '✗'} ${name}`.padEnd(64), JSON.stringify(ist));
};

/** Druckansichten (eigenes Fenster, Schwarz auf Weiß fürs Papier) */
const AUSNAHMEN = ['src/views/bestandsliste/modal.js'];

const dateien = dir => fs.readdirSync(dir, {withFileTypes: true}).flatMap(e =>
    e.isDirectory() ? (e.name === 'opencv' ? [] : dateien(path.join(dir, e.name))) : e.name.endsWith('.js') ? [path.join(dir, e.name)] : []);
const liste = [...dateien(path.join(modul, 'src')), ...dateien(path.join(modul, 'lib'))];

const fest = liste.flatMap(f => {
    const rel = path.relative(modul, f);

    if (AUSNAHMEN.includes(rel)) {
        return [];
    }

    return fs.readFileSync(f, 'utf8').split('\n').flatMap((z, i) =>
        [...z.matchAll(/#[0-9a-fA-F]{3,8}\b(?![\w-])|rgba?\(/g)].map(m => `${rel}:${i + 1} ${m[0]}`));
});

check('keine festen Farben in eigenen Masken', fest, []);

const bekannt = new Set([
    ...[...fs.readFileSync(espo, 'utf8').matchAll(/--([\w-]+)\s*:/g)].map(m => m[1]),
    ...[...fs.readFileSync(path.join(modul, 'css/thema.css'), 'utf8').matchAll(/--([\w-]+)\s*:/g)].map(m => m[1]),
]);
const unbekannt = [...new Set(liste.flatMap(f => [...fs.readFileSync(f, 'utf8').matchAll(/var\(--([\w-]+)/g)]
    .map(m => m[1]).filter(v => !bekannt.has(v)).map(v => `${path.relative(modul, f)}: --${v}`)))];
check('nur Variablen, die es gibt', unbekannt, []);

console.log(fehler ? `\n${fehler} Test(s) fehlgeschlagen.` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
