"""Opens the static live demo (docs/demo, PHP running in the browser) and walks every menu link for every role.
Usage: serve the folder that contains docs/ (for example `python3 -m http.server 8123` in the repo root), then
       DEMO_URL=http://127.0.0.1:8123/docs/demo/ DEMO_OMAR_PIN=#### python3 tests/ui_demo.py
"""
import os, sys
from playwright.sync_api import sync_playwright
URL = os.environ.get('DEMO_URL', 'http://127.0.0.1:8123/docs/demo/')
OMAR_PIN = os.environ['DEMO_OMAR_PIN']      # Omar's first PIN. It is not stored in the repository.
fails = []
with sync_playwright() as p:
    b = p.chromium.launch()
    for name in ('Omar', 'Farah', 'Ahmed', 'Saud', 'Layla'):
        ctx = b.new_context(viewport={'width': 1366, 'height': 860}); pg = ctx.new_page(); issues = []
        pg.on('pageerror', lambda e: issues.append(str(e)[:150]))
        pg.on('response', lambda r: issues.append(f'HTTP {r.status} {r.url[-60:]}') if r.status >= 400 else None)
        pg.goto(URL); pg.wait_for_url('**/php/**', timeout=120000)
        # Only Omar has a PIN at first (given by Omar). He sets one for everybody else, then the person signs in with it.
        pg.click('.dev-box button:has-text("Omar")'); pg.wait_for_selector('#pin'); pg.fill('#pin', OMAR_PIN); pg.press('#pin', 'Enter'); pg.wait_for_selector('.side', timeout=60000)
        if name != 'Omar':
            pg.evaluate("""async()=>{const c=document.querySelector('meta[name=csrf]').content;
              const j=async(r,b)=>(await fetch('api.php?r='+r,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':c},body:JSON.stringify(b)})).status;
              const us=(await (await fetch('api.php?r=users')).json()).items; for (const u of us) if (u.pin_state==='none') await j('user/pin',{id:u.id,pin:'7391',pin2:'7391'});
              await fetch('auth/logout.php',{method:'POST',body:new URLSearchParams({csrf:c})});}""")
            pg.goto(URL + 'php/'); pg.wait_for_selector('.dev-box')
            pg.click(f'.dev-box button:has-text("{name}")'); pg.wait_for_selector('#pin'); pg.fill('#pin', '7391'); pg.press('#pin', 'Enter'); pg.wait_for_selector('.side', timeout=60000)
        links = pg.eval_on_selector_all('.side a[href^="#/"]', 'els=>[...new Set(els.map(e=>e.getAttribute("href")))]')
        for h in links:
            pg.evaluate(f"location.hash='{h}'"); pg.wait_for_timeout(600); pg.wait_for_load_state('networkidle')
            if pg.query_selector('.error, .err-box, .empty.bad'): issues.append('error box on ' + h)
        print(('PASS' if not issues else 'FAIL'), name, len(links), 'screens', issues[:5])
        if issues: fails.append(name)
        ctx.close()
    b.close()
sys.exit(1 if fails else 0)
