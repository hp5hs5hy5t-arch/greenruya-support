import { api, ApiErr } from '../api.js';
import { logo, setLogos, slug } from '../logos.js';
import { h, badge, dateOnly, money, emptyState, debounce, loader, clear, modal, field, input, textarea, select, toast, prepareFile } from '../ui.js';
import { t } from '../i18n.js';
import { deleteButton } from './control.js';

const DEVTYPES = ['laptop', 'desktop', 'mobile', 'tablet', 'monitor', 'peripheral', 'other'];
const DEVSTATUS = ['ordered', 'assigned', 'in_stock', 'repair', 'retired'];
const CYCLES = ['one_time', 'monthly', 'quarterly', 'annual'];
const SUBSTATUS = ['active', 'paused', 'cancelled'];

function listPage({ title, sub, actions, filters, load }) {
  const list = h('div', {});
  const run = async () => { clear(list).append(loader()); clear(list).append(await load(run)); };
  const wrap = h('div', {}, h('div', { class: 'page-head' }, h('div', {}, h('h1', title), h('p', sub)), actions ? h('div', { class: 'actions' }, actions(run)) : null),
    h('div', { class: 'toolbar' }, filters(run)), list);
  return { wrap, run };
}
const searchBox = (run) => { const s = h('input', { type: 'search', placeholder: t('search'), 'aria-label': t('search') }); s.addEventListener('input', debounce(run)); return s; };

// ---------------------------------------------------------------- device photos
const PHOTO_KINDS = ['device', 'box', 'accessory'];
function photosDialog(d, canManage, onClose) {
  const box = h('div', { class: 'photos' });
  const load = async () => {
    clear(box).append(loader());
    const { items } = await api.get('files', { kind: 'device', ref_id: d.id });
    clear(box).append(...PHOTO_KINDS.map(kind => {
      const mine = items.filter(f => f.label === kind);
      const pick = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', multiple: true, hidden: true, 'aria-label': t('photo.add_' + kind),
        onchange: async () => {
          const files = [...pick.files]; pick.value = '';
          try {
            for (const f of files) await api.upload({ kind: 'device', ref_id: d.id, label: kind }, await prepareFile(f));
            toast(t('saved')); await load();
          } catch (e) { toast(t('err.' + (e.fields?.file || e.code)), true); }
        } });
      return h('section', { class: 'photo-sec' },
        h('header', h('h3', t('photo.' + kind)), canManage ? h('button', { class: 'btn sm', type: 'button', onclick: () => pick.click() }, t('photo.add_' + kind)) : null, pick),
        mine.length ? h('div', { class: 'photo-grid' }, mine.map(f => h('figure', {},
          h('a', { href: `api.php?r=file&id=${f.id}`, target: '_blank', rel: 'noopener' }, h('img', { src: `api.php?r=file&id=${f.id}`, alt: f.orig_name, loading: 'lazy' })),
          canManage ? h('button', { class: 'btn sm', type: 'button', onclick: async () => { await api.post('file/delete', { id: f.id }); load(); } }, t('photo.remove')) : null)))
          : h('p', { class: 'muted' }, t('photo.none')));
    }));
  };
  const dlg = modal({ title: `${t('photo.title')}: ${d.make_model}`, submitLabel: t('close'), onSubmit: async () => {}, body: [box] });
  dlg.addEventListener('close', onClose);
  load();
}

