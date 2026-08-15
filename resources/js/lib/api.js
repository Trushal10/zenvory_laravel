const BASE = '/api/v1';

export const getToken = () => localStorage.getItem('zv_token');
export const setToken = (t) => (t ? localStorage.setItem('zv_token', t) : localStorage.removeItem('zv_token'));

/** Machine-readable code the server sends with the business-setup gate's 403. */
export const SETUP_REQUIRED = 'SETUP_REQUIRED';
/** Fired when a gated route is hit before setup is done. SetupGate listens. */
export const SETUP_REQUIRED_EVENT = 'zv:setup-required';

export class ApiFail extends Error {
  /**
   * `code`   — the server's machine-readable tag, when it sends one.
   * `errors` — { field: message } for forms that render errors inline.
   */
  constructor(status, message, details, code, errors) {
    super(message);
    this.status = status;
    this.details = details;
    this.code = code;
    this.errors = errors;
  }
}

export function qs(params = {}) {
  const clean = Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '');
  return clean.length ? '?' + new URLSearchParams(clean).toString() : '';
}

async function request(method, path, { body, form } = {}) {
  const headers = {};
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body) headers['Content-Type'] = 'application/json';
  const res = await fetch(BASE + path, { method, headers, body: form || (body ? JSON.stringify(body) : undefined) });
  if (res.status === 204) return null;
  let data = null;
  try { data = await res.json(); } catch { /* empty */ }
  if (!res.ok) {
    if (res.status === 401 && getToken()) {
      setToken(null);
      window.dispatchEvent(new Event('zv:signout'));
    }
    // The setup gate is not a permission problem — the workspace simply has not
    // finished the wizard. Announce it so the app can move the seller there
    // instead of surfacing a raw "not allowed" message.
    if (res.status === 403 && data?.code === SETUP_REQUIRED) {
      window.dispatchEvent(new Event(SETUP_REQUIRED_EVENT));
      throw new ApiFail(403, data?.error || 'Finish your business setup first', data?.details, SETUP_REQUIRED);
    }
    throw new ApiFail(res.status, data?.error || `Request failed (${res.status})`, data?.details, data?.code, data?.errors);
  }
  return data;
}

export const api = {
  get: (path) => request('GET', path),
  post: (path, body) => request('POST', path, { body }),
  patch: (path, body) => request('PATCH', path, { body }),
  del: (path) => request('DELETE', path),
  upload: (path, form) => request('POST', path, { form }),
};

/** Authenticated CSV download → browser save. */
export async function downloadCSV(path, filename) {
  const res = await fetch(BASE + path, { headers: { Authorization: `Bearer ${getToken()}` } });
  if (!res.ok) {
    let msg = 'Export failed';
    let code;
    try {
      const data = await res.json();
      msg = data.error || msg;
      code = data.code;
    } catch { /* noop */ }
    if (res.status === 403 && code === SETUP_REQUIRED) window.dispatchEvent(new Event(SETUP_REQUIRED_EVENT));
    throw new ApiFail(res.status, msg, undefined, code);
  }
  const blob = await res.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  a.click();
  URL.revokeObjectURL(url);
}
