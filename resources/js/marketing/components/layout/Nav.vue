<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { useRoute } from 'vue-router';
import { AnimatePresence, motion, useReducedMotion } from 'motion-v';
import { Menu, X } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import { useScrollSpy } from '../../composables/useScrollSpy';
import Container from '../ui/Container.vue';
import Button from '../ui/Button.vue';
import Mark from './Mark.vue';

const route = useRoute();
const reduceMotion = useReducedMotion();
const panelId = useId();

const EASE = [0.22, 1, 0.36, 1];
const SOLID_AT = 40; // px of scroll before the bar takes a paper ground
const FOCUSABLE = 'a[href], button:not([disabled])';

const scrolled = ref(false);
const open = ref(false);

const triggerRef = ref(null);
const trapRef = ref(null);
let wasOpen = false;

// The hero is the only ink ground the bar floats over. Everywhere else it starts
// solid, because a paper page under a transparent bar is unreadable.
const overInk = computed(() => route.path === '/');
const solid = computed(() => open.value || scrolled.value || !overInk.value);

/* rAF-throttled scroll read. */
let frame = 0;

const read = () => {
  frame = 0;
  scrolled.value = window.scrollY > SOLID_AT;
};

const onScroll = () => {
  if (!frame) frame = window.requestAnimationFrame(read);
};

/* Widening past lg hides the panel by CSS — close it so the scroll lock and the
   focus trap go with it. */
let mq = null;
const onMqChange = (e) => {
  if (e.matches) open.value = false;
};

/* Escape closes; Tab cycles inside the trigger + panel region. */
function onKeyDown(event) {
  if (!open.value) return;

  if (event.key === 'Escape') {
    event.preventDefault();
    open.value = false;
    return;
  }
  if (event.key !== 'Tab') return;

  const region = trapRef.value;
  if (!region) return;

  const items = Array.from(region.querySelectorAll(FOCUSABLE));
  if (!items.length) return;

  const first = items[0];
  const last = items[items.length - 1];
  const active = document.activeElement;

  if (event.shiftKey && (active === first || !region.contains(active))) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && active === last) {
    event.preventDefault();
    first.focus();
  }
}