// ---------------------------------------------------------------- devices
export async function devicesView({ me }) {
  const q = searchBox(() => page.run());
  const st = select('status', DEVSTATUS.map(s => [s, t('devstatus.' + s)]), '', { blank: t('filter.all_status') });
  const ty = select('type', DEVTYPES.map(s => [s, t('devtype.' + s)]), '', { blank: t('filter.all_types') });
  let users = [];
  const manage = me.perms['devices.manage'];
  const form = (d, run) => {
    d = d || {};
    const body = [
      h('div', { class: 'grid-2' }, field('type', t('f.type'), select('type', DEVTYPES.map(s => [s, t('devtype.' + s)]), d.type || 'laptop')), field('status', t('col.status'), select('status', DEVSTATUS.map(s => [s, t('devstatus.' + s)]), d.status || 'assigned'))),
      field('make_model', t('f.make_model'), input('make_model', { value: d.make_model, max: 160 })),
      field('user_id', t('f.assigned_to'), select('user_id', users.map(u => [u.id, `${u.name} (${u.email})`]), d.user_id, { blank: t('unassigned') })),
      h('div', { class: 'grid-2' }, field('serial', t('f.serial'), input('serial', { value: d.serial, max: 120 }), { optional: true }), field('asset_tag', t('f.asset_tag'), input('asset_tag', { value: d.asset_tag, max: 60 }), { optional: true })),
      h('div', { class: 'grid-3' }, field('os', t('f.os'), input('os', { value: d.os, max: 80 }), { optional: true }), field('purchase_date', t('f.purchase_date'), input('purchase_date', { type: 'date', value: d.purchase_date }), { optional: true }), field('warranty_end', t('f.warranty_end'), input('warranty_end', { type: 'date', value: d.warranty_end }), { optional: true })),
      field('accessories', t('f.accessories'), textarea('accessories', { value: d.accessories, max: 1000, ph: t('ph.accessories') }), { optional: true }),
      field('notes', t('f.notes'), textarea('notes', { value: d.notes, max: 2000 }), { optional: true }),
    ];
    modal({ title: d.id ? t('devices.edit') : t('devices.add'), body, onSubmit: async (data) => { await api.post('device/save', { ...data, id: d.id }); toast(t('saved')); run(); } });
  };
  const page = listPage({
    title: t('nav.devices'), sub: t('devices.sub'),
    actions: manage ? (run) => h('button', { class: 'btn primary', type: 'button', onclick: () => form(null, run) }, t('devices.add')) : null,
    filters: () => [q, ty, st],
    load: async (run) => {
      const r = await api.get('devices', { q: q.value, status: st.value, type: ty.value });
      users = r.users;
      if (!r.items.length) return emptyState(t('empty.devices'));
      return h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('f.make_model')), h('th', t('f.assigned_to')), h('th', t('col.status')), h('th', t('f.serial')), h('th', t('f.warranty_end')), h('th', ''))),
        h('tbody', r.items.map(d => h('tr', {},
          h('td', h('b', d.make_model), h('small', `${t('devtype.' + d.type)}${d.asset_tag ? ' · ' + d.asset_tag : ''}`)),
          h('td', d.user_id ? h('a', { href: '#/employee/' + d.user_id }, d.user_name) : '—'), h('td', badge('devstatus', d.status)),
          h('td', { class: 'mono' }, d.serial || '—'), h('td', dateOnly(d.warranty_end)),
          h('td', { class: 'nowrap' }, h('button', { class: 'btn sm', type: 'button', onclick: () => photosDialog(d, manage, run) }, `${t('photo.title')} (${d.photo_count})`), ' ',
            manage ? h('button', { class: 'btn sm', type: 'button', onclick: () => form(d, run) }, t('edit')) : null, ' ',
            deleteButton(me, { kind: 'device', id: d.id, name: d.make_model, after: run })))))));
    },
  });
  await page.run();
  return page.wrap;
}

// ---------------------------------------------------------------- subscriptions
function userChecklist(users, selected) {
  const set = new Set((selected || []).map(Number));
  const filter = h('input', { type: 'search', placeholder: t('search'), 'aria-label': t('search') });
  const count = h('small', '');
  const rows = users.map(u => ({ u, el: h('label', { class: 'check' }, h('input', { type: 'checkbox', value: u.id, checked: set.has(Number(u.id)) }), `${u.name} (${u.email})`) }));
  const upd = () => { count.textContent = t('subs.assigned_n', { n: rows.filter(r => r.el.querySelector('input').checked).length }); };
  filter.addEventListener('input', () => { const q = filter.value.toLowerCase(); rows.forEach(r => { r.el.hidden = q && !(r.u.name + r.u.email).toLowerCase().includes(q); }); });
  const node = h('div', { class: 'checklist' }, filter, h('div', { class: 'checklist-box', onchange: upd }, rows.map(r => r.el)), count);
  upd();
  return { node, ids: () => rows.filter(r => r.el.querySelector('input').checked).map(r => Number(r.u.id)) };
}

/** Which companies use a subscription. Two or more: the cost is split equally. */
function companyChecklist(names, selected, all) {
  const set = new Set(selected && selected.length ? selected : ['General']);
  const note = h('small', { class: 'muted' });
  const rows = names.map(n => { const c = (all || []).find(x => x.name === n); return ({ n, el: h('label', { class: 'check co' }, h('input', { type: 'checkbox', value: n, checked: set.has(n) }),
    c && c.logo ? h('img', { class: 'logo sm', src: c.logo, alt: '', height: 22 }) : null, n) }); });
  const picked = () => rows.filter(r => r.el.querySelector('input').checked).map(r => r.n);
  const upd = () => { const k = picked().length; note.textContent = k > 1 ? t('subs.split_n', { n: k }) : ''; };
  const node = h('div', { class: 'co-list', onchange: upd }, rows.map(r => r.el), note);
  upd();
  return { node, values: picked };
}

