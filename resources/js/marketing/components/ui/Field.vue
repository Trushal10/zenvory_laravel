<script setup>
import { computed } from 'vue';
import Select from '../../../components/ui/Select.vue';

/**
 * One field on a marketing form: label, control, helper, error.
 *
 * The contact page used to inline all five control types — text, tel, email,
 * textarea, select, checkbox group — inside one 90-line v-for, with the label
 * markup, the aria-describedby wiring, the error ring and the helper paragraph
 * repeated across each branch. Any second form on the site would have copied
 * every one of those decisions, and the guides signup already had: a different
 * ring, a different helper size, a different focus colour.
 *
 * Everything a control needs to be accessible is derived here, once:
 *
 *   * `aria-describedby` names the helper AND the error when both are present,
 *     in that order, so a screen reader hears the guidance before the failure.
 *   * `aria-invalid` is set only when there IS an error — "false" on every
 *     resting field is noise that some readers announce.
 *   * The checkbox group is a real `role="group"` labelled by its own heading,
 *     because there is no single control for a `<label for>` to point at. Each
 *     option is a real checkbox under a visually-styled label, so the pills are
 *     operable from the keyboard and report their checked state, rather than
 *     being divs with a click handler.
 *   * The optional marker is part of the label element, not a sibling, so it is
 *     read as part of the field's name instead of as loose text beside it.
 *
 * The control is uncontrolled-by-value rather than v-model'd, matching the
 * parent's single `values` object — one source of truth for the form, one
 * `update` event out of here.
 */
const props = defineProps({
  /** The content.js field descriptor: { id, label, type, placeholder, helper, required, options } */
  field: { type: Object, required: true },
  /** Current value — a string for every type except `checkbox`, which holds an array. */
  modelValue: { type: [String, Number, Array], default: '' },
  error: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  /** HTML autocomplete token, when the field has a meaningful one. */
  autocomplete: { type: String, default: undefined },
});

const emit = defineEmits(['update:modelValue']);

/* One input skin for every control on the site, so a text box and a select
   trigger are the same object at rest. */
const BASE =
  'w-full rounded-xl border bg-card px-4 text-[0.9375rem] text-ink placeholder:text-mute ' +
  'transition duration-200 ease-spring focus-visible:outline-none focus-visible:ring-2 ' +
  'disabled:cursor-not-allowed disabled:opacity-60';

const helperId = computed(() => `${props.field.id}-helper`);
const errorId = computed(() => `${props.field.id}-error`);

const hasError = computed(() => Boolean(props.error));

/* Helper first, then error: the guidance explains the field, the error explains
   the rejection, and hearing them the other way round is confusing. */
const describedBy = computed(() => {
  const ids = [];
  if (props.field.helper) ids.push(helperId.value);
  if (hasError.value) ids.push(errorId.value);

  return ids.length ? ids.join(' ') : undefined;
});

const ring = computed(() =>
  hasError.value
    ? 'border-loss-500 focus-visible:ring-loss-500/35'
    : 'border-ink/15 hover:border-ink/25 focus-visible:ring-teal-500/40 focus-visible:border-teal-500/50',
);

const isCheckboxGroup = computed(() => props.field.type === 'checkbox');

/** The placeholder is the empty row, exactly as `<option value="">` was. */
const selectOptions = computed(() => [
  { value: '', label: props.field.placeholder || 'Choose one' },
  ...(props.field.options || []).map((o) => ({ value: o, label: o })),
]);

const checkedValues = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : []));

const isChecked = (option) => checkedValues.value.includes(option);

function toggle(option) {
  const current = checkedValues.value;

  emit(
    'update:modelValue',
    current.includes(option) ? current.filter((o) => o !== option) : [...current, option],
  );
}
</script>

<template>
  <div>
    <!-- A checkbox group has no single control to point `for` at, so its label
         becomes the group's accessible name via aria-labelledby instead. -->
    <label
      :id="isCheckboxGroup ? `${field.id}-label` : undefined"
      :for="isCheckboxGroup ? undefined : field.id"
      class="mb-1.5 block text-[0.875rem] font-medium text-ink"
      ><!-- flush: the gap is the marker's own ml-2 -->{{ field.label
      }}<span v-if="!field.required" class="ml-2 font-mono text-[0.6875rem] font-normal text-mute"
        >optional</span
      ></label
    >

    <textarea
      v-if="field.type === 'textarea'"
      :id="field.id"
      :name="field.id"
      rows="5"
      :placeholder="field.placeholder"
      :value="modelValue"
      :disabled="disabled"
      :aria-invalid="hasError ? 'true' : undefined"
      :aria-describedby="describedBy"
      :class="[BASE, 'py-3 leading-relaxed', ring]"
      @input="emit('update:modelValue', $event.target.value)"
    />

    <Select
      v-else-if="field.type === 'select'"
      :id="field.id"
      :name="field.id"
      :model-value="modelValue"
      :options="selectOptions"
      :disabled="disabled"
      :chevron="false"
      :aria-invalid="hasError ? 'true' : undefined"
      :aria-describedby="describedBy"
      :trigger-class="[BASE, 'h-12 pr-10', ring].join(' ')"
      menu-class="rounded-xl"
      @update:model-value="emit('update:modelValue', $event)"
    />

    <div
      v-else-if="isCheckboxGroup"
      role="group"
      :aria-labelledby="`${field.id}-label`"
      :aria-describedby="describedBy"
      class="flex flex-wrap gap-2 pt-1"
    >
      <!-- A real checkbox under a styled label: operable from the keyboard,
           reports its own checked state, and the whole pill is the hit area. -->
      <label
        v-for="option in field.options"
        :key="option"
        :class="[
          'cursor-pointer select-none rounded-full border px-4 py-2 text-[0.875rem]',
          'transition duration-200 ease-spring',
          'has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-teal-500',
          isChecked(option)
            ? 'border-teal-500 bg-teal-50 font-medium text-teal-700'
            : 'border-ink/15 text-sub hover:border-ink/30 hover:text-ink',
        ]"
      >
        <input
          type="checkbox"
          :name="field.id"
          :value="option"
          :checked="isChecked(option)"
          :disabled="disabled"
          class="sr-only"
          @change="toggle(option)"
        />
        {{ option }}
      </label>
    </div>

    <input
      v-else
      :id="field.id"
      :name="field.id"
      :type="field.type"
      :inputmode="field.type === 'tel' ? 'numeric' : undefined"
      :autocomplete="autocomplete"
      :placeholder="field.placeholder"
      :value="modelValue"
      :disabled="disabled"
      :aria-invalid="hasError ? 'true' : undefined"
      :aria-describedby="describedBy"
      :class="[BASE, 'h-12', ring]"
      @input="emit('update:modelValue', $event.target.value)"
    />

    <!-- The helper stays put when an error appears. Swapping one for the other
         moves everything below it by a line on every failed submit; showing both
         keeps the guidance that explains how to fix the error on screen. -->
    <p
      v-if="field.helper"
      :id="helperId"
      class="mt-1.5 text-[0.8125rem] leading-relaxed text-sub"
    >
      {{ field.helper }}
    </p>

    <p
      v-if="hasError"
      :id="errorId"
      class="mt-1.5 text-[0.8125rem] font-medium leading-relaxed text-loss-500"
    >
      {{ error }}
    </p>
  </div>
</template>
