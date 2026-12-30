// Thin wrapper over fetch for the JSON API.
export class ApiErr extends Error {
  constructor(status, code, fields) { super(code); this.status = status; this.code = code; this.fields = fields || {}; }
}

const csrf = () => document.querySelector('meta[name=csrf]')?.content || '';

async function call(route, { method = 'GET', params, body } = {}) {
  const qs = params ? '&' + new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v != null)).toString() : '';
  let res;
  try {
    res = await fetch('api.php?r=' + encodeURIComponent(route) + qs, {
      method, credentials: 'same-origin',
      headers: method === 'POST' ? { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() } : {},
      body: method === 'POST' ? JSON.stringify(body || {}) : undefined,
    });
  } catch { throw new ApiErr(0, 'network'); }
  let data = null;
  try { data = await res.json(); } catch { /* not json */ }
  if (res.status === 401) { location.reload(); throw new ApiErr(401, 'auth'); }
  if (!res.ok) throw new ApiErr(res.status, data?.error || 'server', data?.fields);
  return data;
}

/** Sends one file (multipart). `fields` are plain text fields such as kind and ref_id. */
async function upload(fields, file) {
  const fd = new FormData();
  for (const [k, v] of Object.entries(fields)) fd.append(k, v);
  fd.append('file', file, file.name);
  let res;
  try { res = await fetch('api.php?r=file/upload', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf() }, body: fd }); }
  catch { throw new ApiErr(0, 'network'); }
  let data = null;
  try { data = await res.json(); } catch { /* not json */ }
  if (res.status === 401) { location.reload(); throw new ApiErr(401, 'auth'); }
  if (!res.ok) throw new ApiErr(res.status, data?.error || 'server', data?.fields);
  return data;
}

export const api = {
  upload,
  get: (route, params) => call(route, { params }),
  post: (route, body) => call(route, { method: 'POST', body }),
};
