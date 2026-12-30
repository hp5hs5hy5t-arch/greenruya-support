// Omar's control panel: numbers and alerts, system settings, and the trash. Every action here is admin-only on the server too.
import { api } from '../api.js';
import { h, icon, ICONS, badge, dateTime, emptyState, clear, loader, modal, field, input, select, toast } from '../ui.js';
import { countBars, hbars } from '../charts.js';
import { t, getLang } from '../i18n.js';

const isOmar = (me) => me.user.role === 'admin';
const nf = (n) => new Intl.NumberFormat('en-US').format(n);
const size = (b) => b == null ? '—' : '\u2066' + (b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB') + '\u2069';
const sum = (o, keys) => keys.reduce((a, k) => a + (o?.[k] || 0), 0);
const total = (o) => Object.values(o || {}).reduce((a, n) => a + n, 0);

// ---------------------------------------------------------------- delete with the trash
/** Opens the "move to trash" dialog. Used by every screen that has a delete button. */
export function confirmDelete({ kind, id, name, after }) {
  return modal({
    title: t('del.title'), danger: true, submitLabel: t('del.confirm_btn'),
    body: [h('p', t('del.text', { name })), h('p', { class: 'help' }, t('del.note_' + kind)), h('p', { class: 'help' }, t('del.restore_hint'))],
    onSubmit: async () => { await api.post('delete', { kind, id }); toast(t('del.done')); window.dispatchEvent(new Event('gr:badges')); if (after) await after(); },
  });
}

/** A small Delete button, only for Omar. Returns null for everybody else, so it can sit inside any row. */
export function deleteButton(me, opts) {
  if (!isOmar(me)) return null;
  return h('button', { class: 'btn sm danger-o', type: 'button', onclick: () => confirmDelete(opts) }, t('del.button'));
}

// ---------------------------------------------------------------- control panel
function kpi(href, ic, n, label, sub, warn) {
  return h('a', { class: 'kpi' + (warn ? ' warn' : ''), href: '#' + href },
    h('span', { class: 'kpi-ic' }, icon(ICONS[ic] || ICONS.list)), h('b', nf(n)), h('span', label), sub ? h('small', sub) : null);
}

export async function controlView({ me }) {
  const r = await api.get('admin/overview');
  const c = r.counts, a = r.attention, sys = r.system;
  const months = Object.keys(r.series.requests);

  const alerts = [
    [a.profile_changes, '/profile-requests', 'ctl.al_profile'], [a.overdue_payments, '/finance', 'ctl.al_overdue'], [a.stale_requests, '/follow/all', 'ctl.al_stale'],
    [a.urgent_tickets, '/follow/alltickets', 'ctl.al_urgent'], [a.failed_emails, '/admin/audit', 'ctl.al_mail'],
  ].filter(([n]) => n > 0);

  const quick = [
    ['/admin/users', 'people', 'nav.users'], ['/admin/companies', 'building', 'nav.companies'], ['/admin/settings/approvals', 'shield', 'nav.set_approvals'],
    ['/admin/settings/currencies', 'wallet', 'nav.set_currencies'], ['/admin/settings/mail', 'bell', 'nav.set_mail'], ['/admin/settings/categories', 'list', 'nav.set_categories'],
    ['/payments', 'card', 'nav.payments'], ['/admin/trash', 'trash', 'nav.trash'], ['/admin/audit', 'history', 'nav.audit'],
  ];

  const roleRows = Object.entries(r.users_by_role).map(([k, v]) => ({ name: t('role.' + k), value: v }));
  const coRows = Object.entries(r.users_by_company).map(([k, v]) => ({ name: k, value: v }));
  const devRows = Object.entries(r.devices_by_type).map(([k, v]) => ({ name: t('devtype.' + k), value: v }));
  const num = (v) => nf(v);

  return h('div', { class: 'control' },
    h('div', { class: 'page-head' }, h('div', {}, h('h1', t('nav.control')), h('p', t('ctl.sub')))),

    h('section', { class: 'ctl-alerts', 'aria-label': t('ctl.attention') },
      alerts.length ? alerts.map(([n, to, key]) => h('a', { class: 'alert-row', href: '#' + to }, h('b', nf(n)), h('span', t(key)), h('span', { class: 'go', 'aria-hidden': 'true' }, getLang() === 'ar' ? '‹' : '›')))
        : h('div', { class: 'alert-row ok' }, icon(ICONS.check), h('span', t('ctl.all_clear')))),

    h('div', { class: 'kpis' },
      kpi('/follow/all', 'inbox', sum(c.requests, ['in_review']), t('ctl.k_requests'), t('ctl.k_requests_sub', { n: total(c.requests) })),
      kpi('/follow/alltickets', 'ticket', sum(c.tickets, ['open', 'in_progress', 'waiting_user']), t('ctl.k_tickets'), t('ctl.k_tickets_sub', { n: total(c.tickets) })),
      kpi('/subscriptions', 'box', c.subscriptions.active || 0, t('ctl.k_subs'), t('ctl.k_subs_sub', { n: total(c.subscriptions) })),
      kpi('/devices', 'laptop', total(c.devices), t('ctl.k_devices'), t('ctl.k_devices_sub', { n: c.devices.assigned || 0 })),
      kpi('/admin/users', 'people', c.users, t('ctl.k_users'), t('ctl.k_users_sub', { n: c.companies })),
      kpi('/admin/trash', 'trash', c.trash, t('ctl.k_trash'), t('ctl.k_trash_sub'))),

    h('div', { class: 'chart-grid' },
      h('section', { class: 'chart-card wide' }, h('header', h('h3', t('ctl.c_flow'))), countBars(months, [
        { name: t('ctl.requests'), cls: 's1', values: months.map(m => r.series.requests[m]) }, { name: t('ctl.tickets'), cls: 's6', values: months.map(m => r.series.tickets[m]) }])),
      h('section', { class: 'chart-card' }, h('header', h('h3', t('ctl.c_devices'))), devRows.length ? hbars(devRows, { cls: 's1', format: num }) : h('p', { class: 'muted' }, t('chart.none'))),
      h('section', { class: 'chart-card' }, h('header', h('h3', t('ctl.c_company'))), coRows.length ? hbars(coRows, { cls: 's3', format: num }) : h('p', { class: 'muted' }, t('chart.none'))),
      h('section', { class: 'chart-card' }, h('header', h('h3', t('ctl.c_roles'))), roleRows.length ? hbars(roleRows, { cls: 's5', format: num }) : null),
      h('section', { class: 'chart-card' }, h('header', h('h3', t('ctl.c_status'))),
        hbars(['in_review', 'approved', 'rejected', 'cancelled'].map(k => ({ name: t('status.' + k), value: c.requests[k] || 0 })), { cls: 's2', format: num }))),

    h('section', { class: 'quick' }, h('h2', t('ctl.quick')), h('div', { class: 'quick-grid' }, quick.map(([to, ic, key]) =>
      h('a', { class: 'quick-link', href: '#' + to }, icon(ICONS[ic] || ICONS.list), h('span', t(key)))))),

    h('div', { class: 'grid-2 ctl-bottom' },
      h('section', { class: 'chart-card' }, h('header', h('h3', t('ctl.recent')), h('a', { class: 'btn sm', href: '#/admin/audit' }, t('ctl.all_activity'))),
        r.recent.length ? h('ul', { class: 'recent' }, r.recent.map(x => h('li', {}, h('b', x.action), h('span', x.name || x.user_email || '—'),
          x.entity ? h('small', `${x.entity}${x.entity_id ? ' #' + x.entity_id : ''}`) : null, h('time', dateTime(x.at))))) : h('p', { class: 'muted' }, t('empty.audit'))),
      h('section', { class: 'chart-card' }, h('header', h('h3', t('ctl.system'))),
        h('dl', { class: 'kv' },
          h('dt', t('ctl.s_env')), h('dd', sys.env === 'local' ? t('ctl.s_local') : t('ctl.s_live')),
          h('dt', 'PHP'), h('dd', { class: 'plain' }, sys.php),
          h('dt', t('ctl.s_db')), h('dd', { class: 'plain' }, sys.db, sys.db_size ? ' · ' : '', sys.db_size ? size(sys.db_size) : null),
          h('dt', t('ctl.s_files')), h('dd', size(sys.uploads_size)),
          h('dt', t('ctl.s_mail')), h('dd', sys.mail.enabled ? t('ctl.s_mail_on', { x: sys.mail.transport }) : t('ctl.s_mail_off')),
          h('dt', t('ctl.s_cron')), h('dd', sys.cron_last ? dateTime(sys.cron_last.replace('T', ' ').slice(0, 19)) : t('ctl.s_cron_never')),
          h('dt', t('ctl.s_fileinfo')), h('dd', sys.fileinfo ? t('yes') : t('ctl.s_fileinfo_no')),
          h('dt', t('ctl.s_write')), h('dd', sys.writable ? t('yes') : t('no'))))));
}

// ---------------------------------------------------------------- settings
const SECTIONS = ['approvals', 'currencies', 'mail', 'categories', 'security'];

function settingsShell(section, st, body, { save, reset }) {
  const banner = h('div', { class: 'banner', hidden: true, role: 'alert' });
  const saveBtn = h('button', { class: 'btn primary', type: 'button' }, t('save'));
  saveBtn.addEventListener('click', async () => {
    banner.hidden = true; saveBtn.disabled = true;
    try { await save(); toast(t('saved')); }
    catch (e) {
      const code = Object.values(e.fields || {})[0] || e.code;
      banner.textContent = t('err.' + code) + (e.fields ? ' (' + Object.keys(e.fields).join(', ') + ')' : ''); banner.hidden = false; banner.focus?.();
    } finally { saveBtn.disabled = false; }
  });
  const resetBtn = h('button', { class: 'btn', type: 'button', onclick: () => modal({ title: t('set.reset_title'), danger: true, submitLabel: t('set.reset'),
    body: [h('p', t('set.reset_text'))], onSubmit: async () => { await api.post('settings/reset', { section }); toast(t('saved')); location.reload(); } }) }, t('set.reset'));
  return h('div', {}, h('div', { class: 'page-head' }, h('div', {}, h('h1', t('nav.set_' + section)), h('p', t('set.sub_' + section)))),
    h('nav', { class: 'subnav', 'aria-label': t('nav.g_system') }, SECTIONS.map(s => h('a', { href: '#/admin/settings/' + s, 'aria-current': s === section ? 'page' : null }, t('nav.set_' + s)))),
    banner, body, h('div', { class: 'actions mt' }, saveBtn, resetBtn));
}

const checkbox = (name, label, on, help) => h('label', { class: 'check big' }, h('input', { type: 'checkbox', name, checked: !!on }), h('span', label, help ? h('small', help) : null));

async function approvalsSection() {
  const st = await api.get('settings'), a = st.approvals;
  const rows = [['default', t('set.default_chain')], ...st.categories.request.map(c => [c.key, t('cat.' + c.key)])];
  const roleOpts = (v) => [h('option', { value: '' }, '—'), ...a.roles.map(r => h('option', { value: r, selected: r === v }, t('step.' + r)))];
  const sels = {};
  const table = h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('set.category')), [1, 2, 3].map(i => h('th', t('set.step_n', { n: i }))))),
    h('tbody', rows.map(([key, label]) => {
      const chain = a.chains[key] || a.chains.default;
      sels[key] = [0, 1, 2].map(i => h('select', { 'aria-label': `${label} ${i + 1}` }, roleOpts(chain[i] || '')));
      return h('tr', {}, h('td', h('b', label), key !== 'default' && !a.custom.includes(key) ? h('small', t('set.same_as_default')) : null), sels[key].map(s => h('td', s)));
    }))));
  const ov = checkbox('admin_override', t('set.admin_override'), a.admin_override, t('set.admin_override_help'));
  const who = h('div', { class: 'chart-card' }, h('h3', t('set.approvers')), h('dl', { class: 'kv' }, a.roles.flatMap(r => [h('dt', t('step.' + r)), h('dd', { class: 'plain' }, (a.approvers[r] || []).join(', ') || '—')])));
  return settingsShell('approvals', st, h('div', {}, h('p', { class: 'help' }, t('set.chain_help')), table, h('div', { class: 'card mt' }, ov), who), {
    save: async () => {
      const chains = {}; for (const k of Object.keys(sels)) chains[k] = sels[k].map(s => s.value).filter(Boolean);
      await api.post('settings/save', { section: 'approvals', chains, admin_override: ov.querySelector('input').checked });
    },
  });
}

