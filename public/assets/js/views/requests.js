import { api } from '../api.js';
import { h, icon, ICONS, field, input, textarea, select, segmented, readForm, clearErrors, showErrors, toast, busy, badge, prioBadge, dateOnly, dateTime, money, emptyState, loader, debounce, clear, modal } from '../ui.js';
import { t, getLang } from '../i18n.js';
import { deleteButton } from './control.js';

const CYCLES = ['monthly', 'quarterly', 'annual'];

// ---------------------------------------------------------------- new request
export async function newRequestView({ me, go, updateBadges }) {
  const kindSeg = segmented('kind', [['purchase', t('kind.purchase')], ['subscription', t('kind.subscription')]], 'purchase');
  const cycleField = field('billing_cycle', t('f.billing_cycle'), select('billing_cycle', CYCLES.map(c => [c, t('cycle.' + c)]), 'monthly'));
  const qtyField = field('quantity', t('f.quantity'), input('quantity', { type: 'number', value: '1', min: 1, max: 999, inputmode: 'numeric' }));
  const chainBox = h('p', { class: 'help' });
  const form = h('form', { class: 'form', novalidate: true });
  const banner = h('div', { class: 'banner', hidden: true, role: 'alert' });
  const catSel = select('category', me.config.categories.request.map(c => [c.key, t('cat.' + c.key)]), 'laptop');

  const syncKind = () => {
    const sub = form.elements.kind.value === 'subscription';
    cycleField.hidden = !sub; qtyField.hidden = sub;
    if (sub && ['laptop', 'desktop', 'mobile', 'peripheral'].includes(catSel.value)) catSel.value = 'software';
    if (!sub && ['software', 'cloud'].includes(catSel.value)) catSel.value = 'laptop';
    const steps = me.config.workflow[catSel.value] || me.config.workflow.default || [];
    chainBox.textContent = t('new.chain') + ' ' + steps.map(r => `${t('step.' + r)} (${(me.config.approvers[r] || []).join(', ')})`).join('  →  ');
  };

  form.append(
    field('kind', t('f.kind'), kindSeg),
    field('category', t('f.category'), catSel),
    field('title', t('f.what'), input('title', { max: 200, ph: t('ph.what') })),
    h('div', { class: 'grid-2' },
      field('vendor', t('f.vendor'), input('vendor', { max: 160 }), { optional: true }),
      qtyField, cycleField),
    h('div', { class: 'grid-2' },
      field('est_cost', t('f.est_cost'), input('est_cost', { type: 'number', min: 0, step: '0.01', inputmode: 'decimal' }), { optional: true }),
      field('currency', t('f.currency'), select('currency', me.config.currencies.map(c => [c, c]), me.config.currencies[0]))),
    h('div', { class: 'grid-2' },
      field('needed_by', t('f.needed_by'), input('needed_by', { type: 'date' }), { optional: true }),
      field('urgency', t('f.urgency'), segmented('urgency', [['low', t('urg.low')], ['normal', t('urg.normal')], ['high', t('urg.high')]], 'normal'))),
    field('link_url', t('f.link'), input('link_url', { type: 'url', ph: 'https://' }), { optional: true }),
    field('justification', t('f.why'), textarea('justification', { max: 2000 }), { help: t('help.why') }),
    banner, chainBox,
    h('div', { class: 'actions' }, h('button', { class: 'btn primary', type: 'submit' }, t('new.submit')), h('a', { class: 'btn', href: '#/' }, t('cancel'))));
  form.addEventListener('change', syncKind);
  syncKind();
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    clearErrors(form); banner.hidden = true;
    const body = readForm(form);
    if (body.kind === 'subscription') delete body.quantity; else delete body.billing_cycle;
    try {
      const r = await busy(api.post('request/create', body));
      toast(t('new.done')); updateBadges(); go('/request/' + r.id);
    } catch (e) { showErrors(form, e, banner); }
  });
  return h('div', {}, h('a', { class: 'back', href: '#/' }, '‹ ' + t('nav.home')),
    h('div', { class: 'page-head' }, h('div', {}, h('h1', t('new.title')), h('p', t('new.sub')))), h('div', { class: 'card' }, form));
}

