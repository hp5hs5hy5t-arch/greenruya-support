"""Sign-in PIN: setting, wrong tries, lock, unlock, no-PIN accounts, the admin switch. Needs the dev server on 127.0.0.1:8099 and a fresh demo database."""
import json, re, sqlite3, sys, urllib.request, urllib.parse, http.cookiejar
BASE = 'http://127.0.0.1:8099'; DB = '/home/claude/support/storage/test.sqlite'
fails = []
def check(name, cond, extra=''):
    print(('PASS ' if cond else 'FAIL ') + name + (f'  {extra}' if (extra and not cond) else ''))
    if not cond: fails.append(name)
def uid(email): return sqlite3.connect(DB).execute('select id from users where email=?', (email,)).fetchone()[0]

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
    def http_error_302(self, req, fp, code, msg, headers): return fp

class Browser:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)
        self.csrf = None
    def req(self, path, form=None, json_body=None):
        h = {}; data = None
        if form is not None: data = urllib.parse.urlencode(form).encode()
        if json_body is not None: data = json.dumps(json_body).encode(); h['Content-Type'] = 'application/json'; h['X-CSRF-Token'] = self.csrf or ''
        try:
            with self.op.open(urllib.request.Request(BASE + path, data, h)) as r: return r.status, r.headers, r.read().decode('utf8', 'replace')
        except urllib.error.HTTPError as e: return e.code, e.headers, e.read().decode('utf8', 'replace')
    def api(self, route, body=None):
        s, h, b = self.req('/api.php?r=' + route, json_body=body)
        try: return s, json.loads(b)
        except Exception: return s, {}
    def pick(self, email): return self.req('/auth/dev.php', form={'id': uid(email)})
    def pin_page(self):
        s, h, b = self.req('/auth/pin.php'); m = re.search(r'name="csrf" value="([0-9a-f]+)"', b); self.pcsrf = m.group(1) if m else None; return s, h, b
    def type_pin(self, pin, csrf=True): return self.req('/auth/pin.php', form={'csrf': self.pcsrf if csrf else 'x', 'pin': pin})
    def signed_in(self):
        s, d = self.api('me')
        if s == 200: self.csrf = d['csrf']
        return s == 200

# Omar signs in while PINs are still off (the test config turns them off), then sets the PINs.
omar = Browser(); omar.pick('omar@ovapac.com'); check('Omar signed in with PINs off', omar.signed_in())
layla, farah, saud = Browser(), Browser(), Browser()
check('PIN setting needs a 4-digit PIN', omar.api('user/pin', {'id': uid('omar@ovapac.com'), 'pin': '12', 'pin2': '12'})[0] == 422)
s, d = omar.api('user/pin', {'id': uid('omar@ovapac.com'), 'pin': '1234', 'pin2': '1234'}); check('easy PIN 1234 refused', s == 422 and d['fields'].get('pin') == 'weak_pin')
s, d = omar.api('user/pin', {'id': uid('omar@ovapac.com'), 'pin': '4825', 'pin2': '4826'}); check('two different PINs refused', s == 422 and d['fields'].get('pin2') == 'pin_mismatch')
check('Omar PIN saved', omar.api('user/pin', {'id': uid('omar@ovapac.com'), 'pin': '4825', 'pin2': '4825'})[0] == 200)
check('Layla PIN saved', omar.api('user/pin', {'id': uid('layla@greenruya.com'), 'pin': '7391', 'pin2': '7391'})[0] == 200)
check('Farah PIN saved', omar.api('user/pin', {'id': uid('farah@greenruya.com'), 'pin': '2864', 'pin2': '2864'})[0] == 200)
# Saud gets no PIN.
users = omar.api('users')[1]['items']; st = {u['email']: u['pin_state'] for u in users}
check('users list shows PIN state', st['omar@ovapac.com'] == 'set' and st['saud@greenruya.com'] == 'none', st)
check('hash never in the users list', 'pin_hash' not in json.dumps(users) and '$2y$' not in json.dumps(users))
check('an employee cannot set a PIN', layla.pick('layla@greenruya.com') and layla.signed_in() and layla.api('user/pin', {'id': uid('saud@greenruya.com'), 'pin': '3917', 'pin2': '3917'})[0] == 403)
check('Omar cannot remove his own PIN', omar.api('user/pin/clear', {'id': uid('omar@ovapac.com')})[0] == 409)

