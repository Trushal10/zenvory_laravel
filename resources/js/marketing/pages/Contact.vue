<script setup>
import { computed, nextTick, ref } from 'vue';
import { CalendarClock, Mail, MessageCircle, Send } from 'lucide-vue-next';
import { api } from '../../lib/api';
import { CONTENT } from '../lib/content';
import { isPhone } from '../lib/phone';
import { useSeo } from '../composables/useSeo';
import { useSubmit } from '../composables/useSubmit';
import Container from '../components/ui/Container.vue';
import Section from '../components/ui/Section.vue';
import Eyebrow from '../components/ui/Eyebrow.vue';
import Card from '../components/ui/Card.vue';
import Chip from '../components/ui/Chip.vue';
import Reveal from '../components/ui/Reveal.vue';
import Button from '../components/ui/Button.vue';
import Field from '../components/ui/Field.vue';
import FormNote from '../components/ui/FormNote.vue';
import Honeypot from '../components/ui/Honeypot.vue';

/* ------------------------------------------------------------------ *
 * CONTACT
 * The form is the conversion, so there is no CTA band at the end.
 *
 * It POSTs to /leads for real. It used to validate honestly, then set a
 * `sent` flag and print a paragraph addressed to the developer — "Note for
 * whoever ships this: the form is not connected to a backend yet" — under a
 * confirmation promising the seller a reply. Two things were wrong with that
 * and only one of them was the missing endpoint: the enquiry was lost, and the
 * page was talking to the wrong reader.
 *
 * Every control, and every piece of markup that reports on one, now comes from
 * the shared components — Field, FormNote, Honeypot — so the second form on the
 * site (the guides list) behaves identically without agreeing to by hand.
 * ------------------------------------------------------------------ */

const SITE = 'https://zenvory.in';
const { contact } = CONTENT;
const fields = contact.form.fields;

/* Matched by StoreLeadRequest on the server, deliberately: a value this page
   accepts must not be rejected there for a rule the seller cannot see. The
   phone check lives in lib/phone.js, which is where the mirroring is explained. */
const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const CHANNEL_ICONS = {
  whatsapp: MessageCircle,
  email: Mail,
  walkthrough: CalendarClock,
};

const AUTOCOMPLETE = {
  name: 'name',
  business: 'organization',
  city: 'address-level2',
  email: 'email',
  whatsapp: 'tel-national',
};

const initialValues = () =>
  fields.reduce((acc, f) => {
    acc[f.id] = f.type === 'checkbox' ? [] : '';

    return acc;
  }, {});

const values = ref(initialValues());
const consent = ref(false);
const trap = ref('');
const summaryRef = ref(null);
const doneRef = ref(null);

const form = useSubmit({ failure: contact.form.error });

useSeo({
  title: 'Contact — Zenvory',
  // The lede already adapts to whether a WhatsApp line is configured, so the
  // meta description says the same true thing the page does.
  description: `Ask about your payment reports, marketplace fees or claims. ${contact.lede}`,
  path: '/contact',
  jsonLd: {
    '@context': 'https://schema.org',
    '@type': 'ContactPage',
    name: contact.title,
    description: contact.lede,
    url: `${SITE}/contact`,
    isPartOf: { '@type': 'WebSite', name: 'Zenvory', url: SITE },
  },
});

function setValue(id, value) {
  values.value[id] = value;
  form.clearField(id);
}

function setConsent(event) {
  consent.value = event.target.checked;
  form.clearField('consent');
}

function validate() {
  const next = {};

  fields.forEach((f) => {
    const value = values.value[f.id];
    const empty = Array.isArray(value) ? value.length === 0 : !String(value).trim();

    if (f.required && empty) {
      next[f.id] = `${f.label} is needed.`;

      return;
    }
    if (f.id === 'email' && value && !EMAIL_RE.test(String(value).trim())) {
      next.email = 'That email address looks incomplete.';
    }
    if (f.id === 'whatsapp' && value && !isPhone(value)) {
      next.whatsapp = 'That does not look like a 10-digit Indian mobile number.';
    }
  });

  if (!consent.value) next.consent = 'Please agree before sending.';

  return next;
}

