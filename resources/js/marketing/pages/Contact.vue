<script setup>
import { computed, nextTick, ref } from 'vue';
import { AlertCircle, CalendarClock, Mail, MessageCircle, Send } from 'lucide-vue-next';
import { CONTENT } from '../lib/content';
import { useSeo } from '../composables/useSeo';
import Container from '../components/ui/Container.vue';
import Section from '../components/ui/Section.vue';
import Eyebrow from '../components/ui/Eyebrow.vue';
import Card from '../components/ui/Card.vue';
import Chip from '../components/ui/Chip.vue';
import Reveal from '../components/ui/Reveal.vue';
import Button from '../components/ui/Button.vue';
import Select from '../../components/ui/Select.vue';

/* ------------------------------------------------------------------ *
 * CONTACT
 * The form is the conversion, so there is no CTA band at the end.
 * It validates for real and does not pretend to send.
 * ------------------------------------------------------------------ */

const SITE = 'https://zenvory.in';
const { contact } = CONTENT;
const fields = contact.form.fields;

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const PHONE_RE = /^[6-9]\d{9}$/;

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

const FIELD_BASE =
  'w-full rounded-xl border bg-card px-4 text-[0.9375rem] text-ink placeholder:text-mute ' +
  'transition duration-200 ease-spring focus-visible:outline-none focus-visible:ring-2';

const initialValues = () =>
  fields.reduce((acc, f) => {
    acc[f.id] = f.type === 'checkbox' ? [] : '';
    return acc;
  }, {});

const values = ref(initialValues());
const consent = ref(false);
const errors = ref({});
const sent = ref(false);
const summaryRef = ref(null);

