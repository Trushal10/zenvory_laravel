export const inr = (n, { sign = false } = {}) => {
  if (n === null || n === undefined || Number.isNaN(Number(n))) return '—';
  const v = Number(n);
  const s = new Intl.NumberFormat('en-IN', { maximumFractionDigits: Math.abs(v) >= 1000 ? 0 : 2 }).format(Math.abs(v));
  const prefix = v < 0 ? '−₹' : (sign && v > 0 ? '+₹' : '₹');
  return prefix + s;
};

export const num = (n) => (n === null || n === undefined ? '—' : new Intl.NumberFormat('en-IN').format(n));

export const pct = (n, digits = 1) =>
  n === null || n === undefined ? '—' : `${Number(n).toFixed(digits)}%`;

export const dt = (s) => {
  if (!s) return '—';
  const d = new Date(String(s).replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return s;
  return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
};

export const dtFull = (s) => {
  if (!s) return '—';
  const d = new Date(String(s).replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return s;
  return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};

export const ago = (s) => {
  if (!s) return '';
  const d = new Date(String(s).replace(' ', 'T') + (String(s).includes('Z') ? '' : 'Z'));
  const mins = Math.max(0, Math.round((Date.now() - d.getTime()) / 60000));
  if (mins < 60) return `${mins}m ago`;
  const hrs = Math.round(mins / 60);
  if (hrs < 24) return `${hrs}h ago`;
  return `${Math.round(hrs / 24)}d ago`;
};

/* ---- status metadata (chips share one vocabulary across the app) ---- */
export const ORDER_STATUS = {
  shipped:   { label: 'Shipped',   tone: 'info' },
  delivered: { label: 'Delivered', tone: 'good' },
  cancelled: { label: 'Cancelled', tone: 'mute' },
  return:    { label: 'Return',    tone: 'bad' },
  rto:       { label: 'RTO',       tone: 'warn' },
  exchange:  { label: 'Exchange',  tone: 'info' },
};

export const RETURN_STATUS = {
  in_transit: { label: 'In transit', tone: 'info' },
  received:   { label: 'Received',   tone: 'good' },
  missing:    { label: 'Missing',    tone: 'bad' },
  disputed:   { label: 'Disputed',   tone: 'warn' },
  resolved:   { label: 'Resolved',   tone: 'good' },
};

export const CLAIM_STATUS = {
  draft:    { label: 'Draft',    tone: 'mute' },
  filed:    { label: 'Filed',    tone: 'info' },
  approved: { label: 'Approved', tone: 'warn' },
  rejected: { label: 'Rejected', tone: 'bad' },
  paid:     { label: 'Paid',     tone: 'good' },
};

export const CLAIM_TYPES = {
  missing_return:   'Missing return',
  damaged:          'Damaged item',
  wrong_item:       'Wrong item back',
  lost_in_transit:  'Lost in transit',
  payment_mismatch: 'Payment mismatch',
  other:            'Other',
};

export const JOB_STATUS = {
  open:      { label: 'Open',      tone: 'info' },
  partial:   { label: 'Partial',   tone: 'warn' },
  completed: { label: 'Completed', tone: 'good' },
  cancelled: { label: 'Cancelled', tone: 'mute' },
};

export const TASK_STATUS = {
  todo:      { label: 'To do',       tone: 'mute' },
  doing:     { label: 'In progress', tone: 'info' },
  done:      { label: 'Done',        tone: 'good' },
  cancelled: { label: 'Cancelled',   tone: 'mute' },
};

export const TASK_PRIORITY = {
  low:    { label: 'Low',    tone: 'mute' },
  normal: { label: 'Normal', tone: 'info' },
  high:   { label: 'High',   tone: 'warn' },
};

/* A payout is `short` when the bank credit came in under the settlements dated
   around it — the one status on this list that is money owed to the seller. */
export const PAYOUT_STATUS = {
  unreconciled: { label: 'Unreconciled', tone: 'mute' },
  matched:      { label: 'Matched',      tone: 'good' },
  short:        { label: 'Short paid',   tone: 'bad' },
  over:         { label: 'Over paid',    tone: 'warn' },
};

export const CATALOG_STATUS = {
  active:   { label: 'Active',   tone: 'good' },
  draft:    { label: 'Draft',    tone: 'mute' },
  archived: { label: 'Archived', tone: 'mute' },
};

export const MAPPING_STATUS = {
  needs_mapping: { label: 'Needs mapping', tone: 'warn' },
  mapped:        { label: 'Mapped',        tone: 'good' },
  ignored:       { label: 'Ignored',       tone: 'mute' },
};

export const ROLES = {
  owner:   { label: 'Owner',   blurb: 'Everything, including billing and the team' },
  admin:   { label: 'Admin',   blurb: 'Everything except billing' },
  manager: { label: 'Manager', blurb: 'Imports, catalogue, orders, returns, claims, job works, exports' },
  staff:   { label: 'Staff',   blurb: 'Day-to-day: receive returns, adjust stock, update claims' },
  viewer:  { label: 'Viewer',  blurb: 'Read-only across the workspace' },
};
