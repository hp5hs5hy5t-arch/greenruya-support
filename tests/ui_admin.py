"""Omar's control panel, settings, trash, edit and delete buttons. Needs the dev server and demo data."""
import sys
from playwright.sync_api import sync_playwright
BASE = 'http://127.0.0.1:8099'; OUT = '/tmp/shots'
errors = []
with sync_playwright() as p:
    b = p.chromium.launch()
    def newpage(lang='en', w=1366, h=860):
        ctx = b.new_context(viewport={'width': w, 'height': h}, locale='ar-SA' if lang == 'ar' else 'en-GB', timezone_id='Asia/Riyadh')
        ctx.add_init_script(f"try{{localStorage.setItem('gr_lang','{lang}')}}catch(e){{}}")
        pg = ctx.new_page()
        pg.on('console', lambda m: errors.append(f'{m.type}: {m.text}') if m.type in ('error', 'warning') else None)
        pg.on('pageerror', lambda e: errors.append(f'pageerror: {e}'))
        return pg
    def login(pg, name):
        pg.goto(BASE + '/'); pg.click(f'.dev-box button:has-text("{name}")'); pg.wait_for_selector('.side')
    def ok(cond, msg):
        print(('PASS ' if cond else 'FAIL ') + msg)
        if not cond: errors.append('FAIL ' + msg)

    om = newpage(); login(om, 'Omar')
    links = om.locator('.side-link').all_inner_texts()
    ok(any('Control panel' in x for x in links) and any('Trash' in x for x in links) and any('Approvals' in x for x in links), 'Omar menu has control panel, approvals, trash')
    om.goto(BASE + '/#/admin'); om.wait_for_selector('.kpi'); om.wait_for_selector('.chart-card'); om.wait_for_timeout(900)
    ok(om.locator('.kpi').count() == 6 and om.locator('.chart-card').count() >= 5 and om.locator('.quick-link').count() == 9, 'control panel: tiles, charts, quick links')
    ok(om.locator('.side-link[aria-current=page]').inner_text().startswith('Control panel') or 'Control panel' in om.locator('.side-link[aria-current=page]').inner_text(), 'menu highlights control panel')
    om.screenshot(path=f'{OUT}/a1-control.png', full_page=True)

    # delete a device -> trash -> restore
    om.goto(BASE + '/#/devices'); om.wait_for_selector('tbody tr'); n0 = om.locator('tbody tr').count()
    name = om.locator('tbody tr').first.locator('td b').first.inner_text()
    om.locator('tbody tr').first.locator('button:has-text("Delete")').click(); om.wait_for_selector('dialog[open]')
    ok(name in om.locator('dialog').inner_text(), 'delete dialog names the item')
    om.screenshot(path=f'{OUT}/a2-delete-dialog.png')
    om.click('dialog button[type=submit]'); om.wait_for_selector('dialog', state='detached'); om.wait_for_timeout(700)
    ok(om.locator('tbody tr').count() == n0 - 1, 'device removed from the list')
    ok(om.locator('.side-link:has-text("Trash") .side-badge').is_visible(), 'trash badge shows in the menu')
    om.goto(BASE + '/#/admin/trash'); om.wait_for_selector('tbody tr')
    ok(om.locator(f'tr:has-text("{name}")').count() == 1, 'device is in the trash')
    om.screenshot(path=f'{OUT}/a3-trash.png')
    om.locator(f'tr:has-text("{name}") button:has-text("Restore")').click(); om.wait_for_timeout(900)
    ok(om.locator(f'tr:has-text("{name}")').count() == 0, 'restored item leaves the trash')
    om.goto(BASE + '/#/devices'); om.wait_for_selector('tbody tr'); ok(om.locator('tbody tr').count() == n0, 'device is back')
    # permanent delete needs the checkbox
    om.locator('tbody tr').first.locator('button:has-text("Delete")').click(); om.wait_for_selector('dialog[open]'); om.click('dialog button[type=submit]'); om.wait_for_selector('dialog', state='detached'); om.wait_for_timeout(500)
    om.goto(BASE + '/#/admin/trash'); om.wait_for_selector('tbody tr'); om.locator('tbody tr').first.locator('button:has-text("Delete for good")').click(); om.wait_for_selector('dialog[open]')
    om.click('dialog button[type=submit]'); om.wait_for_timeout(500)
    ok(om.locator('dialog .banner').is_visible() or om.locator('dialog .field.bad').count() > 0, 'permanent delete needs the confirm box')
    om.check('dialog input[name=sure]'); om.click('dialog button[type=submit]'); om.wait_for_selector('dialog', state='detached'); om.wait_for_timeout(600)

    # approvals page
    om.goto(BASE + '/#/admin/settings/approvals'); om.wait_for_selector('table select'); ok(om.locator('tbody tr').count() >= 8, 'approvals: a row per category')
    om.screenshot(path=f'{OUT}/a4-approvals.png', full_page=True)
    # categories: add one and use it
    om.goto(BASE + '/#/admin/settings/categories'); om.wait_for_selector('table input'); om.locator('button:has-text("Add category")').first.click()
    row = om.locator('tbody').first.locator('tr').last
    row.locator('input').nth(0).fill('furn' + 'iture'); row.locator('input').nth(1).fill('Furniture'); row.locator('input').nth(2).fill('أثاث')
    om.click('button:has-text("Save")'); om.wait_for_timeout(1500); om.wait_for_selector('.side')
    om.goto(BASE + '/#/new/request'); om.wait_for_selector('select[name=category]')
    opts = om.locator('select[name=category] option').all_inner_texts(); ok('Furniture' in opts, 'new category appears in the request form: ' + str(opts[-2:]))
    om.goto(BASE + '/#/admin/settings/currencies'); om.wait_for_selector('table input'); om.locator('button:has-text("Add a currency")').click()
    r2 = om.locator('tbody tr').last; r2.locator('input').nth(0).fill('JPY'); r2.locator('input').nth(1).fill('0.025'); om.click('button:has-text("Save")'); om.wait_for_timeout(600)
    ok(om.locator('.toast').count() >= 1 and not om.locator('.banner:visible').count(), 'currencies saved')
    om.screenshot(path=f'{OUT}/a5-currencies.png')
    om.click('button:has-text("Reset to defaults")'); om.wait_for_selector('dialog[open]'); om.click('dialog button[type=submit]'); om.wait_for_timeout(1200); om.wait_for_selector('.side')
    om.goto(BASE + '/#/admin/settings/mail'); om.wait_for_selector('input[name=from]'); om.screenshot(path=f'{OUT}/a6-mail.png', full_page=True)
    om.fill('input[name=from]', 'not-an-email'); om.click('button:has-text("Save")'); om.wait_for_timeout(500); ok(om.locator('.banner:visible').count() == 1, 'bad sender address is refused')
    # request edit
    om.goto(BASE + '/#/follow/all'); om.wait_for_selector('tbody tr, .row-link'); om.locator('a[href^="#/request/"]').first.click(); om.wait_for_selector('.detail')
    om.locator('.detail button:has-text("Edit")').first.click(); om.wait_for_selector('dialog[open]'); om.screenshot(path=f'{OUT}/a7-request-edit.png')
    om.fill('dialog [name=title]', 'Edited by Omar'); om.click('dialog button[type=submit]'); om.wait_for_selector('dialog', state='detached'); om.wait_for_timeout(600)
    ok('Edited by Omar' in om.locator('h1').inner_text(), 'request title edited')
    # finance payment edit
    om.goto(BASE + '/#/finance'); om.wait_for_selector('.pay-row')
    ok(om.locator('.pay-row button:has-text("Edit")').count() >= 1 and om.locator('.pay-row button:has-text("Delete")').count() >= 1, 'payments have edit and delete for Omar')
    om.locator('.pay-row button:has-text("Edit")').first.click(); om.wait_for_selector('dialog[open]'); om.screenshot(path=f'{OUT}/a8-payment-edit.png'); om.click('dialog button:has-text("Cancel")')
    # other roles
    for who in ('Farah', 'Layla', 'Ahmed', 'Saud'):
        pg = newpage(); login(pg, who)
        ok(not any(x in ' '.join(pg.locator('.side-link').all_inner_texts()) for x in ('Trash', 'Control panel', 'Approvals')), f'{who}: no admin menu')
        pg.goto(BASE + '/#/admin/trash'); pg.wait_for_selector('.card'); ok(pg.locator('tbody tr').count() == 0 and 'permission' in pg.locator('#view').inner_text().lower() or pg.locator('#view h2').count() > 0, f'{who}: trash blocked')
        if who in ('Farah', 'Ahmed', 'Saud'):
            for route in ('/#/devices', '/#/subscriptions', '/#/finance'):
                pg.goto(BASE + route); pg.wait_for_timeout(700)
                ok(pg.locator('button:has-text("Delete")').count() == 0, f'{who}: no delete buttons on {route}')
    # Arabic + mobile
    ar = newpage('ar'); login(ar, 'Omar'); ar.goto(BASE + '/#/admin'); ar.wait_for_selector('.kpi'); ar.wait_for_timeout(900); ar.screenshot(path=f'{OUT}/a9-control-ar.png', full_page=True)
    ar.goto(BASE + '/#/admin/trash'); ar.wait_for_selector('.page-head'); ar.screenshot(path=f'{OUT}/a10-trash-ar.png')
    ar.goto(BASE + '/#/admin/settings/approvals'); ar.wait_for_selector('table select'); ar.screenshot(path=f'{OUT}/a11-approvals-ar.png')
    pm = newpage('en', 390, 800); login(pm, 'Omar')
    for route in ('/#/admin', '/#/admin/settings/approvals', '/#/admin/settings/currencies', '/#/admin/settings/categories', '/#/admin/settings/mail', '/#/admin/trash'):
        pm.goto(BASE + route); pm.wait_for_timeout(900)
        ov = pm.evaluate('document.documentElement.scrollWidth - innerWidth'); ok(ov <= 0, f'mobile no overflow {route} ({ov}px)')
    pm.goto(BASE + '/#/admin'); pm.wait_for_selector('.kpi'); pm.wait_for_timeout(700); pm.screenshot(path=f'{OUT}/a12-mobile-control.png')
    b.close()
bad = [e for e in errors if '422' not in e and '409' not in e]
print('issues:', bad); sys.exit(1 if bad else 0)
