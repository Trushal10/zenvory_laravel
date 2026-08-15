<script setup>
import { computed, watchEffect } from 'vue';
import { useRouter } from 'vue-router';
import { useAuth } from '../stores/auth';
import Booting from './Booting.vue';
import SetupGate from './SetupGate.vue';
import Layout from './Layout.vue';

/**
 * The admin app's route wrapper — React's
 *   <Guard><SetupGate><Layout /></SetupGate></Guard>
 * expressed as one component.
 *
 * Guard first: nothing decides anything while the session is still resolving,
 * and a signed-out visitor goes to /login. SetupGate then decides between the
 * wizard and the app.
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
    <Layout />
  </SetupGate>
</template>
