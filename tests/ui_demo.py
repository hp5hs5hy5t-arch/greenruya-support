"""Opens the static live demo (docs/demo, PHP running in the browser) and walks every menu link for every role.
Usage: serve the folder that contains docs/ (for example `python3 -m http.server 8123` in the repo root), then
       DEMO_URL=http://127.0.0.1:8123/docs/demo/ python3 tests/ui_demo.py
"""
import os, sys
from playwright.sync_api import sync_playwright
URL = os.environ.get('DEMO_URL', 'http://127.0.0.1:8123/docs/demo/')
fails = []
with sync_playwright() as p:
    b = p.chromium.launch()
    for name in ('Omar', 'Farah', 'Ahmed', 'Saud', 'Layla'):
        ctx = b.new_context(viewport={'width': 1366, 'height': 860}); pg = ctx.new_page(); issues = []
        pg.on('pageerror', lambda e: issues.append(str(e)[:150]))
        pg.on('response', lambda r: issues.append(f'HTTP {r.status} {r.url[-60:]}') if r.status >= 400 else None)
        pg.goto(URL); pg.wait_for_url('**/php/**', timeout=120000)
        pg.click(f'.dev-box button:has-text("{name}")'); pg.wait_for_selector('.side', timeout=60000)
        links = pg.eval_on_selector_all('.side a[href^="#/"]', 'els=>[...new Set(els.map(e=>e.getAttribute("href")))]')
        for h in links:
            pg.evaluate(f"location.hash='{h}'"); pg.wait_for_timeout(600); pg.wait_for_load_state('networkidle')
            if pg.query_selector('.error, .err-box, .empty.bad'): issues.append('error box on ' + h)
        print(('PASS' if not issues else 'FAIL'), name, len(links), 'screens', issues[:5])
        if issues: fails.append(name)
        ctx.close()
    b.close()
sys.exit(1 if fails else 0)
