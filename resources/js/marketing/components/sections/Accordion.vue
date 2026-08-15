<script setup>
import { ref, useId } from 'vue';
import { ChevronDown } from 'lucide-vue-next';
import { motion, useReducedMotion } from 'motion-v';
import Ledgered from '../ui/Ledgered.vue';

/**
 * Ruled entries, not cards. One open at a time, and the open one can be closed
 * again. Built on real buttons and a real region rather than <details>, so the
 * height animation is ours to control — and to skip entirely under reduced
 * motion.
 *
 * Its own component (rather than an export off FAQ, as in React) so the pricing
 * page can run CONTENT.pricing.faqs through the same markup.
 */
defineProps({
  items: { type: Array, default: () => [] },
});

const uid = useId();
const reduce = useReducedMotion();
const openIndex = ref(null);

const pad2 = (n) => String(n).padStart(2, '0');
const EASE = [0.22, 1, 0.36, 1];

const toggle = (i) => {
  openIndex.value = openIndex.value === i ? null : i;
};

const panelTransition = (open) =>
  reduce.value
    ? { duration: 0 }
    : {
        height: { duration: 0.34, ease: EASE },
        opacity: { duration: open ? 0.28 : 0.16, ease: EASE },
      };
</script>

<template>
  <div v-if="items.length" class="w-full max-w-3xl">
    <span class="zv-rule" aria-hidden="true" />

    <ul>
      <li v-for="(item, i) in items" :key="item.q">
        <h3>
          <button
            :id="`${uid}-q-${i}`"
            type="button"
            :aria-expanded="openIndex === i"
            :aria-controls="`${uid}-a-${i}`"
            class="group flex w-full items-start gap-3 rounded-sm py-5 text-left sm:py-6"
            @click="toggle(i)"
          >
            <span
              aria-hidden="true"
              :class="[
                'mt-1 w-7 shrink-0 font-mono text-[11px] leading-none tracking-[0.18em] tabular-nums',
                openIndex === i ? 'text-teal-500' : 'text-sub',
              ]"
            >
              {{ pad2(i + 1) }}
            </span>

            <span
              :class="[
                'flex-1 font-display text-[1.0625rem] font-medium leading-snug transition-colors duration-200 sm:text-[1.175rem]',
                openIndex === i ? 'text-teal-700' : 'text-ink group-hover:text-teal-700',
              ]"
            >
              {{ item.q }}
            </span>

            <ChevronDown
              :size="20"
              :stroke-width="1.75"
              aria-hidden="true"
              :class="[
                'mt-0.5 shrink-0 transition-transform',
                reduce ? 'duration-0' : 'duration-300 ease-spring',
                openIndex === i ? 'rotate-180 text-teal-500' : 'text-sub group-hover:text-teal-500',
              ]"
            />
          </button>
        </h3>

        <motion.div
          :id="`${uid}-a-${i}`"
          role="region"
          :aria-labelledby="`${uid}-q-${i}`"
          :aria-hidden="openIndex !== i"
          :initial="false"
          :animate="{ height: openIndex === i ? 'auto' : 0, opacity: openIndex === i ? 1 : 0 }"
          :transition="panelTransition(openIndex === i)"
          class="overflow-hidden"
        >
          <p class="pb-6 pl-10 pr-2 text-[0.9375rem] leading-relaxed text-sub sm:pb-7 sm:pr-10">
            <Ledgered :text="item.a" />
          </p>
        </motion.div>

        <span class="zv-rule" aria-hidden="true" />
      </li>
    </ul>
  </div>
</template>
