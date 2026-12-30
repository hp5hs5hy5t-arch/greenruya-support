import { ringLoader } from './ring.js';
import { t, getLang } from './i18n.js';

const SVGNS = 'http://www.w3.org/2000/svg';

/** DOM builder. Text goes in as text nodes, never as HTML. */
export function h(tag, attrs, ...kids) {
  const el = document.createElement(tag);
  if (attrs != null && (typeof attrs !== 'object' || attrs instanceof Node || Array.isArray(attrs))) { kids.unshift(attrs); attrs = null; }
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === false || v == null) continue;
    if (k === 'class') el.className = v;
    else if (k === 'dataset') Object.assign(el.dataset, v);
    else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2), v);
    else if (v === true) el.setAttribute(k, '');
    else el.setAttribute(k, v);
  }
  add(el, kids);
  return el;
}
function add(el, kids) {
  for (const k of kids.flat(Infinity)) {
    if (k == null || k === false) continue;
    el.append(k instanceof Node ? k : document.createTextNode(String(k)));
  }
}
export function clear(el) { el.replaceChildren(); return el; }

export function icon(path) {
  const s = document.createElementNS(SVGNS, 'svg');
  s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true');
  const p = document.createElementNS(SVGNS, 'path'); p.setAttribute('d', path); s.append(p);
  return s;
}
export const ICONS = {
  bell: 'M6 8a6 6 0 0112 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 003.4 0',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  x: 'M6 6l12 12M18 6L6 18',
  menu: 'M4 7h16M4 12h16M4 17h16',
  home: 'M3 11l9-8 9 8M5 10v10h14V10',
  plus: 'M12 5v14M5 12h14',
  ticket: 'M4 8a2 2 0 012-2h12a2 2 0 012 2v2a2 2 0 000 4v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2a2 2 0 000-4z',
  list: 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
  inbox: 'M4 13l2-8h12l2 8M4 13v6h16v-6M4 13h5l1 2h4l1-2h5',
  user: 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21c0-4 4-6 8-6s8 2 8 6',
  wallet: 'M3 7h16a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2zM3 7l12-3v3M17 14h.01',
  history: 'M4 12a8 8 0 108-8M4 4v5h5M12 8v4l3 2',
  help: 'M12 21a9 9 0 100-18 9 9 0 000 18zM9.5 9.5a2.5 2.5 0 114 2c-1 .7-1.5 1-1.5 2M12 17h.01',
  card: 'M3 6h18v12H3zM3 10h18M7 15h3',
  chart: 'M4 20V10M10 20V4M16 20v-8M20 20V14',
  laptop: 'M5 6h14v9H5zM2 19h20',
  people: 'M9 11a3 3 0 100-6 3 3 0 000 6zM3 20c0-3 3-5 6-5s6 2 6 5M17 11a3 3 0 100-6M21 20c0-2-1.5-4-4-4.6',
  building: 'M4 21V5l8-2v18M12 9h8v12M7 9h2M7 13h2M7 17h2M15 13h2M15 17h2',
  shield: 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
  editu: 'M4 20h4l10-10-4-4L4 16zM13 7l4 4',
  logout: 'M15 4h4a1 1 0 011 1v14a1 1 0 01-1 1h-4M10 8l-4 4 4 4M6 12h11',
  trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6',
  box: 'M3 7l9-4 9 4-9 4zM3 7v10l9 4 9-4V7M12 11v10',
};

// ---- loading ---------------------------------------------------------------
export function loader(label) {
  return h('div', { class: 'loading', role: 'status', 'aria-live': 'polite' }, ringLoader(), label ? h('p', label) : h('span', { class: 'sr' }, t('loading')));
}

/** Shows the ring over the page only if the work takes longer than 150 ms. */
export async function busy(promise) {
  let el = null;
  const timer = setTimeout(() => { el = h('div', { class: 'pg-loading', role: 'status' }, ringLoader()); document.body.append(el); }, 150);
  try { return await promise; } finally { clearTimeout(timer); el?.remove(); }
}

// ---- toast and dialog ------------------------------------------------------
export function toast(msg, bad = false) {
  let box = document.querySelector('.toasts');
  if (!box) { box = h('div', { class: 'toasts', role: 'status', 'aria-live': 'polite' }); document.body.append(box); }
  const el = h('div', { class: 'toast' + (bad ? ' bad' : '') }, msg);
  box.append(el);
  setTimeout(() => el.remove(), bad ? 6000 : 3500);
}

/** Opens a modal form. `build(form)` returns the body nodes; `onSubmit(data)` may throw ApiErr. */
export function modal({ title, body, submitLabel, onSubmit, danger }) {
  const dlg = h('dialog');
  const form = h('form', { novalidate: true });
  const err = h('div', { class: 'banner', hidden: true, role: 'alert' });
  const submit = h('button', { class: 'btn ' + (danger ? 'danger' : 'primary'), type: 'submit' }, submitLabel || t('save'));
  form.append(
    h('div', { class: 'dlg-h' }, h('h2', title), h('button', { class: 'btn sm', type: 'button', onclick: () => dlg.close() }, t('close'))),
    h('div', { class: 'dlg-b' }, err, h('div', { class: 'form' }, body)),
    h('div', { class: 'dlg-f' }, h('button', { class: 'btn', type: 'button', onclick: () => dlg.close() }, t('cancel')), submit),
  );
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true; err.hidden = true; clearErrors(form);
    submit.prepend(ringLoader());
    try { await onSubmit(readForm(form)); dlg.close(); }
    catch (e) { showErrors(form, e, err); }
    finally { submit.disabled = false; submit.querySelector('.ring-loader')?.remove(); }
  });
  dlg.append(form);
  dlg.addEventListener('close', () => dlg.remove());
  document.body.append(dlg);
  dlg.showModal();
  return dlg;
}

