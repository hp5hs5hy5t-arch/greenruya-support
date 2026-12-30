import { api } from '../api.js';
import { prepareFile, h, badge, dateTime, emptyState, debounce, loader, clear, modal, field, input, select, textarea, toast } from '../ui.js';
import { t, getLang } from '../i18n.js';
import { deleteButton } from './control.js';

const ROLES = ['employee', 'assets', 'finance', 'gm', 'admin'];

/** Shared by Admin > Users and the profile "Edit" button. */
export function userForm(u) {
  const body = [
    field('name', t('f.name'), input('name', { value: u.name, max: 160 })),
    field('role', t('f.role'), select('role', ROLES.map(r => [r, t('role.' + r)]), u.role), { help: u.role_locked ? t('users.locked') : null }),
    field('company', t('f.company'), select('company', (u.companies || []).map(c => [c, c]), u.company, { blank: t('none') }), { optional: true }),
    h('div', { class: 'grid-2' }, field('department', t('f.department'), input('department', { value: u.department, max: 120 }), { optional: true }), field('job_title', t('f.job_title'), input('job_title', { value: u.job_title, max: 120 }), { optional: true })),
    h('div', { class: 'grid-2' }, field('employee_no', t('f.employee_no'), input('employee_no', { value: u.employee_no, max: 40 }), { optional: true }), field('phone', t('f.phone'), input('phone', { value: u.phone, max: 40 }), { optional: true })),
    h('div', { class: 'grid-2' }, field('location', t('f.location'), input('location', { value: u.location, max: 120 }), { optional: true }), field('m365_license', t('f.m365'), input('m365_license', { value: u.m365_license, max: 120 }), { optional: true })),
  ];
  return { body };
}
export const saveUserLabel = () => t('save');

export async function usersView({ me, refresh }) {
  const { items } = await api.get('users');
  const companies = me.config.companies;
  const add = () => modal({ title: t('users.add'), submitLabel: t('users.add'),
    body: [field('name', t('f.name'), input('name', { max: 160 })), field('email', t('f.email'), input('email', { type: 'email', max: 190 })),
      h('div', { class: 'grid-2' }, field('company', t('f.company'), select('company', companies.map(c => [c, c]), companies[0])), field('role', t('f.role'), select('role', ROLES.map(r => [r, t('role.' + r)]), 'employee')))],
    onSubmit: async (data) => { await api.post('user/create', data); toast(t('saved')); refresh(); } });
  const edit = (u) => {
    const { body } = userForm({ ...u, companies });
    body.push(h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'active', checked: !!Number(u.active) }), t('f.active')));
    modal({ title: t('users.edit'), body, onSubmit: async (data) => { await api.post('user/save', { id: u.id, ...data }); toast(t('saved')); refresh(); } });
  };
  const pin = (u) => {
    const body = [h('p', { class: 'help' }, t('pin.help')),
      field('pin', t('pin.new'), input('pin', { type: 'password', max: 4, inputmode: 'numeric' })),
      field('pin2', t('pin.repeat'), input('pin2', { type: 'password', max: 4, inputmode: 'numeric' }))];
    if (u.pin_state === 'locked') body.unshift(h('p', { class: 'banner' }, t('pin.state_locked')));
    const dlg = modal({ title: t('pin.title', { name: u.name }), body, submitLabel: t('save'),
      onSubmit: async (data) => { await api.post('user/pin', { id: u.id, pin: data.pin, pin2: data.pin2 }); toast(t('pin.saved')); refresh(); } });
    if (u.pin_state !== 'none' && Number(u.id) !== Number(me.user.id)) {
      dlg.querySelector('.dlg-f').prepend(h('button', { class: 'btn danger-o', type: 'button', onclick: () => modal({ title: t('pin.remove'), danger: true, submitLabel: t('pin.remove'),
        body: [h('p', t('pin.remove_text', { name: u.name }))], onSubmit: async () => { await api.post('user/pin/clear', { id: u.id }); dlg.close(); toast(t('pin.removed')); refresh(); } }) }, t('pin.remove')));
    }
  };
  return h('div', {}, h('div', { class: 'page-head' }, h('div', {}, h('h1', t('nav.users')), h('p', t('users.sub'))), h('div', { class: 'actions' }, h('button', { class: 'btn primary', type: 'button', onclick: add }, t('users.add')))),
    h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('col.name')), h('th', t('f.role')), h('th', t('f.company')), h('th', t('f.department')), h('th', t('prof.last_login')), h('th', t('col.status')), h('th', t('pin.col')), h('th', ''))),
      h('tbody', items.map(u => h('tr', {}, h('td', h('a', { class: 'row-link', href: '#/employee/' + u.id }, u.name), h('small', u.email)),
        h('td', t('role.' + u.role)), h('td', u.company || '—'), h('td', u.department || '—'), h('td', dateTime(u.last_login)),
        h('td', badge('substatus', Number(u.active) ? 'active' : 'paused')), h('td', badge('pin', u.pin_state || 'none')),
        h('td', { class: 'nowrap' }, h('button', { class: 'btn sm', type: 'button', onclick: () => edit(u) }, t('edit')), ' ', h('button', { class: 'btn sm', type: 'button', onclick: () => pin(u) }, t('pin.btn')), ' ', deleteButton(me, { kind: 'user', id: u.id, name: u.name, after: refresh }))))))));
}

