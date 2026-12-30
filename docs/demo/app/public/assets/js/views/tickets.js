import { api } from '../api.js';
import { h, field, input, textarea, select, segmented, readForm, clearErrors, showErrors, toast, busy, badge, dateTime, modal } from '../ui.js';
import { t } from '../i18n.js';
import { deleteButton } from './control.js';

const TSTATUS = ['open', 'in_progress', 'waiting_user', 'resolved', 'closed'];
const dl = (rows) => h('dl', { class: 'kv' }, rows.filter(Boolean).flatMap(([k, v, plain]) => [h('dt', k), h('dd', { class: plain ? 'plain' : '' }, v ?? '—')]));

export async function newTicketView({ me, go, updateBadges }) {
  const form = h('form', { class: 'form', novalidate: true });
  const banner = h('div', { class: 'banner', hidden: true, role: 'alert' });
  form.append(
    field('subject', t('f.subject'), input('subject', { max: 200, ph: t('ph.subject') })),
    h('div', { class: 'grid-2' },
      field('category', t('f.category'), select('category', me.config.categories.ticket.map(c => [c.key, t('tcat.' + c.key)]), 'software')),
      field('priority', t('f.priority'), segmented('priority', [['low', t('tprio.low')], ['normal', t('tprio.normal')], ['high', t('tprio.high')], ['urgent', t('tprio.urgent')]], 'normal'))),
    field('description', t('f.description'), textarea('description', { max: 4000 }), { help: t('help.description') }),
    banner,
    h('div', { class: 'actions' }, h('button', { class: 'btn primary', type: 'submit' }, t('ticket.submit')), h('a', { class: 'btn', href: '#/' }, t('cancel'))));
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault(); clearErrors(form); banner.hidden = true;
    try { const r = await busy(api.post('ticket/create', readForm(form))); toast(t('ticket.done')); updateBadges(); go('/ticket/' + r.id); }
    catch (e) { showErrors(form, e, banner); }
  });
  return h('div', {}, h('a', { class: 'back', href: '#/' }, '‹ ' + t('nav.home')),
    h('div', { class: 'page-head' }, h('div', {}, h('h1', t('ticket.title')), h('p', t('ticket.sub')))), h('div', { class: 'card' }, form));
}

export async function ticketView({ args, me, go, refresh, updateBadges }) {
  const d = await api.get('ticket', { id: args[0] });
  const tk = d.ticket;
  const info = dl([
    [t('col.requester'), h('a', { href: '#/employee/' + d.requester.id }, d.requester.name), false],
    [t('f.category'), t('tcat.' + tk.category)],
    [t('f.priority'), h('span', { class: 'badge p-' + tk.priority }, t('tprio.' + tk.priority))],
    [t('col.created'), dateTime(tk.created_at)],
    [t('f.description'), tk.description, true],
  ]);
  const thread = h('div', { class: 'thread' }, d.comments.length ? d.comments.map(c => h('div', { class: 'msg' + (c.user_role !== 'employee' ? ' staff' : '') },
    h('b', c.user_name), h('time', dateTime(c.created_at)), h('p', c.body))) : h('p', { class: 'help' }, t('req.no_comments')));
  const body = textarea('body', { max: 3000 });
  const reply = h('form', { class: 'form', novalidate: true }, field('body', t('ticket.reply'), body), h('div', { class: 'actions' }, h('button', { class: 'btn primary', type: 'submit' }, t('send'))));
  reply.addEventListener('submit', async (ev) => {
    ev.preventDefault(); clearErrors(reply);
    try { await busy(api.post('ticket/comment', { id: tk.id, body: body.value.trim() })); refresh(); } catch (e) { showErrors(reply, e); }
  });

  const update = async (patch) => {
    try { await busy(api.post('ticket/update', { id: tk.id, status: tk.status, priority: tk.priority, ...patch })); toast(t('saved')); refresh(); }
    catch (e) { toast(t('err.' + e.code), true); }
  };
  let side;
  if (d.can_manage) {
    const st = select('status', TSTATUS.map(s => [s, t('tstatus.' + s)]), tk.status);
    const pr = select('priority', ['low', 'normal', 'high', 'urgent'].map(s => [s, t('tprio.' + s)]), tk.priority);
    side = h('div', { class: 'card sticky' }, h('h2', t('ticket.manage')), h('div', { class: 'form' },
      field('status', t('col.status'), st), field('priority', t('f.priority'), pr),
      h('div', { class: 'actions' }, h('button', { class: 'btn primary', type: 'button', onclick: () => update({ status: st.value, priority: pr.value }) }, t('save')))));
  } else {
    const closed = ['closed', 'resolved'].includes(tk.status);
    side = h('div', { class: 'card sticky' }, h('h2', t('ticket.yours')), h('p', { class: 'help' }, t('ticket.yours_d')),
      h('div', { class: 'actions mt' }, closed
        ? h('button', { class: 'btn', type: 'button', onclick: () => update({ status: 'open' }) }, t('ticket.reopen'))
        : h('button', { class: 'btn danger', type: 'button', onclick: () => update({ status: 'closed' }) }, t('ticket.close'))));
  }
  if (me.user.role === 'admin') {
    const edit = () => modal({ title: t('ticket.edit'), body: [
      field('subject', t('f.subject'), input('subject', { value: tk.subject, max: 200 })),
      h('div', { class: 'grid-2' }, field('category', t('f.category'), select('category', me.config.categories.ticket.map(c => [c.key, t('tcat.' + c.key)]), tk.category)),
        field('priority', t('f.priority'), select('priority', ['low', 'normal', 'high', 'urgent'].map(s => [s, t('tprio.' + s)]), tk.priority))),
      field('status', t('col.status'), select('status', TSTATUS.map(s => [s, t('tstatus.' + s)]), tk.status)),
      field('description', t('f.description'), textarea('description', { value: tk.description, max: 4000 })),
      h('p', { class: 'help' }, t('pay.edit_note'))],
      onSubmit: async (data) => { await api.post('ticket/edit', { id: tk.id, ...data }); toast(t('saved')); refresh(); } });
    side = side || h('div', { class: 'card sticky' });
    side.append(h('div', { class: 'actions mt' }, h('button', { class: 'btn', type: 'button', onclick: edit }, t('edit')),
      deleteButton(me, { kind: 'ticket', id: tk.id, name: `${tk.ref} ${tk.subject}`, after: async () => { await updateBadges(); go('/follow/alltickets'); } })));
  }
  return h('div', {}, h('a', { class: 'back', href: '#/follow/tickets' }, '‹ ' + t('tab.tickets')),
    h('div', { class: 'page-head' }, h('div', {}, h('h1', tk.subject), h('p', `${tk.ref} · ${dateTime(tk.created_at)}`)), badge('tstatus', tk.status)),
    h('div', { class: 'detail' + (side ? '' : ' solo') }, h('div', {}, h('div', { class: 'card' }, h('h2', t('req.details')), info),
      h('div', { class: 'card' }, h('h2', t('req.comments')), thread, tk.status === 'closed' ? h('p', { class: 'help' }, t('ticket.is_closed')) : reply)), h('div', {}, side)));
}
