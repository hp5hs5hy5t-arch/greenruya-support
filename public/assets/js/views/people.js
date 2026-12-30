import { api } from '../api.js';
import { h, badge, dateOnly, dateTime, money, emptyState, debounce, loader, clear, modal, field, input, select, toast, prepareFile } from '../ui.js';
import { avatar } from '../logos.js';
import { t } from '../i18n.js';
import { userForm } from './admin.js';

const dl = (rows) => h('dl', { class: 'kv' }, rows.map(([k, v]) => [h('dt', k), h('dd', v || '—')]));

function section(title, items, render, emptyText) {
  return h('div', { class: 'card' }, h('h2', title), items.length ? h('ul', { class: 'mini' }, items.map(render)) : h('p', { class: 'help' }, emptyText));
}

function person(d, { self, perms, refresh, reloadMe, mine }) {
  const u = d.user;
  const edit = perms['users.manage'] ? h('button', { class: 'btn', type: 'button', onclick: () => editUser(u, refresh) }, t('edit')) : null;
  const cards = [];
  if (d.devices) cards.push(section(t('prof.devices'), d.devices, x => h('li', {}, h('span', h('b', x.make_model), h('small', `${t('devtype.' + x.type)}${x.serial ? ' · ' + x.serial : ''}${x.asset_tag ? ' · ' + x.asset_tag : ''}`),
    x.warranty_end ? h('small', `${t('f.warranty_end')}: ${dateOnly(x.warranty_end)}`) : null), badge('devstatus', x.status)), t('prof.no_devices')));
  if (d.subscriptions) cards.push(section(t('prof.subs'), d.subscriptions, x => h('li', {}, h('span', h('b', x.name), h('small', `${x.plan ? x.plan + ' · ' : ''}${t('cycle.' + x.billing_cycle)} · ${money(x.cost, x.currency)}`),
    h('small', `${t('f.renewal')}: ${dateOnly(x.renewal_date)}${x.payment_label ? ' · ' + x.payment_label : ''}`)), badge('substatus', x.status)), t('prof.no_subs')));
  if (d.requests) cards.push(section(t('prof.requests'), d.requests, x => h('li', {}, h('span', h('a', { href: '#/request/' + x.id }, x.title), h('small', `${x.ref} · ${dateTime(x.created_at)}`)), badge('status', x.status)), t('empty.requests')));
  if (d.tickets) cards.push(section(t('prof.tickets'), d.tickets, x => h('li', {}, h('span', h('a', { href: '#/ticket/' + x.id }, x.subject), h('small', `${x.ref} · ${dateTime(x.created_at)}`)), badge('tstatus', x.status)), t('empty.tickets')));
  return h('div', {},
    !self ? h('a', { class: 'back', href: '#/employees' }, '‹ ' + t('nav.people')) : null,
    h('div', { class: 'page-head' }, h('div', { class: 'profile-head' }, avatar(u, 'lg'),
      h('div', {}, h('h1', u.preferred_name || u.name), h('p', `${u.job_title || t('prof.no_title')}${u.department ? ' · ' + u.department : ''}`), u.preferred_name && u.preferred_name !== u.name ? h('small', { class: 'muted' }, u.name) : null)), edit),
    self ? selfCard(u, mine, { refresh, reloadMe }) : null,
    h('div', { class: 'card' }, h('h2', t('prof.it')), dl([
      [t('f.email'), u.email], [t('f.employee_no'), u.employee_no], [t('f.department'), u.department], [t('f.job_title'), u.job_title],
      [t('f.phone'), u.phone], [t('f.location'), u.location], [t('f.m365'), u.m365_license], [t('f.role'), t('role.' + u.role)], [t('prof.last_login'), dateTime(u.last_login)],
    ])), h('div', { class: 'cards-2 mt' }, cards));
}