// ---- forms ---------------------------------------------------------------
export function field(name, label, control, { help, optional } = {}) {
  const id = 'f-' + name + '-' + Math.random().toString(36).slice(2, 7);
  if (control.tagName) control.id = control.id || id;
  return h('div', { class: 'field', dataset: { field: name } },
    h('label', { for: control.id || id }, label, optional ? h('span', { class: 'opt' }, ' · ' + t('optional')) : null),
    control, help ? h('span', { class: 'help' }, help) : null, h('span', { class: 'err', hidden: true }));
}
export const input = (name, o = {}) => h('input', { name, type: o.type || 'text', value: o.value ?? '', required: o.required, maxlength: o.max, min: o.min, step: o.step, placeholder: o.ph, autocomplete: 'off', inputmode: o.inputmode });
export const textarea = (name, o = {}) => h('textarea', { name, maxlength: o.max || 4000, placeholder: o.ph }, o.value ?? '');
export function select(name, options, value, o = {}) {
  const s = h('select', { name }, (o.blank ? [h('option', { value: '' }, o.blank)] : []).concat(options.map(([v, l]) => h('option', { value: v, selected: String(v) === String(value ?? '') }, l))));
  return s;
}
export function segmented(name, options, value) {
  return h('div', { class: 'seg', role: 'radiogroup' }, options.map(([v, l]) =>
    h('label', h('input', { type: 'radio', name, value: v, checked: v === value }), h('span', l))));
}
export function readForm(form) {
  const out = {};
  for (const el of form.elements) {
    if (!el.name) continue;
    if (el.type === 'radio') { if (el.checked) out[el.name] = el.value; }
    else if (el.type === 'checkbox') out[el.name] = el.checked;
    else out[el.name] = el.value.trim();
  }
  return out;
}
export function clearErrors(root) {
  root.querySelectorAll('.field.bad').forEach(f => f.classList.remove('bad'));
  root.querySelectorAll('.field .err').forEach(e => { e.hidden = true; e.textContent = ''; });
}
export function showErrors(root, e, banner) {
  const fields = e.fields || {};
  let first = null;
  for (const [name, code] of Object.entries(fields)) {
    const f = root.querySelector(`.field[data-field="${CSS.escape(name)}"]`);
    if (f) { f.classList.add('bad'); const m = f.querySelector('.err'); m.textContent = t('err.' + code); m.hidden = false; first = first || f; }
  }
  if (banner && (!first || !Object.keys(fields).length)) {
    const left = Object.values(fields)[0];   // a problem with a field that is not on this form (for example the uploaded file): say what it is
    banner.textContent = t('err.' + (left || e.code)); banner.hidden = false;
  }
  else if (banner && first) { banner.textContent = t('err.validation'); banner.hidden = false; }
  (first?.querySelector('input,select,textarea') || banner)?.focus?.();
}

// ---- formatting ------------------------------------------------------------
const locale = () => (getLang() === 'ar' ? 'ar-SA-u-nu-latn-ca-gregory' : 'en-GB');
export function dateOnly(s) {
  if (!s) return '—';
  const [y, m, d] = s.split('-').map(Number);
  return new Intl.DateTimeFormat(locale(), { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(Date.UTC(y, m - 1, d));
}
export function dateTime(s) {
  if (!s) return '—';
  const d = new Date(s.replace(' ', 'T') + 'Z');
  return new Intl.DateTimeFormat(locale(), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Riyadh' }).format(d);
}
export function money(n, cur) {
  if (n == null || n === '') return '—';
  return '\u2066' + new Intl.NumberFormat(getLang() === 'ar' ? 'en-US' : 'en-GB', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(n) + ' ' + (cur || '') + '\u2069';
}
export const badge = (ns, v) => h('span', { class: `badge s-${v}` }, t(`${ns}.${v}`));
export const prioBadge = (v) => h('span', { class: `badge p-${v}` }, t('urg.' + v));

export function emptyState(title, text) {
  return h('div', { class: 'empty' }, ringLoader('static'), h('h3', title), text ? h('p', text) : null);
}

/** Debounce for search boxes. */
export function debounce(fn, ms = 250) { let id; return (...a) => { clearTimeout(id); id = setTimeout(() => fn(...a), ms); }; }

/** Phone photos are big. Shrink images to about 1600 px (JPEG) before sending; other files go as they are. */
export async function prepareFile(file, maxSide = 1600) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file;
  try {
    const bmp = await createImageBitmap(file);
    const k = Math.min(1, maxSide / Math.max(bmp.width, bmp.height));
    if (k === 1 && file.size < 1.5 * 1024 * 1024) { bmp.close?.(); return file; }
    const c = document.createElement('canvas');
    c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
    c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
    bmp.close?.();
    const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.82));
    return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
  } catch { return file; }
}
