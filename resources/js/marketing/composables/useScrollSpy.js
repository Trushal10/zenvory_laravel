import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * Which section of the current page is being read.
 *
 * The nav carries six links, two of which — "How it works" and "Features" — are
 * anchors into the home page. Their active state was computed from
 * `isExactActive`, which is a ROUTE test: it is false for anything containing a
 * hash, so those two links could never highlight. On a page with eleven sections
 * that leaves the nav unable to say where the visitor is, which is most of what
 * a nav is for.
 *
 * ── WHY NOT JUST `location.hash` ────────────────────────────────────────────
 * The hash only changes when a link is clicked. A visitor who scrolls — which is
 * how these pages are read — never touches it, so the highlight would be right
 * once and then wrong for the rest of the page. This watches the sections
 * themselves.
 *
 * ── HOW IT PICKS ────────────────────────────────────────────────────────────
 * `rootMargin` reduces the viewport to a thin band just under the sticky bar,
 * so "intersecting" means "this section covers the reading line", and normally
 * exactly one section does. That is what makes the answer stable: comparing
 * visible AREA flickers at every boundary, because a tall section and a short
 * one swap which of them has more of the screen as they scroll past each other.
 *
 * Where two sections do straddle the band, the LATER one in the document wins.
 * The band sits near the top of the viewport, so the section crossing it from
 * below is the one filling the screen underneath — and it is the one a visitor
 * who has just jumped to an anchor has landed on. Picking the earlier one is
 * what made "How it works" stay lit after a jump to "Features": the two sections
 * meet exactly at the band's top edge, and the outgoing section was winning the
 * tie on a technicality of zero height.
 *
 * Returns a ref holding the active id, or '' when none of them covers the band —
 * the correct answer at the top of the page and in the footer, and the reason
 * the ref is not seeded with the first id.
 */
export function useScrollSpy(ids, { topOffset = 96 } = {}) {
  const active = ref('');

  let observer = null;
  /** Ids currently covering the band. `ids` is in document order. */
  const onScreen = new Set();

  const settle = () => {
    // Last match wins — see the note above on straddling sections.
    for (let i = ids.length - 1; i >= 0; i -= 1) {
      if (onScreen.has(ids[i])) {
        active.value = ids[i];

        return;
      }
    }

    active.value = '';
  };

  const connect = () => {
    disconnect();

    if (typeof IntersectionObserver === 'undefined') return;

    observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) onScreen.add(entry.target.id);
          else onScreen.delete(entry.target.id);
        });
        settle();
      },
      /* A band, not a viewport: from just under the sticky bar down to 20% of
         the screen. Wide enough that a section is never missed between two
         observer callbacks, narrow enough that two sections rarely share it. */
      { rootMargin: `-${topOffset}px 0px -80% 0px`, threshold: 0 },
    );

    ids.forEach((id) => {
      const node = document.getElementById(id);
      if (node) observer.observe(node);
    });
  };

  const disconnect = () => {
    observer?.disconnect();
    observer = null;
    onScreen.clear();
  };

  onMounted(connect);
  onBeforeUnmount(disconnect);

  /**
   * Re-attach when the set of ids changes — a route change swaps the whole page
   * out, and an observer still holding nodes from the previous one reports
   * nothing and never recovers.
   */
  const refresh = () => {
    active.value = '';
    connect();
  };

  return { active, refresh, disconnect };
}

export default useScrollSpy;