async function handleSubmit() {
  const landed = await form.run(validate, () =>
    api.post('/leads', {
      name: values.value.name,
      business: values.value.business,
      city: values.value.city,
      whatsapp: values.value.whatsapp,
      email: values.value.email,
      marketplaces: values.value.marketplaces,
      volume: values.value.volume,
      message: values.value.message,
      consent: consent.value,
      company_website: trap.value,
    }),
  );

  await nextTick();

  if (landed) {
    /* The confirmation replaces a nine-field form, so the page gets roughly a
       thousand pixels shorter the instant it lands — and the browser keeps the
       scroll offset, leaving the visitor looking at whatever is now beside the
       gap while the confirmation sits off the top of the screen. They pressed
       send and appear to have got nothing. Bring it to them.

       `smooth` only when the visitor has not asked for less motion; a jump is
       the correct behaviour under prefers-reduced-motion, not a slower slide. */
    const smooth = !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

    doneRef.value?.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'center' });

    return;
  }

  /* A summary nobody is sent to is a summary nobody reads. On a nine-field form
     the first bad input is often a screen away from the button. */
  summaryRef.value?.focus();
}

/* Field errors in the order the fields appear, so the summary reads down the
   form rather than in whatever order the rules happened to fail. `consent` is
   not in `fields` — it is the checkbox under them — so it is appended last,
   which is also where it sits on screen. */
const errorList = computed(() => {
  const found = form.errors.value;
  const ordered = fields.map((f) => found[f.id]).filter(Boolean);

  if (found.consent) ordered.push(found.consent);
  // Anything the server rejected that this page has no field for (the honeypot)
  // still has to be shown, or a blocked submit looks like nothing happened.
  Object.entries(found).forEach(([id, message]) => {
    if (id !== 'consent' && !fields.some((f) => f.id === id) && message) ordered.push(message);
  });

  return ordered;
});

const summaryItems = computed(() =>
  errorList.value.length ? errorList.value : form.message.value ? [form.message.value] : [],
);
</script>