export async function subscriptionsView({ me }) {
  const q = searchBox(() => page.run());
  const st = select('status', SUBSTATUS.map(s => [s, t('substatus.' + s)]), '', { blank: t('filter.all_status') });
  const manage = me.perms['subs.manage'];
  let ctx = { users: [], payment_methods: [], assigned: {}, methods: [], can_method: false };
  const changeMethod = (s, run) => modal({
    title: t('fin.change_method'), submitLabel: t('save'),
    body: [h('p', h('b', s.name)), field('payment_method_id', t('f.payment_method'), select('payment_method_id', ctx.methods.map(m => [m.id, m.label]), s.payment_method_id, { blank: t('choose') })), h('p', { class: 'muted' }, t('fin.method_note'))],
    onSubmit: async (data) => { await api.post('subscription/method', { id: s.id, ...data }); toast(t('saved')); run(); } });
  const form = (s, run) => {
    s = s || {};
    const list = userChecklist(ctx.users, ctx.assigned[s.id]);
    const cos = companyChecklist(ctx.companies || [], s.companies || (s.company ? [s.company] : []), me.companies);
    const logoFile = h('input', { type: 'file', name: 'logo', accept: 'image/png,image/jpeg,image/webp' });
    const cost = input('cost', { type: 'number', min: 0, step: '0.01', value: s.cost ?? '' });
    const seats = input('seats', { type: 'number', min: 1, step: '1', value: s.seats ?? '' });
    const unit = input('unit_price', { type: 'number', min: 0, step: '0.01', value: s.unit_price ?? '' });
    const calc = () => { if (seats.value && unit.value) { cost.value = (Number(seats.value) * Number(unit.value)).toFixed(2); cost.readOnly = true; } else cost.readOnly = false; };
    seats.addEventListener('input', calc); unit.addEventListener('input', calc); calc();
    const body = [
      field('companies', t('f.companies'), cos.node, { help: t('subs.companies_help') }),
      field('user_id', t('f.employee'), select('user_id', ctx.users.map(u => [u.id, `${u.name} (${u.email})`]), s.user_id, { blank: t('shared_account') }), { optional: true }),
      field('seat_email', t('f.seat_email'), input('seat_email', { value: s.seat_email, max: 190 }), { optional: true }),
      field('name', t('f.sub_name'), input('name', { value: s.name, max: 160 })),
      h('div', { class: 'grid-2' }, field('vendor', t('f.vendor'), input('vendor', { value: s.vendor, max: 160 }), { optional: true }), field('plan', t('f.plan'), input('plan', { value: s.plan, max: 120 }), { optional: true })),
      h('fieldset', { class: 'box' }, h('legend', t('subs.bulk')), h('p', { class: 'muted' }, t('subs.bulk_help')),
        h('div', { class: 'grid-2' }, field('seats', t('f.seats'), seats, { optional: true }), field('unit_price', t('f.unit_price'), unit, { optional: true })),
        field('assigned', t('subs.assigned'), list.node, { optional: true })),
      h('div', { class: 'grid-3' }, field('cost', t('f.cost_invoice'), cost, { optional: true }),
        field('currency', t('f.currency'), select('currency', me.config.currencies.map(c => [c, c]), s.currency || me.config.currencies[0])),
        field('billing_cycle', t('f.billing_cycle'), select('billing_cycle', CYCLES.map(c => [c, t('cycle.' + c)]), s.billing_cycle || 'monthly'))),
      field('payment_method_id', t('f.payment_method'), select('payment_method_id', ctx.payment_methods.map(m => [m.id, m.label]), s.payment_method_id, { blank: t('none') }), { optional: true, help: t('subs.method_help') }),
      h('div', { class: 'grid-3' }, field('start_date', t('f.start'), input('start_date', { type: 'date', value: s.start_date }), { optional: true }), field('renewal_date', t('f.renewal'), input('renewal_date', { type: 'date', value: s.renewal_date }), { optional: true }),
        field('status', t('col.status'), select('status', SUBSTATUS.map(x => [x, t('substatus.' + x)]), s.status || 'active'))),
      h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'auto_renew', checked: s.id ? !!Number(s.auto_renew) : true }), t('f.auto_renew')),
      field('logo', t('f.logo'), logoFile, { optional: true, help: t('f.logo_help') }),
      field('notes', t('f.notes'), textarea('notes', { value: s.notes, max: 2000 }), { optional: true }),
    ];
    modal({ title: s.id ? t('subs.edit') : t('subs.add'), body, onSubmit: async (data) => {
      const { logo: _l, ...rest } = data;
      await api.post('subscription/save', { ...rest, id: s.id, assigned: list.ids(), companies: cos.values() });
      if (logoFile.files[0]) {
        await api.upload({ kind: 'logo', label: slug(data.vendor || data.name) }, await prepareFile(logoFile.files[0], 256));
        setLogos((await api.get('logos')).logos);
      }
      toast(t('saved')); run();
    } });
  };
  const page = listPage({
    title: t('nav.subscriptions'), sub: t('subs.sub'),
    actions: manage ? (run) => h('button', { class: 'btn primary', type: 'button', onclick: () => form(null, run) }, t('subs.add')) : null,
    filters: () => [q, st],
    load: async (run) => {
      const r = await api.get('subscriptions', { q: q.value, status: st.value });
      ctx = r; setLogos(r.logos);
      if (!r.items.length) return emptyState(t('empty.subs'));
      const acts = manage || r.can_method;
      return h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('f.sub_name')), h('th', t('f.company')), h('th', t('f.employee')), h('th', { class: 'num' }, t('f.cost')), h('th', t('f.payment_method')), h('th', t('f.renewal')), h('th', t('col.status')), acts ? h('th', '') : null)),
        h('tbody', r.items.map(s => h('tr', {},
          h('td', h('div', { class: 'with-logo' }, logo(s.vendor, s.name), h('div', h('b', s.name), h('small', `${s.vendor || ''}${s.plan ? ' · ' + s.plan : ''}`)))),
          h('td', h('div', { class: 'co-chips' }, (s.companies || [s.company]).filter(Boolean).map(n => { const c = (me.companies || []).find(x => x.name === n); return h('span', { class: 'chip' }, c && c.logo ? h('img', { class: 'logo xs', src: c.logo, alt: '', height: 16 }) : null, n); })), (s.companies || []).length > 1 ? h('small', t('subs.split_short')) : null),
          h('td', s.seats ? h('span', t('subs.licences', { n: (r.assigned[s.id] || []).length, seats: s.seats })) : s.user_id ? h('a', { href: '#/employee/' + s.user_id }, s.user_name) : h('span', { class: 'muted' }, s.seat_email || t('shared_account'))),
          h('td', { class: 'num' }, money(s.cost, s.currency), h('small', t('cycle.' + s.billing_cycle)), s.seats ? h('small', t('fin.seats_line', { n: s.seats, price: money(s.unit_price, s.currency) })) : null),
          h('td', s.payment_label || '—'), h('td', dateOnly(s.renewal_date)), h('td', badge('substatus', s.status)),
          acts ? h('td', { class: 'nowrap' }, manage ? h('button', { class: 'btn sm', type: 'button', onclick: () => form(s, run) }, t('edit')) : null,
            !manage && r.can_method ? h('button', { class: 'btn sm', type: 'button', onclick: () => changeMethod(s, run) }, t('fin.change')) : null,
            ' ', deleteButton(me, { kind: 'subscription', id: s.id, name: s.name, after: run })) : null)))));
    },
  });
  await page.run();
  return page.wrap;
}

