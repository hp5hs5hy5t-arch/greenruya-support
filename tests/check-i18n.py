"""Every t('key') used in the JS must exist in English and Arabic, with the same {placeholders}."""
import re, glob, subprocess, json, sys
root = '/home/claude/support/public/assets/js/'
js = open(root + 'i18n.js').read()
out = subprocess.run(['node', '-e', "import('" + root + "i18n.js').then(m=>console.log(JSON.stringify(m.DICT)))"], capture_output=True, text=True)
if out.returncode: print(out.stderr); sys.exit(1)
D = json.loads(out.stdout)
used = set()
for f in glob.glob(root + '*.js') + glob.glob(root + 'views/*.js'):
    for m in re.finditer(r"\bt\(\s*'([a-z0-9_.]+)'", open(f).read()): used.add(m.group(1))
dyn = {
 'pin': 'none set locked',
 'cat': 'laptop desktop mobile peripheral software cloud other', 'cycle': 'one_time monthly quarterly annual', 'kind': 'purchase subscription',
 'urg': 'low normal high', 'status': 'in_review approved rejected cancelled', 'sstatus': 'pending waiting approved rejected skipped',
 'step': 'admin assets finance', 'tcat': 'hardware software access network email other', 'tprio': 'low normal high urgent',
 'tstatus': 'open in_progress waiting_user resolved closed', 'role': 'employee admin assets finance gm',
 'devtype': 'laptop desktop mobile tablet monitor peripheral other', 'devstatus': 'ordered assigned in_stock repair retired',
 'substatus': 'active paused cancelled', 'paystatus': 'due confirmed paid cancelled passed', 'photo': 'device box accessory add_device add_box add_accessory', 'rep.tab': 'finance devices', 'pstatus': 'pending approved rejected', 'fin.how': '1 2 3 4 5', 'fin.tab': 'payments subscriptions history reports how', 'act.ev': 'signin views payments requests changes', 'pmkind': 'card bank invoice other',
 'del': 'note_device note_subscription note_payment note_request note_ticket note_user note_company note_payment_method note_file', 'trash': 'kind_device kind_subscription kind_payment kind_request kind_ticket kind_user kind_company kind_payment_method kind_file', 'nav': 'set_approvals set_currencies set_mail set_categories', 'set': 'sub_approvals sub_currencies sub_mail sub_categories',
 'err': 'in_use exists has_history parent_missing self need_other need_sar auth network server forbidden not_found not_pending not_your_turn csrf validation method bad_json too_large bad_id bad_scope ticket_closed required invalid too_short too_long invalid_date out_of_range invalid_url before_start no_full_numbers too_many bad_type not_confirmed locked over_seats staff_locked self_deactivate last_admin',
}
for p, vals in dyn.items():
    for v in vals.split(): used.add(f'{p}.{v}' if p not in ('fin.how', 'fin.tab', 'act.ev', 'rep.tab') else f'{p}{v}' if p == 'fin.how' else f'{p}_{v}')
used = {k for k in used if not k.endswith(('.', '_'))} | {'act.logins', 'act.views', 'act.actions'}
bad = 0
for k in sorted(used):
    for l in ('en', 'ar'):
        if k not in D[l]: print('MISSING', l, k); bad += 1
for k in D['en']:
    if k not in D['ar']: print('NOT IN AR', k); bad += 1
for k in D['ar']:
    if k not in D['en']: print('NOT IN EN', k); bad += 1
    elif sorted(re.findall(r'\{\w+\}', D['en'][k])) != sorted(re.findall(r'\{\w+\}', D['ar'][k])): print('PLACEHOLDERS', k); bad += 1
unused = set(D['en']) - used
print(f'{len(used)} keys used, {len(D["en"])} defined, {bad} problems, {len(unused)} unused')
if unused: print('unused:', sorted(unused))
sys.exit(1 if bad else 0)
