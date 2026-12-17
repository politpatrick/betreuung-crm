/*
 * Tests (Plan 36): Thema „Betreuung“ – bindet das helle bzw. dunkle EspoCRM-Grundthema nach Systemeinstellung ein und
 * setzt darüber die Farben nach Apple-Vorbild; jedes Text-/Hintergrund-Paar hält WCAG AA (4,5:1) hell und dunkel ein.
 * Halbtransparente Farben werden auf ihren Hintergrund gerechnet. Aufruf: node tests/js/thema-test.cjs
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
const fs = require('fs');
const path = require('path');

const basis = path.join(__dirname, '../../src/files');
const css = fs.readFileSync(path.join(basis, 'client/custom/modules/betreuung/css/thema.css'), 'utf8');
const meta = JSON.parse(fs.readFileSync(path.join(basis, 'custom/Espo/Modules/Betreuung/Resources/metadata/themes/Betreuung.json'), 'utf8'));
let fehler = 0;
const check = (name, ist, soll) => {
    const ok = JSON.stringify(ist) === JSON.stringify(soll);
    fehler += ok ? 0 : 1;
    console.log(`${ok ? '✓' : '✗'} ${name}`.padEnd(64), JSON.stringify(ist));
};

const variablen = block => Object.fromEntries([...block.matchAll(/--([\w-]+)\s*:\s*([^;]+);/g)].map(m => [m[1], m[2].trim()]));
const hell = variablen(css.match(/\n:root\s*\{([^}]*)\}/)[1]);
const dunkel = {...hell, ...variablen(css.match(/@media \(prefers-color-scheme: dark\)\s*\{\s*:root\s*\{([^}]*)\}/)[1])};

const farbe = (v, s) => {
    while (/^var\(--/.test(v)) v = s[v.slice(6, -1)];
    let m = v.match(/^#([0-9a-f]{3}|[0-9a-f]{6})$/i);
    if (m) {
        const h = m[1].length === 3 ? [...m[1]].map(c => c + c).join('') : m[1];
        return [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16)).concat(1);
    }
    m = v.match(/^rgba?\(([^)]+)\)$/);
    if (!m) throw new Error('keine Farbe: ' + v);
    const t = m[1].split(',').map(Number);
    return [t[0], t[1], t[2], t[3] ?? 1];
};
const auf = (vorn, hinten) => vorn.slice(0, 3).map((c, i) => c * vorn[3] + hinten[i] * (1 - vorn[3])).concat(1);
const leucht = c => {
    const [r, g, b] = c.slice(0, 3).map(x => (x /= 255) <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4);
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const kontrast = (text, grund, s, unter = 'panel-bg') => {
    const g = auf(farbe(s[grund], s), auf(farbe(s[unter], s), [255, 255, 255, 1]));
    const t = auf(farbe(s[text], s), g);
    const [a, b] = [leucht(t), leucht(g)].sort((x, y) => y - x);
    return Math.round((a + 0.05) / (b + 0.05) * 100) / 100;
};

const PAARE = [
    ['text-color', 'panel-bg'], ['text-color', 'body-bg'], ['text-muted-color', 'panel-bg'], ['text-gray-color', 'panel-bg'],
    ['link-color', 'panel-bg'], ['text-link-color', 'panel-bg'], ['link-record-color', 'panel-bg'],
    ['btn-primary-color', 'btn-primary-bg'], ['btn-danger-color', 'btn-danger-bg'], ['btn-success-color', 'btn-success-bg'],
    ['btn-warning-color', 'btn-warning-bg'], ['btn-default-color', 'btn-default-bg'],
    ['input-color', 'input-bg'], ['navbar-inverse-link-color', 'navbar-inverse-bg'],
    ['dropdown-link-color', 'dropdown-bg'], ['dropdown-link-hover-color', 'dropdown-link-hover-bg'],
    ['state-primary-text', 'state-primary-bg'], ['state-success-text', 'state-success-bg'], ['state-danger-text', 'state-danger-bg'],
    ['state-warning-text', 'state-warning-bg'], ['state-info-text', 'state-info-bg'],
    ['panel-primary-text', 'panel-primary-bg'], ['panel-success-text', 'panel-success-bg'], ['panel-danger-text', 'panel-danger-bg'],
    ['panel-warning-text', 'panel-warning-bg'], ['panel-info-text', 'panel-info-bg'],
];

// Bedienelemente nach Apple-Vorbild: Nebenknöpfe auch auf dem Seitengrund, Text im gewählten Segment der Reiter
const AUF_SEITE = [['btn-default-color', 'btn-default-bg', 'body-bg'], ['text-color', 'bt-segment-selected', 'bt-segment-track']];

for (const [modus, s] of [['hell', hell], ['dunkel', dunkel]]) {
    const zuSchwach = PAARE.map(([t, g]) => [t, g, kontrast(t, g, s)])
        .concat(AUF_SEITE.map(([t, g, u]) => [t, g, kontrast(t, g, s, u)])).filter(p => p[2] < 4.5);
    check(`Kontrast ${modus}: alle ${PAARE.length + AUF_SEITE.length} Paare ab 4,5:1`, zuSchwach, []);
}

check('Bedienelemente: Segment-Reiter, Umschalter, Blatt-Dialog auf dem Handy', [
    /\.tabs\.btn-group > \.btn\.active/.test(css),
    /\.field > input\.form-checkbox\[type="checkbox"\]:checked/.test(css),
    /@media \(max-width: 767px\)[\s\S]*\.modal-content/.test(css),
    /\.field > input\.form-checkbox\[type="checkbox"\](?::checked)?::before\s*\{[^}]*content:\s*none/.test(css),
], [true, true, true, true]);

check('Grundthema je Systemeinstellung', [
    /@import url\("[^"]*\/css\/espo\/light\.css"\) \(prefers-color-scheme: light\);/.test(css),
    /@import url\("[^"]*\/css\/espo\/dark\.css"\) \(prefers-color-scheme: dark\);/.test(css),
], [true, true]);
check('Systemschrift, keine eingebundenen Apple-Schriften', [/--font-family:\s*-apple-system/.test(css), /@font-face|SF Pro|\.otf|\.woff/.test(css)],
    [true, false]);
check('Barrierefreiheit: weniger Bewegung, weniger Transparenz, mehr Kontrast, ohne backdrop-filter', [
    /@media \(prefers-reduced-motion: reduce\)/.test(css),
    /@media \(prefers-reduced-transparency: reduce\)[\s\S]*backdrop-filter: none/.test(css),
    /@media \(prefers-contrast: more\)/.test(css),
    /@supports not \(\(backdrop-filter: blur\(1px\)\) or \(-webkit-backdrop-filter: blur\(1px\)\)\)/.test(css),
], [true, true, true, true]);
check('Ohne Glanzkante (Vorgabe: keine Schatten an Leisten), Drücken, Menüs aus dem Knopf, Typografie', [
    !/inset 0 1px 0 var\(--bt-glas-kante\)/.test(css),
    /\.btn:active[^{]*\{[^}]*scale\(0\.97\)/.test(css),
    /@starting-style\s*\{[^}]*\.dropdown-menu/.test(css),
    /font-optical-sizing: auto/.test(css),
    /letter-spacing: -0\.022em/.test(css),
], [true, true, true, true, true]);
const fs2 = require('fs'), pfad2 = require('path');
const views = pfad2.join(__dirname, '../../src/files/client/custom/modules/betreuung/src/views');
check('Einheitliche Formen: Labels als getönte Kapsel, Panelkopf bündig, Suche rund, kleine Knöpfe gleich hoch', [
    /\.label \{[^}]*border-radius: 999px/.test(css) && /\.label-warning \{ color: var\(--state-warning-text\)/.test(css),
    /\.panel > \.panel-heading \{[^}]*padding-left: var\(--panel-padding\)/.test(css),
    /global-search-input \{[^}]*border-radius: var\(--8px\) 0 0 var\(--8px\) !important/.test(css),
    /\.btn-sm,[^{]*\{[^}]*height: var\(--30px\)/.test(css),
], [true, true, true, true]);
// Organisation und Verzeichnis erben Seitenkopf und Reiter von reiter-seite.js
check('Eigene Seiten mit Seitenkopf wie EspoCRM und Reitern als Segment', ['posteingang.js', 'reiter-seite.js', 'vorlagen.js'].map(f => {
    const q = fs2.readFileSync(pfad2.join(views, f), 'utf8');
    return /Seitenkopf\.html\(/.test(q) && !/btn-sm/.test(q.slice(0, q.indexOf('setup()') > 0 ? q.indexOf('setup()') : q.length))
        && (f === 'posteingang.js' || /bt-segment/.test(q));
}), [true, true, true]);
// Designvorgabe des Nutzers (refero „Apple — Style Reference“, 12/2026): weißer Raum, ein Blau, Haarlinien, keine Schatten;
// Feldränder 3:1 zum Grund (#86868b statt Haarlinie, Apple-Review 15.12.2026)
check('Vorgabe Farben hell', [hell['body-bg'], hell['text-color'], hell['brand-primary'], hell['btn-primary-bg'], hell['link-color'],
    hell['default-border-color'], hell['input-border'], hell['input-border-focus']],
    ['#f5f5f7', '#1d1d1f', '#0071e3', '#0071e3', '#0066cc', '#d2d2d7', '#86868b', '#0071e3']);
check('Fokusring deckend, 2 px mit Abstand (auch über der Regel von EspoCRM)', [hell['input-border-focus-rgba'], dunkel['input-border-focus-rgba'],
    /button\.btn:focus-visible,[^{]*\{\s*outline: 2px solid var\(--input-border-focus\);\s*outline-offset: 2px;/.test(css)], ['#0071e3', '#2997ff', true]);
check('Vorgabe Farben dunkel abgeleitet', [dunkel['body-bg'], dunkel['panel-bg'], dunkel['text-color'], dunkel['link-color'],
    dunkel['btn-primary-bg']], ['#000000', '#1d1d1f', '#f5f5f7', '#2997ff', '#0071e3']);
check('Vorgabe Formen: Karten und Felder 8 px, Knöpfe als Pille, Fokusring 2 px Blau', [hell['panel-border-radius'], hell['border-radius'],
    /\n\.btn \{[^}]*border-radius: 980px/.test(css), /\.form-control:focus \{[^}]*box-shadow: 0 0 0 1px var\(--input-border-focus\)/.test(css)],
    ['var(--8px)', 'var(--8px)', true, true]);
check('Vorgabe: keine Schatten an Karten, Knöpfen und Leisten', [/\n\.panel \{[^}]*box-shadow: none/.test(css),
    /#navbar \.navbar-inverse \{[^}]*box-shadow: 0\.5px 0 0 var\(--bt-glas-rand\);/.test(css),
    /\.stick-sub\.button-container \{[^}]*box-shadow: 0 0\.5px 0 var\(--bt-glas-rand\);/.test(css)], [true, true, true]);
check('Vorgabe Schrift: Text 15 px, Tabellen dicht 14 px', [hell['font-size-base'], /\.table \{[^}]*font-size: var\(--14px\)/.test(css)],
    ['var(--15px)', true]);
check('Thema eingetragen', [meta.stylesheet, typeof meta.stylesheetIframe], ['client/custom/modules/betreuung/css/thema.css', 'string']);

console.log(fehler ? `\n${fehler} Test(s) fehlgeschlagen.` : '\nAlle Tests bestanden.');
process.exit(fehler ? 1 : 0);
