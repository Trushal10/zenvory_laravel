<script setup>
import { ref } from 'vue';
import { ArrowRight, Mail } from 'lucide-vue-next';
import { api } from '../../../lib/api';
import { CONTENT } from '../../lib/content';
import { useSubmit } from '../../composables/useSubmit';
import FormNote from './FormNote.vue';
import Honeypot from './Honeypot.vue';

/**
 * The guides list signup, as a working form.
 *
 * It used to be `<form action="#" @submit.prevent>` with no handler and a
 * comment saying it was "not wired to anything yet — there is deliberately no
 * fake success state". The reasoning was sound and the outcome was not: pressing
 * the button did nothing at all, with no message, no spinner and no error, which
 * a visitor reads as a broken page rather than as an honest one. It POSTs to
 * /leads/subscribe now, so there is a real success state to show.
 *
 * ── HOW IT BEHAVES ──────────────────────────────────────────────────────────
 *   * The form is REPLACED by the confirmation once it lands, rather than the
 *     confirmation appearing beneath a form still inviting a second submission.
 *   * The error keeps the typed address in the field. A failed submit that also
 *     clears the input makes the visitor retype what was probably correct.
 *   * Validation is the same regex the server runs (StoreLeadRequest's note
 *     explains why it is a regex and not Laravel's `email`), so a value the
 *     client accepts is never rejected by the server for a different reason.
 */
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const { signup } = CONTENT.guides;

const email = ref('');
const trap = ref('');
const form = useSubmit({ failure: signup.error });

function validate() {
  const value = email.value.trim();

  if (!value) return { email: 'Enter your email address.' };
  if (!EMAIL_RE.test(value)) return { email: 'That email address looks incomplete.' };

  return {};
}

const submit = () =>
  form.run(validate, () =>
    api.post('/leads/subscribe', { email: email.value.trim(), company_website: trap.value }),
  );
</script>

<template>
  <div>
    <FormNote v-if="form.sent.value" tone="success" :title="signup.success" />

    <form v-else class="relative" novalidate @submit.prevent="submit">
      <Honeypot v-model="trap" />

      <div class="flex flex-col gap-3 sm:flex-row">
        <div class="flex-1">
          <label for="guides-email" class="sr-only">{{ signup.label }}</label>

          <div class="relative">
            <Mail
              class="pointer-events-none absolute left-4 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-sub"
              aria-hidden="true"
            />
            <input
              id="guides-email"
              v-model="email"
              name="email"
              type="email"
              autocomplete="email"
              :placeholder="signup.placeholder"
              :disabled="form.pending.value"
              :aria-invalid="form.errors.value.email ? 'true' : undefined"
              aria-describedby="guides-email-micro"
              :class="[
                'h-12 w-full rounded-full border bg-card pl-11 pr-4 text-[0.9375rem] text-ink',
                'placeholder:text-mute transition duration-200 ease-spring',
                'focus-visible:outline-none focus-visible:ring-2 disabled:cursor-not-allowed disabled:opacity-60',
                form.errors.value.email
                  ? 'border-loss-500 focus-visible:ring-loss-500/35'
                  : 'border-ink/15 focus-visible:border-teal-500/50 focus-visible:ring-teal-500/40',
              ]"
              @input="form.clearField('email')"
            />
          </div>
        </div>

        <button
          type="submit"
          :disabled="form.pending.value"
          class="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-full bg-teal-500 px-6 font-medium text-white transition duration-200 ease-spring hover:-translate-y-px hover:bg-teal-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2 active:scale-[0.985] disabled:pointer-events-none disabled:opacity-55"
        >
          {{ form.pending.value ? signup.sending : signup.cta }}
          <ArrowRight v-if="!form.pending.value" class="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      <!-- One region for both failure paths: a field rule the client caught, and
           whatever the server said when it rejected the POST. -->
      <div
        v-if="form.errors.value.email || form.message.value"
        role="alert"
        class="mt-3 text-[0.8125rem] font-medium leading-relaxed text-loss-700"
      >
        {{ form.errors.value.email || form.message.value }}
      </div>

      <p id="guides-email-micro" class="mt-3 text-[0.8125rem] leading-relaxed text-sub">
        {{ signup.micro }}
      </p>
    </form>
  </div>
</template>