async function currenciesSection() {
  const st = await api.get('settings'), cu = st.currencies;
  const rows = [];
  const body = h('tbody');
  const addRow = (code = '', rate = '') => {
    const c = input('code', { value: code, max: 3, ph: 'USD' }), r = input('rate', { value: code === 'SAR' ? '1' : rate, type: 'number', step: '0.0001', min: 0, ph: '3.75' });
    if (code === 'SAR') { c.readOnly = true; r.readOnly = true; }
    const tr = h('tr', {}, h('td', c), h('td', r), h('td', code === 'SAR' ? h('small', t('set.base')) : h('button', { class: 'btn sm', type: 'button', onclick: () => { tr.remove(); rows.splice(rows.findIndex(x => x.tr === tr), 1); } }, t('del.remove'))));
    rows.push({ tr, c, r }); body.append(tr);
  };
  cu.list.forEach(c => addRow(c, cu.rates[c]));
  return settingsShell('currencies', st, h('div', {}, h('p', { class: 'help' }, t('set.fx_help')),
    h('div', { class: 'table-wrap narrow' }, h('table', {}, h('thead', h('tr', h('th', t('set.code')), h('th', t('set.rate')), h('th', ''))), body)),
    h('div', { class: 'actions mt' }, h('button', { class: 'btn', type: 'button', onclick: () => addRow() }, t('set.add_currency')))), {
    save: async () => { await api.post('settings/save', { section: 'currencies', currencies: rows.map(x => ({ code: x.c.value.trim().toUpperCase(), rate: x.r.value })) }); },
  });
}

