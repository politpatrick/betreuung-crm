// Tests: Datumsfelder in eigenen Masken zeigen das Format des CRM (31.12.2026), nicht das der Browsersprache.
// Jede Ansicht mit <input type="date"> muss Datum.einrichten(this) aufrufen (betreuung:datum-eingabe);
// das Posteingang-Formular ist per Mixin Teil der Posteingang-Seite. Aufruf: node tests/js/datum-test.cjs
// SPDX-License-Identifier: AGPL-3.0-or-later
const fs = require('fs');
const path = require('path');
const basis = path.join(__dirname, '/../../src/files/client/custom/modules/betreuung/src');
const MIXIN = {'views/posteingang/formular.js': 'views/posteingang.js'};
const dateien = dir => fs.readdirSync(dir, {withFileTypes: true})
    .flatMap(e => e.isDirectory() ? dateien(path.join(dir, e.name)) : e.name.endsWith('.js') ? [path.join(dir, e.name)] : []);
let fehler = 0;
const check = (l, ok) => { fehler += !ok; console.log((ok ? '✓ ' : '✗ ') + l); };

for (const f of dateien(basis)) {
    const rel = path.relative(basis, f);
    if (rel === 'datum-eingabe.js' || !fs.readFileSync(f, 'utf8').includes('type="date"')) {
        continue;
    }
    const traeger = MIXIN[rel] || rel;
    check(`${rel}: Datumsfelder im Format des CRM`, fs.readFileSync(path.join(basis, traeger), 'utf8').includes('Datum.einrichten(this)'));
}

console.log(fehler ? `\n${fehler} Fehler` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
