<script setup>
import { computed, nextTick, ref } from 'vue';

/**
 * A single-choice filter, drawn as the site's chip row.
 *
 * The guides page used to render this exact strip as inert `<span>`s, with a
 * comment arguing that "wiring fake filtering would be a lie about what the page
 * does". Half right: fake filtering would be a lie — but chips that carry every
 * visual cue of a control and then swallow the click are the louder one. This is
 * the honest version: real filtering, over content the page already holds.
 *
 * ── WHY A RADIOGROUP AND NOT BUTTONS ────────────────────────────────────────
 * These are one-of-many, so a screen reader should hear "Payments, radio button,
 * 2 of 6" rather than six unrelated buttons. That brings the roving-tabindex
 * contract with it, and the contract is the whole reason to use the role:
 *
 *   * Exactly one chip is tabbable (`tabindex="0"` on the selected one), so Tab
 *     moves past the whole group in one press instead of six.
 *   * Arrow keys move BETWEEN chips and select as they go, wrapping at both
 *     ends. Home/End jump to the first and last.
 *   * Focus follows selection, so the visible focus ring never sits on a chip
 *     other than the active one.
 *
 * The parent owns the value and the URL; this owns the interaction only.
 */
const props = defineProps({
  options: { type: Array, default: () => [] },
  modelValue: { type: String, default: '' },
  /** The group's accessible name — it has no visible heading. */
  label: { type: String, default: 'Filter' },
  /** Optional per-option count, keyed by option: { Payments: 2 }. */
  counts: { type: Object, default: null },
});

const emit = defineEmits(['update:modelValue']);

const index = computed(() => Math.max(0, props.options.indexOf(props.modelValue)));

/* The chips, held by index. Walking the DOM for them instead — `children[i]` off
   the event's currentTarget — is what this used to do, and it was quietly wrong:
   the handler is bound to the group, so `currentTarget.parentElement` was the
   row WRAPPING the group, whose children are the group and the result count.
   Every focus call resolved to undefined and did nothing, and because the moves
   still selected correctly the only symptom was the focus ring staying behind on
   a chip that was no longer the active one. */
const chips = ref([]);

function select(value) {
  if (value !== props.modelValue) emit('update:modelValue', value);
}

/**
 * Select the chip at `to` and take focus with it.
 *
 * Focus has to follow selection here: the selected chip is the only one with
 * tabindex="0", so leaving the ring on a different chip puts the visible focus
 * on an element the next Tab will skip. `nextTick` lets Vue apply the new
 * tabindex first, so focus lands on a chip that is already tabbable.
 */
async function moveTo(to) {
  const list = props.options;
  if (!list.length) return;

  const at = ((to % list.length) + list.length) % list.length;
  select(list[at]);

  await nextTick();
  chips.value[at]?.focus();
}

function onKeydown(event) {
  const handlers = {
    ArrowRight: () => moveTo(index.value + 1),
    ArrowDown: () => moveTo(index.value + 1),
    ArrowLeft: () => moveTo(index.value - 1),
    ArrowUp: () => moveTo(index.value - 1),
    Home: () => moveTo(0),
    End: () => moveTo(props.options.length - 1),
  };

  const handler = handlers[event.key];
  if (!handler) return;

  event.preventDefault();
  handler();
}
</script>

<template>
  <div role="radiogroup" :aria-label="label" class="flex flex-wrap gap-2" @keydown="onKeydown">
    <button
      v-for="(option, i) in options"
      :key="option"
      :ref="(el) => (chips[i] = el)"
      type="button"
      role="radio"
      :aria-checked="option === modelValue"
      :tabindex="option === modelValue ? 0 : -1"
      :class="[
        'inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5',
        'font-mono text-[0.75rem] uppercase tracking-[0.14em]',
        'transition duration-200 ease-spring focus-visible:outline-none',
        'focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2 focus-visible:ring-offset-paper',
        option === modelValue
          ? 'border-teal-500 bg-teal-500 text-white shadow-hair'
          : 'border-ink/10 text-sub hover:border-ink/30 hover:text-ink',
      ]"
      @click="select(option)"
    >
      {{ option }}
      <span
        v-if="counts"
        :class="[
          'font-mono text-[0.6875rem] tabular-nums',
          option === modelValue ? 'text-white/70' : 'text-mute',
        ]"
        >{{ counts[option] ?? 0 }}</span
      >
    </button>
  </div>
</template>