<template>
  <!-- ---------- page head ---------- -->
  <section class="border-b border-ink/10 bg-paper pb-12 pt-14 sm:pb-16 sm:pt-20 lg:pt-24">
    <Container>
      <Eyebrow>{{ contact.eyebrow }}</Eyebrow>
      <h1 class="mt-5 max-w-[26ch] font-display text-pageTitle font-semibold text-balance text-ink">
        {{ contact.title }}
      </h1>
      <p class="mt-5 max-w-[58ch] text-lede text-sub">{{ contact.lede }}</p>
    </Container>
  </section>

  <Section tone="paper">
    <div class="grid gap-12 lg:grid-cols-[1.15fr_0.85fr] lg:gap-16">
      <!-- ---------------- form ---------------- -->
      <div>
        <h2 class="font-display text-h2Sub font-semibold text-ink">{{ contact.headings.form }}</h2>

        <!-- Sent: the form is replaced, not appended to. Leaving a live form
             under a confirmation invites a duplicate enquiry, and the next
             useful action is not "send it again" — it is to go and try it. -->
        <div v-if="form.sent.value" ref="doneRef" class="mt-8 scroll-mt-28">
          <FormNote tone="success" :title="contact.form.successTitle" :items="[contact.form.success]" />

          <div class="mt-6 rounded-xl2 border border-ink/10 bg-card p-6">
            <p class="max-w-[52ch] text-[0.9375rem] leading-relaxed text-sub">
              {{ contact.form.afterSend.body }}
            </p>
            <Button :to="contact.form.afterSend.to" class="mt-5">
              {{ contact.form.afterSend.cta }}
            </Button>
          </div>
        </div>

        <form v-else novalidate class="relative mt-8 flex flex-col gap-6" @submit.prevent="handleSubmit">
          <Honeypot v-model="trap" />

          <FormNote
            v-if="summaryItems.length"
            ref="summaryRef"
            tone="error"
            :title="contact.form.errorTitle"
            :items="summaryItems"
          />

          <Field
            v-for="f in fields"
            :key="f.id"
            :field="f"
            :model-value="values[f.id]"
            :error="form.errors.value[f.id]"
            :disabled="form.pending.value"
            :autocomplete="AUTOCOMPLETE[f.id]"
            @update:model-value="setValue(f.id, $event)"
          />

          <div>
            <label class="flex cursor-pointer items-start gap-3 text-[0.875rem] leading-relaxed text-sub">
              <input
                type="checkbox"
                name="consent"
                :checked="consent"
                :disabled="form.pending.value"
                :aria-invalid="form.errors.value.consent ? 'true' : undefined"
                :aria-describedby="form.errors.value.consent ? 'consent-error' : undefined"
                class="mt-0.5 h-[18px] w-[18px] shrink-0 rounded border-ink/25 text-teal-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500/40"
                @change="setConsent"
              />
              <span>{{ contact.form.consent }}</span>
            </label>

            <p
              v-if="form.errors.value.consent"
              id="consent-error"
              class="mt-1.5 text-[0.8125rem] font-medium text-loss-500"
            >
              {{ form.errors.value.consent }}
            </p>
          </div>

          <div>
            <Button
              type="submit"
              size="lg"
              :icon="Send"
              :loading="form.pending.value"
              :loading-label="contact.form.sending"
              class="w-full sm:w-auto"
            >
              {{ form.pending.value ? contact.form.sending : contact.form.submit }}
            </Button>
          </div>
        </form>
      </div>

      <!-- ---------------- channels ---------------- -->
      <div class="flex flex-col gap-5">
        <h2 class="font-display text-h2Sub font-semibold text-ink">{{ contact.headings.channels }}</h2>

        <Reveal v-for="(channel, i) in contact.channels" :key="channel.kind" :delay="i * 0.06">
          <!-- Card draws the border and nothing else — it carries no padding of
               its own, which is why every other caller wraps its content in a
               p-6. These three did not, so the copy sat flush against the rule
               on all four sides. -->
          <Card hover :class="['h-full p-6', channel.kind === 'whatsapp' ? 'border-teal-200 bg-teal-50' : '']">
            <div class="flex items-start gap-3.5">
              <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-teal-500/10 text-teal-700">
                <component
                  :is="CHANNEL_ICONS[channel.kind] || MessageCircle"
                  class="h-[20px] w-[20px]"
                  :stroke-width="1.75"
                  aria-hidden="true"
                />
              </span>
              <div class="min-w-0">
                <h3 class="font-display text-h3 font-semibold text-ink">{{ channel.title }}</h3>
                <p class="mt-2 text-[0.9375rem] leading-relaxed text-sub">{{ channel.body }}</p>
                <a
                  :href="channel.href"
                  :target="channel.href.startsWith('http') ? '_blank' : undefined"
                  :rel="channel.href.startsWith('http') ? 'noreferrer noopener' : undefined"
                  class="mt-4 inline-flex items-center gap-1.5 rounded text-[0.9375rem] font-medium text-teal-700 underline decoration-teal-500/35 underline-offset-4 transition hover:decoration-teal-500"
                >
                  {{ channel.cta }}
                </a>
              </div>
            </div>
          </Card>
        </Reveal>

        <!-- what happens next -->
        <div class="mt-4 rounded-xl2 border border-ink/10 p-6">
          <p class="font-mono text-[0.6875rem] uppercase tracking-[0.18em] text-sub">{{ contact.headings.next }}</p>
          <ol class="mt-4">
            <li
              v-for="(step, i) in contact.next"
              :key="step.index"
              :class="['flex gap-4 py-4', i < contact.next.length - 1 ? 'border-b border-ink/10' : '']"
            >
              <span class="font-mono text-[0.8125rem] tabular-nums text-teal-700">{{ step.index }}</span>
              <div>
                <p class="font-medium text-ink">{{ step.title }}</p>
                <p class="mt-1 text-[0.875rem] leading-relaxed text-sub">{{ step.body }}</p>
              </div>
            </li>
          </ol>
        </div>

        <!-- languages -->
        <div class="rounded-xl2 border border-ink/10 bg-card p-6">
          <p class="text-[0.9375rem] text-sub">{{ contact.headings.languages }}</p>
          <div class="mt-3.5 flex flex-wrap gap-2">
            <Chip v-for="language in contact.languages" :key="language" tone="mute">{{ language }}</Chip>
          </div>
        </div>
      </div>
    </div>
  </Section>
</template>
