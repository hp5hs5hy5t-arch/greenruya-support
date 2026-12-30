import { api, ApiErr } from './api.js';
import { h, clear, icon, ICONS, loader, dateTime } from './ui.js';
import { t, getLang, setLang, applyCategoryLabels } from './i18n.js';
import { homeView } from './views/home.js';
import { newRequestView, followView, requestView } from './views/requests.js';
import { newTicketView, ticketView } from './views/tickets.js';
import { profileView, employeesView, employeeView } from './views/people.js';
import { devicesView, subscriptionsView, paymentsView } from './views/assets.js';
import { usersView, auditView } from './views/admin.js';
import { financeView } from './views/finance.js';
import { reportsView } from './views/reports.js';
import { setLogos, avatar, shownName } from './logos.js';
import { controlView, settingsView, trashView } from './views/control.js';
import { companiesView, profileRequestsView } from './views/admin.js';

export const state = { me: null, badges: { todo: 0, unread: 0 } };
let token = 0;

const ROUTES = [
  [/^\/?$/, homeView],
  [/^\/new\/request$/, newRequestView],
  [/^\/new\/ticket$/, newTicketView],
  [/^\/follow(?:\/(\w+))?$/, followView],
  [/^\/request\/(\d+)$/, requestView],
  [/^\/ticket\/(\d+)$/, ticketView],
  [/^\/profile$/, profileView],
  [/^\/employees$/, employeesView, 'employees.view'],
  [/^\/employee\/(\d+)$/, employeeView],
  [/^\/devices$/, devicesView, 'devices.view'],
  [/^\/subscriptions$/, subscriptionsView, 'subs.view'],
  [/^\/finance(?:\/(\w+))?$/, financeView, 'payments.view'],
  [/^\/reports(?:\/(\w+))?$/, reportsView],
  [/^\/payments$/, paymentsView, 'payments.view'],
  [/^\/admin\/users$/, usersView, 'users.manage'],
  [/^\/admin\/audit$/, auditView, 'audit.view'],
  [/^\/admin\/companies$/, companiesView, 'users.manage'],
  [/^\/profile-requests$/, profileRequestsView, 'users.manage'],
  [/^\/admin$/, controlView, 'users.manage'],
  [/^\/admin\/settings(?:\/(\w+))?$/, settingsView, 'users.manage'],
  [/^\/admin\/trash$/, trashView, 'users.manage'],
];

