import { api, ApiErr } from '../api.js';
import { logo, setLogos } from '../logos.js';
import { h, clear, loader, badge, prepareFile, dateOnly, money, emptyState, modal, field, input, select, textarea, toast } from '../ui.js';
import { t } from '../i18n.js';
import { donut, hbars, monthlyBars } from '../charts.js';
import { deleteButton } from './control.js';

const pay = (status) => badge('paystatus', status);
const dueText = (p, today) => {
  const n = Math.round((Date.parse(p.due_date) - Date.parse(today)) / 864e5);
  if (n < 0) return h('span', { class: 'late' }, t('fin.passed_by', { n: -n }));
  return n === 0 ? t('fin.today') : n === 1 ? t('fin.tomorrow') : t('fin.in_days', { n });
};

export async function financeView({ args, me, refresh }) {
  const d = await api.get('finance');
  const cur = d.currency, s = d.stats, today = d.lists.today;
  const canConfirm = d.can_confirm, canPay = d.can_mark_paid, canCancel = ['admin', 'finance'].includes(me.user.role), canMethod = me.perms['subs.method'];
  setLogos(d.logos);
  const TABS = ['payments', 'subscriptions', 'history', 'how'];
  const tab = TABS.includes(args && args[0]) ? args[0] : 'payments';
  const overview = tab === 'payments';
  const body = h('div', {});

  // ---- actions
  const confirm = (p) => modal({
    title: t('fin.confirm_title'),
    body: [h('p', h('b', `${p.vendor ? p.vendor + ' · ' : ''}${p.name}`), h('br'), `${money(p.amount, p.currency)} · ${dateOnly(p.due_date)}`),
      field('payment_method_id', t('f.payment_method'), select('payment_method_id', d.methods.map(m => [m.id, m.label]), p.payment_method_id, { blank: t('choose') })),
      field('reference', t('fin.reference'), input('reference', { max: 120 }), { optional: true, help: t('help.pay_details') }),
      field('comment', t('f.comment'), textarea('comment', { max: 1000 }), { optional: true })],
    submitLabel: t('fin.confirm'),
    onSubmit: async (data) => { await api.post('finance/confirm', { id: p.id, ...data }); toast(t('fin.confirmed')); refresh(); },
  });
  const markPaid = (p) => {
    const files = h('input', { type: 'file', name: 'invoice_files', multiple: true, accept: 'application/pdf,image/jpeg,image/png,image/webp' });
    modal({
      title: t('fin.paid_title'), submitLabel: t('fin.mark_paid'),
      body: [h('p', t('fin.paid_text', { name: p.name, date: dateOnly(p.due_date) })),
        field('invoice', t('fin.invoice_file'), files, { help: t('fin.invoice_help') }),
        field('invoice_no', t('fin.invoice_no'), input('invoice_no', { max: 80 }), { optional: true }),
        h('p', { class: 'muted' }, t('fin.invoice_mail'))],
      onSubmit: async (data) => {
        if (!files.files.length) throw new ApiErr(422, 'validation', { invoice: 'required' });
        const have = p.invoice_count || 0;
        if (have + files.files.length > 5) throw new ApiErr(422, 'validation', { invoice: 'too_many' });
        for (const f of files.files) await api.upload({ kind: 'invoice', ref_id: p.id }, await prepareFile(f));
        await api.post('finance/paid', { id: p.id, invoice_no: data.invoice_no });
        toast(t('fin.marked')); refresh();
      },
    });
  };
  const invoices = async (p) => {
    const { items } = await api.get('files', { kind: 'invoice', ref_id: p.id });
    modal({ title: t('fin.invoices'), submitLabel: t('close'), onSubmit: async () => {},
      body: [items.length ? h('ul', { class: 'files' }, items.map(f => h('li', h('a', { href: `api.php?r=file&id=${f.id}`, target: '_blank', rel: 'noopener' }, f.orig_name),
        h('small', ` · ${Math.max(1, Math.round(f.size / 1024))} KB`), ' ', h('a', { href: `api.php?r=file&id=${f.id}&download=1` }, t('download')),
        ' ', deleteButton(me, { kind: 'file', id: f.id, name: f.orig_name, after: () => { document.querySelectorAll('dialog').forEach(x => x.close()); refresh(); } })))) : h('p', t('fin.no_invoice'))] });
  };
  const changeMethod = (x) => modal({
    title: t('fin.change_method'), submitLabel: t('save'),
    body: [h('p', h('b', x.name)), field('payment_method_id', t('f.payment_method'), select('payment_method_id', d.methods.map(m => [m.id, m.label]), x.payment_method_id, { blank: t('choose') })), h('p', { class: 'muted' }, t('fin.method_note'))],
    onSubmit: async (data) => { await api.post('subscription/method', { id: x.id, ...data }); toast(t('saved')); refresh(); },
  });
  const cancel = (p) => modal({
    title: t('fin.cancel_title'), danger: true, submitLabel: t('fin.cancel'),
    body: [h('p', t('fin.cancel_text', { name: p.name })), field('comment', t('f.comment'), textarea('comment', { max: 1000 }), { optional: true })],
    onSubmit: async (data) => { await api.post('finance/cancel', { id: p.id, ...data }); toast(t('fin.cancelled')); refresh(); },
  });

  const omar = me.user.role === 'admin';
  const payForm = (p) => {
    const fresh = !p.id;
    modal({ title: fresh ? t('fin.add_title') : t('fin.edit_title'), body: [
      fresh ? field('subscription_id', t('f.sub_name'), select('subscription_id', d.subscriptions.map(x => [x.id, `${x.vendor ? x.vendor + ' · ' : ''}${x.name}`]), '', { blank: t('choose') })) : h('p', h('b', `${p.vendor ? p.vendor + ' · ' : ''}${p.name}`)),
      h('div', { class: 'grid-2' }, field('due_date', t('col.due'), input('due_date', { type: 'date', value: p.due_date })), field('amount', t('f.amount'), input('amount', { type: 'number', value: p.amount, min: 0, step: '0.01' }))),
      fresh ? null : h('div', { class: 'grid-2' }, field('currency', t('f.currency'), select('currency', me.config.currencies.map(c => [c, c]), p.currency)),
        field('status', t('col.status'), select('status', ['due', 'confirmed', 'paid', 'cancelled'].map(s => [s, t('paystatus.' + s)]), p.status))),
      fresh ? null : h('div', { class: 'grid-2' }, field('reference', t('f.ref'), input('reference', { value: p.reference, max: 120 }), { optional: true }), field('invoice_no', t('f.invoice_no'), input('invoice_no', { value: p.invoice_no, max: 80 }), { optional: true })),
      fresh ? null : field('comment', t('f.comment'), textarea('comment', { value: p.comment, max: 1000 }), { optional: true }),
      h('p', { class: 'help' }, t('pay.edit_note'))],
      onSubmit: async (data) => { await api.post(fresh ? 'payment/create' : 'payment/edit', fresh ? data : { id: p.id, ...data }); toast(t('saved')); refresh(); } });
  };
  const payRow = (p, withActions = true) => h('div', { class: 'pay-row' },
    h('div', { class: 'with-logo' }, logo(p.vendor, p.name), h('div', {}, h('b', `${p.vendor ? p.vendor + ' · ' : ''}${p.name}`),
      h('small', [p.company, p.plan, t('cycle.' + p.billing_cycle), p.auto_renew ? t('fin.auto') : null, p.seat_email].filter(Boolean).join(' · ')),
      h('small', [dateOnly(p.due_date), p.status === 'due' || p.status === 'confirmed' ? dueText(p, today) : null].filter(Boolean).flatMap((x, i) => i ? [' · ', x] : [x])),
      p.method_label ? h('small', `${t('f.payment_method')}: ${p.method_label}${p.confirmed_name ? ' · ' + t('fin.by', { name: p.confirmed_name }) : ''}`) : null,
      p.seats ? h('small', t('fin.seats_line', { n: p.seats, price: money(p.unit_price, p.currency) })) : null,
      p.invoice_no ? h('small', t('fin.invoice_no') + ': ' + p.invoice_no) : null,
      p.comment ? h('small', p.comment) : null)),
    h('div', { class: 'pay-actions' }, h('b', money(p.amount, p.currency)), pay(p.due_date < today && p.status === 'due' ? 'passed' : p.status),
      withActions && canConfirm && p.status === 'due' ? h('button', { class: 'btn sm primary', type: 'button', onclick: () => confirm(p) }, t('fin.confirm')) : null,
      withActions && canPay && p.status === 'confirmed' ? h('button', { class: 'btn sm primary', type: 'button', onclick: () => markPaid(p) }, t('fin.attach_and_pay')) : null,
      withActions && !canPay && p.status === 'confirmed' ? h('small', { class: 'muted' }, t('fin.waiting_omar')) : null,
      Number(p.invoice_count) ? h('button', { class: 'btn sm', type: 'button', onclick: () => invoices(p) }, t('fin.invoices') + ' (' + p.invoice_count + ')') : null,
      withActions && canCancel && (p.status === 'due' || p.status === 'confirmed') ? h('button', { class: 'btn sm', type: 'button', onclick: () => cancel(p) }, t('fin.cancel')) : null,
      omar ? h('button', { class: 'btn sm', type: 'button', onclick: () => payForm(p) }, t('fin.edit')) : null,
      deleteButton(me, { kind: 'payment', id: p.id, name: `${p.name} · ${p.due_date}`, after: refresh })));

  const section = (title, items, cls, withActions = true) => items.length
    ? h('section', { class: 'chart-card ' + (cls || '') }, h('h3', title), items.map(p => payRow(p, withActions))) : null;

  // ---- charts
  let yearly = false;
  const provBox = h('div', {}), compBox = h('div', {});
  const drawDonuts = () => {
    const f = yearly ? 12 : 1;
    clear(provBox).append(donut(d.by_provider, { factor: f, cur, label: t('chart.by_provider'), icon: (n) => logo(n, n, 'sm') }));
    clear(compBox).append(donut(d.by_company, { factor: f, cur, label: t('chart.by_company') }));
  };
  const toggle = h('div', { class: 'seg-toggle', role: 'group', 'aria-label': t('chart.period') });
  const tbtn = (y, label) => h('button', { type: 'button', 'aria-pressed': String(yearly === y), onclick: () => { yearly = y; toggle.querySelectorAll('button').forEach((b, i) => b.setAttribute('aria-pressed', String((i === 1) === yearly))); drawDonuts(); } }, label);
  toggle.append(tbtn(false, t('chart.monthly_toggle')), tbtn(true, t('chart.yearly_toggle')));
  drawDonuts();

  const methods = d.by_method.map(m => ({ name: m.name || t('chart.no_method'), value: m.monthly, sub: t('chart.n_subs', { n: m.count }) }));
  const charts = h('div', { class: 'chart-grid' },
    h('section', { class: 'chart-card' }, h('header', h('h3', t('chart.by_provider')), toggle), provBox),
    h('section', { class: 'chart-card' }, h('header', h('h3', t('chart.by_company'))), compBox),
    h('section', { class: 'chart-card wide' }, h('header', h('h3', t('chart.monthly')), h('small', t('chart.monthly_note'))), monthlyBars(d.series, { cur })),
    h('section', { class: 'chart-card' }, h('header', h('h3', t('chart.by_method')), h('small', t('chart.per_month'))), methods.length ? hbars(methods, { cur, cls: 's3' }) : h('p', t('chart.none'))),
    h('section', { class: 'chart-card' }, h('header', h('h3', t('chart.top5')), h('small', t('chart.per_month'))),
      d.top.length ? hbars(d.top.map(x => ({ name: x.name, value: x.monthly, sub: x.vendor || x.company, icon: logo(x.vendor, x.name, 'sm') })), { cur, cls: 's2' }) : h('p', t('chart.none'))));

  // ---- tabs
  const L = d.lists;
  const views = {
    payments: () => h('div', {},
      L.passed.length ? h('div', { class: 'callout' }, t('fin.passed_warn', { n: L.passed.length })) : null,
      section(t('fin.confirm_today'), L.confirm, ''), section(t('fin.passed_title'), L.passed, ''),
      section(t('fin.upcoming'), L.upcoming, ''),
      !L.confirm.length && !L.passed.length && !L.upcoming.length ? emptyState(t('fin.none')) : null),
    subscriptions: () => d.subscriptions.length ? h('div', { class: 'table-wrap' }, h('table', {}, h('thead', h('tr', h('th', t('f.sub_name')), h('th', t('f.company')), h('th', { class: 'num' }, t('f.cost')), h('th', t('f.payment_method')), h('th', t('f.renewal')), h('th', t('col.status')))),
      h('tbody', d.subscriptions.map(x => h('tr', {}, h('td', h('div', { class: 'with-logo' }, logo(x.vendor, x.name), h('div', {}, h('b', x.name), h('small', [x.vendor, x.plan, x.seat_email].filter(Boolean).join(' · '))))), h('td', x.company || '—'),
        h('td', { class: 'num' }, money(x.cost, x.currency), h('small', t('cycle.' + x.billing_cycle)), x.seats ? h('small', t('fin.seats_line', { n: x.seats, price: money(x.unit_price, x.currency) })) : null),
        h('td', x.method_label || '—', canMethod ? h('div', h('button', { class: 'btn sm', type: 'button', onclick: () => changeMethod(x) }, t('fin.change'))) : null),
        h('td', dateOnly(x.renewal_date), h('small', x.auto_renew ? t('fin.auto') : t('fin.manual'))), h('td', badge('substatus', x.status))))))) : emptyState(t('empty.subs')),
    history: () => L.history.length ? h('section', { class: 'chart-card' }, L.history.map(p => payRow(p, false))) : emptyState(t('fin.no_history')),
    reports: () => h('div', { class: 'callout ok' }, h('p', t('rep.moved')), h('a', { class: 'btn primary', href: '#/reports/finance' }, t('rep.open'))),
    how: () => h('section', { class: 'chart-card' }, h('h3', t('fin.how')), h('ul', { class: 'how' }, ['1', '2', '3', '4', '5'].map(n => h('li', t('fin.how' + n))))),
  };

  const draw = () => clear(body).append(views[tab]());
  draw();

  const reset = me.user.role === 'admin' ? h('button', { class: 'btn', type: 'button', onclick: () => modal({ title: t('fin.reset_title'), danger: true, body: [h('p', t('fin.reset_text'))], submitLabel: t('fin.reset'),
    onSubmit: async () => { const r = await api.post('finance/reset', {}); toast(t('fin.reset_done', { n: r.count })); refresh(); } }) }, t('fin.reset')) : null;

  return h('div', {},
    h('div', { class: 'page-head' }, h('div', {}, h('h1', overview ? t('nav.finance') : t('fin.tab_' + tab)), h('p', t('fin.sub'))), h('div', { class: 'actions' }, omar ? h('button', { class: 'btn', type: 'button', onclick: () => payForm({}) }, t('fin.add_payment')) : null, reset)),
    overview && s.overdue ? h('div', { class: 'callout' }, t('fin.passed_warn', { n: s.overdue })) : null,
    overview ? h('div', { class: 'fin-stats' },
      h('div', { class: 'stat' }, h('b', money(s.due_week.sum, cur)), h('span', t('fin.due_week')), h('small', t('fin.n_payments', { n: s.due_week.count }))),
      h('div', { class: 'stat' }, h('b', money(s.due_month.sum, cur)), h('span', t('fin.due_month')), h('small', t('fin.n_payments', { n: s.due_month.count }))),
      h('div', { class: 'stat' }, h('b', money(s.monthly_total, cur)), h('span', t('fin.monthly_total')), h('small', t('fin.monthly_note'))),
      h('div', { class: 'stat' }, h('b', money(s.annual_run_rate, cur)), h('span', t('fin.annual')), h('small', t('fin.n_subs', { n: s.active })))) : null,
    overview ? charts : null, body);
}