/** Short device name from a user agent string. */
function device(ua) {
  if (!ua) return '';
  const os = /Windows/.test(ua) ? 'Windows' : /iPhone|iPad/.test(ua) ? 'iOS' : /Android/.test(ua) ? 'Android' : /Mac OS/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : '';
  const br = /Edg\//.test(ua) ? 'Edge' : /Chrome\//.test(ua) ? 'Chrome' : /Firefox\//.test(ua) ? 'Firefox' : /Safari\//.test(ua) ? 'Safari' : '';
  return [br, os].filter(Boolean).join(' · ');
}

export async function auditView() {
  const list = h('div', {}), top = h('div', {});
  const q = h('input', { type: 'search', placeholder: t('search'), 'aria-label': t('search') });
  const ev = select('event', ['signin', 'views', 'payments', 'requests', 'changes'].map(a => [a, t('act.ev_' + a)]), '', { blank: t('act.all_events') });
  const usr = select('user', [], '', { blank: t('act.all_users') });
  const exp = h('a', { class: 'btn', href: '#', download: '' }, t('act.export'));
  let usersLoaded = false;
  const params = () => ({ q: q.value, event: ev.value, user: usr.value });
  const load = async () => {
    clear(list).append(loader());
    const r = await api.get('audit', params());
    if (!usersLoaded) { r.users.forEach(u => usr.append(h('option', { value: u.id }, u.name || u.email))); usersLoaded = true; }
    exp.href = 'api.php?r=audit/export&' + new URLSearchParams(Object.entries(params()).filter(([, v]) => v)).toString();
    const g = r.glance;
    clear(top).append(
      g && g.last_seen !== undefined ? h('div', { class: 'glance' },
        ...[['act.logins', g.logins], ['act.views', g.views], ['act.actions', g.actions]].map(([k, v]) => h('div', { class: 'stat' }, h('b', v), h('span', t(k)))),
        h('div', { class: 'stat' }, h('b', dateTime(g.last_seen)), h('span', t('act.last_seen')), h('small', [g.last_ip, device(g.last_device)].filter(Boolean).join(' · ')))) : null,
      h('p', { class: 'muted' }, t('act.total', { n: r.total }), ' ', r.counts.slice(0, 6).map(c => `${c.action} ${c.n}`).join(' · ')));
    clear(list).append(r.items.length ? h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('audit.when')), h('th', t('audit.who')), h('th', t('audit.action')), h('th', t('act.device')), h('th', t('audit.detail')))),
      h('tbody', r.items.map(a => h('tr', {}, h('td', { class: 'nowrap' }, dateTime(a.at)), h('td', a.user_email || '—'),
        h('td', h('b', a.action), h('small', a.entity ? `${a.entity}${a.entity_id ? ' #' + a.entity_id : ''}` : '')),
        h('td', a.ip || '—', h('small', device(a.user_agent))), h('td', { class: 'mono' }, a.detail || '')))))) : emptyState(t('empty.audit')));
  };
  q.addEventListener('input', debounce(load)); ev.addEventListener('change', load); usr.addEventListener('change', load);
  const v = h('div', {}, h('div', { class: 'page-head' }, h('div', {}, h('h1', t('nav.audit')), h('p', t('audit.sub')))), h('div', { class: 'toolbar' }, q, usr, ev, exp), top, list);
  await load();
  return v;
}

