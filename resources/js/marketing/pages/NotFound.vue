<script setup>
import { useAuth } from '../../stores/auth';

/** The 404, inside the marketing frame — exactly where React put it. */
const { user } = useAuth();
</script>

<template>
  <section class="border-b border-ink/10 bg-paper px-6 py-32 sm:py-40">
    <div class="mx-auto max-w-6xl">
      <p class="mb-3 flex items-center gap-2 font-mono text-[11px] uppercase tracking-[0.18em] text-sub">
        <span aria-hidden="true" class="text-teal-500">····</span>
        <span class="tabular-nums">404</span>
      </p>

      <h1 class="max-w-2xl font-display text-display font-bold text-ink">That page is not on the shelf.</h1>

      <p class="mt-5 max-w-xl text-lede text-sub">
        The link may be old, or the address may have a typo. Nothing is lost — pick a direction.
      </p>

      <div class="mt-9 flex flex-wrap gap-3">
        <RouterLink
          to="/"
          class="inline-flex h-11 items-center justify-center rounded-full bg-teal-500 px-5 font-medium text-white transition hover:bg-teal-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2"
        >
          Back to home
        </RouterLink>
        <RouterLink
          to="/contact"
          class="inline-flex h-11 items-center justify-center rounded-full border border-ink/15 bg-card px-5 font-medium text-ink transition hover:border-ink/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ink/40 focus-visible:ring-offset-2"
        >
          Talk to us
        </RouterLink>
        <RouterLink
          v-if="user"
          to="/admin"
          class="inline-flex h-11 items-center justify-center rounded-full border border-ink/15 bg-card px-5 font-medium text-ink transition hover:border-ink/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ink/40 focus-visible:ring-offset-2"
        >
          Go to your workspace
        </RouterLink>
      </div>
    </div>
  </section>
</template>