onMounted(() => {
  read();
  window.addEventListener('scroll', onScroll, { passive: true });
  document.addEventListener('keydown', onKeyDown);

  if (typeof window.matchMedia === 'function') {
    mq = window.matchMedia('(min-width: 1024px)');
    mq.addEventListener('change', onMqChange);
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', onScroll);
  document.removeEventListener('keydown', onKeyDown);
  if (frame) window.cancelAnimationFrame(frame);
  mq?.removeEventListener('change', onMqChange);
  document.body.style.overflow = '';
});

/* Any navigation shuts the panel. */
watch(() => [route.path, route.hash], () => {
  open.value = false;
});

/* Body scroll lock while the panel is up, and focus back to the trigger when it
   closes. */
watch(open, (isOpen) => {
  document.body.style.overflow = isOpen ? 'hidden' : '';

  if (isOpen) {
    wasOpen = true;
  } else if (wasOpen) {
    wasOpen = false;
    triggerRef.value?.focus();
  }
});

/* ── which section is being read ─────────────────────────────────────────────
   The two anchor links computed their active state from `isExactActive`, a
   ROUTE test that is false for anything with a hash — so "How it works" and
   "Features" could never highlight, on the one page where they point somewhere.
   The spy watches the sections themselves, so the highlight follows the scroll
   rather than the last click. */
const SPY_IDS = CONTENT.nav.links
  .filter((link) => link.to.startsWith('/#'))
  .map((link) => link.to.slice(2));

const { active: activeSection, refresh: refreshSpy, disconnect: stopSpy } = useScrollSpy(SPY_IDS);

/* Only the home page holds those sections. Anywhere else the observer has
   nothing to watch, and leaving a stale id behind would highlight "Features"
   on /pricing. */
watch(
  () => route.path,
  async (path) => {
    if (path === '/') {
      await nextTick();
      refreshSpy();
    } else {
      stopSpy();
      activeSection.value = '';
    }
  },
);

const linkBase =
  'relative py-1 text-[0.9375rem] transition-colors duration-200 ' +
  'after:absolute after:inset-x-0 after:-bottom-0.5 after:h-px after:origin-left ' +
  'after:bg-current after:transition-transform after:duration-300 after:ease-spring ' +
  'hover:after:scale-x-100';

const panelVariants = computed(() =>
  reduceMotion.value
    ? { hidden: { opacity: 1 }, shown: { opacity: 1 } }
    : { hidden: { opacity: 0, y: -10 }, shown: { opacity: 1, y: 0 } },
);

const isRoute = (link) => !link.to.includes('#');

/**
 * Whether a link is where the visitor currently is.
 *
 * Two different questions, because there are two kinds of link: a route link is
 * active when the router says so, an anchor link is active when its section is
 * the one on screen. `isExactActive` answers only the first, which is why the
 * anchors were permanently dark before.
 */
function isCurrent(link, isExactActive) {
  if (isRoute(link)) return isExactActive;

  return route.path === '/' && activeSection.value === link.to.slice(2);
}

function deskLinkClass(link, isExactActive) {
  const on = isCurrent(link, isExactActive);

  return [
    linkBase,
    on ? 'after:scale-x-100' : 'after:scale-x-0',
    solid.value
      ? on
        ? 'font-medium text-ink'
        : 'text-sub hover:text-ink'
      : on
        ? 'font-medium text-paper'
        : 'text-paper/70 hover:text-paper',
  ];
}
</script>

<template>
  <!-- `sticky` keeps the bar in flow, so it sits above the hero rather than
       floating over it — a transparent bar here reveals the paper page ground,
       not the ink hero, leaving light text unreadable. Painting it ink reads as
       one continuous ground with the hero. -->
  <header
    :class="[
      'sticky top-0 z-50 transition-colors duration-300',
      solid ? 'bg-paper/85 backdrop-blur-md' : 'on-ink bg-ink',
    ]"
  >
    <Container>
      <div class="flex h-[4.25rem] items-center justify-between gap-4 lg:h-20">
        <RouterLink to="/" class="rounded-lg focus-visible:outline-none">
          <Mark :solid="solid" />
        </RouterLink>

        <nav aria-label="Primary" class="hidden lg:block">
          <ul class="flex items-center gap-8">
            <li v-for="link in CONTENT.nav.links" :key="link.to">
              <RouterLink v-slot="{ href, navigate, isExactActive }" :to="link.to" custom>
                <a
                  :href="href"
                  :aria-current="isCurrent(link, isExactActive) ? 'true' : undefined"
                  :class="deskLinkClass(link, isExactActive)"
                  @click="navigate"
                >
                  {{ link.label }}
                </a>
              </RouterLink>
            </li>
          </ul>
        </nav>

        <div class="hidden items-center gap-5 lg:flex">
          <RouterLink
            :to="CONTENT.nav.login.to"
            :class="[
              'rounded-sm text-[0.9375rem] transition-colors duration-200',
              solid ? 'text-sub hover:text-ink' : 'text-paper/75 hover:text-paper',
            ]"
          >
            {{ CONTENT.nav.login.label }}
          </RouterLink>
          <Button :to="CONTENT.nav.cta.to" :variant="solid ? 'primary' : 'onDark'">
            {{ CONTENT.nav.cta.label }}
          </Button>
        </div>

        <div ref="trapRef" class="lg:hidden">
          <button
            ref="triggerRef"
            type="button"
            :aria-expanded="open"
            :aria-controls="panelId"
            :aria-label="open ? 'Close menu' : 'Open menu'"
            :class="[
              'grid h-11 w-11 place-items-center rounded-full border transition-colors duration-200',
              solid ? 'border-ink/15 text-ink hover:bg-ink/[0.04]' : 'border-paper/25 text-paper hover:bg-paper/10',
            ]"
            @click="open = !open"
          >
            <X v-if="open" class="h-5 w-5" :stroke-width="1.75" aria-hidden="true" />
            <Menu v-else class="h-5 w-5" :stroke-width="1.75" aria-hidden="true" />
          </button>

          <AnimatePresence>
            <template v-if="open">
              <motion.div
                key="scrim"
                aria-hidden="true"
                class="absolute inset-x-0 top-full h-screen bg-ink/40"
                :initial="{ opacity: 0 }"
                :animate="{ opacity: 1 }"
                :exit="{ opacity: 0 }"
                :transition="{ duration: reduceMotion ? 0 : 0.2 }"
                @click="open = false"
              />

              <motion.div
                key="panel"
                :id="panelId"
                class="absolute inset-x-0 top-full origin-top border-b border-ink/10 bg-paper shadow-lift"
                :variants="panelVariants"
                initial="hidden"
                animate="shown"
                exit="hidden"
                :transition="{ duration: reduceMotion ? 0 : 0.24, ease: EASE }"
              >
                <Container>
                  <nav aria-label="Primary" class="py-6">
                    <ul class="flex flex-col">
                      <li v-for="link in CONTENT.nav.links" :key="link.to" class="border-b border-ink/10">
                        <RouterLink v-slot="{ href, navigate, isExactActive }" :to="link.to" custom>
                          <a
                            :href="href"
                            :aria-current="isCurrent(link, isExactActive) ? 'true' : undefined"
                            :class="[
                              'flex items-center justify-between py-4 text-[1.0625rem] transition-colors',
                              isCurrent(link, isExactActive)
                                ? 'font-medium text-ink'
                                : 'text-sub hover:text-ink',
                            ]"
                            @click="navigate"
                          >
                            {{ link.label }}

                            <!-- The panel is a list of destinations with no
                                 underline to carry the state, so the current one
                                 needs its own mark. -->
                            <span
                              v-if="isCurrent(link, isExactActive)"
                              aria-hidden="true"
                              class="h-1.5 w-1.5 shrink-0 rounded-full bg-teal-500"
                            />
                          </a>
                        </RouterLink>
                      </li>
                    </ul>

                    <div class="mt-6 flex flex-col gap-3">
                      <Button :to="CONTENT.nav.cta.to" size="lg" class="w-full">
                        {{ CONTENT.nav.cta.label }}
                      </Button>
                      <Button :to="CONTENT.nav.login.to" variant="ghost" size="lg" class="w-full">
                        {{ CONTENT.nav.login.label }}
                      </Button>
                    </div>
                  </nav>
                </Container>
              </motion.div>
            </template>
          </AnimatePresence>
        </div>
      </div>
    </Container>

    <!-- The bottom rule is drawn, not bordered, so the bar's height never
         changes between its two states and the hero can sit flush under it. -->
    <span
      aria-hidden="true"
      :class="['zv-rule absolute inset-x-0 bottom-0 transition-opacity duration-300', solid ? 'opacity-100' : 'opacity-0']"
    />
  </header>
</template>
