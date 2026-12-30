# Live demo that needs no server and no account

`build.py` builds `docs/demo/`: the real portal (the same PHP files) running inside the visitor's browser.
PHP is compiled to WebAssembly and runs in a service worker. The sample database lives in the browser (IndexedDB).
Nothing is sent anywhere, and every visitor gets a private copy.

## Build

```
python3 tools/demo/build.py
```

Needs `python3` and `npm` (npm only downloads the PHP WebAssembly packages while building).
Commit the new `docs/demo/` folder. GitHub Pages serves it as plain static files.

## How it works

- `loader.js` registers `sw.mjs`, copies the portal files into the service worker's storage on the first visit, builds the sample data with `demo-init.php`, then opens `php/`.
- `sw.mjs` runs PHP 8.3 (WebAssembly) with `pdo_sqlite` and `mbstring`. It also passes the `X-CSRF-Token` header to PHP, which the engine does not do by itself.
- A new build changes the version in `manifest.json`. A visitor with an older copy is reset to the new one automatically (sample data starts again).
- `?reset=1` on the demo address wipes the visitor's copy. The orange "Demo" pill does the same.

## Limits

- Needs a recent Chrome, Edge or Safari over `https` (module service workers). Firefox may not work.
- First visit downloads about 20 MB and takes 20 to 40 seconds. Later visits start at once.
- Email, Microsoft sign-in and the scheduled jobs do not run here. Sign-in is a person picker.
- Private browsing windows may refuse to keep the data.
