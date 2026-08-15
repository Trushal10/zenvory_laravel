<script setup>
import { computed } from 'vue';
import { ArrowRight } from 'lucide-vue-next';

/**
 * The marketing button. Renders a <RouterLink> for `to`, an <a> for `href`,
 * and a plain <button> otherwise — the three branches the React version had.
 */
const props = defineProps({
  to: { type: String, default: '' },
  href: { type: String, default: '' },
  variant: { type: String, default: 'primary' },
  size: { type: String, default: 'md' },
  icon: { type: [Object, Function, Boolean], default: undefined },
});

const BASE =
  'group inline-flex select-none items-center justify-center gap-2 font-medium ' +
  'transition duration-200 ease-spring focus-visible:outline-none ' +
  'focus-visible:ring-2 focus-visible:ring-offset-2 active:scale-[0.985]';

const VARIANTS = {
  primary:
    'rounded-full bg-teal-500 text-white shadow-hair hover:-translate-y-px hover:bg-teal-600 ' +
    'hover:shadow-lift focus-visible:ring-teal-500 focus-visible:ring-offset-paper',
  ghost:
    'rounded-full border border-ink/15 bg-card text-ink shadow-hair hover:-translate-y-px ' +
    'hover:border-ink/30 hover:shadow-lift focus-visible:ring-ink/40 focus-visible:ring-offset-paper',
  onDark:
    'rounded-full bg-paper text-ink shadow-hair hover:-translate-y-px hover:bg-white ' +
    'hover:shadow-pop focus-visible:ring-paper focus-visible:ring-offset-ink',
  link: 'rounded-sm text-teal-500 hover:text-teal-600 focus-visible:ring-teal-500 focus-visible:ring-offset-paper',
};

const SIZES = {
  md: 'h-11 px-5 text-[0.9375rem]',
  lg: 'h-[3.25rem] px-7 text-[1.0625rem]',
};

const isLink = computed(() => props.variant === 'link');

const classes = computed(() => [
  BASE,
  VARIANTS[props.variant] || VARIANTS.primary,
  isLink.value ? 'gap-1.5' : SIZES[props.size] || SIZES.md,
]);

// The `link` variant carries an arrow by default; everything else only when asked.
const glyph = computed(() => props.icon ?? (isLink.value ? ArrowRight : null));

const iconClass = computed(() => [
  'h-4 w-4 shrink-0 transition-transform duration-200 ease-spring',
  isLink.value ? 'group-hover:translate-x-[2px]' : 'group-hover:translate-x-px',
]);
</script>

<template>
  <component
    :is="to ? 'RouterLink' : href ? 'a' : 'button'"
    :to="to || undefined"
    :href="href || undefined"
    :type="!to && !href ? 'button' : undefined"
    :class="classes"
  >
    <span
      v-if="isLink"
      class="underline decoration-teal-500/35 underline-offset-4 transition-colors duration-200 group-hover:decoration-teal-500"
    >
      <slot />
    </span>
    <slot v-else />
    <component :is="glyph" v-if="glyph" :class="iconClass" aria-hidden="true" />
  </component>
</template>
