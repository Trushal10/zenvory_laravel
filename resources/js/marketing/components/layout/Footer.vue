<script setup>
import { Mail, MessageCircle } from 'lucide-vue-next';
import { CONTENT } from '../../lib/content';
import Container from '../ui/Container.vue';

const linkClass =
  'inline-block rounded-sm text-[0.9375rem] text-paper/65 transition-colors duration-200 hover:text-paper';

const headingClass = 'font-mono text-[11px] uppercase leading-none tracking-[0.18em] text-paper/45';

/* CONTENT.footer.contacts is already filtered — an unconfigured WhatsApp line
   is not in it, so nothing here renders a link nobody answers. See lib/site.js. */
const ICONS = { whatsapp: MessageCircle, email: Mail };

const contacts = CONTENT.footer.contacts.map((c) => ({ ...c, icon: ICONS[c.kind] || Mail }));

const isExternal = (href) => href.startsWith('http');

/* The footer's own links are internal routes; the topic-filtered guide links
   carry a query string, which RouterLink takes as a path just fine. */
</script>

<template>
  <footer class="on-ink grain bg-ink text-paper">
    <Container>
      <div class="py-16 lg:py-20">
        <div class="grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-12">
          <!-- Brand -->
          <div class="sm:col-span-2 lg:col-span-4 lg:pr-8">
            <span class="flex items-center gap-2.5">
              <span class="grid h-9 w-9 shrink-0 place-items-center rounded-[0.625rem] bg-teal-500">
                <svg viewBox="0 0 22 22" class="h-[22px] w-[22px]" fill="none" aria-hidden="true">
                  <path
                    d="M4 16l4.2-7.5L11.5 14l2.6-3.5L18 16"
                    stroke="#FFFFFF"
                    stroke-width="1.75"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                  />
                </svg>
              </span>
              <span class="font-display text-[1.15rem] font-bold tracking-[-0.02em] text-paper">
                {{ CONTENT.brand.name }}
              </span>
            </span>

            <p class="mt-6 max-w-[38ch] text-[0.9375rem] leading-relaxed text-paper/65">
              {{ CONTENT.footer.blurb }}
            </p>

            <p class="mt-6 max-w-[44ch] border-l border-paper/15 pl-4 text-[0.8125rem] leading-relaxed text-paper/45">
              {{ CONTENT.footer.disclosure }}
            </p>
          </div>

          <!-- Link columns -->
          <div v-for="column in CONTENT.footer.columns" :key="column.title" class="lg:col-span-2">
            <h2 :class="headingClass">{{ column.title }}</h2>
            <ul class="mt-6 flex flex-col gap-3.5">
              <li v-for="link in column.links" :key="`${column.title}-${link.label}`">
                <RouterLink :to="link.to" :class="linkClass">{{ link.label }}</RouterLink>
              </li>
            </ul>
          </div>

          <!-- Contact -->
          <div class="lg:col-span-2">
            <h2 :class="headingClass">Talk to a person</h2>
            <div class="mt-6 flex flex-col gap-4">
              <a
                v-for="c in contacts"
                :key="c.href"
                :href="c.href"
                :target="isExternal(c.href) ? '_blank' : undefined"
                :rel="isExternal(c.href) ? 'noreferrer noopener' : undefined"
                :class="['group flex items-start gap-3 rounded-sm', linkClass]"
              >
                <component
                  :is="c.icon"
                  class="mt-[3px] h-5 w-5 shrink-0 text-teal-300 transition-colors duration-200 group-hover:text-teal-200"
                  :stroke-width="1.75"
                  aria-hidden="true"
                />
                <span class="break-words">{{ c.label }}</span>
              </a>
            </div>
          </div>
        </div>

        <span class="zv-rule mt-14 lg:mt-16" aria-hidden="true" />

        <div class="flex flex-col gap-3 pt-7 sm:flex-row sm:items-center sm:justify-between">
          <p class="font-mono text-[0.8125rem] tabular-nums text-paper/50">{{ CONTENT.footer.legal }}</p>
          <p class="text-[0.8125rem] text-paper/50">{{ CONTENT.footer.madeFor }}</p>
        </div>
      </div>
    </Container>
  </footer>
</template>
