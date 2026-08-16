<script setup>
import { ArrowRight } from 'lucide-vue-next';
import { useAuth } from '../../stores/auth';
import { CONTENT } from '../lib/content';
import { useSeo } from '../composables/useSeo';
import Container from '../components/ui/Container.vue';
import Eyebrow from '../components/ui/Eyebrow.vue';
import Button from '../components/ui/Button.vue';

/**
 * The 404, inside the marketing frame.
 *
 * Two things were wrong with it and both are about not stranding the visitor.
 *
 * It was set in `text-display` — the scale tailwind.config.js reserves for the
 * home hero, with a comment right there saying sub-pages must use `pageTitle`
 * because `display` "put an 80px headline on a contact form and left the right
 * half of the viewport empty". A 404 is the emptiest page on the site, so it was
 * the worst place for the biggest type.
 *
 * And it offered three buttons, two of which — home and contact — ask the
 * visitor to start over. Somebody who mistyped a URL had a destination in mind;
 * the useful thing is a short list of what is actually here, with a line saying
 * what each one is, so they can recognise the one they wanted.
 */
const { user } = useAuth();
const { notFound } = CONTENT;

useSeo({
  title: 'Page not found — Zenvory',
  description: notFound.lede,
  path: '/404',
});
</script>

<template>
  <section class="border-b border-ink/10 bg-paper py-20 sm:py-28 lg:py-32">
    <Container>
      <Eyebrow>
        <span class="font-mono tabular-nums">{{ notFound.code }}</span>
      </Eyebrow>

      <h1 class="mt-5 max-w-[20ch] font-display text-pageTitle font-semibold text-balance text-ink">
        {{ notFound.title }}
      </h1>

      <p class="mt-5 max-w-[54ch] text-lede text-sub">{{ notFound.lede }}</p>

      <div class="mt-9 flex flex-wrap gap-3">
        <Button :to="notFound.primary.to" size="lg" :icon="ArrowRight">
          {{ notFound.primary.label }}
        </Button>

        <Button v-if="user" to="/admin" variant="ghost" size="lg">Go to your workspace</Button>
      </div>

      <!-- The four places a mistyped marketing URL was most likely aiming for,
           each with the line that lets a visitor recognise it. -->
      <nav aria-label="Everything on this site" class="mt-14 sm:mt-16">
        <span class="zv-rule" aria-hidden="true" />

        <ul>
          <li v-for="link in notFound.links" :key="link.to">
            <RouterLink
              :to="link.to"
              class="group flex items-baseline gap-4 border-b border-ink/10 py-5 transition-colors duration-200 sm:gap-8"
            >
              <span
                class="w-[9rem] shrink-0 font-display text-[1.0625rem] font-medium text-ink transition-colors duration-200 group-hover:text-teal-700 sm:w-[11rem]"
              >
                {{ link.label }}
              </span>

              <span class="min-w-0 flex-1 text-[0.9375rem] leading-snug text-sub">{{ link.hint }}</span>

              <ArrowRight
                class="mt-0.5 h-4 w-4 shrink-0 text-sub transition-all duration-200 ease-spring group-hover:translate-x-0.5 group-hover:text-teal-500"
                :stroke-width="1.75"
                aria-hidden="true"
              />
            </RouterLink>
          </li>
        </ul>
      </nav>
    </Container>
  </section>
</template>
