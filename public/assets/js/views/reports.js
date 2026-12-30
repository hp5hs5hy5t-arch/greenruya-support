import { api, ApiErr } from '../api.js';
import { h, clear, loader, badge, dateOnly, money, emptyState, field, input, select, toast, debounce } from '../ui.js';
import { t } from '../i18n.js';
import { hbars } from '../charts.js';
import { logo, setLogos } from '../logos.js';

const csvLink = (route, params) => 'api.php?r=' + route + '&' + new URLSearchParams(Object.entries(params).filter(([, v]) => v)).toString();
const today = () => new Date().toISOString().slice(0, 10);
const addDays = (n) => { const d = new Date(); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
const stat = (v, label, cls = '') => h('div', { class: 'stat ' + cls }, h('b', v), h('span', label));

function actions(route, getParams, emailRoute) {
  const mail = h('button', { class: 'btn', type: 'button', onclick: async () => {
    mail.disabled = true;
    try { await api.post(emailRoute, getParams()); toast(t('rep.emailed')); } catch (e) { toast(t('err.' + e.code), true); } finally { mail.disabled = false; }
  } }, t('rep.email_me'));
  const csv = h('a', { class: 'btn', href: '#', download: '' }, t('rep.excel'));
  const print = h('button', { class: 'btn', type: 'button', onclick: () => window.print() }, t('rep.print'));
  return { node: h('div', { class: 'toolbar no-print' }, csv, print, mail), refresh: () => { csv.href = csvLink(route, getParams()); } };
}

async function financeReport(me) {
  const f = { from: addDays(-90), to: addDays(90), status: '', company: '', vendor: '' };
  const out = h('div', {});
  const from = input('from', { type: 'date', value: f.from }), to = input('to', { type: 'date', value: f.to });
  const status = select('status', ['due', 'confirmed', 'paid', 'cancelled'].map(s => [s, t('paystatus.' + s)]), '', { blank: t('filter.all_status') });
  const company = select('company', [], '', { blank: t('act.all_companies') });
  const vendor = select('vendor', [], '', { blank: t('rep.all_providers') });
  let filled = false;
  const params = () => ({ from: from.value, to: to.value, status: status.value, company: company.value, vendor: vendor.value });
  const act = actions('report/finance/export', params, 'report/finance/email');
  const load = async () => {
    clear(out).append(loader());
    const r = await api.get('report/finance', params());
    if (!filled) { r.options.companies.forEach(c => company.append(h('option', { value: c }, c))); r.options.vendors.forEach(v => vendor.append(h('option', { value: v }, v))); filled = true; }
    act.refresh();
    const cur = r.currency, tt = r.totals;
    const list = (items) => items.length ? hbars(items.map(x => ({ name: x.name === '—' ? t('chart.no_method') : x.name, value: x.total })), { cur }) : h('p', { class: 'muted' }, t('chart.none'));
    clear(out).append(
      h('p', { class: 'print-only' }, `${dateOnly(r.filters.from)} → ${dateOnly(r.filters.to)}`),
      h('div', { class: 'fin-stats' }, stat(money(tt.all, cur), t('rep.total')), stat(money(tt.paid, cur), t('rep.paid')), stat(money(tt.open, cur), t('rep.remaining')), stat(r.rows.length, t('rep.payments'))),
      h('div', { class: 'chart-grid' },
        h('section', { class: 'chart-card' }, h('h3', t('chart.by_provider')), list(r.by_vendor.slice(0, 8))),
        h('section', { class: 'chart-card' }, h('h3', t('chart.by_company')), list(r.by_company)),
        h('section', { class: 'chart-card' }, h('h3', t('rep.by_month')), list(r.by_month)),
        h('section', { class: 'chart-card' }, h('h3', t('chart.by_method')), list(r.by_method))),
      r.rows.length ? h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('rep.due')), h('th', t('f.sub_name')), h('th', t('f.company')), h('th', { class: 'num' }, t('rep.amount')), h('th', t('f.payment_method')), h('th', t('col.status')), h('th', t('fin.invoice_no')))),
        h('tbody', r.rows.map(x => h('tr', {}, h('td', { class: 'nowrap' }, dateOnly(x.due_date)),
          h('td', h('div', { class: 'with-logo' }, logo(x.vendor, x.name, 'sm'), h('div', h('b', x.name), h('small', x.vendor || '')))), h('td', x.company || '—'),
          h('td', { class: 'num' }, money(x.amount, x.currency), x.currency !== cur ? h('small', money(x.amount_sar, cur)) : null),
          h('td', x.method_label || '—'), h('td', badge('paystatus', x.status)), h('td', x.invoice_no || (Number(x.invoice_count) ? '✓' : '—'))))))) : emptyState(t('fin.none')));
  };
  [from, to, status, company, vendor].forEach(el => el.addEventListener('change', load));
  const node = h('div', {}, h('div', { class: 'toolbar no-print' }, field('from', t('rep.from'), from), field('to', t('rep.to'), to), status, company, vendor), act.node, out);
  await load();
  return node;
}