async function mailSection() {
  const st = await api.get('settings'), m = st.mail;
  const from = input('from', { type: 'email', value: m.from, max: 190 }), fromName = input('from_name', { value: m.from_name, max: 80 });
  const en = checkbox('enabled', t('set.mail_on'), m.enabled, t('set.mail_on_help')), d3 = checkbox('d3', t('set.rem_3d'), m.reminders.d3), d1 = checkbox('d1', t('set.rem_1d'), m.reminders.d1);
  const rw = checkbox('weekly', t('set.rep_weekly'), m.reports.weekly), rm = checkbox('monthly', t('set.rep_monthly'), m.reports.monthly), rd = checkbox('devices', t('set.rep_devices'), m.reports.devices);
  const on = (el) => el.querySelector('input').checked;
  return settingsShell('mail', st, h('div', {},
    h('div', { class: 'card' }, h('h2', t('set.mail_sender')), h('div', { class: 'form' }, en,
      h('div', { class: 'grid-2' }, field('from', t('set.mail_from'), from), field('from_name', t('set.mail_from_name'), fromName)),
      h('dl', { class: 'kv' }, h('dt', t('set.mail_transport')), h('dd', { class: 'plain' }, m.transport + (m.smtp_host ? ' · ' + m.smtp_host : ''))),
      h('p', { class: 'help' }, t('set.mail_secret_note')))),
    h('div', { class: 'card mt' }, h('h2', t('set.reminders')), h('div', { class: 'form' }, d3, d1)),
    h('div', { class: 'card mt' }, h('h2', t('set.reports')), h('div', { class: 'form' }, rw, rm, rd, h('p', { class: 'help' }, t('set.cron_note'))))), {
    save: async () => { await api.post('settings/save', { section: 'mail', enabled: on(en), from: from.value.trim(), from_name: fromName.value.trim(),
      reminders: { d3: on(d3), d1: on(d1) }, reports: { weekly: on(rw), monthly: on(rm), devices: on(rd) } }); },
  });
}

