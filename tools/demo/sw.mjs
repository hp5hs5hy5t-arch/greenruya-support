// Service worker that runs the real PHP code of the portal inside the browser (PHP compiled to WebAssembly).
// Everything stays in this browser. There is no server and nothing is sent anywhere.
import { PhpCgiWebBase } from './lib/PhpCgiWebBase.mjs';
import Php83 from './lib/php8.3-cgi-worker.mjs';
import sqlite from './ext/sqlite/8.3.mjs';
import mbstring from './ext/mbstring/8.3.mjs';

const scope = new URL(self.registration.scope).pathname;      // e.g. /greenruya-support/demo/
// The PHP engine does not pass request headers on to PHP. The portal needs the CSRF token header, so it is handed over here.
// Requests run one at a time so each one sees its own header value.
class DemoPhp extends PhpCgiWebBase {
  _queue = Promise.resolve();
  request(request) {
    const run = () => {
      this.env.HTTP_X_CSRF_TOKEN = request.headers.get('x-csrf-token') || '';
      this.env.HTTP_SEC_FETCH_SITE = 'same-origin';
      return super.request(request);
    };
    const result = this._queue.then(run, run);
    this._queue = result.catch(() => {});
    return result;
  }
}

const php = new DemoPhp(Promise.resolve({ default: Php83 }), {
  version: '8.3',
  docroot: '/persist/www/public',
  prefix: scope + 'php/',
  sharedLibs: [sqlite, mbstring],
  ini: 'session.save_path=/persist/www/storage/sessions\ndate.timezone=Asia/Riyadh\nupload_max_filesize=8M\npost_max_size=10M\nmemory_limit=256M\ndisplay_errors=0\nlog_errors=0',
  types: {
    css: 'text/css', js: 'text/javascript', mjs: 'text/javascript', json: 'application/json', svg: 'image/svg+xml',
    png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', gif: 'image/gif', webp: 'image/webp', ico: 'image/x-icon',
    woff2: 'font/woff2', woff: 'font/woff', ttf: 'font/ttf', txt: 'text/plain', webmanifest: 'application/manifest+json',
  },
});

self.addEventListener('install',  event => php.handleInstallEvent(event));
self.addEventListener('activate', event => php.handleActivateEvent(event));
self.addEventListener('fetch',    event => php.handleFetchEvent(event));
self.addEventListener('message',  event => php.handleMessageEvent(event));
