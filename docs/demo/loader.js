// Starts the portal inside the browser: registers the PHP service worker, copies the portal files into its storage
// (first visit only), builds the sample database, then opens the portal.
import { sendMessageFor, onMessage } from './lib/msg-bus.mjs';

const $ = id => document.getElementById(id);
const base = new URL('./', location.href);
const scope = base.pathname;                        // /greenruya-support/demo/
const appUrl = base.origin + scope + 'php';         // the portal lives at <scope>php/
const ROOT = '/persist/www';

const setBar = p => { $('bar').style.width = Math.max(3, Math.min(100, Math.round(p * 100))) + '%'; };
const fail = (en, ar, err) => {
  $('state').hidden = true; $('fail').hidden = false;
  const why = err && (err.error ? (err.error.message || JSON.stringify(err.error)) + ' [' + err.action + ' ' + String((err.params || [])[0]) + ']' : (err.message || String(err)));
  $('fail-en').textContent = en + (why ? ' (' + why + ')' : '');
  $('fail-ar').textContent = ar;
  console.error(err);
};

/** Removes the sample database, the saved sign-ins and the cached copies, so the next start builds everything again. */
async function wipe(send) {
  for (const f of ['.demo-ready', '.demo-version', 'demo.sqlite', 'demo.sqlite-journal', 'demo.sqlite-wal', 'demo.sqlite-shm']) {
    const a = await send('analyzePath', [ROOT + '/storage/' + f]).catch(() => null);
    if (a && a.exists) await send('unlink', [ROOT + '/storage/' + f]);
  }
  const list = await send('readdir', [ROOT + '/storage/sessions']).catch(() => []);
  for (const n of list) if (n !== '.' && n !== '..') await send('unlink', [ROOT + '/storage/sessions/' + n]).catch(() => {});
  for (const k of await caches.keys()) await caches.delete(k);
}

async function main() {
  if (!('serviceWorker' in navigator) || !window.isSecureContext) {
    return fail('This demo needs a current Chrome, Edge or Safari, opened from an https address.', 'يحتاج العرض متصفحًا حديثًا مثل Chrome أو Edge أو Safari، ويُفتح من عنوان https.');
  }
  navigator.serviceWorker.addEventListener('message', onMessage);
  let reg;
  try { reg = await navigator.serviceWorker.register('sw.mjs', { type: 'module', scope: './' }); }
  catch (e) { return fail('Your browser could not start the demo engine.', 'تعذر على المتصفح تشغيل محرك العرض.', e); }
  await navigator.serviceWorker.ready;
  const worker = reg.active || reg.waiting || reg.installing;
  const send = sendMessageFor(worker);
  setBar(.05);

  const manifest = await (await fetch('manifest.json', { cache: 'no-cache' })).json();
  const { files, version } = manifest;
  let ready = await send('analyzePath', [ROOT + '/storage/.demo-ready']).catch(() => null);
  const wantsReset = new URLSearchParams(location.search).has('reset');
  if (ready && ready.exists) {
    // "Reset" was clicked, or a newer version of the demo was published: start again (the sample data is rebuilt).
    const stored = await send('readFile', [ROOT + '/storage/.demo-version', { encoding: 'utf8' }]).catch(() => '');
    if (wantsReset || stored !== version) { await wipe(send); ready = null; }
  }
  if (wantsReset) history.replaceState(null, '', location.pathname);
  if (!ready || !ready.exists) {
    const made = new Set();
    const ensureDir = async dir => {
      if (made.has(dir)) return; made.add(dir);
      const parts = dir.split('/').filter(Boolean);
      let cur = '';
      for (const p of parts) {
        cur += '/' + p;
        if (made.has('!' + cur)) continue; made.add('!' + cur);
        const st = await send('analyzePath', [cur]);
        if (!st || !st.exists) await send('mkdir', [cur]);
      }
    };
    await ensureDir(ROOT + '/storage/sessions'); await ensureDir(ROOT + '/storage/uploads'); await ensureDir(ROOT + '/storage/trash'); await ensureDir(ROOT + '/storage/logs');
    // Create every folder first (one at a time), then copy the files in parallel.
    const dirs = [...new Set(files.map(f => f.split('/').slice(0, -1).join('/')))].sort();
    for (const d of dirs) await ensureDir(ROOT + '/' + d);
    let done = 0;
    for (let i = 0; i < files.length; i += 12) {
      await Promise.all(files.slice(i, i + 12).map(async f => {
        const r = await fetch('app/' + f);
        if (!r.ok) throw new Error('missing ' + f);
        const buf = new Uint8Array(await r.arrayBuffer());
        await send('writeFile', [ROOT + '/' + f, buf, {}]);
        setBar(.05 + .6 * (++done / files.length));
      }));
    }
    // Local settings for this copy: sample data only, sign-in by choosing a person, no email.
    const cfg = `<?php\n$c = require __DIR__ . '/config.demo.php';\n$c['app']['url'] = ${JSON.stringify(appUrl)};\n$c['app']['trust_proxy'] = false;\nreturn $c;\n`;
    await send('writeFile', [ROOT + '/config.php', cfg, {}]);
    setBar(.7);
    const init = await fetch(scope + 'php/demo-init.php', { cache: 'no-store' });
    const txt = await init.text();
    if (!init.ok || !/^(ok|ready)/.test(txt)) throw new Error('init: ' + txt.slice(0, 300));
    await send('writeFile', [ROOT + '/storage/.demo-version', version, {}]);
    setBar(.95);
  }
  setBar(1);
  location.replace(scope + 'php/');
}

main().catch(e => fail('The demo could not start.', 'تعذر تشغيل العرض.', e));
