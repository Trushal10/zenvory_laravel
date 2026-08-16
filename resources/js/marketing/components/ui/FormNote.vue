<script setup>
import { computed, ref } from 'vue';
import { AlertCircle, CheckCircle2 } from 'lucide-vue-next';

/**
 * What a form says back — the error summary and the confirmation, one component.
 *
 * Both forms on the site need the same three behaviours and both had them
 * subtly wrong before:
 *
 *   * The right live region for the job. A failure is `role="alert"` +
 *     aria-live="assertive" because it interrupts what the seller was doing; a
 *     confirmation is `role="status"` + aria-live="polite" because it does not.
 *     Announcing a success assertively cuts off whatever the reader was saying.
 *   * Focusable. The failure note takes `tabindex="-1"` so the submit handler
 *     can move focus to it — a validation summary nobody is sent to is a
 *     validation summary nobody reads, and on a nine-field form the first bad
 *     input can easily be a screen above or below the button.
 *   * Rendered only when it has something to say, so neither region holds stale
 *     text that a reader re-announces on the next unrelated update.
 */
const props = defineProps({
  /** 'error' | 'success' */
  tone: { type: String, default: 'error' },
  title: { type: String, default: '' },
  /** Sentences to list. A single string is fine; an array renders as a list. */
  items: { type: Array, default: () => [] },
});

const isError = computed(() => props.tone === 'error');

/* An explicit focus() rather than leaving the parent to reach through `$el`.
   The parent's job is to decide WHEN focus moves to the summary; which node
   inside this component takes it is this component's business, and $el would
   silently follow whatever the root element becomes. */
const root = ref(null);

defineExpose({
  focus: () => root.value?.focus(),
});
</script>

<template>
  <div
    ref="root"
    :tabindex="isError ? -1 : undefined"
    :role="isError ? 'alert' : 'status'"
    :aria-live="isError ? 'assertive' : 'polite'"
    :class="[
      'flex gap-3 rounded-xl border p-4 focus-visible:outline-none',
      isError ? 'border-loss-500/30 bg-loss-100/60' : 'border-teal-500/25 bg-teal-50',
    ]"
  >
    <component
      :is="isError ? AlertCircle : CheckCircle2"
      :class="['mt-0.5 h-[18px] w-[18px] shrink-0', isError ? 'text-loss-500' : 'text-teal-600']"
      :stroke-width="1.75"
      aria-hidden="true"
    />

    <div class="min-w-0 text-[0.875rem] leading-relaxed text-ink">
      <p v-if="title" :class="items.length ? 'font-medium' : ''">{{ title }}</p>

      <!-- One item reads better as a sentence than as a one-bullet list. -->
      <p v-if="items.length === 1" :class="title ? 'mt-1.5 text-sub' : ''">{{ items[0] }}</p>

      <ul v-else-if="items.length > 1" class="mt-1.5 list-inside list-disc text-sub">
        <li v-for="item in items" :key="item">{{ item }}</li>
      </ul>

      <slot />
    </div>
  </div>
</template>
