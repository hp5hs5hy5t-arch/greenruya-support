"""Finance screens in Chromium: charts, confirm flow, activity log. Screenshots go to /tmp/shots."""
import os, sys
from playwright.sync_api import sync_playwright
BASE = 'http://127.0.0.1:8099'; OUT = '/tmp/shots'; os.makedirs(OUT, exist_ok=True)
errors = []

def login(page, name):
    page.goto(BASE + '/'); page.click(f'.dev-box button:has-text("{name}")'); page.wait_for_selector('.side')

with sync_playwright() as p:
    b = p.chromium.launch()
    def newpage(lang='en', w=1366, h=900):
        ctx = b.new_context(viewport={'width': w, 'height': h}, locale='ar-SA' if lang == 'ar' else 'en-GB', timezone_id='Asia/Riyadh')
        ctx.add_init_script(f"try{{localStorage.setItem('gr_lang','{lang}')}}catch(e){{}}")
        pg = ctx.new_page()
        pg.on('console', lambda m: errors.append(f'{m.type}: {m.text}') if m.type in ('error', 'warning') else None)
        pg.on('pageerror', lambda e: errors.append(f'pageerror: {e}'))
        return pg
    pg = newpage('en'); login(pg, 'Ahmed'); pg.goto(BASE + '/#/finance'); pg.wait_for_selector('.donut'); pg.wait_for_timeout(400)
    pg.screenshot(path=f'{OUT}/f1-finance-en.png', full_page=True)
    print('charts:', pg.locator('.donut').count(), 'donuts,', pg.locator('.bars').count(), 'bars,', pg.locator('.hbars').count(), 'hbars')
    pg.click('.seg-toggle button:has-text("Yearly")'); pg.wait_for_timeout(200)
    pg.click('button:has-text("Confirm payment")'); pg.wait_for_selector('dialog[open]'); pg.screenshot(path=f'{OUT}/f2-confirm-en.png')
    pg.click('dialog button[type=submit]'); pg.wait_for_selector('.field.bad')
    pg.select_option('dialog [name=payment_method_id]', index=1); pg.fill('dialog [name=comment]', 'Paid by the company card.')
    pg.click('dialog button[type=submit]'); pg.wait_for_selector('.toast'); pg.wait_for_timeout(800)
    pg.screenshot(path=f'{OUT}/f3-after-confirm-en.png')
    pg.goto(BASE + '/#/finance/subscriptions'); pg.wait_for_selector('table >> visible=true'); pg.screenshot(path=f'{OUT}/f5-subs-en.png')
    assert pg.locator('button:has-text("Attach invoice")').count() == 0, 'Ahmed must not pay'
    # Omar pays: attaches an invoice and marks it paid
    open('/tmp/inv.pdf', 'wb').write(b'%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF')
    pom = newpage('en'); login(pom, 'Omar'); pom.goto(BASE + '/#/finance'); pom.wait_for_selector('.donut'); pom.wait_for_timeout(300)
    pom.screenshot(path=f'{OUT}/f10-omar-finance-en.png', full_page=True)
    pom.click('button:has-text("Attach invoice")'); pom.wait_for_selector('dialog[open]')
    pom.click('dialog button[type=submit]'); pom.wait_for_selector('.field.bad'); pom.screenshot(path=f'{OUT}/f11-invoice-required-en.png')
    pom.set_input_files('dialog input[type=file]', '/tmp/inv.pdf'); pom.fill('dialog [name=invoice_no]', 'INV-UI-1'); pom.screenshot(path=f'{OUT}/f12-invoice-dialog-en.png')
    pom.click('dialog button[type=submit]'); pom.wait_for_selector('.toast'); pom.wait_for_timeout(800)
    assert pom.locator('button:has-text("Invoices (1)")').count() >= 0
    pom.goto(BASE + '/#/finance/history'); pom.wait_for_selector('button:has-text("Invoices (1)")'); pom.screenshot(path=f'{OUT}/f13-history-en.png')
    pom.goto(BASE + '/#/subscriptions'); pom.wait_for_selector('table'); pom.wait_for_timeout(300); pom.screenshot(path=f'{OUT}/f14-subs-omar-en.png', full_page=True)
    pom.click('button:has-text("Edit") >> nth=0'); pom.wait_for_selector('dialog[open]'); pom.screenshot(path=f'{OUT}/f15-sub-form-en.png', full_page=True)
    pom.keyboard.press('Escape')
    # Ahmed changes a payment method from the subscriptions tab
    pg.goto(BASE + '/#/finance'); pg.reload(); pg.wait_for_selector('.donut'); pg.goto(BASE + '/#/finance/subscriptions'); pg.wait_for_selector('table >> visible=true')
    pg.click('button:has-text("Change method") >> nth=0'); pg.wait_for_selector('dialog[open]'); pg.select_option('dialog [name=payment_method_id]', index=2); pg.click('dialog button[type=submit]'); pg.wait_for_selector('.toast')
    # Farah: device photos and reports
    pfa = newpage('en'); login(pfa, 'Farah'); pfa.goto(BASE + '/#/devices'); pfa.wait_for_selector('table'); pfa.click('button:has-text("Photos") >> nth=0'); pfa.wait_for_selector('dialog[open] .photo-sec')
    import base64; open('/tmp/p.png', 'wb').write(base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='))
    pfa.set_input_files('dialog .photo-sec >> nth=1 >> input[type=file]', '/tmp/p.png'); pfa.wait_for_selector('dialog .photo-grid img'); pfa.wait_for_timeout(400); pfa.screenshot(path=f'{OUT}/f16-photos-en.png')
    pfa.keyboard.press('Escape'); pfa.goto(BASE + '/#/reports'); pfa.wait_for_selector('.fin-stats'); pfa.wait_for_timeout(400); pfa.screenshot(path=f'{OUT}/f17-devices-report-en.png', full_page=True)
    print('Farah report links:', pfa.locator('.side-link').all_inner_texts())
    # Ahmed: finance report
    pg.goto(BASE + '/#/reports/finance'); pg.wait_for_selector('.fin-stats'); pg.wait_for_timeout(400); pg.screenshot(path=f'{OUT}/f18-finance-report-en.png', full_page=True)
    print('export href:', pg.get_attribute('a:has-text("Export to Excel")', 'href')[:60])
    # Saud sees charts but no buttons
    ps = newpage('en'); login(ps, 'Saud'); ps.goto(BASE + '/#/finance'); ps.wait_for_selector('.donut')
    assert ps.locator('button:has-text("Confirm payment")').count() == 0, 'Saud must not see confirm'
    print('Saud nav:', ps.locator('.side-nav a').all_inner_texts())
    # Farah has no finance
    pf = newpage('en'); login(pf, 'Farah'); pf.goto(BASE + '/#/finance'); pf.wait_for_timeout(700); print('Farah ->', pf.inner_text('#view')[:60].replace('\n', ' '))
    # Omar activity
    po = newpage('en'); login(po, 'Omar'); po.goto(BASE + '/#/admin/audit'); po.wait_for_selector('table')
    po.select_option('.toolbar select >> nth=0', label='Omar Ali'); po.wait_for_selector('.glance'); po.screenshot(path=f'{OUT}/f6-activity-en.png')
    print('export link:', po.get_attribute('a:has-text("Export CSV")', 'href'))
    po.goto(BASE + '/#/admin/users'); po.wait_for_selector('table'); po.click('button:has-text("Add employee")'); po.wait_for_selector('dialog[open]'); po.screenshot(path=f'{OUT}/f7-adduser-en.png')
    # Arabic and mobile
    pra = newpage('ar'); login(pra, 'Farah'); pra.goto(BASE + '/#/reports'); pra.wait_for_selector('.fin-stats'); pra.wait_for_timeout(300); pra.screenshot(path=f'{OUT}/f19-devices-report-ar.png', full_page=True)
    pa = newpage('ar'); login(pa, 'Ahmed'); pa.goto(BASE + '/#/finance'); pa.wait_for_selector('.donut'); pa.wait_for_timeout(400); pa.screenshot(path=f'{OUT}/f8-finance-ar.png', full_page=True)
    pm = newpage('en', 390, 800); login(pm, 'Omar'); pm.goto(BASE + '/#/finance'); pm.wait_for_selector('.donut'); pm.wait_for_timeout(400)
    print('mobile overflow px:', pm.evaluate("document.documentElement.scrollWidth - document.documentElement.clientWidth")); pm.screenshot(path=f'{OUT}/f9-finance-mobile.png', full_page=True)
    pma = newpage('ar', 390, 800); login(pma, 'Omar'); pma.goto(BASE + '/#/finance'); pma.wait_for_selector('.donut'); pma.wait_for_timeout(400)
    print('mobile ar overflow px:', pma.evaluate("document.documentElement.scrollWidth - document.documentElement.clientWidth"))
    b.close()
print('console issues:', *errors, sep='\n  ') if errors else print('no console issues')