// ---------------------------------------------------------------- follow up
export const requestTable = (items, { showRequester }) => {
  if (!items.length) return emptyState(t('empty.requests'), t('empty.requests_d'));
  return h('div', { class: 'table-wrap' }, h('table', {},
    h('thead', h('tr', h('th', t('col.ref')), h('th', t('col.title')), showRequester ? h('th', t('col.requester')) : null, h('th', t('col.status')), h('th', t('col.created')))),
    h('tbody', items.map(r => h('tr', {},
      h('td', h('a', { class: 'row-link', href: '#/request/' + r.id }, r.ref || '#' + r.id)),
      h('td', r.title, h('small', `${t('kind.' + r.kind)} · ${t('cat.' + r.category)}`)),
      showRequester ? h('td', r.requester_name) : null,
      h('td', badge('status', r.status), r.status === 'in_review' && r.pending_role ? h('small', t('with') + ' ' + t('step.' + r.pending_role)) : null),
      h('td', dateTime(r.created_at)))))));
};

export const ticketTable = (items, { showRequester }) => {
  if (!items.length) return emptyState(t('empty.tickets'), t('empty.tickets_d'));
  return h('div', { class: 'table-wrap' }, h('table', {},
    h('thead', h('tr', h('th', t('col.ref')), h('th', t('col.subject')), showRequester ? h('th', t('col.requester')) : null, h('th', t('col.status')), h('th', t('col.priority')), h('th', t('col.created')))),
    h('tbody', items.map(r => h('tr', {},
      h('td', h('a', { class: 'row-link', href: '#/ticket/' + r.id }, r.ref || '#' + r.id)),
      h('td', r.subject, h('small', t('tcat.' + r.category))),
      showRequester ? h('td', r.requester_name) : null,
      h('td', badge('tstatus', r.status)),
      h('td', h('span', { class: 'badge p-' + r.priority }, t('tprio.' + r.priority))),
      h('td', dateTime(r.created_at)))))));
};

export async function followView({ args, me, state }) {
  const p = me.perms;
  const tabs = [['mine', t('tab.mine')], ['tickets', t('tab.tickets')]];
  if (state.badges.todo > 0 || ['admin', 'assets', 'finance'].includes(me.user.role)) tabs.push(['todo', t('tab.todo'), state.badges.todo]);
  if (p['requests.view_all']) tabs.push(['all', t('tab.all')]);
  if (p['tickets.view_all']) tabs.push(['alltickets', t('tab.alltickets')]);
  const cur = tabs.some(x => x[0] === args[0]) ? args[0] : 'mine';
  const isTicket = cur === 'tickets' || cur === 'alltickets';

  const list = h('div', {});
  const search = h('input', { type: 'search', placeholder: t('search'), 'aria-label': t('search') });
  const statuses = isTicket ? ['open', 'in_progress', 'waiting_user', 'resolved', 'closed'] : ['in_review', 'approved', 'rejected', 'cancelled'];
  const statusSel = select('status', statuses.map(s => [s, t((isTicket ? 'tstatus.' : 'status.') + s)]), '', { blank: t('filter.all_status') });
  const load = async () => {
    clear(list).append(loader());
    const params = { q: search.value, status: statusSel.value };
    let items;
    if (isTicket) { items = (await api.get('tickets', { ...params, scope: cur === 'alltickets' ? 'all' : 'mine' })).items; clear(list).append(ticketTable(items, { showRequester: cur === 'alltickets' })); }
    else { items = (await api.get('requests', { ...params, scope: cur === 'todo' ? 'todo' : cur === 'all' ? 'all' : 'mine' })).items;
      clear(list).append(cur === 'todo' && !items.length ? emptyState(t('empty.todo'), t('empty.todo_d')) : requestTable(items, { showRequester: cur !== 'mine' })); }
  };
  search.addEventListener('input', debounce(load));
  statusSel.addEventListener('change', load);
  const view = h('div', {},
    h('div', { class: 'page-head' }, h('div', {}, h('h1', (tabs.find(x => x[0] === cur) || tabs[0])[1]), h('p', t('follow.sub'))),
      h('div', { class: 'actions' }, h('a', { class: 'btn primary', href: '#/new/request' }, t('home.buy')), h('a', { class: 'btn', href: '#/new/ticket' }, t('home.ticket')))),
    h('div', { class: 'toolbar' }, search, statusSel), list);
  await load();
  return view;
}

// ---------------------------------------------------------------- detail
const dl = (rows) => h('dl', { class: 'kv' }, rows.filter(Boolean).flatMap(([k, v, plain]) => [h('dt', k), h('dd', { class: plain ? 'plain' : '' }, v ?? '—')]));

