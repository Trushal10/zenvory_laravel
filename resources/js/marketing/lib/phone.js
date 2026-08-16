/**
 * Zenvory — Indian mobile numbers, as sellers actually type them.
 *
 * The contact form asks for "10-digit number, without +91", and both the page
 * and the server used to enforce exactly that: anything else came back as an
 * error telling the seller to go and delete the country code themselves. But
 * "+91 98765 43210" is how the number sits in a WhatsApp contact card, and
 * pasting it is the single most likely thing to happen in that field. Rejecting
 * a correct number because of how it was pasted is a conversion loss dressed up
 * as validation.
 *
 * So the shapes below all reduce to the same ten digits:
 *
 *   9876543210        →  9876543210
 *   +91 98765 43210   →  9876543210     (country code, spaces)
 *   91-9876543210     →  9876543210     (country code, dashes)
 *   09876543210       →  9876543210     (trunk prefix)
 *
 * Everything else is still refused, including numbers that only look right: an
 * Indian mobile opens 6-9, so a 10-digit string starting 0-5 is a landline or a
 * typo and is rejected rather than quietly stored.
 *
 * `toDigits` deliberately returns whatever digits it was left with rather than
 * '' on failure, so an empty field and a mistyped one stay distinguishable —
 * the first should say "WhatsApp number is needed", the second should say what
 * shape it wants, and collapsing both to '' gives them the same message.
 *
 * MIRRORED IN PHP. App\Http\Requests\StoreLeadRequest::normalisePhone() does
 * exactly this before its rule runs. The two must agree — a value this file
 * accepts and the server rejects is the worst kind of form bug, because the page
 * has already told the seller it was fine. Change one, change the other.
 */

/** A normalised Indian mobile: exactly ten digits, opening 6-9. */
const VALID = /^[6-9]\d{9}$/;

/**
 * Strip formatting and any country/trunk prefix. Returns digits, not a verdict.
 * @param {string} input
 * @returns {string}
 */
export function toDigits(input) {
  const digits = String(input ?? '').replace(/\D/g, '');

  // Country code, with or without the + that replace() has already dropped.
  if (digits.length === 12 && digits.startsWith('91')) return digits.slice(2);
  // The same, with the trunk 0 people sometimes leave in front of it.
  if (digits.length === 13 && digits.startsWith('091')) return digits.slice(3);
  // Trunk prefix on its own.
  if (digits.length === 11 && digits.startsWith('0')) return digits.slice(1);

  return digits;
}

/** Whether the input is a usable Indian mobile number, in any accepted shape. */
export function isPhone(input) {
  return VALID.test(toDigits(input));
}

export default toDigits;