async function securitySection() {
  const st = await api.get('settings'), sec = st.security;
  const on = checkbox('pin_required', t('set.pin_on'), sec.pin_required, t('set.pin_on_help'));
  return settingsShell('security', st, h('div', {},
    h('div', { class: 'card' }, h('h2', t('set.pin_card')), h('div', { class: 'form' }, on,
      sec.people_without_pin ? h('p', { class: 'help' }, t('set.pin_missing', { n: sec.people_without_pin })) : null,
      h('p', { class: 'help' }, t('set.pin_where'))))), {
    save: async () => { await api.post('settings/save', { section: 'security', pin_required: on.querySelector('input').checked }); },
  });
}

async function categoriesSection() {
  const st = await api.get('settings');
  const lists = { request: [], ticket: [] };
  const ns = { request: 'cat', ticket: 'tcat' };
  const card = (which) => {
    const body = h('tbody');
    const add = (c = {}, fresh = true) => {
      const key = input('key', { value: c.key || '', max: 28, ph: 'furniture' }); if (!fresh) key.readOnly = true;
      const en = input('en', { value: c.en || '', max: 60, ph: c.key ? t(ns[which] + '.' + c.key) : '' }), ar = input('ar', { value: c.ar || '', max: 60 });
      const tr = h('tr', {}, h('td', key), h('td', en), h('td', ar), h('td', c.key === 'other' ? h('small', t('set.cat_other')) :
        h('button', { class: 'btn sm', type: 'button', onclick: () => { tr.remove(); lists[which].splice(lists[which].findIndex(x => x.tr === tr), 1); } }, t('del.remove'))));
      lists[which].push({ tr, key, en, ar }); body.append(tr);
    };
    st.categories[which].forEach(c => add(c, false));
    return h('section', { class: 'chart-card' }, h('header', h('h3', t('set.cat_' + which)), h('button', { class: 'btn sm', type: 'button', onclick: () => add() }, t('set.cat_add'))),
      h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('set.cat_key')), h('th', 'English'), h('th', 'العربية'), h('th', ''))), body)));
  };
  return settingsShell('categories', st, h('div', {}, h('p', { class: 'help' }, t('set.cat_help')), h('div', { class: 'stack' }, card('request'), card('ticket'))), {
    save: async () => {
      const pick = (l) => l.map(x => ({ key: x.key.value.trim(), en: x.en.value.trim(), ar: x.ar.value.trim() }));
      await api.post('settings/save', { section: 'categories', request: pick(lists.request), ticket: pick(lists.ticket) });
      setTimeout(() => location.reload(), 400);   // so every list and label uses the new names
    },
  });
}

