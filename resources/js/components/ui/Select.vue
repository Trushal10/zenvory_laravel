<script setup>
import { computed, nextTick, ref, useId, watch } from 'vue';
import { Check, ChevronDown } from 'lucide-vue-next';
import { usePopover } from '../../composables/usePopover';

/**
 * A select whose open list belongs to the design.
 *
 * A native <select> renders its closed control from CSS but its OPEN list from
 * the operating system — the blue highlight, the system font, the square
 * corners. There is no CSS that reaches it, so the only way to have the list
 * look like the rest of Zenvory is to draw it.
 *
 * The RESTING state is deliberately unchanged: the trigger carries the same
 * `.field` classes the <select> did, plus the `pr-8` and the 12px chevron that
 * `select.field` used to supply through a background image. `text-sub` is
 * #5C6A66 in light mode — the exact colour that background image was hard-coded
 * to — so the closed control is pixel-identical, and dark mode now gets a
 * chevron that follows the theme instead of staying charcoal.
 *
 * `!pr-8` needs its important modifier: styles.css declares `.field` AFTER
 * `@tailwind utilities`, so a plain `pr-8` would lose to `.field`'s `px-3`. That
 * is the same reason the original rule had to be written `select.field`.
 *
 * Focus stays on the trigger the whole time and the active option is tracked
 * with aria-activedescendant. Moving focus into the list would fight the focus
 * traps in the modal, the drawer and the marketing nav.
 *
 * The component has two roots — the trigger and the Teleport — so Vue cannot
 * pick one to inherit attributes onto. Without `inheritAttrs: false` and an
 * explicit `v-bind="$attrs"` every caller's `class="!w-auto text-[13px]"` would
 * be dropped with a dev warning. `$attrs` is bound last on purpose: the
 * marketing form labels its control with `<label for>`, so the `id` it passes
 * has to win over the one generated here.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps({
  modelValue: { type: [String, Number, null], default: '' },
  /** [{ value, label, disabled? }] */
  options: { type: Array, default: () => [] },
  disabled: { type: Boolean, default: false },
  /** Shown when nothing matches the current value. */
  placeholder: { type: String, default: '' },
  /** Extra classes for the popup — the marketing fields are a touch rounder. */
  menuClass: { type: String, default: '' },
  /**
   * The trigger's base classes. Defaults to the product's `.field`; the
   * marketing contact form has its own input base and passes that instead.
   */
  triggerClass: { type: String, default: 'field !pr-8' },
  ariaLabel: { type: String, default: '' },
  /**
   * The marketing contact form's select is `appearance-none` with no background
   * image, so it has never drawn an arrow. Turning the chevron off keeps that
   * control pixel-identical to the React build.
   */
  chevron: { type: Boolean, default: true },
});

const emit = defineEmits(['update:modelValue', 'change']);

const uid = useId();
const pop = usePopover({ gap: 4 });
const optionEls = ref([]);
const active = ref(-1);

const selectedIndex = computed(() => props.options.findIndex((o) => String(o.value) === String(props.modelValue)));

const label = computed(() => {
  const hit = props.options[selectedIndex.value];

  return hit ? hit.label : props.placeholder;
});

const enabledIndexes = computed(() =>
  props.options.reduce((acc, o, i) => (o.disabled ? acc : [...acc, i]), []),
);

function choose(i) {
  const o = props.options[i];
  if (!o || o.disabled) return;

  pop.close();
  pop.trigger.value?.focus();

  if (String(o.value) === String(props.modelValue)) return;
  emit('update:modelValue', o.value);
  emit('change', o.value);
}

async function scrollActiveIntoView() {
  await nextTick();
  optionEls.value[active.value]?.scrollIntoView({ block: 'nearest' });
}

function open() {
  if (props.disabled) return;
  active.value = selectedIndex.value >= 0 ? selectedIndex.value : (enabledIndexes.value[0] ?? -1);
  pop.open.value = true;
  scrollActiveIntoView();
}

function move(step) {
  const list = enabledIndexes.value;
  if (!list.length) return;

  const at = list.indexOf(active.value);
  const next = at === -1 ? 0 : (at + step + list.length) % list.length;
  active.value = list[next];
  scrollActiveIntoView();
}

/* Type-ahead, as a native select has: typing "dam" lands on "Damaged item". */
let typed = '';
let typedAt = 0;

