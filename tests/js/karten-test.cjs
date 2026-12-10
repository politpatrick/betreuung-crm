// Tests: Links zu Google Maps und Apple Karten (betreuung:karten). Aufruf: node tests/js/karten-test.cjs
// SPDX-License-Identifier: AGPL-3.0-or-later
const fs = require('fs');
const mods = {};
global.define = (n, d, f) => { mods[n] = f(...d.map(x => mods[x])); };
eval(fs.readFileSync(__dirname + '/../../src/files/client/custom/modules/betreuung/src/karten.js', 'utf8'));
const K = mods['betreuung:karten'];
let fehler = 0;
const check = (l, a, b) => { const ok = JSON.stringify(a) === JSON.stringify(b); fehler += !ok; console.log((ok ? '✓ ' : '✗ ') + l + ' ' + JSON.stringify(a) + (ok ? '' : ' erwartet ' + JSON.stringify(b))); };

check('Anschrift in einer Zeile', K.zeile('Lindenallee 12\nHinterhaus', '12347 Musterstadt', '', null), 'Lindenallee 12, Hinterhaus, 12347 Musterstadt');
check('Google Maps', K.links('Hauptstraße 5, 12345 Teststadt').google,
    'https://www.google.com/maps/search/?api=1&query=Hauptstra%C3%9Fe%205%2C%2012345%20Teststadt');
check('Apple Karten', K.links('Hauptstraße 5, 12345 Teststadt').apple, 'https://maps.apple.com/?q=Hauptstra%C3%9Fe%205%2C%2012345%20Teststadt');
check('ohne Anschrift keine Links', K.html(' \n '), '');
check('Links öffnen neu, ohne Verweis', (K.html('Weg 1').match(/rel="noopener noreferrer"/g) || []).length, 2);
check('Sonderzeichen escaped', K.html('A"<b>').includes('<b>'), false);

console.log(fehler ? `\n${fehler} Fehler` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