async function devicesReport(me) {
  const q = h('input', { type: 'search', placeholder: t('search'), 'aria-label': t('search') });
  const type = select('type', ['laptop', 'desktop', 'mobile', 'tablet', 'monitor', 'peripheral', 'other'].map(s => [s, t('devtype.' + s)]), '', { blank: t('filter.all_types') });
  const status = select('status', ['ordered', 'assigned', 'in_stock', 'repair', 'retired'].map(s => [s, t('devstatus.' + s)]), '', { blank: t('filter.all_status') });
  const company = select('company', [], '', { blank: t('act.all_companies') });
  let filled = false;
  const out = h('div', {});
  const params = () => ({ q: q.value, type: type.value, status: status.value, company: company.value });
  const act = actions('report/devices/export', params, 'report/devices/email');
  const count = (items, ns) => items.length ? hbars(items.map(x => ({ name: ns ? t(ns + '.' + x.name) : x.name === '—' ? t('unassigned') : x.name, value: x.count })), { format: (v) => String(v) }) : h('p', { class: 'muted' }, t('chart.none'));
  const load = async () => {
    clear(out).append(loader());
    const r = await api.get('report/devices', params());
    if (!filled) { r.options.companies.forEach(c => company.append(h('option', { value: c }, c))); filled = true; }
    act.refresh();
    const tt = r.totals;
    clear(out).append(
      h('div', { class: 'fin-stats' }, stat(tt.devices, t('rep.devices')), stat(tt.assigned, t('rep.assigned')), stat(tt.in_stock, t('rep.in_stock')), stat(tt.repair, t('devstatus.repair')),
        stat(tt.warranty_soon, t('rep.warranty_soon'), tt.warranty_soon ? 'warn' : ''), stat(tt.warranty_out, t('rep.warranty_out'), tt.warranty_out ? 'warn' : ''), stat(tt.no_photos, t('rep.no_photos'))),
      h('div', { class: 'chart-grid' },
        h('section', { class: 'chart-card' }, h('h3', t('rep.by_type')), count(r.by_type, 'devtype')),
        h('section', { class: 'chart-card' }, h('h3', t('rep.by_status')), count(r.by_status, 'devstatus')),
        h('section', { class: 'chart-card' }, h('h3', t('rep.by_company')), count(r.by_company))),
      r.rows.length ? h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('f.make_model')), h('th', t('f.assigned_to')), h('th', t('col.status')), h('th', t('f.serial')), h('th', t('f.warranty_end')), h('th', t('f.accessories')), h('th', t('photo.title')))),
        h('tbody', r.rows.map(x => h('tr', {}, h('td', h('b', x.make_model), h('small', `${t('devtype.' + x.type)}${x.asset_tag ? ' · ' + x.asset_tag : ''}`)),
          h('td', x.user_name || '—', h('small', [x.company, x.department, x.location].filter(Boolean).join(' · '))), h('td', badge('devstatus', x.status)),
          h('td', { class: 'mono' }, x.serial || '—'), h('td', { class: Number(x.warranty_end && x.warranty_end < r.today) ? 'late' : '' }, dateOnly(x.warranty_end)), h('td', x.accessories || '—'), h('td', String(x.photo_count))))))) : emptyState(t('empty.devices')));
  };
  q.addEventListener('input', debounce(load)); [type, status, company].forEach(el => el.addEventListener('change', load));
  const node = h('div', {}, h('div', { class: 'toolbar no-print' }, q, type, status, company), act.node, out);
  await load();
  return node;
}

export async function reportsView({ args, me }) {
  const p = me.perms;
  const tabs = [p['reports.finance'] && 'finance', p['reports.devices'] && 'devices'].filter(Boolean);
  if (!tabs.length) throw new ApiErr(403, 'forbidden');
  const kind = tabs.includes(args[0]) ? args[0] : tabs[0];
  setLogos(me.logos);
  const body = kind === 'finance' ? await financeReport(me) : await devicesReport(me);
  return h('div', {},
    h('div', { class: 'page-head' }, h('div', {}, h('h1', t('rep.tab_' + kind)), h('p', t(kind === 'finance' ? 'rep.sub_finance' : 'rep.sub_devices')))),
    body);
}
