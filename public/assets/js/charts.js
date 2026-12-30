// Small SVG charts built with the DOM (no inline styles, so the strict CSP stays). Colours come from classes in support.css.
import { h, money } from './ui.js';
import { t, getLang } from './i18n.js';

const NS = 'http://www.w3.org/2000/svg';
const el = (tag, attrs = {}, ...kids) => {
  const n = document.createElementNS(NS, tag);
  for (const [k, v] of Object.entries(attrs)) if (v != null && v !== false) n.setAttribute(k, v);
  for (const k of kids) if (k != null) n.append(k);
  return n;
};
const fmt = (n) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(n);
const fmt2 = (n) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 }).format(n);

/** Keeps the biggest `max` slices and folds the rest into "Other". */
export function foldTop(items, max = 5, key = 'monthly') {
  if (items.length <= max + 1) return items.map(i => ({ ...i }));
  const top = items.slice(0, max).map(i => ({ ...i }));
  const rest = items.slice(max);
  top.push({ name: t('chart.other'), monthly: rest.reduce((a, i) => a + i[key], 0), count: rest.reduce((a, i) => a + (i.count || 0), 0), other: true });
  return top;
}

/** Donut with a legend that doubles as the data table. `factor` turns monthly into yearly. */
export function donut(items, { factor = 1, cur = 'SAR', label = '', icon = null } = {}) {
  const data = foldTop(items.filter(i => i.monthly > 0), 5).map(i => ({ ...i, v: i.monthly * factor }));
  const total = data.reduce((a, i) => a + i.v, 0);
  const C = 2 * Math.PI * 40;
  const svg = el('svg', { viewBox: '0 0 120 120', class: 'donut', role: 'img', 'aria-label': label });
  svg.append(el('circle', { cx: 60, cy: 60, r: 40, class: 'donut-bg', fill: 'none', 'stroke-width': 22 }));
  let acc = 0;
  data.forEach((d, i) => {
    const len = total ? (d.v / total) * C : 0;
    const gap = data.length > 1 ? 1.6 : 0;
    if (len <= 0) return;
    svg.append(el('circle', { cx: 60, cy: 60, r: 40, fill: 'none', 'stroke-width': 22, class: d.other ? 'sx' : 's' + (i + 1),
      'stroke-dasharray': `${Math.max(len - gap, 0.5)} ${C}`, 'stroke-dashoffset': -acc, transform: 'rotate(-90 60 60)' }, el('title', {}, `${d.name}: ${fmt2(d.v)} ${cur}`)));
    acc += len;
  });
  svg.append(el('text', { x: 60, y: 57, 'text-anchor': 'middle', class: 'donut-n' }, fmt(total)), el('text', { x: 60, y: 71, 'text-anchor': 'middle', class: 'donut-u' }, cur));
  const legend = h('ul', { class: 'legend' }, data.map((d, i) => h('li', {},
    h('i', { class: 'sw ' + (d.other ? 'sx' : 's' + (i + 1)) }), h('span', { class: 'lg-name' }, icon && !d.other ? icon(d.name) : null, d.name),
    h('span', { class: 'lg-val' }, money(d.v, cur)), h('span', { class: 'lg-pct' }, total ? Math.round(d.v / total * 100) + '%' : '0%'))));
  if (!data.length) legend.append(h('li', { class: 'muted' }, t('chart.none')));
  return h('div', { class: 'donut-wrap' }, svg, legend);
}

/** Horizontal bars with the value at the end. Items: {name, value, sub?}. */
export function hbars(items, { cur = 'SAR', cls = 's1', format = null } = {}) {
  const max = Math.max(...items.map(i => i.value), 1);
  return h('ul', { class: 'hbars' }, items.map(i => {
    const w = Math.max((i.value / max) * 100, i.value > 0 ? 1.5 : 0);
    const svg = el('svg', { class: 'hb-svg', viewBox: '0 0 100 10', preserveAspectRatio: 'none', 'aria-hidden': 'true' },
      el('rect', { x: 0, y: 0, width: 100, height: 10, rx: 2, class: 'hb-track' }),
      el('rect', { x: 0, y: 0, width: w, height: 10, rx: 2, class: cls }, el('title', {}, `${i.name}: ${format ? format(i.value) : fmt2(i.value) + ' ' + cur}`)));
    return h('li', {}, h('div', { class: 'hb-top' }, h('span', { class: 'hb-name' }, i.icon || null, h('span', {}, i.name, i.sub ? h('small', i.sub) : null)), h('span', { class: 'hb-val' }, format ? format(i.value) : money(i.value, cur))), svg);
  }));
}

