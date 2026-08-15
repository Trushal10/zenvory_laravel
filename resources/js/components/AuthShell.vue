<script setup>
import { computed, watchEffect } from 'vue';
import { useRouter } from 'vue-router';
import { useAuth } from '../stores/auth';
import Booting from './Booting.vue';

/**
 * Keeps a signed-in user out of the auth screens. Port of React's <Public>.
 * Signing in lands on /admin — "/" belongs to the marketing site.
 */
const { user, booting } = useAuth();
const router = useRouter();

const state = computed(() => {
  if (booting.value) return 'booting';
  if (user.value) return 'to-admin';
  return 'ready';
});

watchEffect(() => {
  if (state.value === 'to-admin') router.replace('/admin');
});
</script>

<template>
  <Booting v-if="state === 'booting'" />
  <router-view v-else-if="state === 'ready'" />
</template>
