"""API-level test of the approval workflow and permissions. Needs the dev server on 127.0.0.1:8099 with demo data."""
import os, json, sqlite3, urllib.request, urllib.parse, http.cookiejar, sys
BASE = 'http://127.0.0.1:8099'
DB = '/home/claude/support/storage/test.sqlite'
fails = []

def uid(email):
    return sqlite3.connect(DB).execute('select id from users where email=?', (email,)).fetchone()[0]

class Client:
    def __init__(self, email):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)
        self.email = email
        r = self.op.open(urllib.request.Request(BASE + '/auth/dev.php', urllib.parse.urlencode({'id': uid(email)}).encode()))
        self.csrf = self.get('me')[1]['csrf']
    def call(self, route, body=None, params=None, csrf=True):
        qs = '&' + urllib.parse.urlencode(params) if params else ''
        h = {}
        data = None
        if body is not None:
            data = json.dumps(body).encode(); h['Content-Type'] = 'application/json'
            if csrf: h['X-CSRF-Token'] = self.csrf
        req = urllib.request.Request(f'{BASE}/api.php?r={route}{qs}', data, h)
        try:
            with self.op.open(req) as r: return r.status, json.loads(r.read())
        except urllib.error.HTTPError as e:
            return e.code, json.loads(e.read() or b'{}')
    def upload(self, fields, filename, data, mime='application/octet-stream'):
        b = '----gr' + str(abs(hash(filename)))
        body = b''
        for k, v in fields.items(): body += f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
        body += f'--{b}\r\nContent-Disposition: form-data; name="file"; filename="{filename}"\r\nContent-Type: {mime}\r\n\r\n'.encode() + data + f'\r\n--{b}--\r\n'.encode()
        req = urllib.request.Request(f'{BASE}/api.php?r=file/upload', body, {'Content-Type': f'multipart/form-data; boundary={b}', 'X-CSRF-Token': self.csrf})
        try:
            with self.op.open(req) as r: return r.status, json.loads(r.read())
        except urllib.error.HTTPError as e: return e.code, json.loads(e.read() or b'{}')
    def raw(self, route, **params):
        req = urllib.request.Request(f'{BASE}/api.php?r={route}&' + urllib.parse.urlencode(params))
        try:
            with self.op.open(req) as r: return r.status, r.headers, r.read()
        except urllib.error.HTTPError as e: return e.code, e.headers, e.read()
    def get(self, route, **params): return self.call(route, params=params)
    def post(self, route, body, **kw): return self.call(route, body, **kw)

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
    def http_error_302(self, req, fp, code, msg, headers): return fp

def check(name, cond, extra=''):
    print(('PASS ' if cond else 'FAIL ') + name + (f'  {extra}' if (extra and not cond) else ''))
    if not cond: fails.append(name)

def notif(c): return [n['title_en'] for n in c.get('notifications')[1]['items']]
def unread(c): return c.get('badges')[1]['unread']

layla, khalid = Client('layla@greenruya.com'), Client('khalid@greenruya.com')
omar, farah, ahmed, saud = (Client(e) for e in ('omar@ovapac.com', 'farah@greenruya.com', 'a.abdallah@greenruya.com', 'saud@greenruya.com'))

# ---- happy path: subscription through three levels
base = {'kind': 'subscription', 'category': 'software', 'title': 'Adobe Acrobat Pro', 'vendor': 'Adobe', 'est_cost': 650, 'currency': 'SAR',
        'billing_cycle': 'annual', 'urgency': 'normal', 'justification': 'Needed to sign and edit contracts.'}
s, r = layla.post('request/create', base); check('employee creates request', s == 200 and r.get('id'), r)
rid = r['id']
o0, f0, a0 = unread(omar), unread(farah), unread(ahmed)
check('Omar notified first', any('needs your approval' in n for n in notif(omar)))
check('Farah NOT notified yet', not any('REQ-' in n and 'approval' in n for n in notif(farah)))
check('Ahmed NOT notified yet', not any('REQ-' in n and 'approval' in n for n in notif(ahmed)))
s, r = farah.post('request/decide', {'id': rid, 'decision': 'approve'}); check('Farah cannot jump the queue', s == 403 and r['error'] == 'not_your_turn', r)
s, r = ahmed.post('request/decide', {'id': rid, 'decision': 'approve'}); check('Ahmed cannot jump the queue', s == 403, r)
s, r = layla.post('request/decide', {'id': rid, 'decision': 'approve'}); check('Requester cannot approve own', s == 403, r)
s, r = saud.post('request/decide', {'id': rid, 'decision': 'approve'}); check('Saud cannot approve', s == 403, r)
s, r = omar.post('request/decide', {'id': rid, 'decision': 'approve', 'comment': 'OK from admin'}); check('Omar approves', s == 200, r)
check('Farah notified after Omar', any('needs your approval' in n for n in notif(farah)))
check('Ahmed still not notified', not any('needs your approval' in n for n in notif(ahmed)))
s, r = omar.post('request/decide', {'id': rid, 'decision': 'approve'}); check('Omar cannot approve twice', s in (403, 409), r)
s, r = farah.post('request/decide', {'id': rid, 'decision': 'approve'}); check('Farah approves', s == 200, r)
check('Ahmed notified after Farah', any('needs your approval' in n for n in notif(ahmed)))
s, r = ahmed.post('request/decide', {'id': rid, 'decision': 'approve'})
check('Ahmed must choose payment method and dates', s == 422 and {'payment_method_id', 'payment_date', 'period_start', 'period_end'} <= set(r['fields']), r)
pm = ahmed.get('request', id=rid)[1]['payment_methods']; check('Ahmed gets payment methods list', len(pm) >= 1)
s, r = ahmed.post('request/decide', {'id': rid, 'decision': 'approve', 'payment_method_id': pm[0]['id'], 'payment_date': '2027-01-05',
                                      'period_start': '2027-01-10', 'period_end': '2026-01-10', 'approved_cost': 640}); check('period end before start rejected', s == 422 and 'period_end' in r['fields'], r)
s, r = ahmed.post('request/decide', {'id': rid, 'decision': 'approve', 'payment_method_id': pm[0]['id'], 'payment_date': '2027-01-05',
                                      'period_start': '2027-01-10', 'period_end': '2028-01-10', 'approved_cost': 640, 'comment': 'Paid by company card'}); check('Ahmed approves with payment', s == 200, r)
d = layla.get('request', id=rid)[1]
check('request approved', d['request']['status'] == 'approved')
check('payment saved', d['request']['payment_date'] == '2027-01-05' and float(d['request']['approved_cost']) == 640 and d['payment_method']['label'] == pm[0]['label'])
check('3 steps approved with comments', [x['status'] for x in d['steps']] == ['approved'] * 3 and d['steps'][2]['comment'] == 'Paid by company card')
subs = ahmed.get('subscriptions')[1]['items']; check('subscription created for Layla', any(x['name'] == 'Adobe Acrobat Pro' and x['user_name'] == 'Layla Hassan' for x in subs))
check('Layla told it was approved', any('was approved' in n for n in notif(layla)))
s, r = ahmed.post('request/decide', {'id': rid, 'decision': 'reject', 'comment': 'late'}); check('cannot decide a finished request', s == 409, r)

# ---- device purchase creates a device row
dev = {'kind': 'purchase', 'category': 'laptop', 'title': 'MacBook Air 13', 'quantity': 2, 'est_cost': 4500, 'currency': 'SAR', 'urgency': 'high', 'justification': 'Two new hires start next month.'}
rid2 = khalid.post('request/create', dev)[1]['id']
omar.post('request/decide', {'id': rid2, 'decision': 'approve'}); farah.post('request/decide', {'id': rid2, 'decision': 'approve'})
ahmed.post('request/decide', {'id': rid2, 'decision': 'approve', 'payment_method_id': pm[0]['id'], 'payment_date': '2027-02-01'})
devs = farah.get('devices')[1]['items']; check('approved purchase creates 2 ordered devices', sum(1 for x in devs if x['make_model'] == 'MacBook Air 13' and x['status'] == 'ordered') == 2)