// ---- companies: name, email domains and logo -------------------------------------
export async function companiesView({ me, refresh, reloadMe }) {
  const { items } = await api.get('companies');
  const form = (c) => {
    c = c || {};
    const file = h('input', { type: 'file', name: 'logo', accept: 'image/png,image/jpeg,image/webp' });
    const preview = c.logo ? h('img', { class: 'co-preview', src: c.logo, alt: '', height: 56 }) : null;
    const name = input('name', { value: c.name, max: 80 });
    if (c.id) { name.disabled = true; name.dataset.fixed = '1'; }
    const body = [
      field('name', t('co.name'), name, { help: c.id ? t('co.name_fixed') : null }),
      field('name_ar', t('co.name_ar'), input('name_ar', { value: c.name_ar, max: 120 }), { optional: true }),
      field('domains', t('co.domains'), textarea('domains', { value: (c.domains || '').split(',').filter(Boolean).join('\n'), max: 400 }), { optional: true, help: t('co.domains_help') }),
      field('logo', t('co.logo'), h('div', {}, preview, file), { optional: true, help: t('co.logo_help') }),
      h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'active', checked: c.id ? !!Number(c.active) : true }), t('f.active')),
    ];
    modal({ title: c.id ? t('co.edit') : t('co.add'), body, onSubmit: async (data) => {
      const { logo: _l, name: n, ...rest } = data;
      const r = await api.post('company/save', { id: c.id, name: c.id ? c.name : n, ...rest });
      if (file.files[0]) await api.upload({ kind: 'company', ref_id: c.id || r.id }, await prepareFile(file.files[0], 400));
      toast(t('saved')); if (reloadMe) await reloadMe(); refresh();
    } });
  };
  return h('div', {}, h('div', { class: 'page-head' }, h('div', {}, h('h1', t('nav.companies')), h('p', t('co.sub'))), h('div', { class: 'actions' }, h('button', { class: 'btn primary', type: 'button', onclick: () => form() }, t('co.add')))),
    h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('co.name')), h('th', t('co.domains')), h('th', { class: 'num' }, t('co.people')), h('th', t('col.status')), h('th', ''))),
      h('tbody', items.map(c => h('tr', {}, h('td', h('div', { class: 'with-logo' }, c.logo ? h('img', { class: 'logo wide', src: c.logo, alt: '', height: 28 }) : h('span', { class: 'logo mono' }, c.name.charAt(0)), h('div', h('b', c.name), c.name_ar ? h('small', c.name_ar) : null))),
        h('td', (c.domains || '').split(',').filter(Boolean).map(d => h('code', { class: 'dom' }, '@' + d)), c.domains ? null : '—'), h('td', { class: 'num' }, c.users),
        h('td', badge('substatus', Number(c.active) ? 'active' : 'paused')), h('td', { class: 'nowrap' }, h('button', { class: 'btn sm', type: 'button', onclick: () => form(c) }, t('edit')), ' ', c.name === 'General' ? null : deleteButton(me, { kind: 'company', id: c.id, name: c.name, after: async () => { if (reloadMe) await reloadMe(); refresh(); } }))))))));
}

// ---- profile changes that wait for Omar --------------------------------------------
export async function profileRequestsView({ refresh, updateBadges }) {
  const { pending } = await api.get('profile/changes');
  const decide = async (c, approve) => { await api.post('profile/change/decide', { id: c.id, approve }); toast(t(approve ? 'pr.approved' : 'pr.declined')); await updateBadges(); refresh(); };
  return h('div', {}, h('div', { class: 'page-head' }, h('div', {}, h('h1', t('nav.profile_requests')), h('p', t('pr.sub')))),
    pending.length ? h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('col.name')), h('th', t('pr.field')), h('th', t('pr.from')), h('th', t('pr.to')), h('th', t('pr.date')), h('th', ''))),
      h('tbody', pending.map(c => h('tr', {}, h('td', c.name, h('small', [c.company, c.email].filter(Boolean).join(' · '))), h('td', t('f.' + c.field)), h('td', c.old_value || '—'), h('td', h('b', c.new_value)), h('td', dateTime(c.created_at)),
        h('td', { class: 'row-actions' }, h('button', { class: 'btn sm primary', type: 'button', onclick: () => decide(c, true) }, t('pr.approve')), h('button', { class: 'btn sm', type: 'button', onclick: () => decide(c, false) }, t('pr.decline')))))))) : emptyState(t('pr.none')));
}
