// Browserprüfung echter Masken über das DevTools-Protokoll (ohne Abhängigkeiten): meldet sich mit dem Claude-Konto aus
// dienste.env in EspoCRM an und arbeitet Schritte ab. Aufruf:
//   node tools/browser.mjs <Ausgabeordner> 'geh:#Betreuter/view/<id>' 'klick:<css>[|Text]' 'maus:<x>,<y>' 'paperless:/<pfad>' 'tipp:<css>|Wert' 'tasten:<Text>' 'warte:<ms>' 'js:<Ausdruck>' 'bild:<name>' 'handy:' 'fenster:1280x720' 'schema:dark|light' 'medien:prefers-reduced-motion=reduce,…'
// Chromium aus dem Playwright-Cache (CHROME= überschreibt), EspoCRM unter ESPO_URL (Standard http://localhost:8090),
// Browsersprache mit BROWSER_LANG (z. B. en-US).
// Nur mit Beispielpersonen (Musterstadt) arbeiten; angelegte Testeinträge danach entfernen.
// SPDX-License-Identifier: AGPL-3.0-or-later
import {spawn} from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
const [out, ...schritte] = process.argv.slice(2);
const env = Object.fromEntries(fs.readFileSync(path.join(os.homedir(), 'Library/Application Support/Betreuung/dienste.env'), 'utf8')
  .split('\n').filter(z => /^[A-Z_]+=/.test(z)).map(z => [z.slice(0, z.indexOf('=')), z.slice(z.indexOf('=') + 1)]));
const cache = path.join(os.homedir(), 'Library/Caches/ms-playwright');
const chrome = process.env.CHROME || fs.readdirSync(cache).filter(d => /^chromium-\d+$/.test(d)).sort().reverse()
  .map(d => path.join(cache, d, fs.readdirSync(path.join(cache, d)).find(x => x.startsWith('chrome-mac')) || ''))
  .map(d => path.join(d, 'Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing')).find(f => fs.existsSync(f));
const basis = process.env.ESPO_URL || 'http://localhost:8090';
fs.mkdirSync(out, {recursive: true});
fs.rmSync(path.join(out, 'profil'), {recursive: true, force: true});
const sprache = process.env.BROWSER_LANG ? [`--lang=${process.env.BROWSER_LANG}`, `--accept-lang=${process.env.BROWSER_LANG}`] : [];
const proc = spawn(chrome, ['--headless', '--remote-debugging-port=9333', '--window-size=1400,1000', `--user-data-dir=${out}/profil`, ...sprache, 'about:blank'], {stdio: 'ignore'});
const warte = ms => new Promise(r => setTimeout(r, ms));
let ws, id = 0; const offen = new Map(); const fehler = [];
for (let i = 0; i < 50 && !ws; i++) { await warte(200); try { const t = await (await fetch('http://127.0.0.1:9333/json/list')).json(); const p = t.find(x => x.type === 'page'); if (p) ws = new WebSocket(p.webSocketDebuggerUrl); } catch {} }
await new Promise(r => ws.onopen = r);
// Fehlermeldungen der Seite gekürzt und ohne Geheimnisse: EspoCRM schreibt bei abgebrochenen Anfragen die ganze Antwort
// in die Konsole, bei App/user samt Sitzungs-Token (so kam es zu den „abgeschnittenen“ JS-Fehlern, Plan 39)
const meldung = t => String(t ?? '').replace(/"([A-Za-z]*(token|password|passwort|secret|key)[A-Za-z]*)"\s*:\s*"[^"]*"/gi, '"$1":"…"').slice(0, 300);
ws.onmessage = e => { const m = JSON.parse(e.data); if (m.id && offen.has(m.id)) { offen.get(m.id)(m); offen.delete(m.id); }
  if (m.method === 'Runtime.exceptionThrown') { const d = m.params.exceptionDetails, f = d.stackTrace?.callFrames?.[0];
    fehler.push(meldung((d.exception?.description?.split('\n')[0] || d.text) + (f ? ` @ ${f.url.split('/').pop()}:${f.lineNumber + 1}:${f.columnNumber + 1}` : ''))); }
  if (m.method === 'Runtime.consoleAPICalled' && m.params.type === 'error') fehler.push(meldung(m.params.args.map(a => a.value ?? a.description).join(' '))); };