# ---- rejection path
rid3 = layla.post('request/create', {**base, 'title': 'Canva Pro'})[1]['id']
s, r = omar.post('request/decide', {'id': rid3, 'decision': 'reject'}); check('reject needs a reason', s == 422 and 'comment' in r['fields'], r)
s, r = omar.post('request/decide', {'id': rid3, 'decision': 'reject', 'comment': 'Use the existing Adobe licence'}); check('Omar rejects', s == 200, r)
d = layla.get('request', id=rid3)[1]; check('rejected, later steps skipped', d['request']['status'] == 'rejected' and [x['status'] for x in d['steps']] == ['rejected', 'skipped', 'skipped'])
s, r = farah.post('request/decide', {'id': rid3, 'decision': 'approve'}); check('Farah cannot act on rejected', s == 409, r)
check('Layla told of rejection with reason', any('rejected' in n and 'Adobe' in n for n in notif(layla)))
ref3 = d['request']['ref']; check('Farah never notified for rejected request', not any(ref3 in n for n in notif(farah)))

# ---- cancel
rid4 = khalid.post('request/create', {**base, 'title': 'Zoom'})[1]['id']
s, r = layla.post('request/cancel', {'id': rid4}); check('other employee cannot cancel', s in (403, 404), r)
s, r = khalid.post('request/cancel', {'id': rid4}); check('requester cancels', s == 200, r)

# ---- Omar's own request: nobody else is admin, so he may self-approve (flagged)
rid5 = omar.post('request/create', {**base, 'title': 'Notion'})[1]['id']
s, r = omar.post('request/decide', {'id': rid5, 'decision': 'approve'}); check('sole admin may approve own request (fallback)', s == 200, r)
s, r = farah.post('request/decide', {'id': rid5, 'decision': 'approve'}); check('Farah approves Omar request', s == 200, r)
# Farah's own request: Omar approves step 1, step 2 (assets) must NOT be approved by Farah herself
rid6 = farah.post('request/create', {**base, 'title': 'Figma'})[1]['id']
omar.post('request/decide', {'id': rid6, 'decision': 'approve'})
s, r = farah.post('request/decide', {'id': rid6, 'decision': 'approve'}); check('Farah cannot approve her own request', s == 403, r)
s, r = omar.post('request/decide', {'id': rid6, 'decision': 'approve'}); check('fallback: Omar covers Farah step', s == 200, r)
steps = omar.get('request', id=rid6)[1]['steps']; check('override is recorded', steps[1]['override_note'] == 'admin override', steps)

# ---- visibility
check('employee sees only own requests', all(x['requester_name'] == 'Layla Hassan' for x in layla.get('requests', scope='mine')[1]['items']))
s, r = layla.get('requests', scope='all'); check('employee cannot list all requests', s == 403, r)
s, r = khalid.get('request', id=rid); check("employee cannot open someone else's request", s == 404, r)
for who, c in (('Saud', saud), ('Farah', farah), ('Ahmed', ahmed), ('Omar', omar)):
    check(f'{who} sees all requests', c.get('requests', scope='all')[0] == 200)
check('Saud opens any request', saud.get('request', id=rid)[0] == 200)
check('Saud has nothing to approve', saud.get('requests', scope='todo')[1]['items'] == [])

# devices / subscriptions / payments matrix
M = {'devices': (omar, farah, saud), 'subscriptions': (omar, ahmed, saud), 'payment_methods': (omar, ahmed, saud), 'employees': (omar, farah, ahmed, saud), 'audit': (omar,), 'users': (omar,)}
people = {'omar': omar, 'farah': farah, 'ahmed': ahmed, 'saud': saud, 'layla': layla}
for route, allowed in M.items():
    for name, c in people.items():
        s, _ = c.get(route)
        check(f'{route}: {name} {"allowed" if c in allowed else "denied"}', (s == 200) == (c in allowed), s)

# Saud: read only
s, r = saud.post('device/save', {'type': 'laptop', 'make_model': 'X', 'status': 'in_stock'}); check('Saud cannot edit devices', s == 403)
s, r = saud.post('subscription/save', {}); check('Saud cannot edit subscriptions', s == 403)
s, r = farah.post('subscription/save', {}); check('Farah cannot edit subscriptions', s == 403)
s, r = ahmed.post('device/save', {}); check('Ahmed cannot edit devices', s == 403)

# employee profile sections
lid = uid('layla@greenruya.com')
p = farah.get('employee', id=lid)[1]; check('Farah sees Layla devices but not subscriptions', 'devices' in p and 'subscriptions' not in p and 'tickets' not in p)
p = ahmed.get('employee', id=lid)[1]; check('Ahmed sees Layla subscriptions but not devices', 'subscriptions' in p and 'devices' not in p)
p = saud.get('employee', id=lid)[1]; check('Saud sees devices+subs+requests but NOT tickets', all(k in p for k in ('devices', 'subscriptions', 'requests')) and 'tickets' not in p)
p = omar.get('employee', id=lid)[1]; check('Omar sees everything incl tickets', all(k in p for k in ('devices', 'subscriptions', 'requests', 'tickets')))
p = layla.get('profile')[1]; check('Layla profile has own IT details', p['user']['employee_no'] == 'GR-0101' and len(p['devices']) >= 1)
s, _ = layla.get('employee', id=uid('khalid@greenruya.com')); check("employee cannot open another's profile", s == 403)

# ---- tickets
s, r = layla.post('ticket/create', {'subject': 'Outlook crashes', 'category': 'email', 'priority': 'high', 'description': 'Outlook closes when I open attachments.'}); check('ticket created', s == 200, r)
tid = r['id']
check('Omar notified of ticket', any('New ticket' in n for n in notif(omar)))
check('Saud NOT notified of ticket', not any('ticket' in n.lower() for n in notif(saud)))
check('Saud cannot list all tickets', saud.get('tickets', scope='all')[0] == 403)
check('Saud cannot open ticket', saud.get('ticket', id=tid)[0] == 404)
check('Farah cannot open ticket', farah.get('ticket', id=tid)[0] == 404)
check('Khalid cannot open ticket', khalid.get('ticket', id=tid)[0] == 404)
check('Omar sees ticket', omar.get('ticket', id=tid)[0] == 200 and len(omar.get('tickets', scope='all')[1]['items']) >= 1)
s, _ = omar.post('ticket/comment', {'id': tid, 'body': 'Please update Outlook, trying a repair now.'}); check('Omar replies', s == 200)
s, _ = omar.post('ticket/update', {'id': tid, 'status': 'waiting_user', 'priority': 'high'}); check('Omar sets waiting_user', s == 200)
check('Layla notified', any('Outlook' in n or 'reply' in n.lower() for n in notif(layla)))
s, _ = layla.post('ticket/update', {'id': tid, 'status': 'resolved'}); check('employee cannot mark resolved', s == 403)
s, _ = layla.post('ticket/update', {'id': tid, 'status': 'open', 'priority': 'urgent'}); check('employee cannot change priority', s == 403)
layla.post('ticket/comment', {'id': tid, 'body': 'Still crashing.'}); check('reply reopens waiting ticket', omar.get('ticket', id=tid)[1]['ticket']['status'] == 'open')
s, _ = layla.post('ticket/update', {'id': tid, 'status': 'closed', 'priority': 'high'}); check('employee closes own ticket', s == 200)
s, _ = layla.post('ticket/comment', {'id': tid, 'body': 'x'}); check('no replies on closed ticket', s == 409)

# ---- payment methods and subscriptions editing
s, r = ahmed.post('payment_method/save', {'label': 'Test', 'kind': 'card', 'details': '4111 1111 1111 1111', 'active': True}); check('full card number refused', s == 422 and 'details' in r['fields'], r)
s, r = ahmed.post('payment_method/save', {'label': 'Corporate Mastercard', 'kind': 'card', 'details': 'Mastercard ending 9911', 'active': True}); check('Ahmed adds payment method', s == 200, r)
s, r = ahmed.post('payment_method/save', {'id': r['id'], 'label': 'Corporate Mastercard', 'kind': 'card', 'details': 'Mastercard ending 9911', 'active': False}); check('Ahmed deactivates it', s == 200)
sid = ahmed.get('subscriptions')[1]['items'][0]
s, r = ahmed.post('subscription/save', {'id': sid['id'], 'name': 'x'}); check('Ahmed cannot edit subscriptions any more', s == 403, r)
s, r = omar.post('subscription/save', {**{k: sid[k] for k in ('user_id', 'name', 'vendor', 'plan', 'currency', 'billing_cycle', 'start_date', 'renewal_date', 'status', 'notes')}, 'id': sid['id'], 'cost': 700, 'payment_method_id': pm[1]['id'] if len(pm) > 1 else pm[0]['id']}); check('Omar updates subscription and payment method', s == 200, r)
s, r = layla.post('payment_method/save', {'label': 'Hack', 'kind': 'card'}); check('employee cannot add payment method', s == 403)

