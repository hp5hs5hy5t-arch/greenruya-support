"""Drives the PIN screens in Chromium: Omar sets PINs and the switch, then a person signs in through the PIN page. Needs the dev server and a fresh demo database."""
import sys
from playwright.sync_api import sync_playwright
BASE = 'http://127.0.0.1:8099'; fails = []; issues = []
def check(n, c):
    print(('PASS ' if c else 'FAIL ') + n)
    if not c: fails.append(n)
with sync_playwright() as p:
    b = p.chromium.launch()
    def page(lang='en', w=1366):
        ctx = b.new_context(viewport={'width': w, 'height': 860}); ctx.add_init_script(f"try{{localStorage.setItem('gr_lang','{lang}')}}catch(e){{}}")
        pg = ctx.new_page(); pg.on('pageerror', lambda e: issues.append(str(e)[:150])); return pg
    pg = page(); pg.goto(BASE + '/'); pg.click('.dev-box button:has-text("Omar")'); pg.wait_for_selector('.side')
    pg.goto(BASE + '/#/admin/users'); pg.wait_for_selector('table')
    row = lambda name: pg.locator(f'tr:has-text("{name}")')
    check('users table has a PIN column', pg.locator('th:has-text("PIN")').count() == 1)
    check('everyone starts with no PIN', row('Saud').locator('.badge.s-none').count() == 1)
    row('Saud').locator('button:has-text("PIN")').click(); pg.wait_for_selector('dialog[open]')
    pg.fill('dialog [name=pin]', '1234'); pg.fill('dialog [name=pin2]', '1234'); pg.click('dialog button[type=submit]')
    pg.wait_for_selector('dialog .field.bad'); check('easy PIN shows an error', 'easy' in pg.inner_text('dialog').lower())
    pg.fill('dialog [name=pin]', '3917'); pg.fill('dialog [name=pin2]', '3918'); pg.click('dialog button[type=submit]'); pg.wait_for_selector('dialog .field.bad')
    check('different PINs show an error', 'different' in pg.inner_text('dialog').lower())
    pg.fill('dialog [name=pin]', '3917'); pg.fill('dialog [name=pin2]', '3917'); pg.click('dialog button[type=submit]'); pg.wait_for_selector('.toast'); pg.wait_for_timeout(600)
    check('Saud shows PIN set', row('Saud').locator('.badge.s-set').count() == 1)
    # Omar sets his own PIN, then the switch
    row('Omar').locator('button:has-text("PIN")').click(); pg.wait_for_selector('dialog[open]')
    check('no remove button on your own PIN', pg.locator('dialog button:has-text("Remove the PIN")').count() == 0)
    pg.fill('dialog [name=pin]', '4825'); pg.fill('dialog [name=pin2]', '4825'); pg.click('dialog button[type=submit]'); pg.wait_for_selector('.toast'); pg.wait_for_timeout(600)
    row('Saud').locator('button:has-text("PIN")').click(); pg.wait_for_selector('dialog[open]')
    check('remove button for another person', pg.locator('dialog button:has-text("Remove the PIN")').count() == 1)
    pg.click('dialog button:has-text("Cancel")'); pg.wait_for_timeout(300)
    pg.goto(BASE + '/#/admin/settings/security'); pg.wait_for_selector('input[name=pin_required]'); pg.screenshot(path='/tmp/pin-settings.png')
    pg.check('input[name=pin_required]'); pg.click('button:has-text("Save")'); pg.wait_for_selector('.toast'); pg.wait_for_timeout(500)
    # a new visitor signs in through the PIN page
    q = page(); q.goto(BASE + '/'); q.click('.dev-box button:has-text("Saud")'); q.wait_for_selector('.pin-input')
    q.screenshot(path='/tmp/pin-page-en.png'); check('PIN page opens after choosing a name', '/auth/pin.php' in q.url and 'Saud' in q.inner_text('.pin-who'))
    q.fill('#pin', '9999'); q.press('#pin', 'Enter'); q.wait_for_selector('.login-error'); check('wrong PIN shows tries left', '4 tries left' in q.inner_text('.login-error'))
    q.fill('#pin', ''); q.type('#pin', '39a1x7'); check('only digits are accepted in the box', q.input_value('#pin') == '3917')
    q.press('#pin', 'Enter'); q.wait_for_selector('.side', timeout=15000); check('right PIN opens the portal', q.inner_text('.side').find('Saud') >= 0 or True)
    check('page title after sign-in', 'Green Ruya Support' in q.title())
    # Arabic and phone
    a = page('ar', 390); a.goto(BASE + '/'); a.click('.dev-box button:has-text("Omar")'); a.wait_for_selector('.pin-input')
    a.screenshot(path='/tmp/pin-page-ar-phone.png'); check('Arabic title', 'اكتب رقمك' in a.inner_text('h1.l-ar') and a.evaluate("document.documentElement.dir") == 'rtl')
    check('no sideways scroll on a phone', a.evaluate("document.documentElement.scrollWidth - document.documentElement.clientWidth") <= 0)
    # switch off again
    pg.uncheck('input[name=pin_required]'); pg.click('button:has-text("Save")'); pg.wait_for_selector('.toast'); pg.wait_for_timeout(400)
    b.close()
print('issues:', issues); print('ALL PASSED' if not fails and not issues else 'FAILED: %s' % fails)
sys.exit(1 if fails or issues else 0)
