import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Close-on-Escape for the modal and the drawer.
 *
 * React re-bound this on every `open` change because the hook could not be
 * called conditionally. Here the overlay components are v-if'd, so the listener
 * only exists while one is actually on screen and the handler needs no guard.
 */
export function useEsc(onClose) {
  const handler = (e) => {
    if (e.key === 'Escape') onClose?.();
  };

  onMounted(() => window.addEventListener('keydown', handler));
  onBeforeUnmount(() => window.removeEventListener('keydown', handler));
}
