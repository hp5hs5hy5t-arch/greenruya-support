"""Side menu, companies and logos, shared subscriptions, profile editing, animations. Needs the dev server and demo data."""
import os, sys
from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright
BASE = 'http://127.0.0.1:8099'; OUT = '/tmp/shots'; os.makedirs(OUT, exist_ok=True)
errors = []
def logo_png(path, text, color):
    im = Image.new('RGBA', (360, 120), (255, 255, 255, 0)); d = ImageDraw.Draw(im)
    d.rounded_rectangle((8, 8, 112, 112), 24, fill=color); d.text((140, 50), text, fill=color)
    im.save(path)
logo_png('/tmp/ova.png', 'OVA', (185, 82, 35, 255)); logo_png('/tmp/noor.png', 'Noor Path', (70, 111, 131, 255)); logo_png('/tmp/canva.png', 'Canva', (0, 196, 204, 255))
Image.new('RGB', (600, 600), (110, 140, 60)).save('/tmp/me.jpg')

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

    om = newpage(); login(om, 'Omar'); om.wait_for_selector('.tile')
    print('Omar menu:', om.locator('.side-link').all_inner_texts())
    om.screenshot(path=f'{OUT}/s1-home-omar.png')
    # companies: edit OVA (logo + domain), Noor Path (logo), add a new one
    om.goto(BASE + '/#/admin/companies'); om.wait_for_selector('table >> visible=true')
    print('companies:', om.locator('tbody tr td:first-child b').all_inner_texts())
    om.locator('tr:has(b:text-is("OVA")) button:has-text("Edit")').click(); om.wait_for_selector('dialog[open]')
    om.set_input_files('dialog input[type=file]', '/tmp/ova.png'); om.fill('dialog [name=domains]', 'ovapac.com\nova.sa')
    om.click('dialog button[type=submit]'); om.wait_for_selector('dialog', state='detached'); om.wait_for_timeout(600)
    assert om.locator('tr:has(b:text-is("OVA")) img.logo').count() == 1, 'OVA logo shows in the table'
    assert om.locator('.co-logo img').count() == 1, 'Omar sees the OVA logo in the menu'
    om.locator('tr:has(b:text-is("Noor Path")) button:has-text("Edit")').click(); om.wait_for_selector('dialog[open]')
    om.set_input_files('dialog input[type=file]', '/tmp/noor.png'); om.click('dialog button[type=submit]'); om.wait_for_selector('dialog', state='detached'); om.wait_for_timeout(500)
    om.click('button:has-text("Add company")'); om.wait_for_selector('dialog[open]')
    om.fill('dialog [name=name]', 'Test Co'); om.fill('dialog [name=domains]', 'ovapac.com')
    om.click('dialog button[type=submit]'); om.wait_for_selector('dialog .field.bad'); print('taken domain error:', om.inner_text('dialog .field[data-field=domains] .err'))
    om.fill('dialog [name=domains]', 'testco.example'); om.click('dialog button[type=submit]'); om.wait_for_selector('dialog', state='detached'); om.wait_for_timeout(400)
    om.screenshot(path=f'{OUT}/s2-companies.png', full_page=True)

    # subscription: Canva shared by OVA and Noor Path + logo upload
    om.goto(BASE + '/#/subscriptions'); om.wait_for_selector('table >> visible=true')
    om.locator('tr:has(b:text-is("Canva Teams")) button:has-text("Edit")').click(); om.wait_for_selector('dialog[open]')
    for n in ['OVA', 'Noor Path']: om.locator(f'dialog .check.co:has-text("{n}") input').check()
    om.locator('dialog .check.co:has-text("General") input').uncheck()
    om.screenshot(path=f'{OUT}/s3-sub-form.png')
    om.set_input_files('dialog input[name=logo]', '/tmp/canva.png')
    om.click('dialog button[type=submit]'); om.wait_for_selector('dialog', state='detached'); om.wait_for_timeout(700)
    row = om.locator('tr:has(b:text-is("Canva Teams"))')
    print('Canva companies:', row.locator('.chip').all_inner_texts())
    ok = om.evaluate("() => { const i = document.querySelector('tr img.logo[src*=\"api.php\"]'); return i ? i.complete && i.naturalWidth > 0 : false }")
    print('uploaded product logo renders:', ok); assert ok, 'logo must save and show'
    om.screenshot(path=f'{OUT}/s4-subs.png', full_page=True)
    om.goto(BASE + '/#/reports/finance'); om.wait_for_selector('.hbars'); om.wait_for_timeout(900); om.screenshot(path=f'{OUT}/s5-report-company.png', full_page=True)

    # Layla: ovapac-less user, edits her own details
    ly = newpage(); login(ly, 'Layla'); ly.goto(BASE + '/#/profile'); ly.wait_for_selector('.self-card')
    print('Layla menu:', ly.locator('.side-link').all_inner_texts())
    ly.set_input_files('.self-card input[type=file]', '/tmp/me.jpg'); ly.wait_for_timeout(900)
    assert ly.locator('.profile-head img.avatar').count() == 1, 'photo shows on the profile'
    ly.click('button:has-text("Edit contact details")'); ly.wait_for_selector('dialog[open]')
    ly.fill('dialog [name=preferred_name]', 'Lulu'); ly.fill('dialog [name=phone]', '+966 50 000 1111'); ly.click('dialog button[type=submit]'); ly.wait_for_selector('dialog', state='detached'); ly.wait_for_timeout(500)
    assert 'Lulu' in ly.inner_text('.profile-head h1')
    ly.click('.self-card button:has-text("Request a change")'); ly.wait_for_selector('dialog[open]')
    ly.select_option('dialog [name=field]', 'job_title'); ly.fill('dialog [name=value]', 'Senior Brand Manager'); ly.click('dialog button[type=submit]'); ly.wait_for_selector('dialog', state='detached'); ly.wait_for_timeout(500)
    ly.screenshot(path=f'{OUT}/s6-profile-layla.png', full_page=True)
    # Omar approves
    om.goto(BASE + '/#/profile-requests'); om.wait_for_selector('table >> visible=true'); om.screenshot(path=f'{OUT}/s7-requests.png')
    om.click('button:has-text("Approve")'); om.wait_for_timeout(700)
    ly.reload(); ly.wait_for_selector('.self-card'); assert 'Senior Brand Manager' in ly.inner_text('.profile-head p'), 'approved change applied'

    # Arabic + mobile
    ar = newpage('ar'); login(ar, 'Omar'); ar.wait_for_selector('.tile'); ar.screenshot(path=f'{OUT}/s8-home-ar.png')
    ar.goto(BASE + '/#/subscriptions'); ar.wait_for_selector('table >> visible=true'); ar.wait_for_timeout(500); ar.screenshot(path=f'{OUT}/s9-subs-ar.png')
    pm = newpage('en', 390, 800); login(pm, 'Omar') if False else None
    pm.goto(BASE + '/'); pm.click('.dev-box button:has-text("Omar")'); pm.wait_for_selector('.main-top')
    pm.click('#burger'); pm.wait_for_timeout(500); pm.screenshot(path=f'{OUT}/s10-mobile-menu.png')
    pm.click('.side-link:has-text("Companies")'); pm.wait_for_selector('table >> visible=true'); pm.wait_for_timeout(500)
    print('mobile overflow:', pm.evaluate('document.documentElement.scrollWidth - innerWidth'), 'drawer closed:', pm.evaluate("!document.body.classList.contains('side-open')"))
    pm.screenshot(path=f'{OUT}/s11-mobile-companies.png')
    b.close()
bad = [e for e in errors if '422' not in e]
print('console issues:', bad); sys.exit(1 if bad else 0)