/** Twelve months: what is scheduled and what was paid. */
export function monthlyBars(series, { cur = 'SAR' } = {}) {
  const W = 640, H = 230, L = 46, R = 8, T = 12, B = 30;
  const max = Math.max(...series.flatMap(s => [s.scheduled, s.paid]), 1);
  const step = niceStep(max / 4);
  const top = Math.ceil(max / step) * step;
  const x0 = L, pw = W - L - R, ph = H - T - B, slot = pw / series.length, bw = Math.min(slot * 0.34, 16);
  const y = (v) => T + ph - (v / top) * ph;
  const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, class: 'bars', role: 'img', 'aria-label': t('chart.monthly') });
  for (let v = 0; v <= top + 0.001; v += step) {
    svg.append(el('line', { x1: x0, x2: W - R, y1: y(v), y2: y(v), class: v === 0 ? 'ax' : 'grid' }), el('text', { x: x0 - 6, y: y(v) + 4, 'text-anchor': 'end', class: 'tick' }, fmt(v)));
  }
  const loc = getLang() === 'ar' ? 'ar-SA-u-nu-latn-ca-gregory' : 'en-GB';
  series.forEach((s, i) => {
    const cx = x0 + slot * i + slot / 2;
    const [yy, mm] = s.month.split('-').map(Number);
    const name = new Intl.DateTimeFormat(loc, { month: 'short', timeZone: 'UTC' }).format(Date.UTC(yy, mm - 1, 1));
    svg.append(el('text', { x: cx, y: H - 10, 'text-anchor': 'middle', class: 'tick' }, name));
    [[s.scheduled, 's1', cx - bw - 1], [s.paid, 's6', cx + 1]].forEach(([v, c, x]) => {
      if (v <= 0) return;
      const hh = Math.max(y(0) - y(v), 2), r = Math.min(4, bw / 2, hh);
      svg.append(el('path', { class: c, d: `M${x},${y(0)} V${y(0) - hh + r} Q${x},${y(0) - hh} ${x + r},${y(0) - hh} H${x + bw - r} Q${x + bw},${y(0) - hh} ${x + bw},${y(0) - hh + r} V${y(0)} Z` },
        el('title', {}, `${name} ${yy}: ${c === 's1' ? t('chart.scheduled') : t('chart.paid')} ${fmt2(v)} ${cur}`)));
    });
  });
  const legend = h('ul', { class: 'legend inline' },
    h('li', {}, h('i', { class: 'sw s1' }), t('chart.scheduled')), h('li', {}, h('i', { class: 'sw s6' }), t('chart.paid')));
  const table = h('details', { class: 'table-view' }, h('summary', t('chart.table')),
    h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('chart.month')), h('th', { class: 'num' }, t('chart.scheduled')), h('th', { class: 'num' }, t('chart.paid')))),
      h('tbody', series.map(s => h('tr', {}, h('td', s.month), h('td', { class: 'num' }, money(s.scheduled, cur)), h('td', { class: 'num' }, money(s.paid, cur))))))));
  return h('div', { class: 'bars-wrap', dir: 'ltr' }, legend, h('div', { class: 'bars-scroll' }, svg), table);
}

function niceStep(raw) {
  const p = Math.pow(10, Math.floor(Math.log10(raw || 1)));
  const n = raw / p;
  return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
}

/** Counts per month for one or two series, as plain columns. `months` is ['2026-07', ...]; each series is {name, cls, values}. */
export function countBars(months, series) {
  const W = 520, H = 190, L = 30, R = 6, T = 10, B = 26;
  const max = Math.max(...series.flatMap(s => s.values), 1);
  const step = Math.max(1, niceStep(max / 3));
  const top = Math.ceil(max / step) * step;
  const pw = W - L - R, ph = H - T - B, slot = pw / months.length, bw = Math.min(slot * 0.3, 18);
  const y = (v) => T + ph - (v / top) * ph;
  const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, class: 'bars', role: 'img', 'aria-label': series.map(s => s.name).join(' / ') });
  for (let v = 0; v <= top + 0.001; v += step) svg.append(el('line', { x1: L, x2: W - R, y1: y(v), y2: y(v), class: v === 0 ? 'ax' : 'grid' }), el('text', { x: L - 5, y: y(v) + 4, 'text-anchor': 'end', class: 'tick' }, fmt(v)));
  const loc = getLang() === 'ar' ? 'ar-SA-u-nu-latn-ca-gregory' : 'en-GB';
  months.forEach((m, i) => {
    const cx = L + slot * i + slot / 2, [yy, mm] = m.split('-').map(Number);
    const name = new Intl.DateTimeFormat(loc, { month: 'short', timeZone: 'UTC' }).format(Date.UTC(yy, mm - 1, 1));
    svg.append(el('text', { x: cx, y: H - 8, 'text-anchor': 'middle', class: 'tick' }, name));
    series.forEach((s, k) => {
      const v = s.values[i]; if (!v) return;
      const x = cx + (k - (series.length - 1) / 2) * (bw + 2) - bw / 2, hh = Math.max(y(0) - y(v), 2), r = Math.min(4, bw / 2, hh);
      svg.append(el('path', { class: s.cls, d: `M${x},${y(0)} V${y(0) - hh + r} Q${x},${y(0) - hh} ${x + r},${y(0) - hh} H${x + bw - r} Q${x + bw},${y(0) - hh} ${x + bw},${y(0) - hh + r} V${y(0)} Z` }, el('title', {}, `${name} ${yy}: ${s.name} ${v}`)));
    });
  });
  const legend = series.length > 1 ? h('ul', { class: 'legend inline' }, series.map(s => h('li', {}, h('i', { class: 'sw ' + s.cls }), s.name))) : null;
  return h('div', { class: 'bars-wrap', dir: 'ltr' }, legend, h('div', { class: 'bars-scroll' }, svg));
}