function typeAhead(ch) {
  const now = Date.now();
  typed = now - typedAt > 900 ? ch : typed + ch;
  typedAt = now;

  const hit = enabledIndexes.value.find((i) =>
    String(props.options[i].label).toLowerCase().startsWith(typed),
  );
  if (hit === undefined) return;

  active.value = hit;
  if (pop.open.value) scrollActiveIntoView();
  else choose(hit);
}

function onKeydown(e) {
  if (props.disabled) return;

  if (!pop.open.value) {
    if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) {
      e.preventDefault();
      open();
      return;
    }
  } else {
    if (e.key === 'ArrowDown') { e.preventDefault(); move(1); return; }
    if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); return; }
    if (e.key === 'Home') { e.preventDefault(); active.value = enabledIndexes.value[0] ?? -1; scrollActiveIntoView(); return; }
    if (e.key === 'End') { e.preventDefault(); active.value = enabledIndexes.value.at(-1) ?? -1; scrollActiveIntoView(); return; }
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(active.value); return; }
    if (e.key === 'Tab') { pop.close(); return; }
  }

  if (e.key.length === 1 && !e.metaKey && !e.ctrlKey && !e.altKey) {
    e.preventDefault();
    typeAhead(e.key.toLowerCase());
  }
}

// A list that changes while it is open (the category filter reloads with the
// page) must not leave the highlight pointing at a row that no longer exists.
watch(() => props.options.length, () => {
  if (pop.open.value) active.value = selectedIndex.value >= 0 ? selectedIndex.value : (enabledIndexes.value[0] ?? -1);
});
</script>

<template>
  <button
    :id="`${uid}-t`"
    :ref="(el) => (pop.trigger.value = el)"
    type="button"
    role="combobox"
    aria-haspopup="listbox"
    :aria-expanded="pop.open.value"
    :aria-controls="`${uid}-l`"
    :aria-activedescendant="pop.open.value && active >= 0 ? `${uid}-o${active}` : undefined"
    :aria-label="ariaLabel || undefined"
    :disabled="disabled"
    :class="[triggerClass, 'relative text-left disabled:cursor-not-allowed disabled:opacity-60']"
    @click="pop.open.value ? pop.close() : open()"
    @keydown="onKeydown"
    v-bind="$attrs"
  >
    <span :class="['block truncate', selectedIndex === -1 && placeholder ? 'text-sub/60' : '']">
      {{ label }}
    </span>

    <!-- A native <select> is as wide as its widest option, so it never resizes
         when the value changes; a button is only as wide as its current label.
         This zero-height stack of every label restores that: it contributes its
         max-content width and no height. Without it the team page's role picker
         came out 14px narrower than the React build's. -->
    <span aria-hidden="true" class="block h-0 overflow-hidden">
      <span v-for="(o, i) in options" :key="`w${i}`" class="block">{{ o.label }}</span>
    </span>

    <!-- The chevron `select.field` used to draw as a background image: 12px,
         stroke 2.4, at right 0.6rem. -->
    <ChevronDown
      v-if="chevron"
      :size="12"
      :stroke-width="2.4"
      aria-hidden="true"
      class="pointer-events-none absolute right-[0.6rem] top-1/2 -translate-y-1/2 text-sub"
    />
  </button>

  <Teleport to="body">
    <div
      v-if="pop.open.value"
      :id="`${uid}-l`"
      :ref="(el) => (pop.panel.value = el)"
      role="listbox"
      :style="pop.style.value"
      :class="[
        'rise overflow-y-auto scroll-slim rounded-lg border hairline bg-card py-1 shadow-pop',
        menuClass,
      ]"
    >
      <div
        v-for="(o, i) in options"
        :id="`${uid}-o${i}`"
        :key="`${o.value}-${i}`"
        :ref="(el) => (optionEls[i] = el)"
        role="option"
        :aria-selected="i === selectedIndex"
        :aria-disabled="o.disabled || undefined"
        :class="[
          'flex cursor-pointer items-center gap-2 px-3 py-2 text-sm transition-colors',
          o.disabled
            ? 'cursor-not-allowed text-sub/50'
            : i === selectedIndex
              ? 'bg-teal-tint font-medium text-teal-deep'
              : i === active
                ? 'bg-ink/[.06] text-ink'
                : 'text-ink',
        ]"
        @pointerenter="o.disabled ? null : (active = i)"
        @click="choose(i)"
      >
        <Check v-if="i === selectedIndex" :size="14" :stroke-width="2.4" class="shrink-0" />
        <span v-else aria-hidden="true" class="w-[14px] shrink-0" />
        <span class="truncate">{{ o.label }}</span>
      </div>
    </div>
  </Teleport>
</template>