export const go = (path) => { location.hash = '#' + path; };
const path = () => location.hash.replace(/^#/, '') || '/';

/** The side menu. Everyone sees what fits their role; the tabs that used to sit inside pages are menu items now. */
function navGroups() {
  const p = state.me.perms, role = state.me.user.role, b = state.badges;
  const todo = b.todo > 0 || ['admin', 'assets', 'finance'].includes(role);
  return [
    { items: [['/', t('nav.home'), 'home']] },
    { title: t('nav.g_support'), items: [
      ['/new/request', t('home.buy'), 'plus'], ['/new/ticket', t('home.ticket'), 'ticket'],
      ['/follow/mine', t('tab.mine'), 'list'], ['/follow/tickets', t('tab.tickets'), 'ticket'],
      todo && ['/follow/todo', t('tab.todo'), 'inbox', b.todo],
      p['requests.view_all'] && ['/follow/all', t('tab.all'), 'list'],
      p['tickets.view_all'] && ['/follow/alltickets', t('tab.alltickets'), 'inbox'],
    ] },
    { items: [['/profile', t('nav.profile'), 'user']] },
    p['payments.view'] && { title: t('nav.finance'), items: [
      ['/finance', t('fin.tab_payments'), 'wallet'], ['/finance/history', t('fin.tab_history'), 'history'], ['/finance/how', t('fin.tab_how'), 'help'], ['/payments', t('nav.payments'), 'card'],
    ] },
    (p['reports.finance'] || p['reports.devices']) && { title: t('nav.reports'), items: [
      p['reports.finance'] && ['/reports/finance', t('rep.tab_finance'), 'chart'], p['reports.devices'] && ['/reports/devices', t('rep.tab_devices'), 'laptop'],
    ] },
    (p['employees.view'] || p['devices.view'] || p['subs.view']) && { title: t('nav.manage'), items: [
      p['employees.view'] && ['/employees', t('nav.people'), 'people'], p['devices.view'] && ['/devices', t('nav.devices'), 'laptop'], p['subs.view'] && ['/subscriptions', t('nav.subscriptions'), 'box'],
    ] },
    p['users.manage'] && { title: t('nav.g_admin'), items: [
      ['/admin', t('nav.control'), 'chart'],
      ['/admin/users', t('nav.users'), 'people'], ['/admin/companies', t('nav.companies'), 'building'], ['/profile-requests', t('nav.profile_requests'), 'editu', b.profile_requests],
      p['audit.view'] && ['/admin/audit', t('nav.audit'), 'shield'],
    ] },
    role === 'admin' && { title: t('nav.g_system'), items: [
      ['/admin/settings/approvals', t('nav.set_approvals'), 'shield'], ['/admin/settings/currencies', t('nav.set_currencies'), 'wallet'],
      ['/admin/settings/mail', t('nav.set_mail'), 'bell'], ['/admin/settings/categories', t('nav.set_categories'), 'list'], ['/admin/settings/security', t('nav.set_security'), 'shield'], ['/admin/trash', t('nav.trash'), 'trash', b.trash],
    ] },
  ].filter(Boolean).map(g => ({ ...g, items: g.items.filter(Boolean) })).filter(g => g.items.length);
}

const ALIAS = [[/^\/follow$/, '/follow/mine'], [/^\/(request|ticket)\/\d+$/, '/follow/mine'], [/^\/employee\/\d+$/, '/employees'], [/^\/reports$/, null], [/^\/finance\/payments$/, '/finance']];
function activePath(cur) {
  for (const [re, to] of ALIAS) if (re.test(cur)) return to === null ? (state.me.perms['reports.finance'] ? '/reports/finance' : '/reports/devices') : to;
  return cur;
}

function setActiveNav() {
  const cur = activePath(path());
  document.querySelectorAll('.side-nav a').forEach(a => {
    const to = a.getAttribute('href').slice(1);
    to === cur ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current');
  });
}

/** Counts next to menu items change without rebuilding the menu. */
function drawBadges() {
  document.querySelectorAll('.side-nav [data-badge]').forEach(el => {
    const n = Number(state.badges[el.dataset.badge] || 0);
    el.textContent = n > 99 ? '99+' : String(n); el.hidden = !n;
  });
}

const closeSide = () => { document.body.classList.remove('side-open'); document.getElementById('burger')?.setAttribute('aria-expanded', 'false'); };

function buildShell() {
  const root = document.getElementById('app');
  const lang = getLang();
  document.documentElement.lang = lang;
  document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
  document.title = t('app.title');
  const me = state.me.user;
  const co0 = (state.me.companies || []).find(c => c.name === me.company);
  const co = co0 && { ...co0, logo: (lang === 'ar' && co0.logo_ar) || co0.logo };

  const BADGE = { '/follow/todo': 'todo', '/profile-requests': 'profile_requests', '/admin/trash': 'trash' };
  const nav = h('nav', { class: 'side-nav', id: 'nav', 'aria-label': t('nav.label') }, navGroups().map(g => h('div', { class: 'side-group' },
    g.title ? h('h2', { class: 'side-title' }, g.title) : null,
    g.items.map(([to, label, ic]) => h('a', { href: '#' + to, class: 'side-link', onclick: closeSide }, icon(ICONS[ic] || ICONS.list), h('span', { class: 'side-label' }, label),
      BADGE[to] ? h('span', { class: 'side-badge', 'data-badge': BADGE[to], hidden: true }) : null)))));

  const brand = h('a', { class: 'side-brand', href: '#/', 'aria-label': t('nav.home') },
    co && co.logo ? h('span', { class: 'co-logo' }, h('img', { src: co.logo, alt: co.name, height: 40 })) : h('img', { class: 'gr-logo', src: `assets/img/${lang === 'ar' ? 'ar' : 'en'}-h-white.svg`, alt: 'Green Ruya', height: 36 }),
    h('span', { class: 'side-sub' }, co && co.logo ? `${co.name} · ${t('brand.sub')}` : t('brand.sub')));
  const side = h('aside', { class: 'side', id: 'side' }, brand, nav,
    h('a', { class: 'side-me', href: '#/profile', onclick: closeSide }, avatar(me), h('span', h('b', shownName(me)), h('small', me.company || t('role.' + me.role)))));

  const burger = h('button', { class: 'icon-btn burger', id: 'burger', type: 'button', 'aria-label': t('nav.menu'), 'aria-expanded': 'false', 'aria-controls': 'side',
    onclick: () => { const o = document.body.classList.toggle('side-open'); burger.setAttribute('aria-expanded', String(o)); } }, icon(ICONS.menu));

  const bellDot = h('span', { class: 'dot', id: 'bell-dot', hidden: true });
  const bellMenu = h('div', { class: 'menu', hidden: true, id: 'bell-menu' });
  const bell = h('button', { class: 'icon-btn', type: 'button', 'aria-label': t('notif.title'), 'aria-haspopup': 'true',
    onclick: (e) => { e.stopPropagation(); toggleMenu(bellMenu, loadBell); } }, icon(ICONS.bell), bellDot);

  const userMenu = h('div', { class: 'menu', hidden: true },
    h('div', { class: 'who' }, h('b', me.name), h('span', me.email), h('br'), h('span', t('role.' + me.role))),
    h('a', { class: 'mi', href: '#/profile' }, t('nav.profile')),
    h('button', { class: 'mi', type: 'button', onclick: signOut }, t('signout')));
  const avatarBtn = h('button', { class: 'icon-btn', type: 'button', 'aria-label': me.name, 'aria-haspopup': 'true',
    onclick: (e) => { e.stopPropagation(); toggleMenu(userMenu); } }, avatar(me));

  const langBtn = h('button', { class: 'icon-btn', type: 'button', lang: lang === 'ar' ? 'en' : 'ar', onclick: () => { setLang(lang === 'ar' ? 'en' : 'ar'); rebuild(); } },
    lang === 'ar' ? 'English' : 'العربية');

  const top = h('header', { class: 'main-top' }, burger,
    h('a', { class: 'top-brand', href: '#/', 'aria-label': t('nav.home') }, co && co.logo ? h('img', { src: co.logo, alt: co.name, height: 30 }) : h('img', { src: `assets/img/${lang === 'ar' ? 'ar' : 'en'}-h-white.svg`, alt: 'Green Ruya', height: 28 })),
    h('div', { class: 'bar-right' }, langBtn, h('div', { class: 'menu-wrap' }, bell, bellMenu), h('div', { class: 'menu-wrap' }, avatarBtn, userMenu)));

  clear(root).append(h('div', { class: 'shell' }, side, h('div', { class: 'shell-main' }, top, h('main', { class: 'main', id: 'view', tabindex: '-1' })), h('div', { class: 'side-scrim', onclick: closeSide })));
  closeSide();
  updateBadges();
}

function toggleMenu(menu, onOpen) {
  const open = menu.hidden;
  document.querySelectorAll('.menu').forEach(m => { m.hidden = true; });
  menu.hidden = !open;
  if (open && onOpen) onOpen(menu);
}
document.addEventListener('click', (e) => { if (!e.target.closest('.menu-wrap')) document.querySelectorAll('.menu').forEach(m => { m.hidden = true; }); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') document.querySelectorAll('.menu').forEach(m => { m.hidden = true; }); });

function signOut() {
  const f = h('form', { method: 'post', action: 'auth/logout.php' }, h('input', { type: 'hidden', name: 'csrf', value: document.querySelector('meta[name=csrf]').content }));
  document.body.append(f); f.submit();
}

async function loadBell(menu) {
  clear(menu).append(loader());
  try {
    const { items } = await api.get('notifications');
    const ar = getLang() === 'ar';
    clear(menu).append(
      h('div', { class: 'menu-h' }, h('span', t('notif.title')),
        h('button', { type: 'button', onclick: async () => { await api.post('notifications/read', { all: true }); updateBadges(); loadBell(menu); } }, t('notif.read_all'))),
      h('div', { class: 'menu-list' }, items.length ? items.map(n => h('a', { href: '#' + (n.link || '/'), class: n.read_at ? '' : 'unread',
        onclick: async () => { menu.hidden = true; if (!n.read_at) { await api.post('notifications/read', { id: n.id }).catch(() => {}); updateBadges(); } } },
        ar ? n.title_ar : n.title_en, h('small', dateTime(n.created_at)))) : h('div', { class: 'empty-note' }, t('notif.none'))));
  } catch { clear(menu).append(h('div', { class: 'empty-note' }, t('err.server'))); }
}

window.addEventListener('gr:badges', () => updateBadges());

export async function updateBadges() {
  try {
    state.badges = await api.get('badges');
    const d = document.getElementById('bell-dot');
    if (d) { d.hidden = !state.badges.unread; d.textContent = state.badges.unread > 99 ? '99+' : String(state.badges.unread); }
    drawBadges();
  } catch { /* ignore, the next poll retries */ }
}

const SCREEN = [[/^\/$/, 'home'], [/^\/follow/, 'follow'], [/^\/request\//, 'request'], [/^\/new\//, 'new'], [/^\/ticket\//, 'ticket'], [/^\/profile/, 'profile'],
  [/^\/employees/, 'people'], [/^\/employee\//, 'person'], [/^\/devices/, 'devices'], [/^\/subscriptions/, 'subscriptions'], [/^\/payments/, 'payment_methods'],
  [/^\/finance/, 'finance'], [/^\/reports/, 'reports'], [/^\/admin\/users/, 'users'], [/^\/admin\/audit/, 'activity'], [/^\/admin\/companies/, 'companies'], [/^\/profile-requests/, 'profile_requests'], [/^\/admin\/settings/, 'settings'], [/^\/admin\/trash/, 'trash'], [/^\/admin$/, 'control']];
function track(p) {
  const hit = SCREEN.find(([re]) => re.test(p));
  if (hit) api.post('track', { screen: hit[1], viewport: `${innerWidth}x${innerHeight}` }).catch(() => {});
}

async function render() {
  const view = document.getElementById('view');
  if (!view) return;
  const my = ++token;
  const p = path();
  closeSide();
  setActiveNav();
  for (const [re, fn, perm] of ROUTES) {
    const m = p.match(re);
    if (!m) continue;
    track(p);
    if (perm && !state.me.perms[perm]) { clear(view).append(errorBox('forbidden')); return; }
    clear(view).append(loader());
    try {
      await updateBadges();
      const node = await fn({ args: m.slice(1), me: state.me, state, go, refresh: render, updateBadges, reloadMe });
      if (my !== token) return;
      clear(view).append(node);
      if (!/^\/(follow|employees|devices|subscriptions|audit|admin)/.test(p)) window.scrollTo(0, 0);
    } catch (e) {
      if (my !== token) return;
      clear(view).append(errorBox(e instanceof ApiErr ? (e.status === 404 ? 'not_found' : e.code) : 'server'));
      if (!(e instanceof ApiErr)) console.error(e);
    }
    return;
  }
  clear(view).append(errorBox('not_found'));
}

function errorBox(code) {
  return h('div', { class: 'card' }, h('h2', t('err.title')), h('p', t('err.' + code)), h('p', h('a', { class: 'btn', href: '#/' }, t('nav.home'))));
}

function rebuild() { buildShell(); render(); }

/** After the person changes their own picture or name, refresh what the shell shows. */
async function reloadMe() { state.me = await api.get('me'); setLogos(state.me.logos); applyCategoryLabels(state.me.config.categories); buildShell(); setActiveNav(); }

async function boot() {
  try {
    state.me = await api.get('me');
    setLogos(state.me.logos); applyCategoryLabels(state.me.config.categories);
  } catch { document.getElementById('app').replaceChildren(h('p', { class: 'noscript' }, t('err.server'))); return; }
  buildShell();
  window.addEventListener('hashchange', render);
  render();
  setInterval(() => { if (!document.hidden) updateBadges(); }, 60000);
}
boot();