export async function requestView({ args, me, go, refresh, updateBadges }) {
  const d = await api.get('request', { id: args[0] });
  const r = d.request, ar = getLang() === 'ar';
  const done = r.status === 'approved';
  const info = dl([
    [t('col.requester'), h('a', { href: '#/employee/' + d.requester.id }, d.requester.name)],
    [t('f.kind'), t('kind.' + r.kind)],
    [t('f.category'), t('cat.' + r.category)],
    r.vendor && [t('f.vendor'), r.vendor],
    r.kind === 'purchase' && [t('f.quantity'), r.quantity],
    [t('f.est_cost'), r.est_cost != null ? money(r.est_cost, r.currency) : '—'],
    r.kind === 'subscription' && [t('f.billing_cycle'), t('cycle.' + r.billing_cycle)],
    [t('f.needed_by'), dateOnly(r.needed_by)],
    [t('f.urgency'), prioBadge(r.urgency)],
    r.link_url && [t('f.link'), h('a', { href: r.link_url, target: '_blank', rel: 'noopener noreferrer' }, r.link_url)],
    [t('f.why'), r.justification, true],
  ]);

  const paid = (done || r.payment_method_id) ? h('div', { class: 'card' }, h('h2', t('req.payment')), dl([
    [t('f.payment_method'), d.payment_method ? d.payment_method.label + (d.payment_method.details ? ' · ' + d.payment_method.details : '') : '—'],
    [t('f.payment_date'), dateOnly(r.payment_date)],
    r.billing_cycle !== 'one_time' && [t('f.period'), `${dateOnly(r.period_start)} → ${dateOnly(r.period_end)}`],
    [t('f.approved_cost'), money(r.approved_cost, r.currency)],
  ])) : null;

  const icons = { approved: () => h('span', { class: 'dotc' }, icon(ICONS.check)), rejected: () => h('span', { class: 'dotc' }, icon(ICONS.x)) };
  const steps = h('div', { class: 'card' }, h('h2', t('req.timeline')), h('div', { class: 'steps' }, d.steps.map(s => h('div', { class: 'step ' + s.status },
    icons[s.status] ? icons[s.status]() : h('span', { class: 'dotc' }, s.seq),
    h('div', {}, h('h3', t('step.' + s.role), ' ', badge('sstatus', s.status)),
      s.status === 'pending' ? h('div', { class: 'who' }, t('req.waiting') + ' ' + (s.waiting_for || []).join(', ')) : null,
      s.actor_name ? h('div', { class: 'who' }, `${s.actor_name} · ${dateTime(s.decided_at)}${s.override_note ? ' · ' + s.override_note : ''}`) : null,
      s.comment ? h('div', { class: 'note' }, s.comment) : null)))));

  // comments
  const thread = h('div', { class: 'thread' }, d.comments.length ? d.comments.map(c => h('div', { class: 'msg' + (c.user_role !== 'employee' ? ' staff' : '') },
    h('b', c.user_name), h('time', dateTime(c.created_at)), h('p', c.body))) : h('p', { class: 'help' }, t('req.no_comments')));
  const cBody = textarea('body', { max: 1500 });
  const cForm = h('form', { class: 'form', novalidate: true }, field('body', t('req.add_comment'), cBody), h('div', { class: 'actions' }, h('button', { class: 'btn', type: 'submit' }, t('send'))));
  cForm.addEventListener('submit', async (ev) => {
    ev.preventDefault(); clearErrors(cForm);
    try { await busy(api.post('request/comment', { id: r.id, body: cBody.value.trim() })); refresh(); } catch (e) { showErrors(cForm, e); }
  });
  const comments = h('div', { class: 'card' }, h('h2', t('req.comments')), thread, cForm);

  // decision panel
  let side = null;
  if (d.can_act) {
    const fin = d.act_role === 'finance';
    const f = h('form', { class: 'form', novalidate: true });
    const banner = h('div', { class: 'banner', hidden: true, role: 'alert' });
    f.append(h('p', { class: 'help' }, fin ? t('req.finance_help') : t('req.approve_help')));
    if (fin) {
      const rec = r.billing_cycle !== 'one_time';
      f.append(
        field('payment_method_id', t('f.payment_method'), select('payment_method_id', d.payment_methods.map(m => [m.id, m.label + (m.details ? ' · ' + m.details : '')]), '', { blank: t('choose') })),
        field('payment_date', t('f.payment_date'), input('payment_date', { type: 'date' })),
        rec ? h('div', { class: 'grid-2' }, field('period_start', t('f.period_start'), input('period_start', { type: 'date' })), field('period_end', t('f.period_end'), input('period_end', { type: 'date' }))) : null,
        field('approved_cost', t('f.approved_cost'), input('approved_cost', { type: 'number', min: 0, step: '0.01', value: r.est_cost ?? '', inputmode: 'decimal' }), { optional: true }));
    }
    f.append(field('comment', t('f.comment'), textarea('comment', { max: 1000 }), { optional: true }), banner,
      h('div', { class: 'actions' },
        h('button', { class: 'btn primary', type: 'button', onclick: () => decide('approve') }, t('approve')),
        h('button', { class: 'btn danger', type: 'button', onclick: () => decide('reject') }, t('reject'))));
    async function decide(decision) {
      clearErrors(f); banner.hidden = true;
      const body = { id: r.id, decision, ...readForm(f) };
      if (decision === 'reject') for (const k of ['payment_method_id', 'payment_date', 'period_start', 'period_end', 'approved_cost']) delete body[k];
      try { await busy(api.post('request/decide', body)); toast(decision === 'approve' ? t('req.approved_toast') : t('req.rejected_toast')); updateBadges(); refresh(); }
      catch (e) { showErrors(f, e, banner); }
    }
    side = h('div', { class: 'card decide sticky' }, h('h2', t('req.your_turn')), f);
  }
  if (d.can_cancel) {
    const cancel = h('button', { class: 'btn danger sm', type: 'button', onclick: async () => {
      if (!confirm(t('req.cancel_confirm'))) return;
      try { await busy(api.post('request/cancel', { id: r.id })); toast(t('req.cancelled_toast')); updateBadges(); refresh(); } catch (e) { toast(t('err.' + e.code), true); }
    } }, t('req.cancel'));
    side = side || h('div', { class: 'sticky' });
    side.append(h('div', { class: 'actions mt' }, cancel));
  }

  if (me.user.role === 'admin') {   // Omar can change or delete any request
    const edit = () => modal({ title: t('req.edit'), submitLabel: t('save'), body: [
      field('title', t('f.what'), input('title', { value: r.title, max: 200 })),
      h('div', { class: 'grid-2' }, field('category', t('f.category'), select('category', me.config.categories.request.map(c => [c.key, t('cat.' + c.key)]), r.category)),
        field('status', t('col.status'), select('status', ['in_review', 'approved', 'rejected', 'cancelled'].map(s => [s, t('status.' + s)]), r.status))),
      field('vendor', t('f.vendor'), input('vendor', { value: r.vendor, max: 160 }), { optional: true }),
      h('div', { class: 'grid-3' }, field('est_cost', t('f.est_cost'), input('est_cost', { type: 'number', value: r.est_cost, min: 0, step: '0.01' })),
        field('currency', t('f.currency'), select('currency', me.config.currencies.map(c => [c, c]), r.currency)),
        field('billing_cycle', t('f.billing_cycle'), select('billing_cycle', ['one_time', 'monthly', 'quarterly', 'annual'].map(c => [c, t('cycle.' + c)]), r.billing_cycle))),
      field('justification', t('f.why'), textarea('justification', { value: r.justification, max: 4000 })),
      h('p', { class: 'help' }, t('pay.edit_note'))],
      onSubmit: async (data) => { await api.post('request/edit', { id: r.id, ...data }); toast(t('saved')); await updateBadges(); refresh(); } });
    side = side || h('div', { class: 'sticky' });
    side.append(h('div', { class: 'card mt' }, h('h2', t('nav.control')), h('div', { class: 'actions' }, h('button', { class: 'btn', type: 'button', onclick: edit }, t('edit')),
      deleteButton(me, { kind: 'request', id: r.id, name: `${r.ref} ${r.title}`, after: async () => { await updateBadges(); go('/follow/all'); } }))));
  }

  return h('div', {},
    h('a', { class: 'back', href: '#/follow' }, '‹ ' + t('nav.follow')),
    h('div', { class: 'page-head' }, h('div', {}, h('h1', r.title), h('p', `${r.ref} · ${t('req.opened')} ${dateTime(r.created_at)}`)), badge('status', r.status)),
    h('div', { class: 'detail' + (side ? '' : ' solo') }, h('div', {}, h('div', { class: 'card' }, h('h2', t('req.details')), info), paid, steps, comments), h('div', {}, side)));
}
