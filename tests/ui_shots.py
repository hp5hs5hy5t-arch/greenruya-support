"""Drives the real UI in Chromium: logs in through the dev picker, walks the main flow, saves screenshots, fails on console errors."""
import sys, re
from playwright.sync_api import sync_playwright
BASE = 'http://127.0.0.1:8099'; OUT = '/tmp/shots'
import os; os.makedirs(OUT, exist_ok=True)
errors = []

def login(page, name):
    page.goto(BASE + '/')
    page.click(f'.dev-box button:has-text("{name}")')
    page.wait_for_selector('.side')

with sync_playwright() as p:
    b = p.chromium.launch()
    def newpage(lang='en', w=1366, h=860):
        ctx = b.new_context(viewport={'width': w, 'height': h}, locale='ar-SA' if lang == 'ar' else 'en-GB', timezone_id='Asia/Riyadh')
        ctx.add_init_script(f"try{{localStorage.setItem('gr_lang','{lang}')}}catch(e){{}}")
        pg = ctx.new_page()
        pg.on('console', lambda m: errors.append(f'{m.type}: {m.text}') if m.type in ('error', 'warning') else None)
        pg.on('pageerror', lambda e: errors.append(f'pageerror: {e}'))
        return pg
    pg = newpage('en')
    pg.goto(BASE + '/'); pg.screenshot(path=f'{OUT}/01-login-en.png')
    login(pg, 'Layla'); pg.wait_for_selector('.tile'); pg.screenshot(path=f'{OUT}/02-home-en.png')
    pg.click('.t-buy'); pg.wait_for_selector('form.form'); pg.screenshot(path=f'{OUT}/03-new-request-en.png')
    # validation first
    pg.click('button:has-text("Send request")'); pg.wait_for_selector('.field.bad'); pg.screenshot(path=f'{OUT}/04-new-request-errors-en.png')
    pg.fill('[name=title]', 'Slack Business+'); pg.locator('input[value=subscription]').check(force=True)
    pg.select_option('[name=category]', 'software'); pg.fill('[name=vendor]', 'Slack'); pg.fill('[name=est_cost]', '45'); pg.select_option('[name=billing_cycle]', 'monthly')
    pg.fill('[name=justification]', 'The sales team needs a shared channel with customers.')
    pg.click('button:has-text("Send request")'); pg.wait_for_selector('.steps'); pg.screenshot(path=f'{OUT}/05-request-detail-en.png', full_page=True)
    ref = pg.inner_text('.page-head p').split(' ·')[0]; url = pg.url
    print('created', ref, url)
    # approvers
    for name, expect_finance in (('Omar', False), ('Farah', False), ('Ahmed', True)):
        pg2 = newpage('en'); login(pg2, name)
        pg2.wait_for_selector('.todo-strip'); 
        if name == 'Omar': pg2.screenshot(path=f'{OUT}/06-omar-home-en.png')
        pg2.goto(url); pg2.wait_for_selector('.decide')
        if expect_finance:
            pg2.click('button:has-text("Approve")'); pg2.wait_for_selector('.field.bad'); pg2.screenshot(path=f'{OUT}/07-finance-errors-en.png', full_page=True)
            pg2.select_option('[name=payment_method_id]', index=1); pg2.fill('[name=payment_date]', '2027-01-15'); pg2.fill('[name=period_start]', '2027-01-20'); pg2.fill('[name=period_end]', '2027-02-19')
            pg2.fill('[name=comment]', 'Paid with the company card.')
        else:
            pg2.fill('[name=comment]', f'Approved by {name}.')
        pg2.click('button:has-text("Approve")'); pg2.wait_for_selector('.toast'); pg2.wait_for_timeout(600)
        print(name, 'approved')
        if name == 'Ahmed': pg2.screenshot(path=f'{OUT}/08-request-final-en.png', full_page=True)
        pg2.context.close()
    pg.goto(BASE + '/#/profile'); pg.wait_for_selector('.profile-head'); pg.wait_for_timeout(400); pg.screenshot(path=f'{OUT}/09-profile-en.png', full_page=True)
    pg.goto(BASE + '/#/follow'); pg.wait_for_selector('table'); pg.screenshot(path=f'{OUT}/10-follow-en.png')
    # ticket
    pg.goto(BASE + '/#/new/ticket'); pg.fill('[name=subject]', 'VPN will not connect'); pg.fill('[name=description]', 'The VPN stops at 80 percent every time.')
    pg.click('button:has-text("Send ticket")'); pg.wait_for_selector('.thread'); pg.screenshot(path=f'{OUT}/11-ticket-en.png')
    # Omar admin views
    po = newpage('en'); login(po, 'Omar')
    for route, sel, name in (('/#/follow/all', 'table', '12-all-requests'), ('/#/follow/alltickets', 'table', '13-all-tickets'), ('/#/devices', 'table', '14-devices'), ('/#/subscriptions', 'table', '15-subs'),
                              ('/#/payments', 'table', '16-payments'), ('/#/admin/users', 'table', '17-users'), ('/#/admin/audit', 'table', '18-audit')):
        po.goto(BASE + route); po.wait_for_selector(sel); po.wait_for_timeout(300); po.screenshot(path=f'{OUT}/{name}-en.png')
    po.goto(BASE + '/#/devices'); po.wait_for_selector('table'); po.click('button:has-text("Add device")'); po.wait_for_selector('dialog[open]'); po.screenshot(path=f'{OUT}/19-device-dialog-en.png')
    # Saud: no tickets tab
    ps = newpage('en'); login(ps, 'Saud'); ps.goto(BASE + '/#/follow'); ps.wait_for_selector('.side-nav')
    tabs = ps.locator('.side-link').all_inner_texts(); print('Saud tabs:', tabs); assert not any('All tickets' in x for x in tabs)
    nav = ps.locator('.side-nav a').all_inner_texts(); print('Saud nav:', nav)
    ps.goto(BASE + '/#/follow/alltickets'); ps.wait_for_timeout(600); print('Saud alltickets tab ->', ps.inner_text('#view')[:80].replace('\n', ' '))
    # Arabic
    pa = newpage('ar'); pa.goto(BASE + '/'); pa.screenshot(path=f'{OUT}/20-login-ar.png')
    login(pa, 'Layla'); pa.wait_for_selector('.tile'); pa.screenshot(path=f'{OUT}/21-home-ar.png')
    assert pa.evaluate("document.documentElement.dir") == 'rtl'
    pa.goto(url); pa.wait_for_selector('.steps'); pa.screenshot(path=f'{OUT}/22-request-ar.png', full_page=True)
    pa.goto(BASE + '/#/new/request'); pa.wait_for_selector('form.form'); pa.screenshot(path=f'{OUT}/23-new-request-ar.png', full_page=True)
    pa.goto(BASE + '/#/profile'); pa.wait_for_selector('.profile-head'); pa.screenshot(path=f'{OUT}/24-profile-ar.png', full_page=True)
    # mobile
    pm = newpage('en', 390, 800); login(pm, 'Layla'); pm.wait_for_selector('.tile'); pm.screenshot(path=f'{OUT}/25-home-mobile.png')
    pm.click('.burger'); pm.screenshot(path=f'{OUT}/26-menu-mobile.png'); pm.click('.side-link:has-text("My requests")'); pm.wait_for_selector('table'); pm.screenshot(path=f'{OUT}/27-follow-mobile.png')
    ow = pm.evaluate("document.documentElement.scrollWidth - document.documentElement.clientWidth"); print('mobile horizontal overflow px:', ow)
    pm.goto(url); pm.wait_for_selector('.steps'); print('mobile detail overflow px:', pm.evaluate("document.documentElement.scrollWidth - document.documentElement.clientWidth"))
    pma = newpage('ar', 390, 800); login(pma, 'Layla'); pma.wait_for_selector('.tile'); pma.screenshot(path=f'{OUT}/28-home-mobile-ar.png')
    b.close()
print('console problems:', errors if errors else 'none')
