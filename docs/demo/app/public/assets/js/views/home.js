import { h } from '../ui.js';
import { t } from '../i18n.js';
import { ringLoader } from '../ring.js';

function tile(cls, href, title, text, pill) {
  return h('a', { class: 'tile ' + cls, href }, ringLoader('static'), pill ? h('span', { class: 'pill' }, pill) : null, h('h2', title), h('p', text));
}

export async function homeView({ me, state }) {
  const u = me.user;
  const todo = state.badges.todo;
  const chain = me.config.workflow.default || ['admin', 'assets', 'finance'];
  return h('div', {},
    h('div', { class: 'hello' }, h('h1', t('home.hello', { name: (u.preferred_name || u.name).split(' ')[0] })), h('p', t('home.sub'))),
    todo > 0 ? h('a', { class: 'todo-strip', href: '#/follow/todo' }, h('b', todo), h('span', t('home.todo', { n: todo })), h('span', t('home.todo_cta'))) : null,
    h('div', { class: 'tiles' },
      tile('t-buy', '#/new/request', t('home.buy'), t('home.buy_d')),
      tile('t-ticket', '#/new/ticket', t('home.ticket'), t('home.ticket_d')),
      tile('t-follow', '#/follow', t('home.follow'), t('home.follow_d'), todo > 0 ? t('home.waiting', { n: todo }) : null),
      tile('t-profile', '#/profile', t('home.profile'), t('home.profile_d')),
      me.perms['payments.view'] ? tile('t-finance', '#/finance', t('home.finance'), t('home.finance_d')) : null),
    h('section', { class: 'quick card' },
      h('h2', t('home.how')),
      h('p', t('home.how_d')),
      h('ol', { class: 'mini' }, chain.map((role, i) => h('li', {},
        h('span', h('b', `${i + 1}. ${t('step.' + role)}`), h('small', (me.config.approvers[role] || []).join(', ') || '—')))))));
}
