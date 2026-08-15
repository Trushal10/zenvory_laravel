<script setup>
import { computed, watchEffect } from 'vue';
import { useRouter } from 'vue-router';
import { useAuth } from '../stores/auth';
import Booting from './Booting.vue';
import SetupGate from './SetupGate.vue';

/**
 * /admin/setup — React's <Guard><SetupGate><SetupWizard /></SetupGate></Guard>.
 *
 * Deliberately renders <router-view> directly rather than through <Layout>:
 * the wizard is a full-page screen with its own header and sign-out, so nesting
 * it inside the app frame would stack a sidebar the seller cannot use on top
 * of it.
 */
const { user, booting } = useAuth();
const router = useRouter();

const state = computed(() => {
  if (booting.value) return 'booting';
  if (!user.value) return 'to-login';
  return 'ready';
});

watchEffect(() => {
  if (state.value === 'to-login') router.replace('/login');
});
</script>

<template>
  <Booting v-if="state === 'booting'" />
  <SetupGate v-else-if="state === 'ready'">
    <router-view />
  </SetupGate>
</template>
