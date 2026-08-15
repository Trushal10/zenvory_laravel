<script setup>
import { computed } from 'vue';
import { useReducedMotion } from 'motion-v';
import { groupIndian } from '../../lib/money';
import { useInView } from '../../composables/useInView';
import { useCountUp } from '../../composables/useCountUp';

/**
 * THE SETTLE. The figure counts up when it scrolls into view and locks into
 * place, with a hairline ruling itself underneath — the way a settlement lands.
 * Under reduced motion it renders the final value immediately.
 */
const props = defineProps({
  value: { type: [Number, String], default: 0 },
  prefix: { type: String, default: '' },
  suffix: { type: String, default: '' },
  label: { type: String, default: '' },
  tone: { type: String, default: 'light' },
  decimals: { type: Number, default: 0 },
});

const VALUE_TONES = {
  light: 'text-ink',
  dark: 'text-paper',
  teal: 'text-teal-500',
  loss: 'text-loss-500',
  gold: 'text-gold-700',
};

const LABEL_TONES = {
  light: 'text-sub',
  dark: 'text-paper/60',
  teal: 'text-sub',
  loss: 'text-sub',
  gold: 'text-sub',
};

const reduceMotion = useReducedMotion();
const [el, inView] = useInView({ threshold: 0.35 });

const target = computed(() => Number(props.value) || 0);
const current = useCountUp(target, inView, 1200);

const shown = computed(() => (reduceMotion.value ? target.value : current.value));
const settled = computed(() => reduceMotion.value || inView.value);

/** Indian grouping on the whole part, fixed decimals appended. */
function formatFigure(n) {
  const safe = Number.isFinite(n) ? n : 0;
  const fixed = Math.abs(safe).toFixed(props.decimals);
  const [whole, frac] = fixed.split('.');
  const grouped = groupIndian(Number(whole));

  return `${safe < 0 ? '−' : ''}${grouped}${frac ? `.${frac}` : ''}`;
}

const readout = computed(() => `${props.prefix}${formatFigure(target.value)}${props.suffix}`);
</script>

<template>
  <div ref="el" class="flex flex-col">
    <span class="sr-only">{{ label ? `${readout}, ${label}` : readout }}</span>

    <!-- The three parts run flush together: prefix and suffix carry their own
         margins, and several suffixes in content.js already begin with a space
         (" min", " hrs"). A text-node space between them would double it. -->
    <span
      aria-hidden="true"
      :class="[
        'font-mono text-[2.15rem] font-medium leading-none tracking-[-0.02em] tabular-nums',
        'sm:text-[2.5rem] lg:text-[2.75rem]',
        VALUE_TONES[tone] || VALUE_TONES.light,
      ]"
      ><span v-if="prefix" class="mr-[0.06em] text-[0.6em] opacity-70">{{ prefix }}</span
      >{{ formatFigure(shown)
      }}<span v-if="suffix" class="ml-[0.06em] text-[0.6em] opacity-70">{{ suffix }}</span></span
    >

    <span
      aria-hidden="true"
      :class="[
        'zv-rule mt-3.5 origin-left transition-transform duration-700 ease-spring',
        settled ? 'scale-x-100' : 'scale-x-0',
      ]"
    />

    <span
      v-if="label"
      aria-hidden="true"
      :class="['mt-3 text-sm leading-snug', LABEL_TONES[tone] || LABEL_TONES.light]"
    >
      {{ label }}
    </span>
  </div>
</template>
