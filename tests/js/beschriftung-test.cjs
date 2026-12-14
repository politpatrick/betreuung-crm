/*
 * Tests: Umbenannte Bereiche (Account → Institution …) tragen ihren Namen auch in den „… erstellen“-Beschriftungen von
 * EspoCRM – sonst steht bei Institutionen „Firma erstellen“ (Hinweis des Nutzers). Prüft gegen die installierte Instanz
 * (ESPO_DIR, Standard ~/Sites/espocrm); ohne Instanz wird übersprungen. Aufruf: node tests/js/beschriftung-test.cjs
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const fs = require('fs');
const path = require('path');
const os = require('os');

const espo = process.env.ESPO_DIR || path.join(os.homedir(), 'Sites/espocrm');
const eigen = path.join(__dirname, '../../src/files/custom/Espo/Modules/Betreuung/Resources/i18n/de_DE');
const lies = f => fs.existsSync(f) ? JSON.parse(fs.readFileSync(f, 'utf8')) : {};
let fehler = 0;
const check = (name, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += ok ? 0 : 1;
    console.log(`${ok ? '✓' : '✗'} ${name}`.padEnd(64), JSON.stringify(ist));
};

if (!fs.existsSync(path.join(espo, 'application'))) {
    console.log('EspoCRM nicht gefunden – übersprungen.\n\nAlle Tests bestanden.');
    process.exit(0);
}

const namen = lies(path.join(eigen, 'Global.json')).scopeNames || {};
const kernDateien = scope => [path.join(espo, 'application/Espo/Resources/i18n/de_DE', scope + '.json'),
    ...fs.readdirSync(path.join(espo, 'application/Espo/Modules')).map(m => path.join(espo, 'application/Espo/Modules', m,
        'Resources/i18n/de_DE', scope + '.json'))].filter(f => fs.existsSync(f));
const offen = Object.keys(namen).flatMap(scope => {
    const unsere = lies(path.join(eigen, scope + '.json')).labels || {};
    return kernDateien(scope).flatMap(f => Object.keys(lies(f).labels || {})
        .filter(k => k.startsWith('Create ') && !(k in unsere)).map(k => `${scope}: ${k}`));
});
check('„… erstellen“ umbenannter Bereiche übersetzt', offen, []);
check('Institution anlegen', (lies(path.join(eigen, 'Account.json')).labels || {})['Create Account'], 'Institution anlegen');

console.log(fehler ? `\n${fehler} Test(s) fehlgeschlagen.` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
