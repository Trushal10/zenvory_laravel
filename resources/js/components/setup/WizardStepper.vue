<script setup>
import { Check } from 'lucide-vue-next';

defineProps({
  step: { type: Number, required: true },
  steps: { type: Array, required: true },
});
</script>

<template>
  <ol class="flex items-center gap-1.5 sm:gap-2.5">
    <li
      v-for="(s, i) in steps"
      :key="s.key"
      :aria-current="i + 1 === step ? 'step' : undefined"
      class="flex min-w-0 items-center gap-1.5 sm:gap-2.5"
    >
      <span
        :class="[
          'grid h-6 w-6 shrink-0 place-items-center rounded-full text-[11px] font-semibold num',
          i + 1 < step
            ? 'bg-teal text-white'
            : i + 1 === step
              ? 'bg-teal-tint text-teal-deep ring-2 ring-teal/40'
              : 'bg-ink/[.07] text-sub',
        ]"
      >
        <Check v-if="i + 1 < step" :size="12" :stroke-width="3" />
        <template v-else>{{ i + 1 }}</template>
      </span>

      <span
        :class="[
          'whitespace-nowrap text-[11px] sm:text-[12.5px] font-medium',
          i + 1 === step ? 'text-ink' : 'text-sub',
        ]"
      >
        {{ s.short }}
      </span>

      <span class="sr-only">
        Step {{ i + 1 }} of {{ steps.length }}: {{ s.title }}{{
          i + 1 < step ? ', done' : i + 1 === step ? ', current step' : ''
        }}
      </span>

      <span
        v-if="i + 1 < steps.length"
        aria-hidden="true"
        :class="['h-px w-3 sm:w-8', i + 1 < step ? 'bg-teal/50' : 'bg-ink/10']"
      />
    </li>
  </ol>
</template>