# Switch PINs on. Refused while an administrator has no PIN, so Omar has one first (done above).
s, d = omar.api('settings/save', {'section': 'security', 'pin_required': True}); check('PINs switched on', s == 200 and d['security']['pin_required'] is True, d)

# A fresh sign-in now stops at the PIN page.
b = Browser(); s, h, _ = b.pick('layla@greenruya.com')
check('choosing a name leads to the PIN page', s == 302 and h['Location'].endswith('/auth/pin.php'), h['Location'])
check('not signed in before the PIN', not b.signed_in())
s, h, html = b.pin_page(); check('PIN page shows the name', s == 200 and 'Layla Hassan' in html and 'name="pin"' in html)
s, h, html = b.type_pin('0000'); check('wrong PIN is refused with tries left', s == 200 and '4 tries left' in html and not b.signed_in())
s, h, html = b.type_pin('12ab'); check('non-digits refused', 'Type the 4 digits' in html and not b.signed_in())
s, h, _ = b.type_pin('7391', csrf=False); check('PIN without the page token is ignored', not b.signed_in())
b.pick('layla@greenruya.com'); b.pin_page()
for i in range(4): s, h, html = b.type_pin('1111')
check('fifth wrong try locks the account', 'locked' in html and 'name="pin"' not in html, html[-300:])
b2 = Browser(); b2.pick('layla@greenruya.com'); b2.pin_page(); s, h, html = b2.type_pin('7391')
check('right PIN does not unlock a locked account', not b2.signed_in())
check('Omar sees it as locked', {u['email']: u['pin_state'] for u in omar.api('users')[1]['items']}['layla@greenruya.com'] == 'locked')
check('Omar sets a new PIN, which unlocks', omar.api('user/pin', {'id': uid('layla@greenruya.com'), 'pin': '7391', 'pin2': '7391'})[0] == 200)
b3 = Browser(); b3.pick('layla@greenruya.com'); b3.pin_page(); s, h, _ = b3.type_pin('7391')
check('right PIN signs in', s == 302 and b3.signed_in())
check('signed-in user is Layla', b3.api('me')[1]['user']['email'] == 'layla@greenruya.com')

# Omar and Farah, and an account without a PIN.
bo = Browser(); bo.pick('omar@ovapac.com'); bo.pin_page(); s, h, _ = bo.type_pin('4825'); check('Omar signs in with 4825', s == 302 and bo.signed_in())
bs = Browser(); bs.pick('saud@greenruya.com'); s, h, html = bs.pin_page(); check('no-PIN account sees the explanation', 'No PIN is set' in html and 'name="pin"' not in html)
bs.type_pin('0000'); check('no-PIN account cannot sign in', not bs.signed_in())
check('Omar removes Farah PIN', omar.api('user/pin/clear', {'id': uid('farah@greenruya.com')})[0] == 200)
bf = Browser(); bf.pick('farah@greenruya.com'); s, h, html = bf.pin_page(); check('removed PIN means no sign-in', 'No PIN is set' in html)
bx = Browser(); s, h, _ = bx.req('/auth/pin.php'); check('PIN page without a sign-in step goes back to the start', s == 302)

# The log records tries but never the digits.
log = json.dumps(omar.api('audit')[1]); check('log has failed tries and the lock', 'auth.pin_fail' in log and 'auth.pin_locked' in log and 'user.pin_set' in log)
check('log never holds a PIN', not any(p in log for p in ('4825', '7391', '2864', '"pin"')))
raw = sqlite3.connect(DB).execute("select pin_hash from users where email='omar@ovapac.com'").fetchone()[0]
check('PIN stored as a hash only', raw.startswith('$2y$') and '4825' not in raw)

# The switch: off means a name leads straight in; on needs every administrator to have a PIN.
s, d = omar.api('settings/save', {'section': 'security', 'pin_required': False}); check('PINs switched off', s == 200 and d['security']['pin_required'] is False)
b4 = Browser(); s, h, _ = b4.pick('saud@greenruya.com'); check('with PINs off a name signs in directly', s == 302 and not h['Location'].endswith('pin.php') and b4.signed_in())
omar.api('settings/reset', {'section': 'security'})
check('reset returns to config.php (off in the test config)', omar.api('settings')[1]['security']['pin_required'] is False)
omar.api('settings/save', {'section': 'security', 'pin_required': False})   # leave PINs off for the other suites

print(f"\n{'ALL PASSED' if not fails else str(len(fails)) + ' FAILED: ' + ', '.join(fails)}")
sys.exit(1 if fails else 0)
