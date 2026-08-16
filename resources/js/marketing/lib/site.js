/**
 * Zenvory — deployment configuration the marketing site reads at boot.
 *
 * content.js owns the words. This owns the two or three values that are not
 * words at all but deployment facts: which WhatsApp line answers, which address
 * support replies from, when somebody is at the desk. They arrive from
 * config/zenvory.php through a JSON island in the Blade shell, so changing the
 * number that answers is an env edit and a cache clear rather than a rebuild.
 *
 * ── WHY THIS EXISTS ──────────────────────────────────────────────────────────
 * The WhatsApp number used to be a module constant in content.js carrying a
 * "placeholder — replace before launch" comment. Nothing enforced it, and a
 * comment is not a launch check. Here an unset number is a real state the site
 * renders honestly: `hasWhatsApp` is false, and every component that offers a
 * WhatsApp route hides it rather than linking to a line nobody is listening on.
 * A dead link on a contact page costs more trust than a missing one.
 */

const FALLBACK = {
  whatsapp: '',
  email: 'support@zenvory.in',
  hours: 'Mon–Sat, 10:00–19:00 IST',
};

/** Read the island once, at module load. Guarded — nothing here assumes a DOM. */
function read() {
  if (typeof document === 'undefined') return FALLBACK;

  const node = document.getElementById('zv-site');
  if (!node?.textContent) return FALLBACK;

  try {
    const parsed = JSON.parse(node.textContent);

    return {
      // Digits only. wa.me rejects +, spaces and dashes, and a number typed
      // with any of them into .env should still produce a working link.
      whatsapp: String(parsed.whatsapp ?? '').replace(/\D/g, ''),
      email: String(parsed.email || FALLBACK.email),
      hours: String(parsed.hours || FALLBACK.hours),
    };
  } catch {
    // A malformed island is a deploy problem, not a reason to fail the render.
    return FALLBACK;
  }
}

export const SITE = read();

/** True only when a real line is configured. Every WhatsApp affordance gates on this. */
export const hasWhatsApp = SITE.whatsapp.length > 0;

/** The wa.me link, or null when no line is configured — never a dead href. */
export const whatsappHref = hasWhatsApp ? `https://wa.me/${SITE.whatsapp}` : null;

export const emailHref = `mailto:${SITE.email}`;

export default SITE;
