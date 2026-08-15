import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

/**
 * Anchoring for the two controls that own their own popup — the select and the
 * date field.
 *
 * The panel is teleported to <body> and positioned `fixed` rather than being
 * absolutely placed next to its trigger. That is the only arrangement that
 * survives everywhere these controls are used: the modal scrolls
 * (`overflow-y-auto` on .card), the drawer scrolls, the orders table scrolls
 * sideways, and an absolutely-positioned panel inside any of those is clipped by
 * the ancestor it lives in. A native <select> popup is not clipped by anything,
 * so neither may ours.
 *
 * The cost of `fixed` is that the panel no longer moves with its trigger, so the
 * position is recomputed on every scroll (captured, so inner scrollers count)
 * and on resize.
 *
 *   const pop = usePopover();
 *   <button ref="pop.trigger" @click="pop.toggle()">
 *   <Teleport to="body"><div v-if="pop.open.value" ref="pop.panel" :style="pop.style.value">
 */
export function usePopover({ gap = 4, matchWidth = true, minWidth = 0, returnFocus = null } = {}) {
  const open = ref(false);
  /**
   * What the panel is measured against. For the select that is the button
   * itself; for the date field it is the wrapper, so the calendar lines up with
   * the left edge of the box rather than with the little calendar button.
   */
  const trigger = ref(null);
  const panel = ref(null);
  const style = ref({});
  /** 'down' | 'up' — exposed so the caller can flip its enter animation. */
  const placement = ref('down');

  function place() {
    const t = trigger.value;
    if (!t) return;

    const r = t.getBoundingClientRect();
    const panelH = panel.value?.offsetHeight || 0;
    const panelW = panel.value?.offsetWidth || r.width;

    const below = window.innerHeight - r.bottom - gap;
    const above = r.top - gap;
    // Flip up only when below genuinely cannot hold the panel AND above is
    // roomier — otherwise a panel that is merely tall would jump upward.
    const up = panelH > below && above > below;
    placement.value = up ? 'up' : 'down';

    // Keep the panel on screen horizontally; 8px of breathing room at the edge.
    const left = Math.min(Math.max(8, r.left), Math.max(8, window.innerWidth - panelW - 8));

    style.value = {
      position: 'fixed',
      left: `${Math.round(left)}px`,
      top: up ? '' : `${Math.round(r.bottom + gap)}px`,
      bottom: up ? `${Math.round(window.innerHeight - r.top + gap)}px` : '',
      minWidth: `${Math.round(matchWidth ? Math.max(r.width, minWidth) : minWidth)}px`,
      // Never taller than the space it has, so a long list scrolls rather than
      // running off the bottom of the window.
      maxHeight: `${Math.round(Math.max(140, (up ? above : below) - 8))}px`,
      zIndex: 85, // above the modal and drawer (70), below the toasts (90)
    };
  }

  const onScroll = () => (open.value ? place() : undefined);

  function onPointerDown(e) {
    if (!open.value) return;
    if (trigger.value?.contains(e.target) || panel.value?.contains(e.target)) return;
    open.value = false;
  }

  function onKeyDown(e) {
    if (open.value && e.key === 'Escape') {
      e.stopPropagation(); // an Escape meant for the menu must not also shut the modal
      open.value = false;
      // The anchor is not always focusable — the date field anchors to its
      // wrapper — so the caller can say where focus should land instead.
      if (returnFocus) returnFocus();
      else trigger.value?.focus();
    }
  }

  watch(open, async (isOpen) => {
    if (!isOpen) {
      window.removeEventListener('scroll', onScroll, true);
      window.removeEventListener('resize', onScroll);
      document.removeEventListener('pointerdown', onPointerDown, true);
      document.removeEventListener('keydown', onKeyDown, true);
      return;
    }

    // Twice on purpose. The first pass runs before the panel exists, so it only
    // stops it painting at 0,0; the second runs once it has been laid out, when
    // its real height and width can decide whether to flip up and how far the
    // edge clamp has to pull it back.
    place();
    await nextTick();
    place();

    window.addEventListener('scroll', onScroll, true);
    window.addEventListener('resize', onScroll);
    document.addEventListener('pointerdown', onPointerDown, true);
    document.addEventListener('keydown', onKeyDown, true);
  });

  onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll, true);
    window.removeEventListener('resize', onScroll);
    document.removeEventListener('pointerdown', onPointerDown, true);
    document.removeEventListener('keydown', onKeyDown, true);
  });

  return {
    open,
    trigger,
    panel,
    style,
    placement,
    place,
    toggle: () => (open.value = !open.value),
    close: () => (open.value = false),
  };
}

export default usePopover;