/** What the person can change about themselves. Contact details apply at once; job details wait for Omar. */
function selfCard(u, mine, { refresh, reloadMe }) {
  const pick = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp', hidden: true });
  pick.addEventListener('change', async () => {
    if (!pick.files[0]) return;
    try { await api.upload({ kind: 'avatar' }, await prepareFile(pick.files[0], 400)); toast(t('saved')); await reloadMe(); refresh(); }
    catch (e) { toast(t('err.' + (e.code || 'server')), true); }
  });
  const contact = () => modal({ title: t('me.edit_contact'), body: [
    field('preferred_name', t('me.preferred'), input('preferred_name', { value: u.preferred_name, max: 80 }), { optional: true, help: t('me.preferred_help') }),
    field('phone', t('f.phone'), input('phone', { value: u.phone, max: 40, type: 'tel', inputmode: 'tel' }), { optional: true })],
    onSubmit: async (data) => { await api.post('profile/update', data); toast(t('saved')); await reloadMe(); refresh(); } });
  const FIELDS = ['job_title', 'department', 'location'];
  const request = () => modal({ title: t('me.request_change'), submitLabel: t('me.send_request'), body: [
    h('p', { class: 'muted' }, t('me.request_help')),
    field('field', t('pr.field'), select('field', FIELDS.map(f => [f, t('f.' + f)]), 'job_title')),
    field('value', t('pr.to'), input('value', { max: 120 }))],
    onSubmit: async (data) => { const r = await api.post('profile/request', data); toast(t(r.applied ? 'saved' : 'me.sent')); refresh(); } });
  return h('div', { class: 'card self-card' }, h('h2', t('me.title')), h('p', { class: 'help' }, t('me.sub')),
    h('div', { class: 'actions wrap' }, h('button', { class: 'btn', type: 'button', onclick: () => pick.click() }, t('me.photo')), pick,
      h('button', { class: 'btn', type: 'button', onclick: contact }, t('me.edit_contact')), h('button', { class: 'btn', type: 'button', onclick: request }, t('me.request_change'))),
    mine && mine.length ? h('ul', { class: 'mini mt' }, mine.map(c => h('li', {}, h('span', h('b', t('f.' + c.field)), h('small', `${c.old_value || '—'} → ${c.new_value}`)), badge('pstatus', c.status)))) : null);
}

function editUser(u, refresh) {
  const { body, read } = userForm(u, false);
  modal({ title: t('users.edit'), body, submitLabel: t('save'), onSubmit: async (data) => { await api.post('user/save', { id: u.id, ...data, active: !!Number(u.active) }); toast(t('saved')); refresh(); } });
}

export async function profileView({ me, refresh, reloadMe }) {
  const [d, ch] = await Promise.all([api.get('profile'), api.get('profile/changes')]);
  return person(d, { self: true, perms: { 'users.manage': false }, refresh, reloadMe, mine: ch.mine });
}

export async function employeeView({ args, me, refresh }) {
  const d = await api.get('employee', { id: args[0] });
  return person(d, { self: Number(args[0]) === me.user.id, perms: me.perms, refresh });
}

export async function employeesView({ me }) {
  const list = h('div', {});
  const search = h('input', { type: 'search', placeholder: t('search'), 'aria-label': t('search') });
  const showD = me.perms['devices.view'], showS = me.perms['subs.view'];
  const load = async () => {
    clear(list).append(loader());
    const { items } = await api.get('employees', { q: search.value });
    clear(list).append(items.length ? h('div', { class: 'table-wrap' }, h('table', {},
      h('thead', h('tr', h('th', t('col.name')), h('th', t('f.department')), h('th', t('f.role')), showD ? h('th', { class: 'num' }, t('prof.devices')) : null, showS ? h('th', { class: 'num' }, t('prof.subs')) : null)),
      h('tbody', items.map(x => h('tr', {},
        h('td', h('a', { class: 'row-link', href: '#/employee/' + x.id }, x.name), h('small', x.email)),
        h('td', x.department || '—', h('small', x.job_title || '')), h('td', t('role.' + x.role)),
        showD ? h('td', { class: 'num' }, x.device_count) : null, showS ? h('td', { class: 'num' }, x.sub_count) : null))))) : emptyState(t('empty.people')));
  };
  search.addEventListener('input', debounce(load));
  const v = h('div', {}, h('div', { class: 'page-head' }, h('div', {}, h('h1', t('nav.people')), h('p', t('people.sub')))), h('div', { class: 'toolbar' }, search), list);
  await load();
  return v;
}
