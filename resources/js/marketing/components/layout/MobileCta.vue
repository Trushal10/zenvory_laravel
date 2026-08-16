<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { AnimatePresence, motion, useReducedMotion } from 'motion-v';
import { CONTENT } from '../../lib/content';
import Button from '../ui/Button.vue';

/**
 * The action bar that docks to the bottom of a phone.
 *
 * On a wide screen the nav's "Start free" is on screen for the whole scroll. On
 * a phone it is behind a menu button, and these pages are long — the home page
 * runs eleven sections. That leaves the primary action two taps away for most of
 * the visit, which on a marketing site is the single most expensive thing a
 * layout can do.
 *
 * ── THE RULES IT FOLLOWS ────────────────────────────────────────────────────
 *   * Never over the hero. The hero already carries both CTAs at full size, and
 *     a bar duplicating them on first paint is a nag. It appears only after
 *     roughly one viewport of scroll.
 *   * Never on a page whose whole job is a form. On /contact the conversion IS
 *     the form; a floating "Start free" competes with it.
 *   * Never over the footer. Once the closing CTA band is in view the bar has
 *     nothing left to offer, so it retires rather than covering the links.
 *   * It gets out of the way of the phone's own furniture:
 *     `env(safe-area-inset-bottom)` clears the home indicator, and a matching
 *     spacer at the end of <main> means the last line of the footer is never
 *     hidden underneath it.
 *   * Under prefers-reduced-motion it cuts in and out instead of sliding.
 *
 * Rendered inside MarketingShell, once, rather than per page — one instance
 * means one scroll listener and one set of rules about when it may appear.
 */
const route = useRoute();
const reduceMotion = useReducedMotion();

const { mobileCta } = CONTENT;

/* Pages where a floating "Start free" would compete with the page's own
   conversion rather than support it. */
const MUTED_ROUTES = new Set(['/contact', '/login', '/register']);

/* How far down before it earns its place. One viewport is the hero on every
   marketing page; 0.85 of one shows the bar just as the hero's CTAs leave. */
const SHOW_AFTER = 0.85;

/* How close to the document foot before it retires — comfortably more than the
   closing CTA band plus the footer, so it is gone before either is reachable. */
const HIDE_WITHIN = 720;

const past = ref(false);
const atFoot = ref(false);

const allowed = computed(() => !MUTED_ROUTES.has(route.path));
const shown = computed(() => allowed.value && past.value && !atFoot.value);

let frame = 0;

const read = () => {
  frame = 0;

  const y = window.scrollY;
  const viewport = window.innerHeight;
  const remaining = document.documentElement.scrollHeight - (y + viewport);

  past.value = y > viewport * SHOW_AFTER;
  atFoot.value = remaining < HIDE_WITHIN;
};

const onScroll = () => {
  if (!frame) frame = window.requestAnimationFrame(read);
};

onMounted(() => {
  read();
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', onScroll);
  window.removeEventListener('resize', onScroll);
  if (frame) window.cancelAnimationFrame(frame);
});

const variants = computed(() =>
  reduceMotion.value
    ? { hidden: { opacity: 0 }, shown: { opacity: 1 } }
    : { hidden: { opacity: 0, y: 24 }, shown: { opacity: 1, y: 0 } },
);
</script>

<template>
  <AnimatePresence>
    <motion.div
      v-if="shown"
      key="mobile-cta"
      class="fixed inset-x-0 bottom-0 z-40 border-t border-ink/10 bg-paper/95 backdrop-blur-md lg:hidden"
      style="padding-bottom: env(safe-area-inset-bottom, 0px)"
      :variants="variants"
      initial="hidden"
      animate="shown"
      exit="hidden"
      :transition="{ duration: reduceMotion ? 0 : 0.28, ease: [0.22, 1, 0.36, 1] }"
    >
      <div class="mx-auto flex w-full max-w-[76rem] items-center gap-3 px-5 py-3 sm:px-8">
        <!-- The reason to tap, not a repeat of the button's label. Hidden on the
             narrowest phones, where two buttons already fill the row. -->
        <p class="hidden min-w-0 flex-1 text-[0.8125rem] leading-snug text-sub sm:block">
          {{ mobileCta.label }}
        </p>

        <Button :to="mobileCta.secondary.to" variant="ghost" class="flex-1 sm:flex-none">
          {{ mobileCta.secondary.label }}
        </Button>

        <Button :to="mobileCta.primary.to" class="flex-1 sm:flex-none">
          {{ mobileCta.primary.label }}
        </Button>
      </div>
    </motion.div>
  </AnimatePresence>
</template>
