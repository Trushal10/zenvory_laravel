<script setup>
import Nav from './Nav.vue';
import Footer from './Footer.vue';

/**
 * The marketing frame. `marketing-scope` pins every themed CSS variable to its
 * light value for this subtree, so a visitor carrying the product's `dark`
 * class never sees an inverted marketing page.
 */
</script>

<template>
  <div class="marketing-scope min-h-screen bg-paper text-ink">
    <a
      href="#main"
      class="sr-only rounded-full focus:not-sr-only focus:absolute focus:left-5 focus:top-5 focus:z-[60] focus:bg-ink focus:px-5 focus:py-3 focus:text-sm focus:font-medium focus:text-paper"
    >
      Skip to content
    </a>

    <Nav />

    <main id="main">
      <router-view />
    </main>

    <Footer />
  </div>
</template>
