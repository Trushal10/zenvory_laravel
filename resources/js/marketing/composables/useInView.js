import { onBeforeUnmount, ref, watch } from 'vue';

/**
 * Fire once when an element first enters the viewport.
 *
 *   const [el, inView] = useInView();
 *   <div ref="el">…</div>
 *
 * Once-only by default: as soon as the element has been seen the observer stops
 * watching it, so a figure that has settled never re-runs on scroll-back.
 *
 * Environments without IntersectionObserver report `true` immediately, so the
 * finished state is always what is shown. Port of the React hook.
 */
export function useInView(options = {}) {
  const { root = null, rootMargin = '0px 0px -10% 0px', threshold = 0.2, once = true } = options || {};

  const el = ref(null);
  const inView = ref(false);
  let observer = null;

  const disconnect = () => {
    observer?.disconnect();
    observer = null;
  };

  watch(el, (node) => {
    disconnect();
    if (!node) return;

    if (typeof IntersectionObserver === 'undefined') {
      inView.value = true;
      return;
    }

    observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            inView.value = true;
            if (once) observer.unobserve(entry.target);
          } else if (!once) {
            inView.value = false;
          }
        });
      },
      { root, rootMargin, threshold },
    );

    observer.observe(node);
  });

  onBeforeUnmount(disconnect);

  return [el, inView];
}

export default useInView;
