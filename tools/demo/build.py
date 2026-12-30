#!/usr/bin/env python3
"""Builds the static "live demo": the real portal (PHP) running inside the browser with PHP compiled to WebAssembly.

Usage:  python3 tools/demo/build.py [OUT_DIR]        (default OUT_DIR: docs/demo)
Needs:  python3, node/npm (only to download the PHP-WebAssembly packages), internet for npm.
The output is plain static files. Host them anywhere (GitHub Pages works).
"""
import hashlib, json, os, re, shutil, subprocess, sys, tarfile, tempfile, pathlib

ROOT = pathlib.Path(__file__).resolve().parents[2]
HERE = pathlib.Path(__file__).resolve().parent
OUT = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else ROOT / 'docs' / 'demo').resolve()
PKGS = {'php-cgi-wasm': '0.2.0', 'php-wasm-sqlite': '0.2.0', 'php-wasm-mbstring': '0.2.0'}
WASM_83 = '63dd867aea621fa32c8237f25cf15d6736495a93.wasm'   # the PHP 8.3 CGI build referenced by php8.3-cgi-worker.mjs

def fetch_pkg(name, ver, dest):
    with tempfile.TemporaryDirectory() as t:
        subprocess.run(['npm', 'pack', f'{name}@{ver}', '--silent'], cwd=t, check=True, stdout=subprocess.DEVNULL)
        tgz = next(pathlib.Path(t).glob('*.tgz'))
        dest.mkdir(parents=True, exist_ok=True)
        with tarfile.open(tgz) as tf:
            for m in tf.getmembers():
                if m.isfile():
                    m.name = m.name.split('/', 1)[1]
                    tf.extract(m, dest, filter='data')

def main():
    if OUT.exists(): shutil.rmtree(OUT)
    OUT.mkdir(parents=True)
    with tempfile.TemporaryDirectory() as t:
        t = pathlib.Path(t)
        for n, v in PKGS.items(): fetch_pkg(n, v, t / n)
        # ---- PHP runtime (only what PHP 8.3 + the sqlite and mbstring extensions need) ----
        lib = OUT / 'lib'; lib.mkdir()
        cgi = t / 'php-cgi-wasm'
        for f in ['PhpCgiBase.mjs', 'PhpCgiWebBase.mjs', 'parseResponse.mjs', 'breakoutRequest.mjs', 'fsOps.mjs', 'resolveDependencies.mjs',
                  'webTransactions.mjs', 'idbfsSync.mjs', 'msg-bus.mjs', '_Event.mjs', 'OutputBuffer.mjs', 'php8.3-cgi-worker.mjs', WASM_83, 'LICENSE', 'NOTICE']:
            shutil.copy(cgi / f, lib / f)
        for pkg, key, files in (('php-wasm-sqlite', 'sqlite', ['php8.3-sqlite.so', 'php8.3-pdo-sqlite.so', 'libsqlite3.so']),
                                ('php-wasm-mbstring', 'mbstring', ['php8.3-mbstring.so', 'libonig.so'])):
            d = OUT / 'ext' / key; d.mkdir(parents=True)
            for f in files + ['8.3.mjs', 'LICENSE']: shutil.copy(t / pkg / f, d / f)
    # ---- the portal itself ----
    app = OUT / 'app'
    for sub in ('public', 'lib', 'bin'):
        shutil.copytree(ROOT / sub, app / sub, ignore=shutil.ignore_patterns('__pycache__', '*.sqlite*', '.gitkeep', '.htaccess'))
    shutil.copy(ROOT / '.devcontainer' / 'config.demo.php', app / 'config.demo.php')
    # The bin scripts refuse to run from a web server. In this copy they run once, from demo-init.php.
    for f in (app / 'bin').glob('*.php'):
        s = f.read_text()
        s = re.sub(r"^if \(PHP_SAPI !== 'cli'\).*\n", '', s, flags=re.M)
        s = s.replace("require dirname(__DIR__) . '/lib/bootstrap.php';", "require_once dirname(__DIR__) . '/lib/bootstrap.php';")
        s = re.sub(r'\bexit\(0\);', 'return;', s)
        f.write_text(s)
    shutil.copy(HERE / 'demo-init.php', app / 'public' / 'demo-init.php')
    shutil.copy(HERE / 'demo-banner.js', app / 'public' / 'assets' / 'js' / 'demo-banner.js')
    shutil.copy(HERE / 'demo-banner.css', app / 'public' / 'assets' / 'css' / 'demo-banner.css')
    idx = app / 'public' / 'index.php'
    s = idx.read_text()
    assert s.count('</body></html>') == 2, 'index.php changed: update the demo patch'
    s = s.replace('</body></html>', '<script type="module" src="assets/js/demo-banner.js"></script></body></html>')
    s = s.replace('<strong>Local testing only</strong>', '<strong>Demo: choose who to sign in as. Every sign-in asks for a 4-digit PIN. Only Omar has one at first; he sets the others in Admin &gt; Users.<br><span dir="rtl" lang="ar">تجربة: اختر الشخص الذي تدخل باسمه. كل دخول يطلب رقمًا سريًا. لعمر وحده رقم في البداية، وهو يحدد أرقام الباقين من الإدارة &gt; المستخدمون.</span></strong>')
    idx.write_text(s)
    pin = app / 'public' / 'auth' / 'pin.php'
    s = pin.read_text()
    assert s.count('</body></html>') == 1, 'pin.php changed: update the demo patch'
    pin.write_text(s.replace('</body></html>', '<script type="module" src="../assets/js/demo-banner.js"></script></body></html>'))
    manifest = sorted(str(p.relative_to(app)).replace(os.sep, '/') for p in app.rglob('*') if p.is_file())
    h = hashlib.sha256()
    for f in manifest: h.update(f.encode()); h.update((app / f).read_bytes())
    for f in ('sw.mjs', 'loader.js'): h.update((HERE / f).read_bytes())
    (OUT / 'manifest.json').write_text(json.dumps({'version': h.hexdigest()[:16], 'files': manifest}))
    # ---- loader page + worker ----
    for f in ('sw.mjs', 'index.html', 'loader.js', 'loader.css'): shutil.copy(HERE / f, OUT / f)
    (OUT / '.nojekyll').write_text('')
    size = sum(p.stat().st_size for p in OUT.rglob('*') if p.is_file())
    print(f'Built {len(manifest)} app files, {size / 1e6:.1f} MB, into {OUT}')

main()