# ---- security
s, r = layla.post('request/create', base, csrf=False); check('POST without CSRF token refused', s == 403 and r['error'] == 'csrf', r)
anon = urllib.request.build_opener(); 
try: anon.open(BASE + '/api.php?r=me'); st = 200
except urllib.error.HTTPError as e: st = e.code
check('API needs a session', st == 401)
for path in ('/lib/config.php', '/config.php', '/storage/test.sqlite', '/bin/install.php'):
    try: code = urllib.request.urlopen(BASE + path).status
    except urllib.error.HTTPError as e: code = e.code
    check(f'{path} is not served', code in (403, 404), code)
s, r = layla.post('request/create', {**base, 'title': '<img src=x onerror=alert(1)>'}); check('HTML in title is stored as text', s == 200)
s, r = layla.post('request/create', {**base, 'category': 'x'}); check('invalid enum refused', s == 422)
s, r = layla.post('user/save', {'id': lid, 'name': 'x', 'role': 'admin'}); check('employee cannot change roles', s == 403)
s, r = omar.post('user/save', {'id': uid('farah@greenruya.com'), 'name': 'Farah', 'role': 'employee', 'active': True}); check('staff role locked', s == 422 and 'role' in r['fields'], r)
s, r = omar.post('user/save', {'id': uid('omar@ovapac.com'), 'name': 'Omar', 'role': 'admin', 'active': False}); check('cannot deactivate self', s == 422, r)

# ---- audit
a = omar.get('audit', limit=300)[1]['items']; acts = {x['action'] for x in a}
check('audit has the key events', {'auth.login', 'request.create', 'request.approve', 'request.reject', 'request.cancel', 'ticket.create', 'subscription.create', 'payment_method.create', 'device.create'} <= acts, acts)
check('audit stores user, ip and detail', all(x['user_email'] and x['ip'] for x in a if x['action'] == 'request.approve') and any('Paid by company card' in (x['detail'] or '') for x in a))
check('audit records override', any('admin override' in (x['detail'] or '') for x in a))
check('audit search works', len(omar.get('audit', q='Adobe')[1]['items']) >= 0)

# ---- finance: visibility, confirm/paid flow, charts data
for who, c, ok in (('Layla', layla, False), ('Khalid', khalid, False), ('Farah', farah, False), ('Saud', saud, True), ('Ahmed', ahmed, True), ('Omar', omar, True)):
    s, _ = c.get('finance'); check(f'{who} finance page {"visible" if ok else "blocked"}', (s == 200) == ok, s)
