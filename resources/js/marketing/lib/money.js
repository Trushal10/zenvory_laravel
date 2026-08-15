/**
 * Zenvory — money formatting.
 *
 * Indian digit grouping is implemented by hand so the output is deterministic
 * everywhere: no Intl, no locale data, no runtime surprises. Last three digits
 * stay together, everything above them is grouped in pairs.
 *
 *   1,04,500   ·   37,350   ·   2,499   ·   1,00,000
 *
 * Every string these helpers return is meant to be rendered in `font-mono`
 * with `tabular-nums`. Never hand-write a rupee string anywhere in the site.
 */

const RUPEE = '₹'; // ₹
const MINUS = '−'; // − typographic minus, matches the copy deck
const PLUS = '+';

/**
 * Group a run of digits the Indian way: last 3, then pairs.
 * Takes and returns a plain digit string, no sign and no decimal point.
 * @param {string} digits
 * @returns {string}
 */
function groupDigits(digits) {
  if (digits.length <= 3) return digits;

  const last3 = digits.slice(-3);
  const head = digits.slice(0, -3);
  const pairs = [];

  let cursor = head.length;
  while (cursor > 2) {
    pairs.unshift(head.slice(cursor - 2, cursor));
    cursor -= 2;
  }
  if (cursor > 0) pairs.unshift(head.slice(0, cursor));

  return `${pairs.join(',')},${last3}`;
}

/**
 * Indian grouping for a bare number — no currency glyph.
 *   groupIndian(104500)  -> "1,04,500"
 *   groupIndian(999)     -> "999"
 *   groupIndian(0)       -> "0"
 *   groupIndian(-18600)  -> "−18,600"
 *   groupIndian(1234.5)  -> "1,234.5"
 * @param {number|string} n
 * @returns {string}
 */
export function groupIndian(n) {
  const num = typeof n === 'number' ? n : Number(n);
  if (!Number.isFinite(num)) return '0';

  const negative = num < 0;
  const magnitude = Math.abs(num);
  const whole = Math.trunc(magnitude);
  const fraction = magnitude - whole;

  let out = groupDigits(String(whole));

  if (fraction > 0) {
    // Trim the float noise, keep whatever meaningful decimals were passed in.
    const decimals = String(Math.round(fraction * 1e6) / 1e6).slice(2);
    if (decimals) out += `.${decimals}`;
  }

  return negative ? MINUS + out : out;
}

/**
 * Rupee figure with Indian grouping.
 *   inr(104500)                  -> "₹1,04,500"
 *   inr(-18600)                  -> "−₹18,600"
 *   inr(3400, { sign: true })    -> "+₹3,400"
 *   inr(2499, { paise: true })   -> "₹2,499.00"
 *   inr(0)                       -> "₹0"
 *
 * The sign always sits outside the glyph, never inside it.
 * A negative value always shows its minus; `sign` only adds the leading plus
 * on positives (used for money coming back in, e.g. claims recovered).
 *
 * @param {number|string} value
 * @param {{ sign?: boolean, paise?: boolean }} [opts]
 * @returns {string}
 */
export function inr(value, opts = {}) {
  const { sign = false, paise = false } = opts || {};

  const num = typeof value === 'number' ? value : Number(value);
  const safe = Number.isFinite(num) ? num : 0;

  const magnitude = Math.abs(safe);
  const fixed = paise ? magnitude.toFixed(2) : String(Math.round(magnitude));
  const [wholeStr, decStr] = fixed.split('.');

  const body = RUPEE + groupDigits(wholeStr) + (decStr ? `.${decStr}` : '');

  // Round-to-zero cases (e.g. -0.2 without paise) must not render a sign.
  const isZero = Number(fixed) === 0;

  if (safe < 0 && !isZero) return MINUS + body;
  if (sign && !isZero) return PLUS + body;
  return body;
}

/**
 * Percentage.
 *   pct(20.9) -> "20.9%"
 *   pct(20)   -> "20%"
 *   pct(-4.5) -> "−4.5%"
 * Trailing zeros are dropped; two decimal places is the ceiling.
 * @param {number|string} n
 * @returns {string}
 */
export function pct(n) {
  const num = typeof n === 'number' ? n : Number(n);
  if (!Number.isFinite(num)) return '0%';

  const negative = num < 0;
  const rounded = Math.round(Math.abs(num) * 100) / 100;

  return `${negative && rounded !== 0 ? MINUS : ''}${rounded}%`;
}
