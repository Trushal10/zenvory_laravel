<script setup>
import { computed } from 'vue';
import { ArrowRight, LoaderCircle } from 'lucide-vue-next';

/**
 * The marketing button. Renders a <RouterLink> for `to`, an <a> for `href`, and
 * a plain <button> otherwise — the three branches the React version had.
 *
 * `type` is a declared prop rather than a fallthrough attribute. It used to be
 * bound in the template as `!to && !href ? 'button' : undefined` while callers
 * passed `type="submit"` through $attrs; that happened to work — fallthrough
 * attrs are merged last and win — but it left the form's submit button
 * depending on Vue's attribute-precedence rules for its correctness, which is
 * not something the next edit here should have to know.
 *
 * `loading` exists because both public forms POST for real now. A button with no
 * pending state invites a second click on a slow connection, and a spinner that
 * appears without reserving its space makes the label jump. Here the glyph slot
 * is occupied either way — the spinner replaces the arrow rather than joining it
 * — so the width never changes mid-submit.
 */
const props = defineProps({
  to: { type: String, default: '' },
  href: { type: String, default: '' },
  variant: { type: String, default: 'primary' },
  size: { type: String, default: 'md' },
  icon: { type: [Object, Function, Boolean], default: undefined },
  type: { type: String, default: 'button' },
  disabled: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  /** Announced while `loading` — what is happening, not that something is. */
  loadingLabel: { type: String, default: 'Sending…' },
});

const BASE =
  'group relative inline-flex select-none items-center justify-center gap-2 font-medium ' +
  'transition duration-200 ease-spring focus-visible:outline-none ' +
  'focus-visible:ring-2 focus-visible:ring-offset-2 active:scale-[0.985] ' +
  'disabled:pointer-events-none disabled:opacity-55 disabled:shadow-none';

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
const isButton = computed(() => !props.to && !props.href);
const inert = computed(() => props.disabled || props.loading);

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
    :type="isButton ? type : undefined"
    :disabled="isButton && inert ? true : undefined"
    :aria-disabled="!isButton && inert ? 'true' : undefined"
    :aria-busy="loading ? 'true' : undefined"
    :class="classes"
  >
    <span
      v-if="isLink"
      class="underline decoration-teal-500/35 underline-offset-4 transition-colors duration-200 group-hover:decoration-teal-500"
    >
      <slot />
    </span>
    <slot v-else />

    <!-- The spinner takes the glyph's place rather than sitting beside it, so
         the button keeps its width for the whole submit. -->
    <LoaderCircle
      v-if="loading"
      class="h-4 w-4 shrink-0 motion-safe:animate-spin"
      :stroke-width="2"
      aria-hidden="true"
    />
    <component :is="glyph" v-else-if="glyph" :class="iconClass" aria-hidden="true" />

    <span v-if="loading" class="sr-only">{{ loadingLabel }}</span>
  </component>
</template>