useSeo({
  title: 'Contact — Zenvory',
  description:
    'Ask about your payment reports, marketplace fees or claims. WhatsApp answered the same working day; the form within one working day, by a person who has read your message.',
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
  if (errors.value[id]) delete errors.value[id];
}

/* The placeholder is the empty row, exactly as the <option value=""> was. */
const selectOptions = (f) => [{ value: '', label: f.placeholder }, ...f.options.map((o) => ({ value: o, label: o }))];

function toggleOption(id, option) {
  const current = values.value[id] || [];
  values.value[id] = current.includes(option) ? current.filter((o) => o !== option) : [...current, option];
}

function validate() {
  const next = {};

  fields.forEach((f) => {
    const value = values.value[f.id];

    if (f.required && (Array.isArray(value) ? value.length === 0 : !String(value).trim())) {
      next[f.id] = `${f.label} is needed.`;
      return;
    }
    if (f.id === 'email' && value && !EMAIL_RE.test(String(value).trim())) {
      next.email = 'That email address looks incomplete.';
    }
    if (f.id === 'whatsapp' && value) {
      const digits = String(value).replace(/\D/g, '');
      if (!PHONE_RE.test(digits)) {
        next.whatsapp = 'Enter a 10-digit Indian mobile number, without +91.';
      }
    }
  });

  if (!consent.value) next.consent = 'Please agree before sending.';

  return next;
}

async function handleSubmit() {
  const next = validate();
  errors.value = next;
  sent.value = false;

  if (Object.keys(next).length > 0) {
    await nextTick();
    summaryRef.value?.focus();
    return;
  }

  // Not wired to a backend. POST `values` to your enquiry endpoint here —
  // nothing is transmitted, and the confirmation below says so plainly.
  sent.value = true;
}

const errorList = computed(() => Object.entries(errors.value).filter(([, v]) => v));

const ringOf = (id) =>
  errors.value[id] ? 'border-loss-500 focus-visible:ring-loss-500/35' : 'border-ink/15 focus-visible:ring-teal-500/40';

const describedBy = (f) =>
  [f.helper ? `${f.id}-helper` : null, errors.value[f.id] ? `${f.id}-error` : null].filter(Boolean).join(' ') ||
  undefined;

const isChecked = (id, option) => (values.value[id] || []).includes(option);
</script>

<template>
  <!-- ---------- page head ---------- -->
  <section class="border-b border-ink/10 bg-paper pb-12 pt-14 sm:pb-16 sm:pt-20 lg:pt-24">
    <Container>
      <Eyebrow>{{ contact.eyebrow }}</Eyebrow>
      <h1 class="max-w-[26ch] font-display text-pageTitle font-semibold text-balance text-ink">
        {{ contact.title }}
      </h1>
      <p class="mt-5 max-w-[58ch] text-lede text-sub">{{ contact.lede }}</p>
    </Container>
  </section>

  <Section tone="paper">
    <div class="grid gap-12 lg:grid-cols-[1.15fr_0.85fr] lg:gap-16">
      <!-- ---------------- form ---------------- -->
      <div>
        <h2 class="font-display text-h2 font-bold tracking-tight text-ink">Send us the details</h2>

        <form novalidate class="mt-8 flex flex-col gap-6" @submit.prevent="handleSubmit">
          <div
            v-if="errorList.length > 0"
            ref="summaryRef"
            tabindex="-1"
            role="alert"
            class="flex gap-3 rounded-xl border border-loss-500/30 bg-loss-100/60 p-4"
          >
            <AlertCircle class="mt-0.5 h-[18px] w-[18px] shrink-0 text-loss-500" aria-hidden="true" />
            <div class="text-[0.875rem] text-ink">
              <p class="font-medium">Check these before sending:</p>
              <ul class="mt-1.5 list-inside list-disc text-sub">
                <li v-for="[id, message] in errorList" :key="id">{{ message }}</li>
              </ul>
            </div>
          </div>

          <div v-for="f in fields" :key="f.id">
            <label
              :for="f.type === 'checkbox' ? undefined : f.id"
              :id="f.type === 'checkbox' ? `${f.id}-label` : undefined"
              class="mb-1.5 block text-[0.875rem] font-medium text-ink"
              ><!-- flush: the gap is the marker's own ml-2 -->{{ f.label
              }}<span v-if="!f.required" class="ml-2 font-mono text-[0.6875rem] text-mute">optional</span></label
            >

            <textarea
              v-if="f.type === 'textarea'"
              :id="f.id"
              :name="f.id"
              :rows="5"
              :placeholder="f.placeholder"
              :value="values[f.id]"
              :aria-invalid="errors[f.id] ? 'true' : undefined"
              :aria-describedby="describedBy(f)"
              :class="[FIELD_BASE, 'py-3', ringOf(f.id)]"
              @input="setValue(f.id, $event.target.value)"
            />

            <Select
              v-else-if="f.type === 'select'"
              :id="f.id"
              :name="f.id"
              :model-value="values[f.id]"
              :options="selectOptions(f)"
              :chevron="false"
              :aria-invalid="errors[f.id] ? 'true' : undefined"
              :aria-describedby="describedBy(f)"
              :trigger-class="[FIELD_BASE, 'h-12 pr-10', ringOf(f.id)].join(' ')"
              menu-class="rounded-xl"
              @update:model-value="setValue(f.id, $event)"
            />

            <div
              v-else-if="f.type === 'checkbox'"
              role="group"
              :aria-labelledby="`${f.id}-label`"
              :aria-describedby="describedBy(f)"
              class="flex flex-wrap gap-2 pt-1"
            >
              <label
                v-for="o in f.options"
                :key="o"
                :class="[
                  'cursor-pointer select-none rounded-full border px-4 py-2 text-[0.875rem] transition duration-200 ease-spring',
                  isChecked(f.id, o)
                    ? 'border-teal-500 bg-teal-50 text-ink'
                    : 'border-ink/15 text-sub hover:border-ink/30 hover:text-ink',
                ]"
              >
                <input
                  type="checkbox"
                  :name="f.id"
                  :value="o"
                  :checked="isChecked(f.id, o)"
                  class="sr-only"
                  @change="toggleOption(f.id, o)"
                />
                {{ o }}
              </label>
            </div>

            <input
              v-else
              :id="f.id"
              :name="f.id"
              :type="f.type"
              :inputmode="f.type === 'tel' ? 'numeric' : undefined"
              :autocomplete="AUTOCOMPLETE[f.id]"
              :placeholder="f.placeholder"
              :value="values[f.id]"
              :aria-invalid="errors[f.id] ? 'true' : undefined"
              :aria-describedby="describedBy(f)"
              :class="[FIELD_BASE, 'h-12', ringOf(f.id)]"
              @input="setValue(f.id, $event.target.value)"
            />

            <p v-if="f.helper && !errors[f.id]" :id="`${f.id}-helper`" class="mt-1.5 text-[0.8125rem] leading-relaxed text-sub">
              {{ f.helper }}
            </p>

            <p v-if="errors[f.id]" :id="`${f.id}-error`" class="mt-1.5 text-[0.8125rem] font-medium text-loss-500">
              {{ errors[f.id] }}
            </p>
          </div>

          <div>
            <label class="flex cursor-pointer items-start gap-3 text-[0.875rem] leading-relaxed text-sub">
              <input
                v-model="consent"
                type="checkbox"
                name="consent"
                :aria-invalid="errors.consent ? 'true' : undefined"
                :aria-describedby="errors.consent ? 'consent-error' : undefined"
                class="mt-0.5 h-[18px] w-[18px] shrink-0 rounded border-ink/25 text-teal-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500/40"
                @change="delete errors.consent"
              />
              <span>{{ contact.form.consent }}</span>
            </label>
            <p v-if="errors.consent" id="consent-error" class="mt-1.5 text-[0.8125rem] font-medium text-loss-500">
              {{ errors.consent }}
            </p>
          </div>

          <div>
            <Button type="submit" size="lg" :icon="Send" class="w-full sm:w-auto">
              {{ contact.form.submit }}
            </Button>
          </div>

          <div
            v-if="sent"
            role="status"
            class="rounded-xl border border-teal-500/25 bg-teal-50 p-4 text-[0.875rem] leading-relaxed text-ink"
          >
            <p>{{ contact.form.success }}</p>
            <p class="mt-2 text-sub">
              Note for whoever ships this: the form is not connected to a backend yet, so nothing was transmitted. Wire
              the marked handler in <span class="font-mono text-[0.8125rem]">Contact.vue</span> to your enquiry
              endpoint.
            </p>
          </div>
        </form>
      </div>

      <!-- ---------------- channels ---------------- -->
      <div class="flex flex-col gap-5">
        <h2 class="font-display text-h2 font-bold tracking-tight text-ink">Or reach us directly</h2>

        <Reveal v-for="(channel, i) in contact.channels" :key="channel.kind" :delay="i * 0.06">
          <Card hover :class="['h-full', channel.kind === 'whatsapp' ? 'border-teal-200 bg-teal-50' : '']">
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
                  target="_blank"
                  rel="noreferrer noopener"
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
          <p class="font-mono text-[0.6875rem] uppercase tracking-[0.18em] text-sub">What happens next</p>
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
          <p class="text-[0.9375rem] text-sub">Ask in whichever is easiest — we answer in all four.</p>
          <div class="mt-3.5 flex flex-wrap gap-2">
            <Chip v-for="language in contact.languages" :key="language" tone="mute">{{ language }}</Chip>
          </div>
        </div>
      </div>
    </div>
  </Section>
</template>