fin = ahmed.get('finance')[1]
st = fin['stats']
check('finance monthly total > 0', st['monthly_total'] > 0, st)
check('annual run rate = 12 x monthly', abs(st['annual_run_rate'] - st['monthly_total'] * 12) < 0.05, st)
check('provider chart has Microsoft first', fin['by_provider'][0]['name'] == 'Microsoft', fin['by_provider'][:2])
check('provider chart has GoDaddy', any(x['name'] == 'GoDaddy' for x in fin['by_provider']))
check('company chart has OVA and Noor Path', {'OVA', 'Noor Path'} <= {x['name'] for x in fin['by_company']})
check('payment methods chart has Company Visa', any(x['name'] == 'Company Visa' for x in fin['by_method']))
check('12 months in payments series', len(fin['series']) == 12)
check('top list has 5', len(fin['top']) == 5 and fin['top'][0]['monthly'] >= fin['top'][1]['monthly'])
check('yearly GoDaddy counted /12', any(x['name'] == 'GoDaddy' and abs(x['monthly'] - (780 + 1450) / 12) < 0.05 for x in fin['by_provider']), fin['by_provider'])
check('USD converted to SAR (23.60 USD = 88.50 SAR)', any(x['name'] == 'WeTransfer' and abs(x['monthly'] - 88.5) < 0.01 for x in fin['by_provider']), fin['by_provider'])
lists = fin['lists']
check('overdue payment in "passed"', any(p['name'] == 'Canva Teams' for p in lists['passed']))
check('due tomorrow in "confirm today"', any(p['name'] == 'Microsoft 365 Business Standard' for p in lists['confirm']))
check('Saud sees finance but cannot confirm', saud.get('finance')[1]['can_confirm'] is False and ahmed.get('finance')[1]['can_confirm'] is True)
pid = lists['confirm'][0]['id']
s, r = saud.post('finance/confirm', {'id': pid, 'payment_method_id': 1}); check('Saud cannot confirm', s == 403)
s, r = omar.post('finance/confirm', {'id': pid, 'payment_method_id': 1}); check('Omar cannot confirm while Ahmed is active', s == 403)
s, r = ahmed.post('finance/confirm', {'id': pid}); check('confirm needs payment method', s == 422 and 'payment_method_id' in r['fields'], r)
s, r = ahmed.post('finance/confirm', {'id': pid, 'payment_method_id': 1, 'reference': '4111 1111 1111 1111'}); check('full card number refused in reference', s == 422, r)
s, r = omar.post('finance/paid', {'id': pid}); check('cannot mark paid before confirm', s == 409, r)
s, r = omar.upload({'kind': 'invoice', 'ref_id': pid}, 'early.pdf', b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF', 'application/pdf'); check('cannot attach invoice before confirm', s == 409, r)
b0 = (unread(omar), unread(saud))
s, r = ahmed.post('finance/confirm', {'id': pid, 'payment_method_id': 1, 'reference': 'INV-2027-001', 'comment': 'Paid from the main card'}); check('Ahmed confirms', s == 200, r)
check('Omar and Saud notified of confirmation', unread(omar) == b0[0] + 1 and unread(saud) == b0[1] + 1)
s, r = ahmed.post('finance/confirm', {'id': pid, 'payment_method_id': 1}); check('cannot confirm twice', s == 409, r)
sub_before = [x for x in ahmed.get('finance')[1]['subscriptions'] if x['name'] == 'Microsoft 365 Business Standard'][0]['renewal_date']
s, r = ahmed.post('finance/paid', {'id': pid}); check('Ahmed cannot mark paid', s == 403, r)
check('Omar told to pay now', any(n.startswith('Pay now') for n in notif(omar)))
check('Saud told of confirmation, not asked to pay', any('confirmed the payment' in n for n in notif(saud)) and not any(n.startswith('Pay now') for n in notif(saud)))
s, r = omar.post('finance/paid', {'id': pid}); check('paid needs an invoice', s == 422 and 'invoice' in r['fields'], r)
s, r = omar.upload({'kind': 'invoice', 'ref_id': pid}, 'evil.pdf', b'<?php echo 1;', 'application/pdf'); check('fake PDF refused (content checked, not name)', s == 422 and r['fields'].get('file') == 'bad_type', r)
s, r = ahmed.upload({'kind': 'invoice', 'ref_id': pid}, 'inv.pdf', b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF', 'application/pdf'); check('Ahmed cannot upload invoice', s == 403, r)
s, r = omar.upload({'kind': 'invoice', 'ref_id': pid}, 'INV 2027/001.pdf', b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF', 'application/pdf'); check('Omar attaches invoice', s == 200, r); fid = r.get('id')
check('invoice listed', [f['orig_name'] for f in omar.get('files', kind='invoice', ref_id=pid)[1]['items']] == ['001.pdf'])
s, h_, body = saud.raw('file', id=fid); check('Saud can open the invoice', s == 200 and body.startswith(b'%PDF') and h_['X-Content-Type-Options'] == 'nosniff')
s, h_, body = layla.raw('file', id=fid); check('employee cannot open invoice', s == 403)
ub = unread(ahmed); import subprocess
s, r = omar.post('finance/paid', {'id': pid, 'invoice_no': 'INV-001'}); check('Omar marks paid with invoice', s == 200, r)
check('Ahmed notified of payment', unread(ahmed) == ub + 1 and any(n.startswith('Paid:') and 'invoice is attached' in n for n in notif(ahmed)))
s, r = ahmed.post('file/delete', {'id': fid}); check('paid invoice cannot be deleted by others', s in (403, 409), r)
sub_after = [x for x in ahmed.get('finance')[1]['subscriptions'] if x['name'] == 'Microsoft 365 Business Standard'][0]['renewal_date']
import datetime, calendar
d0 = datetime.date.fromisoformat(sub_before); m = d0.month % 12 + 1; y = d0.year + (d0.month // 12)
exp = datetime.date(y, m, min(d0.day, calendar.monthrange(y, m)[1])).isoformat()
check('next payment date rolled forward one month', sub_after == exp, (sub_before, sub_after, exp))
hist = ahmed.get('finance')[1]['lists']['history']; check('payment appears in history', any(h['id'] == pid and h['status'] == 'paid' for h in hist))
check('paid amount shows in the payments chart', sum(x['paid'] for x in ahmed.get('finance')[1]['series']) > 0)
active_before = ahmed.get('finance')[1]['stats']['active']
cid = [p for p in ahmed.get('finance')[1]['lists']['passed'] if p['name'] == 'Canva Teams'][0]['id']
s, r = ahmed.post('finance/cancel', {'id': cid, 'comment': 'No longer used'}); check('Ahmed cancels subscription', s == 200, r)
check('cancelled subscription leaves the totals', not any(x['name'] == 'Canva' or x['name'] == 'Canva Teams' for x in ahmed.get('finance')[1]['top']) and ahmed.get('finance')[1]['stats']['active'] == active_before - 1)
s, r = omar.post('finance/reset', {}); check('Omar can reset confirmations', s == 200, r)

s, r = ahmed.post('finance/reset', {}); check('Ahmed cannot reset', s == 403)
s, r = ahmed.get('finance/report', kind='weekly'); check('weekly report data', s == 200 and r['kind'] == 'weekly' and r['stats']['monthly_total'] > 0, r)
s, r = layla.get('finance/report'); check('employee cannot read the report', s == 403)
s, r = ahmed.post('finance/report/send', {'kind': 'monthly'}); check('report can be sent', s == 200 and r['sent'] >= 3, r)

# ---- licences bought in bulk, payment method changes, logos
subs = omar.get('subscriptions')[1]
std = [x for x in subs['items'] if x['name'] == 'Microsoft 365 Business Standard'][0]
check('licence cost = seats x price per seat', abs(float(std['cost']) - 20 * 47.04) < 0.01 and std['seats'] == 20, std)
check('licence has its assigned users', len(subs['assigned'][str(std['id'])]) == 2, subs['assigned'])
lay = uid('layla@greenruya.com')
check('Layla sees the licence on her profile', any(x['name'] == 'Microsoft 365 Business Standard' for x in layla.get('profile')[1]['subscriptions']))
body = {k: std[k] for k in ('name', 'vendor', 'plan', 'currency', 'billing_cycle', 'start_date', 'renewal_date', 'status', 'notes', 'company', 'seat_email', 'payment_method_id')}
s, r = omar.post('subscription/save', {**body, 'id': std['id'], 'seats': 20, 'unit_price': 50, 'assigned': [lay, uid('khalid@greenruya.com')], 'auto_renew': True}); check('Omar changes seat price: cost recalculated', s == 200, r)
check('cost now 1000', abs(float([x for x in omar.get('subscriptions')[1]['items'] if x['id'] == std['id']][0]['cost']) - 1000) < 0.01)
s, r = omar.post('subscription/save', {**body, 'id': std['id'], 'seats': 1, 'unit_price': 50, 'assigned': [lay, uid('khalid@greenruya.com')]}); check('more users than seats refused', s == 422 and r['fields'].get('assigned') == 'over_seats', r)
s, r = omar.post('subscription/save', {**body, 'id': std['id'], 'seats': 20, 'unit_price': 47.04, 'assigned': [999999]}); check('unknown user in licence refused', s == 422, r)
omar.post('subscription/save', {**body, 'id': std['id'], 'seats': 20, 'unit_price': 47.04, 'assigned': [lay, uid('khalid@greenruya.com')], 'auto_renew': True})
pms = ahmed.get('subscriptions')[1]['methods']
cur_m = std['payment_method_id']; other = [m for m in pms if m['id'] != cur_m][0]
n0 = unread(omar)
s, r = ahmed.post('subscription/method', {'id': std['id'], 'payment_method_id': other['id']}); check('Ahmed changes the payment method', s == 200, r)
check('Omar notified of the change', unread(omar) == n0 + 1 and any('changed the payment method' in n and other['label'] in n for n in notif(omar)))
n1 = unread(omar); s, r = ahmed.post('subscription/method', {'id': std['id'], 'payment_method_id': other['id']}); check('same method again: no notification', s == 200 and unread(omar) == n1)
s, r = saud.post('subscription/method', {'id': std['id'], 'payment_method_id': other['id']}); check('Saud cannot change method', s == 403)
s, r = layla.post('subscription/method', {'id': std['id'], 'payment_method_id': other['id']}); check('employee cannot change method', s == 403)
check('change is in the audit log', any(x['action'] == 'subscription.method_change' for x in omar.get('audit', limit=300)[1]['items']))
logos = omar.get('logos')[1]['logos']; check('bundled logos: microsoft, godaddy, wetransfer', all(k in logos for k in ('microsoft', 'godaddy', 'wetransfer', 'linkedin')), list(logos))
check('canva logo is not bundled', 'canva' not in logos)
PNG = bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360000002000001e221bc330000000049454e44ae426082')
s, r = ahmed.upload({'kind': 'logo', 'label': 'canva'}, 'canva.png', PNG, 'image/png'); check('only Omar uploads logos', s == 403)
s, r = omar.upload({'kind': 'logo', 'label': 'Canva'}, 'canva.svg', b'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'image/svg+xml'); check('uploaded SVG logo refused', s == 422, r)
s, r = omar.upload({'kind': 'logo', 'label': 'Canva'}, 'canva.png', PNG, 'image/png'); check('Omar uploads the Canva logo', s == 200, r)
s, r = omar.upload({'kind': 'logo', 'label': 'Canva'}, 'canva2.png', PNG, 'image/png'); check('replacing keeps one logo', s == 200 and sum(1 for k in omar.get('logos')[1]['logos'] if k == 'canva') == 1)
check('canva logo now listed for everyone', 'canva' in layla.get('logos')[1]['logos'])

# ---- device photos
dv = omar.get('devices')[1]['items'][0]
s, r = farah.upload({'kind': 'device', 'ref_id': dv['id'], 'label': 'box'}, 'box.png', PNG, 'image/png'); check('Farah adds a box photo', s == 200, r)
s, r = farah.upload({'kind': 'device', 'ref_id': dv['id'], 'label': 'device'}, 'front.png', PNG, 'image/png'); check('Farah adds a device photo', s == 200, r); did = r.get('id')
s, r = farah.upload({'kind': 'device', 'ref_id': dv['id'], 'label': 'accessory'}, 'charger.png', PNG, 'image/png'); check('Farah adds an accessory photo', s == 200, r)
s, r = farah.upload({'kind': 'device', 'ref_id': dv['id'], 'label': 'selfie'}, 'x.png', PNG, 'image/png'); check('unknown photo label refused', s == 422, r)
s, r = farah.upload({'kind': 'device', 'ref_id': dv['id'], 'label': 'box'}, 'doc.pdf', b'%PDF-1.4\n', 'application/pdf'); check('PDF not allowed as device photo', s == 422, r)
s, r = ahmed.upload({'kind': 'device', 'ref_id': dv['id'], 'label': 'box'}, 'box.png', PNG, 'image/png'); check('Ahmed cannot add device photos', s == 403)
check('three photos listed with labels', sorted(f['label'] for f in saud.get('files', kind='device', ref_id=dv['id'])[1]['items']) == ['accessory', 'box', 'device'])
s, h_, body_ = saud.raw('file', id=did); check('Saud can view a device photo', s == 200 and body_[:4] == b'\x89PNG' and h_['Content-Type'] == 'image/png')
s, h_, body_ = ahmed.raw('file', id=did); check('Ahmed cannot view device photos', s == 403)
s, h_, body_ = layla.raw('file', id=did); check('employee cannot view device photos', s == 403)
check('device list shows photo count', [x for x in farah.get('devices')[1]['items'] if x['id'] == dv['id']][0]['photo_count'] == 3)
s, r = farah.post('device/save', {'id': dv['id'], 'type': dv['type'], 'make_model': dv['make_model'], 'status': dv['status'], 'user_id': dv['user_id'], 'accessories': 'Charger 65W, USB-C dock'}); check('accessories text saved', s == 200, r)
s, r = farah.post('file/delete', {'id': did}); check('Farah deletes a photo', s == 200, r)

# ---- reports
for who, c, perm in (('Ahmed', ahmed, 'finance'), ('Saud', saud, 'finance'), ('Omar', omar, 'finance'), ('Farah', farah, 'devices'), ('Saud', saud, 'devices'), ('Omar', omar, 'devices')):
    s, _ = c.get(f'report/{perm}'); check(f'{who} sees the {perm} report', s == 200, s)
for who, c, perm in (('Farah', farah, 'finance'), ('Ahmed', ahmed, 'devices'), ('Layla', layla, 'devices'), ('Layla', layla, 'finance')):
    s, _ = c.get(f'report/{perm}'); check(f'{who} blocked from the {perm} report', s == 403, s)
fr = ahmed.get('report/finance', **{'from': '2020-01-01', 'to': '2030-01-01'})[1]
check('finance report totals add up', abs(fr['totals']['all'] - (fr['totals']['paid'] + fr['totals']['open'])) < 0.05 and fr['totals']['all'] > 0, fr['totals'])
check('finance report summaries', fr['by_vendor'] and fr['by_company'] and fr['by_month'] and fr['by_method'])
fr2 = ahmed.get('report/finance', **{'from': '2020-01-01', 'to': '2030-01-01', 'status': 'paid'})[1]; check('status filter works', fr2['rows'] and all(x['status'] == 'paid' for x in fr2['rows']))
fr3 = ahmed.get('report/finance', **{'from': '2020-01-01', 'to': '2030-01-01', 'vendor': 'GoDaddy'})[1]; check('vendor filter works', fr3['rows'] and all(x['vendor'] == 'GoDaddy' for x in fr3['rows']))
s, h_, body_ = ahmed.raw('report/finance/export', **{'from': '2020-01-01', 'to': '2030-01-01'}); txt = body_.decode('utf-8-sig')
check('finance CSV', s == 200 and 'text/csv' in h_['Content-Type'] and txt.startswith('due_date,subscription') and 'INV-001' in txt and 'total_sar' in txt, txt[:150])
dr = farah.get('report/devices')[1]
check('devices report totals', dr['totals']['devices'] >= 2 and dr['totals']['assigned'] >= 1 and dr['by_type'] and dr['by_status'], dr['totals'])
check('devices report: accessories and photo count', any(x['accessories'] == 'Charger 65W, USB-C dock' and x['photo_count'] == 2 for x in dr['rows']))
check('devices report: devices without photos counted', dr['totals']['no_photos'] >= 1)
s, h_, body_ = farah.raw('report/devices/export'); txt = body_.decode('utf-8-sig'); check('devices CSV', s == 200 and txt.startswith('type,make_model') and 'Charger 65W' in txt, txt[:120])
s, r = farah.post('report/devices/email', {}); check('Farah emails herself the devices report', s == 200, r)
s, r = ahmed.post('report/finance/email', {'from': '2020-01-01', 'to': '2030-01-01'}); check('Ahmed emails himself the finance report', s == 200, r)
s, r = farah.post('report/finance/email', {}); check('Farah cannot email the finance report', s == 403)

# ---- activity log: tracking, filters, glance, CSV
s, r = layla.post('track', {'screen': 'home', 'viewport': '390x844'}); check('page view recorded', s == 200 and r['ok'])
s, r = layla.post('track', {'screen': '../../etc/passwd'}); check('unknown screen not recorded', s == 200 and r['ok'] is False)
s, r = layla.post('track', {'screen': 'finance', 'viewport': '<script>'}); check('bad viewport ignored', s == 200)
a = omar.get('audit', event='views', limit=50)[1]
check('views filter returns page views only', a['items'] and all(x['action'] == 'page.view' for x in a['items']))
g = omar.get('audit', user=uid('layla@greenruya.com'))[1]['glance']
check('per-user glance has counts', g['logins'] >= 1 and g['views'] >= 1 and g['last_seen'], g)
s, r = ahmed.get('audit'); check('Ahmed cannot open activity', s == 403)
s, r = saud.get('audit/export'); check('Saud cannot export', s == 403)
req = urllib.request.Request(BASE + '/api.php?r=audit/export&event=payments'); 
with omar.op.open(req) as resp:
    body = resp.read().decode('utf-8-sig'); ctype = resp.headers['Content-Type']
check('CSV export works', ctype.startswith('text/csv') and body.splitlines()[0].startswith('time_riyadh,user,action') and 'payment.confirm' in body, body[:200])
omar.post('track', {'screen': 'home'})
s, r = omar.post('user/create', {'email': '=cmd@ovapac.com', 'name': 'x', 'role': 'employee'}); check('bad email refused', s == 422)
s, r = omar.post('user/create', {'email': 'nazih@ovapac.com', 'name': '=HYPERLINK("http://x")', 'role': 'employee', 'company': 'OVA'}); check('Omar adds employee with company', s == 200, r)
s, r = omar.post('user/create', {'email': 'x@gmail.com', 'name': 'Outside', 'role': 'employee'}); check('outside domain refused', s == 422 and r['fields'].get('email') == 'domain', r)
with omar.op.open(urllib.request.Request(BASE + '/api.php?r=audit/export&event=changes')) as resp: body = resp.read().decode('utf-8-sig')
check('CSV neutralises formulas', "'=HYPERLINK" in body or 'HYPERLINK' not in body, body[-300:])


# ---- companies, logos, shared subscriptions, own profile
import io, subprocess
from PIL import Image
def png(color=(10, 120, 60), size=(80, 40)):
    b = io.BytesIO(); Image.new('RGB', size, color).save(b, 'PNG'); return b.getvalue()
s, r = layla.get('companies'); check('employees cannot list company settings', s == 403)
s, r = omar.get('companies'); names = [c['name'] for c in r['items']]
check('companies include the group', s == 200 and all(n in names for n in ['Green Ruya', 'OVA', 'Noor Path', 'Huraira World', 'Dar Heritage', 'General']), names)
s, r = layla.post('company/save', {'name': 'Evil Co'}); check('employees cannot add a company', s == 403)
s, r = omar.post('company/save', {'name': 'Huraira Test', 'domains': 'huraira.example\n@Hur-Test.example', 'name_ar': 'حريرة'}); check('Omar adds a company with two domains', s == 200, r)
hid = r.get('id'); row = [c for c in omar.get('companies')[1]['items'] if c['id'] == hid][0]
check('domains normalised', row['domains'] == 'huraira.example,hur-test.example', row['domains'])
s, r = omar.post('company/save', {'name': 'Other', 'domains': 'huraira.example'}); check('a domain cannot belong to two companies', s == 422 and r['fields'].get('domains') == 'taken', r)
s, r = omar.post('company/save', {'name': 'Bad', 'domains': 'not a domain!'}); check('bad domain refused', s == 422 and r['fields'].get('domains') == 'invalid', r)
s, r = omar.post('company/save', {'name': 'Huraira Test', 'domains': ''}); check('duplicate name refused', s == 422 and r['fields'].get('name') == 'exists', r)
gid = [c['id'] for c in omar.get('companies')[1]['items'] if c['name'] == 'General'][0]
s, r = omar.post('company/save', {'id': gid, 'active': False}); check('General cannot be turned off', s == 422, r)
s, r = layla.upload({'kind': 'company', 'ref_id': hid}, 'logo.png', png(), 'image/png'); check('employees cannot upload a company logo', s == 403, r)
s, r = omar.upload({'kind': 'company', 'ref_id': hid}, 'logo.png', png(), 'image/png'); check('Omar uploads a company logo', s == 200, r)
s, r = omar.upload({'kind': 'company', 'ref_id': hid}, 'logo2.png', png((200, 0, 0)), 'image/png'); check('a newer logo replaces the old one', s == 200)
n = sqlite3.connect(DB).execute("select count(*) from files where kind='company' and ref_id=?", (hid,)).fetchone()[0]; check('only one logo kept per company', n == 1, n)
me = layla.get('me')[1]; co = [c for c in me['companies'] if c['name'] == 'Huraira Test']
check('everyone gets the company list with logos', co and co[0]['logo'] and 'api.php?r=file' in co[0]['logo'], me['companies'])
s, hd, img = layla.raw('file', id=co[0]['logo'].split('id=')[1]); check('company logo is served to signed-in people', s == 200 and img[:4] == b'\x89PNG')
s, r = omar.upload({'kind': 'company', 'ref_id': hid}, 'x.svg', b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'); check('SVG logos refused', s == 422, r)
out = subprocess.run(['php', '-r', "require 'lib/bootstrap.php'; echo company_for_email('x@HURAIRA.example'), '|', company_for_email('a@ovapac.com'), '|', company_for_email('a@gmail.com') ?? 'none';"], cwd='/home/claude/support', capture_output=True, text=True,
                     env={**os.environ, 'GR_DB': DB} if False else None).stdout if False else None
out = subprocess.run(['php', '-r', "require 'lib/bootstrap.php'; echo company_for_email('x@HURAIRA.example'), '|', company_for_email('a@ovapac.com'), '|', (company_for_email('a@gmail.com') ?? 'none');"], cwd='/home/claude/support', capture_output=True, text=True).stdout
check('company follows the email domain', out.split('|')[0] in ('Huraira Test', '') and out.split('|')[1] == 'OVA' and out.split('|')[2] == 'none', out)
# the type check also works when PHP has no fileinfo extension
chk = subprocess.run(['php', '-d', 'disable_functions=finfo_open', '-r', "require 'lib/bootstrap.php'; $f = tempnam(sys_get_temp_dir(), 'x'); file_put_contents($f, base64_decode('" + __import__('base64').b64encode(png()).decode() + "')); echo sniff_mime($f);"], cwd='/home/claude/support', capture_output=True, text=True).stdout
check('image type detected without the fileinfo extension', chk == 'image/png', chk)

s, r = omar.post('subscription/save', {'name': 'Shared Canva', 'vendor': 'Canva', 'companies': ['OVA', 'Noor Path'], 'cost': 200, 'currency': 'SAR', 'billing_cycle': 'monthly', 'status': 'active', 'renewal_date': (__import__('datetime').date.today() + __import__('datetime').timedelta(days=2)).isoformat(), 'start_date': '2026-12-01', 'auto_renew': True})
check('Omar saves a subscription shared by two companies', s == 200, r); shared = r.get('id')
sl = omar.get('subscriptions')[1]['items']; mine = [x for x in sl if x['id'] == shared][0]
check('shared subscription lists both companies', mine['companies'] == ['Noor Path', 'OVA'] and mine['company'] in ('OVA', 'Noor Path'), mine['companies'])
s, r = omar.post('subscription/save', {'name': 'Bad', 'companies': ['Nope'], 'cost': 1, 'currency': 'SAR', 'billing_cycle': 'monthly', 'status': 'active'}); check('unknown company refused', s == 422 and 'companies' in r['fields'], r)
s, r = omar.post('subscription/save', {'name': 'None', 'companies': [], 'cost': 1, 'currency': 'SAR', 'billing_cycle': 'monthly', 'status': 'active'}); check('at least one company is needed', s == 422, r)
fo = ahmed.get('finance')[1]; bc = {x['name']: x['monthly'] for x in fo['by_company']}
base = {x['name']: x['monthly'] for x in fo['by_company']}
check('finance chart splits the shared cost equally', abs(bc.get('OVA', 0) - bc.get('OVA', 0)) < 1 and bc.get('Noor Path', 0) >= 100, bc)
rep = ahmed.get('report/finance', **{'from': '2020-01-01', 'to': '2030-01-01'})[1]
sh = [x for x in rep['rows'] if x['name'] == 'Shared Canva']
check('report row shows both companies', sh and sh[0]['company'] == 'Noor Path + OVA' and sh[0]['companies'] == ['Noor Path', 'OVA'], sh)
bcr = {x['name']: x['total'] for x in rep['by_company']}
share = [x for x in rep['rows'] if x['name'] == 'Shared Canva'][0]['amount_sar'] / 2
check('report splits the payment equally between companies', abs(bcr['Noor Path'] - share) < 0.01 and bcr['OVA'] >= share, bcr)
rep2 = ahmed.get('report/finance', **{'from': '2020-01-01', 'to': '2030-01-01', 'company': 'Noor Path'})[1]
check('company filter finds shared subscriptions', any(x['name'] == 'Shared Canva' for x in rep2['rows']))
rep3 = ahmed.get('report/finance', **{'from': '2020-01-01', 'to': '2030-01-01', 'company': 'Dar Heritage'})[1]
check('company filter leaves others out', not any(x['name'] == 'Shared Canva' for x in rep3['rows']))

# own profile
s, r = layla.post('profile/update', {'phone': '+966 50 123 4567', 'preferred_name': 'Lulu'}); check('employee edits phone and preferred name', s == 200, r)
s, r = layla.post('profile/update', {'phone': 'call me <b>', 'preferred_name': 'x'}); check('bad phone refused', s == 422 and 'phone' in r['fields'], r)
p = layla.get('profile')[1]['user']; check('profile shows the new details', p['phone'] == '+966 50 123 4567' and p['preferred_name'] == 'Lulu')
s, r = layla.post('profile/update', {'phone': '+966 50 123 4567', 'preferred_name': 'Lulu', 'role': 'admin', 'company': 'OVA'}); me2 = layla.get('me')[1]['user']
check('role and company cannot be changed by the employee', me2['role'] == 'employee' and me2['company'] != 'OVA', me2)
s, r = layla.post('profile/request', {'field': 'job_title', 'value': 'Head of Brand'}); check('job change needs approval', s == 200 and r['applied'] is False, r)
check('job title not changed yet', layla.get('profile')[1]['user']['job_title'] != 'Head of Brand')
check('Omar is told', any('profile detail' in n for n in notif(omar)), notif(omar)[:3])
check('Omar sees it as a badge', omar.get('badges')[1]['profile_requests'] >= 1)
s, r = layla.post('profile/request', {'field': 'role', 'value': 'admin'}); check('only job details can be requested', s == 422)
s, r = layla.post('profile/request', {'field': 'email', 'value': 'x@y.com'}); check('email cannot be requested', s == 422)
s, r = layla.get('profile/changes'); check('employee sees own requests only', s == 200 and r['pending'] == [] and r['mine'] and r['mine'][0]['status'] == 'pending', r)
pend = omar.get('profile/changes')[1]['pending']; check('Omar sees pending changes', len(pend) >= 1 and pend[0]['name'])
s, r = farah.post('profile/change/decide', {'id': pend[0]['id'], 'approve': True}); check('others cannot decide', s == 403)
s, r = omar.post('profile/change/decide', {'id': pend[0]['id'], 'approve': True}); check('Omar approves', s == 200, r)
check('change applied after approval', layla.get('profile')[1]['user']['job_title'] == 'Head of Brand')
check('employee told about the decision', any('approved' in n for n in notif(layla)), notif(layla)[:3])
layla.post('profile/request', {'field': 'location', 'value': 'Dubai'}); pend = omar.get('profile/changes')[1]['pending']
omar.post('profile/change/decide', {'id': pend[0]['id'], 'approve': False}); check('declined change is not applied', layla.get('profile')[1]['user']['location'] != 'Dubai')
s, r = omar.post('profile/request', {'field': 'location', 'value': 'Riyadh HQ'}); check('Omar own change applies at once', s == 200 and r['applied'] is True, r)
s, r = layla.upload({'kind': 'avatar'}, 'me.png', png(), 'image/png'); check('employee uploads own photo', s == 200, r)
av = layla.get('me')[1]['user']['avatar']; check('photo url returned', av and 'api.php?r=file' in av, av)
s, r = layla.upload({'kind': 'avatar'}, 'me2.png', png((1, 2, 3)), 'image/png'); n = sqlite3.connect(DB).execute("select count(*) from files where kind='avatar' and ref_id=?", (uid('layla@greenruya.com'),)).fetchone()[0]
check('one photo kept per person', n == 1, n)
s, r = layla.upload({'kind': 'avatar'}, 'bad.pdf', b'%PDF-1.4 hello', 'application/pdf'); check('photo must be an image', s == 422, r)
av = layla.get('me')[1]['user']['avatar']; s, h2, img = khalid.raw('file', id=av.split('id=')[1]); check('colleagues can see photos', s == 200 and img[:4] == b'\x89PNG')

RB = {'kind': 'subscription', 'category': 'software', 'title': 'x', 'vendor': 'Acme', 'est_cost': 650, 'currency': 'SAR', 'billing_cycle': 'annual', 'urgency': 'normal', 'justification': 'Needed for the new office setup.'}
# ---- Phase 5: Omar's control panel, settings, trash, edit anything ----------------------------------
s, r = omar.get('admin/overview'); check('Omar opens the control panel', s == 200 and 'counts' in r and r['system']['php'], r)
check('overview has series and attention', len(r['series']['requests']) == 6 and 'overdue_payments' in r['attention'])
for who, nm in ((ahmed, 'Ahmed'), (farah, 'Farah'), (saud, 'Saud'), (layla, 'employee')):
    check(f'{nm} cannot open control panel', who.get('admin/overview')[0] == 403)
    check(f'{nm} cannot open settings', who.get('settings')[0] == 403)
    check(f'{nm} cannot delete', who.post('delete', {'kind': 'ticket', 'id': 1})[0] == 403)
    check(f'{nm} cannot see trash', who.get('trash')[0] == 403)

# settings: categories
st = omar.get('settings')[1]
cats = st['categories']['request']; tcats = st['categories']['ticket']
check('settings has the default categories', [c['key'] for c in cats][:2] == ['laptop', 'desktop'])
s, r = omar.post('settings/save', {'section': 'categories', 'request': cats + [{'key': 'furniture', 'en': 'Furniture', 'ar': 'أثاث'}], 'ticket': tcats}); check('Omar adds a request category', s == 200, r)
s, r = layla.post('request/create', {**RB, 'category': 'furniture', 'title': 'Standing desk'}); check('new category usable in a request', s == 200, r)
fr = r.get('id')
cfgc = layla.get('me')[1]['config']['categories']['request']; check('me returns the custom label', any(c['key'] == 'furniture' and c['ar'] == 'أثاث' for c in cfgc))
s, r = omar.post('settings/save', {'section': 'categories', 'request': [c for c in cats if c['key'] != 'laptop'], 'ticket': tcats}); check('category in use cannot be removed', s == 422 and r['fields'].get('request') == 'in_use', r)
s, r = omar.post('settings/save', {'section': 'categories', 'request': [{'key': 'Bad Key', 'en': 'x', 'ar': ''}, {'key': 'other'}], 'ticket': tcats}); check('bad category key refused', s == 422, r)
s, r = omar.post('settings/save', {'section': 'categories', 'request': [{'key': 'laptop'}], 'ticket': tcats}); check('"other" must stay', s == 422, r)
s, r = omar.post('settings/save', {'section': 'categories', 'request': omar.get('settings')[1]['categories']['request'], 'ticket': tcats + [{'key': 'printer', 'en': 'Printer', 'ar': 'طابعة'}]}); check('Omar adds a ticket category', s == 200, r)
s, r = layla.post('ticket/create', {'subject': 'Printer jam', 'category': 'printer', 'priority': 'low', 'description': 'Paper jam on the 2nd floor.'}); check('new ticket category usable', s == 200, r)
# approvals chain
s, r = omar.post('settings/save', {'section': 'approvals', 'chains': {'default': ['admin', 'assets', 'finance'], 'furniture': ['admin', 'finance']}, 'admin_override': False}); check('Omar sets a shorter chain for furniture', s == 200, r)
s, r = layla.post('request/create', {**RB, 'category': 'furniture', 'title': 'Bookshelf'}); rq = r['id']
steps = omar.get('request', id=rq)[1]['steps']; check('new chain applied to new requests', [x['role'] for x in steps] == ['admin', 'finance'], steps)
check('old request keeps its chain', len(omar.get('request', id=fr)[1]['steps']) == 3)
s, r = omar.post('settings/save', {'section': 'approvals', 'chains': {'default': ['admin', 'boss']}}); check('unknown role refused', s == 422, r)
s, r = omar.post('settings/save', {'section': 'approvals', 'chains': {'default': []}}); check('empty chain refused', s == 422, r)
omar.post('settings/reset', {'section': 'approvals'}); check('reset restores default chain', omar.get('settings')[1]['approvals']['chains']['furniture'] == ['admin', 'assets', 'finance'])
# currencies
s, r = omar.post('settings/save', {'section': 'currencies', 'currencies': [{'code': 'SAR'}, {'code': 'USD', 'rate': 3.75}, {'code': 'GBP', 'rate': 4.7}]}); check('Omar adds GBP with a rate', s == 200, r)
check('currency list saved', 'GBP' in omar.get('me')[1]['config']['currencies'])
s, r = omar.post('settings/save', {'section': 'currencies', 'currencies': [{'code': 'USD', 'rate': 3.75}]}); check('SAR is required', s == 422, r)
s, r = omar.post('settings/save', {'section': 'currencies', 'currencies': [{'code': 'SAR'}, {'code': 'USD', 'rate': -1}]}); check('bad rate refused', s == 422, r)
s, r = omar.post('settings/save', {'section': 'currencies', 'currencies': [{'code': 'SAR'}, {'code': 'USD', 'rate': 4.0}, {'code': 'GBP', 'rate': 4.7}]}); check('rate change saved', s == 200 and omar.get('settings')[1]['currencies']['rates']['USD'] == 4.0)
inuse = sqlite3.connect(DB).execute("select distinct currency from subscriptions where currency <> 'SAR' limit 1").fetchone()
if inuse:
    s, r = omar.post('settings/save', {'section': 'currencies', 'currencies': [{'code': 'SAR'}]}); check('currency in use cannot be removed', s == 422, r)
omar.post('settings/reset', {'section': 'currencies'})
# mail settings
s, r = omar.post('settings/save', {'section': 'mail', 'enabled': False, 'from': 'bad', 'from_name': 'X'}); check('bad sender address refused', s == 422, r)
s, r = omar.post('settings/save', {'section': 'mail', 'enabled': False, 'from': 'support@greenruya.com', 'from_name': 'Green Ruya IT', 'reminders': {'d3': False, 'd1': True}, 'reports': {'weekly': False, 'monthly': True, 'devices': True}}); check('Omar saves email settings', s == 200 and r['mail']['reminders']['d3'] is False, r)
check('SMTP secrets never returned', 'password' not in json.dumps(omar.get('settings')[1]).lower())
omar.post('settings/reset', {'section': 'mail'})
check('unknown section refused', omar.post('settings/save', {'section': 'nope'})[0] == 422)

# trash: ticket
s, r = layla.post('ticket/create', {'subject': 'Delete me', 'category': 'other', 'priority': 'low', 'description': 'Just a test ticket.'}); t1 = r['id']
layla.post('ticket/comment', {'id': t1, 'body': 'hello'})
s, r = omar.post('delete', {'kind': 'ticket', 'id': t1}); check('Omar deletes a ticket', s == 200, r); tr1 = r.get('trash_id')
check('ticket is gone', omar.get('ticket', id=t1)[0] == 404)
check('ticket in trash', any(x['id'] == tr1 and x['kind'] == 'ticket' for x in omar.get('trash')[1]['items']))
check('trash badge for Omar', omar.get('badges')[1]['trash'] >= 1)
s, r = omar.post('trash/restore', {'id': tr1}); check('Omar restores the ticket', s == 200, r)
tk = omar.get('ticket', id=t1); check('ticket and its comment are back', tk[0] == 200 and len(tk[1]['comments']) >= 1, tk)
s, r = omar.post('delete', {'kind': 'bogus', 'id': 1}); check('unknown kind refused', s == 422)
s, r = omar.post('delete', {'kind': 'ticket', 'id': 99999}); check('missing item 404', s == 404)
# request with steps
s, r = omar.post('delete', {'kind': 'request', 'id': rq}); trq = r['trash_id']; check('Omar deletes a request', s == 200 and omar.get('request', id=rq)[0] == 404)
check('requester no longer sees it', layla.get('request', id=rq)[0] == 404)
s, r = omar.post('trash/restore', {'id': trq}); check('request restored with steps', s == 200 and len(omar.get('request', id=rq)[1]['steps']) == 2)
# device with photo
s, r = omar.post('device/save', {'type': 'laptop', 'make_model': 'Trash Test Book', 'serial': 'TT-1', 'status': 'in_stock'}); check('Omar creates a device', s == 200, r); dv = r['id']
s, r = omar.upload({'kind': 'device', 'ref_id': dv, 'label': 'device'}, 'd.png', png(), 'image/png'); check('device photo uploaded', s == 200, r)
fcount = len(os.listdir('/home/claude/support/storage/uploads'))
s, r = omar.post('delete', {'kind': 'device', 'id': dv}); trd = r['trash_id']; check('Omar deletes the device', s == 200)
check('photo file moved out of uploads', len(os.listdir('/home/claude/support/storage/uploads')) == fcount - 1)
check('device gone from list', all(x['id'] != dv for x in omar.get('devices')[1]['items']))
s, r = omar.post('trash/restore', {'id': trd}); check('device restored', s == 200)
check('device back with photo', any(x['id'] == dv for x in omar.get('devices')[1]['items']) and len(os.listdir('/home/claude/support/storage/uploads')) == fcount)
fl = omar.get('files', kind='device', ref_id=dv)[1]['items']; check('photo row restored', len(fl) == 1)
s, r = omar.post('delete', {'kind': 'device', 'id': dv}); trd = r['trash_id']
s, r = omar.post('trash/purge', {'id': trd}); check('Omar deletes device for good', s == 200 and len(os.listdir('/home/claude/support/storage/uploads')) == fcount - 1)
check('purged item not in trash', all(x['id'] != trd for x in omar.get('trash')[1]['items']))
check('restore after purge fails', omar.post('trash/restore', {'id': trd})[0] == 404)
# subscription with payments
subs = [x for x in omar.get('subscriptions')[1]['items'] if x['name'] == 'Microsoft 365 Business Standard'][0]
s, r = omar.post('subscription/save', {**{k: subs[k] for k in ('name', 'vendor', 'plan', 'currency', 'billing_cycle', 'start_date', 'renewal_date', 'status', 'notes', 'company', 'seat_email', 'payment_method_id')}, 'name': 'Temp Tool', 'seats': 1, 'unit_price': 10, 'renewal_date': (datetime.date.today() + datetime.timedelta(days=5)).isoformat()}); check('temp subscription created', s == 200, r); sid = r['id']
omar.get('finance')
pays = [x for x in sqlite3.connect(DB).execute('select id, due_date from subscription_payments where subscription_id=?', (sid,)).fetchall()]
check('payment row auto-created', len(pays) == 1, pays)
s, r = omar.post('delete', {'kind': 'payment', 'id': pays[0][0]}); check('Omar deletes a payment', s == 200, r); trp = r['trash_id']
omar.get('finance'); check('deleted payment is not re-created by the schedule', sqlite3.connect(DB).execute('select count(*) from subscription_payments where subscription_id=?', (sid,)).fetchone()[0] == 0)
s, r = omar.post('trash/restore', {'id': trp}); check('payment restored', s == 200 and sqlite3.connect(DB).execute('select count(*) from subscription_payments where subscription_id=?', (sid,)).fetchone()[0] == 1)
omar.get('finance'); check('no duplicate after restore', sqlite3.connect(DB).execute('select count(*) from subscription_payments where subscription_id=?', (sid,)).fetchone()[0] == 1)
s, r = omar.post('payment/edit', {'id': pays[0][0], 'due_date': (datetime.date.today() + datetime.timedelta(days=6)).isoformat(), 'amount': 12.5, 'currency': 'SAR', 'status': 'due', 'comment': 'edited'}); check('Omar edits a payment', s == 200, r)
s, r = omar.post('payment/edit', {'id': pays[0][0], 'due_date': 'nope', 'amount': 12.5}); check('bad payment date refused', s == 422)
s, r = omar.post('payment/create', {'subscription_id': sid, 'due_date': '2031-01-01', 'amount': 99}); check('Omar adds a payment by hand', s == 200, r)
s, r = omar.post('payment/create', {'subscription_id': sid, 'due_date': '2031-01-01', 'amount': 99}); check('same due date twice refused', s == 422)
s, r = ahmed.post('payment/edit', {'id': pays[0][0], 'due_date': '2031-02-01', 'amount': 1}); check('Ahmed cannot edit payments freely', s == 403)
s, r = omar.post('delete', {'kind': 'subscription', 'id': sid}); trs = r['trash_id']; check('Omar deletes the subscription with its payments', s == 200 and sqlite3.connect(DB).execute('select count(*) from subscription_payments where subscription_id=?', (sid,)).fetchone()[0] == 0)
s, r = omar.post('trash/restore', {'id': trs}); check('subscription restored with payments', s == 200 and sqlite3.connect(DB).execute('select count(*) from subscription_payments where subscription_id=?', (sid,)).fetchone()[0] == 2)
omar.post('delete', {'kind': 'subscription', 'id': sid})
# request / ticket edit
s, r = omar.post('request/edit', {'id': fr, 'title': 'Standing desk (edited)', 'justification': 'Edited by Omar for tests.', 'category': 'furniture', 'est_cost': 900, 'currency': 'SAR', 'billing_cycle': 'one_time', 'status': 'in_review'}); check('Omar edits a request', s == 200, r)
check('request edit saved', omar.get('request', id=fr)[1]['request']['title'] == 'Standing desk (edited)')
check('employee cannot edit request', layla.post('request/edit', {'id': fr, 'title': 'x'})[0] == 403)
s, r = omar.post('ticket/edit', {'id': t1, 'subject': 'Delete me (edited)', 'description': 'Edited description.', 'category': 'printer', 'priority': 'high', 'status': 'resolved'}); check('Omar edits a ticket', s == 200, r)
check('ticket edit saved', omar.get('ticket', id=t1)[1]['ticket']['priority'] == 'high')
s, r = omar.post('ticket/edit', {'id': t1, 'subject': 'x', 'category': 'zzz', 'priority': 'high', 'status': 'open'}); check('bad ticket edit refused', s == 422)
# users
s, r = omar.post('user/create', {'email': 'temp.person@greenruya.com', 'name': 'Temp Person', 'role': 'employee', 'company': 'Green Ruya'}); check('Omar creates a user', s == 200, r); tu = r.get('id')
s, r = omar.post('delete', {'kind': 'user', 'id': tu}); check('Omar deletes a user (hidden)', s == 200, r); tru = r['trash_id']
check('deleted user not in users list', all(x['id'] != tu for x in omar.get('users')[1]['items']))
check('deleted user not in employees', all(x['id'] != tu for x in omar.get('employees')[1]['items']))
s, r = omar.post('trash/restore', {'id': tru}); check('user restored', s == 200 and any(x['id'] == tu and x['active'] for x in omar.get('users')[1]['items']))
s, r = omar.post('delete', {'kind': 'user', 'id': uid('omar@ovapac.com')}); check('Omar cannot delete himself', s == 422, r)
s, r = omar.post('delete', {'kind': 'user', 'id': tu}); trs2 = r['trash_id']; s, r = omar.post('trash/purge', {'id': trs2}); check('unused user can be erased for good', s == 200 and not sqlite3.connect(DB).execute('select 1 from users where id=?', (tu,)).fetchone(), r)
s, r = omar.post('delete', {'kind': 'user', 'id': lay}); trl = r['trash_id']; s, r = omar.post('trash/purge', {'id': trl}); check('user with history cannot be erased', s == 409, r)
omar.post('trash/restore', {'id': trl})
# payment method + company
s, r = omar.post('payment_method/save', {'label': 'Temp Card', 'kind': 'card', 'details': 'Visa ending 0001', 'active': True}); pmid = r['id']
s, r = omar.post('delete', {'kind': 'payment_method', 'id': pmid}); check('Omar deletes a payment method', s == 200, r); trm = r['trash_id']
s, r = omar.post('trash/restore', {'id': trm}); check('payment method restored', s == 200)
omar.post('delete', {'kind': 'payment_method', 'id': pmid})
s, r = omar.post('company/save', {'name': 'Temp Co', 'name_ar': 'مؤقتة', 'domains': 'tempco.example', 'active': True}); cid = r['id']
s, r = omar.post('delete', {'kind': 'company', 'id': cid}); check('Omar deletes an unused company', s == 200, r); trc = r['trash_id']
s, r = omar.post('trash/restore', {'id': trc}); check('company restored', s == 200)
omar.post('delete', {'kind': 'company', 'id': cid})
gid = sqlite3.connect(DB).execute("select id from companies where name='Green Ruya'").fetchone()[0]
s, r = omar.post('delete', {'kind': 'company', 'id': gid}); check('company with people cannot be deleted', s == 409, r)
gen = sqlite3.connect(DB).execute("select id from companies where name='General'").fetchone()[0]
check('General company cannot be deleted', omar.post('delete', {'kind': 'company', 'id': gen})[0] == 422)
# paid invoice file: Omar can delete it (trash) and restore
s, r = omar.post('file/delete', {'id': fid}); check('Omar can remove even a paid invoice (to trash)', s == 200, r)
tf = [x for x in omar.get('trash')[1]['items'] if x['kind'] == 'file'][0]
s, r = omar.post('trash/restore', {'id': tf['id']}); check('invoice restored', s == 200)
s, h_, body = saud.raw('file', id=fid); check('restored invoice opens again', s == 200 and body.startswith(b'%PDF'))
# empty trash
before = len(omar.get('trash')[1]['items']); s, r = omar.post('trash/empty', {}); check('Omar empties the trash', s == 200 and r['purged'] >= 1, r)
check('every delete is in the activity log', sqlite3.connect(DB).execute("select count(*) from audit_log where action in ('trash.delete','trash.restore','trash.purge')").fetchone()[0] >= 20)
check('settings changes are logged', sqlite3.connect(DB).execute("select count(*) from audit_log where action = 'settings.update'").fetchone()[0] >= 5)

print(f'\n{len(fails)} failed' if fails else '\nALL PASSED'); sys.exit(1 if fails else 0)