const cdp = (method, params = {}) => new Promise(r => { const n = ++id; offen.set(n, r); ws.send(JSON.stringify({id: n, method, params})); });
const js = async expr => (await cdp('Runtime.evaluate', {expression: expr, awaitPromise: true, returnByValue: true})).result?.result?.value;
const bis = async (expr, ms = 15000) => { for (let t = 0; t < ms; t += 250) { if (await js(expr)) return true; await warte(250); } return false; };
await cdp('Runtime.enable'); await cdp('Page.enable');
await cdp('Page.navigate', {url: basis + '/'});
await bis(`!!document.querySelector('#field-userName')`);
await js(`document.querySelector('[data-action="showFallback"]')?.click()`); // Anmeldung über Pocket ID: Passwortformular für Admins aufklappen
await js(`(() => { const s = (q, v) => { const el = document.querySelector(q); el.value = v; el.dispatchEvent(new Event('input', {bubbles: true})); };
  s('#field-userName', ${JSON.stringify(env.CLAUDE_BENUTZER)}); s('#field-password', ${JSON.stringify(env.CLAUDE_PASSWORT)}); document.querySelector('#btn-login').click(); })()`);
// Zwei-Faktor (TOTP, Plan 2): zweiten Schritt mit dem Code aus CLAUDE_TOTP_SECRET bestätigen
const totp = geheim => {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  const bits = [...geheim.replace(/=+$/, '').toUpperCase()].map(z => alphabet.indexOf(z).toString(2).padStart(5, '0')).join('');
  const schluessel = Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2)));
  const zaehler = Buffer.alloc(8);
  zaehler.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const h = crypto.createHmac('sha1', schluessel).update(zaehler).digest();
  const o = h[h.length - 1] & 0xf;
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1000000).padStart(6, '0');
};
if (await bis(`!!document.querySelector('[data-name="field-code"], #navbar')`) && await js(`!!document.querySelector('[data-name="field-code"]')`)) {
  if (!env.CLAUDE_TOTP_SECRET) throw new Error('Zwei-Faktor verlangt, aber CLAUDE_TOTP_SECRET fehlt in dienste.env');
  for (let versuch = 0; versuch < 2 && await js(`!!document.querySelector('[data-name="field-code"]')`); versuch++) {
    await js(`(() => { const el = document.querySelector('[data-name="field-code"]'); el.value = ${JSON.stringify(totp(env.CLAUDE_TOTP_SECRET))};
      el.dispatchEvent(new Event('input', {bubbles: true})); el.dispatchEvent(new Event('keyup', {bubbles: true})); })()`);
    await warte(400);
    await js(`(() => { const b = document.querySelector('#btn-send'); b.disabled = false; b.classList.remove('disabled');
      document.querySelector('#login-form').requestSubmit(b); })()`);
    await bis(`!!document.querySelector('#navbar')`, 6000);
  }
}
console.log('angemeldet:', await bis(`!!document.querySelector('#navbar')`));
let nr = 0;
for (const s of schritte) {
  const [art, wert] = [s.slice(0, s.indexOf(':')), s.slice(s.indexOf(':') + 1)];
  if (art === 'geh') { await js(`location.hash = ${JSON.stringify(wert)}`); await warte(500); await bis(`!!document.querySelector('.record-grid')`); await warte(2500); }
  if (art === 'klick') { console.log('klick', wert, await js(`(() => { const b = [...document.querySelectorAll(${JSON.stringify(wert.split('|')[0])})].find(x => !${JSON.stringify(wert.split('|')[1] || '')} || x.textContent.trim() === ${JSON.stringify(wert.split('|')[1] || '')}); b && b.click(); return !!b; })()`)); await warte(2000); }
  if (art === 'tipp') { const [q, v] = wert.split('|'); await bis(`!!document.querySelector(${JSON.stringify(q)})`, 8000);
    console.log('tipp', q, await js(`(() => { const el = document.querySelector(${JSON.stringify(q)}); if (!el) return false; el.value = ${JSON.stringify(v)};
      el.dispatchEvent(new Event('input', {bubbles: true})); el.dispatchEvent(new Event('change', {bubbles: true})); return true; })()`)); }
  if (art === 'medien') { await cdp('Emulation.setEmulatedMedia', {features: wert.split(',').map(x => ({name: x.split('=')[0], value: x.split('=')[1]}))}); await warte(800); console.log('medien', wert); }
  if (art === 'schema') { await cdp('Emulation.setEmulatedMedia', {features: [{name: 'prefers-color-scheme', value: wert}]}); await warte(800); console.log('schema', wert); }
  if (art === 'fenster') { const [b, h] = wert.split('x').map(Number); await cdp('Emulation.setDeviceMetricsOverride', {width: b, height: h, deviceScaleFactor: 1, mobile: false}); await warte(800); console.log('fenster', wert); }
  if (art === 'paperless') { // paperless-Seite öffnen (PAPERLESS_URL, Standard http://localhost:8000), bei Bedarf mit dem Claude-Konto anmelden
    await cdp('Page.navigate', {url: (process.env.PAPERLESS_URL || 'http://localhost:8000') + (wert || '/')});
    await bis(`document.readyState === 'complete' && !!document.querySelector('input[name="login"], app-root')`);
    if (await js(`!!document.querySelector('input[name="login"]')`)) {
      await js(`(() => { document.querySelector('input[name="login"]').value = ${JSON.stringify(env.CLAUDE_BENUTZER)};
        document.querySelector('input[name="password"]').value = ${JSON.stringify(env.CLAUDE_PASSWORT)};
        document.querySelector('input[name="password"]').form.submit(); })()`);
      await warte(1500); await bis(`!!document.querySelector('app-root *')`);
    }
    await warte(3000); console.log('paperless', wert || '/');
  }
  if (art === 'maus') { // Klick auf Koordinaten – auch in fremden Frames (ONLYOFFICE-Editor), wo klick: nicht hinkommt
    const [x, y] = wert.split(',').map(Number);
    for (const type of ['mousePressed', 'mouseReleased']) await cdp('Input.dispatchMouseEvent', {type, x, y, button: 'left', clickCount: 1});
    await warte(500); console.log('maus', wert);
  }
  if (art === 'tasten') { // echte Tastendrücke ins fokussierte Feld (tipp: setzt nur den Wert und umgeht Tastatur-Handler)
    for (const z of wert) { await cdp('Input.dispatchKeyEvent', {type: 'keyDown', key: z, text: z}); await cdp('Input.dispatchKeyEvent', {type: 'keyUp', key: z}); }
    await warte(300); console.log('tasten', wert);
  }
  if (art === 'handy') { await cdp('Emulation.setDeviceMetricsOverride', {width: 390, height: 844, deviceScaleFactor: 2, mobile: true}); await warte(800); console.log('handy', true); }
  if (art === 'warte') await warte(+wert);
  if (art === 'js') console.log('js:', JSON.stringify(await js(wert)));
  if (art === 'bild') { const b = await cdp('Page.captureScreenshot', {format: 'png', captureBeyondViewport: false}); fs.writeFileSync(`${out}/${wert}.png`, Buffer.from(b.result.data, 'base64')); console.log('bild', wert); }
}
console.log('JS-Fehler:', fehler.length ? fehler : 'keine');
ws.close();
const beendet = new Promise(r => proc.once('exit', r));
proc.kill();
await beendet;
fs.rmSync(path.join(out, 'profil'), {recursive: true, force: true, maxRetries: 5, retryDelay: 200});