export async function settingsView({ args }) {
  const s = SECTIONS.includes(args[0]) ? args[0] : 'approvals';
  return { approvals: approvalsSection, currencies: currenciesSection, mail: mailSection, categories: categoriesSection, security: securitySection }[s]();
}

// ---------------------------------------------------------------- trash
export async function trashView({ me, refresh, updateBadges }) {
  const { items } = await api.get('trash');
  const kinds = [...new Set(items.map(i => i.kind))];
  const filter = select('kind', kinds.map(k => [k, t('trash.kind_' + k)]), '', { blank: t('trash.all_kinds') });
  const list = h('div', {});
  const done = async (msg) => { toast(msg); await updateBadges(); refresh(); };
  const restore = async (x) => { try { await api.post('trash/restore', { id: x.id }); await done(t('trash.restored')); } catch (e) { toast(t('err.' + (e.code || 'server')), true); } };
  const confirmOnce = (data) => { if (!data.sure) throw { fields: { sure: 'required' }, code: 'validation' }; };
  const sure = () => field('sure', '', h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'sure' }), t('trash.sure')));
  const purge = (x) => modal({ title: t('trash.purge_title'), danger: true, submitLabel: t('trash.purge'),
    body: [h('p', t('trash.purge_text', { name: x.label })), sure()],
    onSubmit: async (data) => { confirmOnce(data); await api.post('trash/purge', { id: x.id }); await done(t('trash.purged')); } });
  const empty = () => modal({ title: t('trash.empty_title'), danger: true, submitLabel: t('trash.empty'),
    body: [h('p', t('trash.empty_text', { n: items.length })), sure()],
    onSubmit: async (data) => { confirmOnce(data); const r = await api.post('trash/empty', {}); await done(t('trash.emptied', { n: r.purged })); } });
  const draw = () => {
    const rows = items.filter(i => !filter.value || i.kind === filter.value);
    clear(list).append(rows.length ? h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('trash.item')), h('th', t('trash.type')), h('th', t('trash.when')), h('th', t('trash.by')), h('th', ''))),
      h('tbody', rows.map(x => h('tr', {}, h('td', h('b', x.label), x.detail ? h('small', x.detail) : null), h('td', h('span', { class: 'chip' }, t('trash.kind_' + x.kind))), h('td', { class: 'nowrap' }, dateTime(x.deleted_at)), h('td', x.deleted_by_name || '—'),
        h('td', { class: 'row-actions' }, h('button', { class: 'btn sm primary', type: 'button', onclick: () => restore(x) }, t('trash.restore')), h('button', { class: 'btn sm danger-o', type: 'button', onclick: () => purge(x) }, t('trash.purge')))))))) : emptyState(t('trash.empty_state'), t('trash.empty_state_d')));
  };
  filter.addEventListener('change', draw); draw();
  return h('div', {}, h('div', { class: 'page-head' }, h('div', {}, h('h1', t('nav.trash')), h('p', t('trash.sub'))),
    items.length ? h('div', { class: 'actions' }, h('button', { class: 'btn danger-o', type: 'button', onclick: empty }, t('trash.empty'))) : null),
    kinds.length > 1 ? h('div', { class: 'toolbar' }, filter) : null, list);
}
