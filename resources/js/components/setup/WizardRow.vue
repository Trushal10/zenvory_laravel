<script setup>
import { computed } from 'vue';

/**
 * One labelled field in the business-setup wizard, with its hint and error
 * wired to the input through aria-describedby. Port of the Row/TextRow pair in
 * SetupWizard.jsx.
 *
 * `as` picks input vs textarea; every remaining attribute (type, min, max,
 * maxlength, autocomplete…) falls through to the control, so the caller passes
 * them exactly as the React version did.
 */
const props = defineProps({
  name: { type: String, required: true },
  label: { type: String, required: true },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  optional: { type: Boolean, default: false },
  as: { type: String, default: 'input' },
  suffix: { type: String, default: '' },
  rowClass: { type: String, default: '' },
  boxClass: { type: String, default: '' },
  inputClass: { type: String, default: '' },
  modelValue: { type: [String, Number], default: '' },
});

const emit = defineEmits(['update:modelValue']);

// Attribute fallthrough is off so `class` lands on the control, not the wrapper.
defineOptions({ inheritAttrs: false });

const id = computed(() => `zv-${props.name}`);

const describedBy = computed(() => {
  const ids = [props.hint ? `${id.value}-hint` : null, props.error ? `${id.value}-error` : null].filter(Boolean);

  return ids.length ? ids.join(' ') : undefined;
});
</script>

<template>
  <div :class="rowClass">
    <!-- Flush: the gap before "optional" is its own ml-1.5, as in the JSX. -->
    <label :for="id" class="label"
      >{{ label
      }}<span v-if="optional" class="ml-1.5 font-normal text-sub/70">optional</span></label
    >

    <div :class="['relative', boxClass]">
      <component
        :is="as"
        :id="id"
        :name="name"
        :value="modelValue"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="describedBy"
        :class="[
          'field',
          suffix ? '!pr-9' : '',
          error ? '!border-loss/60 focus:!ring-loss/30' : '',
          inputClass,
        ]"
        v-bind="$attrs"
        @input="emit('update:modelValue', $event.target.value)"
      />
      <span
        v-if="suffix"
        aria-hidden="true"
        class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[12.5px] text-sub"
      >
        {{ suffix }}
      </span>
    </div>

    <p v-if="hint" :id="`${id}-hint`" class="mt-1.5 text-[12px] text-sub">{{ hint }}</p>
    <p v-if="error" :id="`${id}-error`" class="mt-1.5 text-[12px] font-medium text-loss">{{ error }}</p>
  </div>
</template>
