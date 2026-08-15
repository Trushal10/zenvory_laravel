import { onBeforeUnmount, ref, watch } from 'vue';

/**
 * THE SETTLE — a figure counting up and locking into place, the way a
 * settlement lands. Returns a ref holding the current number; the caller formats
 * it (inr / groupIndian / pct) and renders it mono + tabular-nums.
 *
 * Under `prefers-reduced-motion: reduce` the target is returned immediately and
 * no frames are ever scheduled — the static state is the finished state.
 * Negative targets count down from zero, which is what the leak rows want.
 *
 * Port of the React hook of the same name; `target` and `active` may be refs or
 * plain values.
 */
export function useCountUp(target, active = true, durationMs = 1150) {
  const toOf = () => {
    const raw = typeof target === 'object' && target !== null && 'value' in target ? target.value : target;
    const n = Number(raw);

    return Number.isFinite(n) ? n : 0;
  };

  const activeOf = () =>
    typeof active === 'object' && active !== null && 'value' in active ? active.value : active;

  const value = ref(prefersReducedMotion() ? toOf() : 0);
  let frame = 0;

  const stop = () => {
    if (frame) cancelAnimationFrame(frame);
    frame = 0;
  };

  watch(
    [() => toOf(), () => activeOf()],
    ([to, isActive]) => {
      stop();
      if (!isActive) return;

      const noMotion =
        prefersReducedMotion() ||
        typeof window === 'undefined' ||
        typeof window.requestAnimationFrame !== 'function' ||
        durationMs <= 0;

      if (noMotion) {
        value.value = to;
        return;
      }

      let startedAt = 0;

      const tick = (now) => {
        if (!startedAt) startedAt = now;

        const t = Math.min(1, (now - startedAt) / durationMs);
        // ease-out quart: fast off the mark, then it settles rather than drifts
        const eased = 1 - (1 - t) ** 4;

        value.value = t === 1 ? to : to * eased;
        if (t < 1) frame = requestAnimationFrame(tick);
      };

      value.value = 0;
      frame = requestAnimationFrame(tick);
    },
    { immediate: true },
  );

  onBeforeUnmount(stop);

  return value;
}

function prefersReducedMotion() {
  return (
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches
  );
}

export default useCountUp;