// ---------------------------------------------------------------- payment methods
export async function paymentsView({ me }) {
  let canManage = false;
  const form = (m, run) => {
    m = m || {};
    modal({ title: m.id ? t('pay.edit') : t('pay.add'),
      body: [field('label', t('f.label'), input('label', { value: m.label, max: 120, ph: t('ph.pay_label') })),
        field('kind', t('f.pm_kind'), select('kind', ['card', 'bank', 'invoice', 'other'].map(k => [k, t('pmkind.' + k)]), m.kind || 'card')),
        field('details', t('f.pm_details'), input('details', { value: m.details, max: 190, ph: t('ph.pay_details') }), { optional: true, help: t('help.pay_details') }),
        h('label', { class: 'check' }, h('input', { type: 'checkbox', name: 'active', checked: m.id ? !!Number(m.active) : true }), t('f.active'))],
      onSubmit: async (data) => { await api.post('payment_method/save', { ...data, id: m.id }); toast(t('saved')); run(); } });
  };
  const page = listPage({
    title: t('nav.payments'), sub: t('pay.sub'),
    actions: (run) => h('button', { class: 'btn primary', type: 'button', hidden: !canManage, id: 'pm-add', onclick: () => form(null, run) }, t('pay.add')),
    filters: () => [],
    load: async (run) => {
      const r = await api.get('payment_methods');
      canManage = r.can_manage;
      const add = document.getElementById('pm-add'); if (add) add.hidden = !canManage;
      if (!r.items.length) return emptyState(t('empty.pay'), t('empty.pay_d'));
      return h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('f.label')), h('th', t('f.pm_kind')), h('th', t('f.pm_details')), h('th', t('col.status')), canManage ? h('th', '') : null)),
        h('tbody', r.items.map(m => h('tr', {}, h('td', h('b', m.label)), h('td', t('pmkind.' + m.kind)), h('td', m.details || '—'),
          h('td', badge('substatus', Number(m.active) ? 'active' : 'paused')),
          canManage ? h('td', { class: 'nowrap' }, h('button', { class: 'btn sm', type: 'button', onclick: () => form(m, run) }, t('edit')), ' ', deleteButton(me, { kind: 'payment_method', id: m.id, name: m.label, after: run })) : null)))));
    },
  });
  await page.run();
  return page.wrap;
}
