<script setup>
import { computed } from 'vue';
import { Loader2 } from 'lucide-vue-next';

/**
 * Port of ui.jsx's <Button>.
 *
 * No `type` is set here, deliberately: the React version did not set one
 * either, so a Button inside a <form> is a submit button. Auth.vue and
 * SetupWizard.vue both rely on that, and the wizard passes type="button"
 * explicitly where it does not want it. Vue's attribute fallthrough carries
 * type, disabled, title and every listener onto the <button> for us.
 */
const props = defineProps({
  kind: { type: String, default: 'primary' },
  size: { type: String, default: 'md' },
  icon: { type: [Object, Function], default: null },
  busy: { type: Boolean, default: false },
});

const BASE =
  'inline-flex items-center justify-center gap-1.5 rounded-lg text-sm font-medium transition active:scale-[.98] disabled:opacity-45 disabled:pointer-events-none whitespace-nowrap';

const SIZES = { sm: 'px-2.5 py-1.5 text-[13px]', md: 'px-3.5 py-2', lg: 'px-5 py-2.5 text-[15px]' };

const KINDS = {
  primary: 'bg-teal text-white hover:bg-teal-deep shadow-sm',
  ghost: 'text-ink hover:bg-ink/[.06] border hairline bg-card',
  soft: 'bg-teal-tint text-teal-deep hover:bg-teal/20',
  danger: 'bg-loss/10 text-loss hover:bg-loss/20',
  bare: 'text-sub hover:text-ink hover:bg-ink/[.05]',
};

const classes = computed(() => `${BASE} ${SIZES[props.size]} ${KINDS[props.kind]}`);
</script>

<template>
  <button :class="classes">
    <Loader2 v-if="busy" :size="15" class="animate-spin" />
    <component v-else-if="icon" :is="icon" :size="15" :stroke-width="2.2" />
    <slot />
  </button>
</template>
