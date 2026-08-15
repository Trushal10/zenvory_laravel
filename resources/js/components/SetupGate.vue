<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watchEffect } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, SETUP_REQUIRED_EVENT } from '../lib/api';
import { SETUP_PATH, isSetupDone } from '../lib/setup';
import { useAuth } from '../stores/auth';
import Booting from './Booting.vue';

/**
 * The client half of the mandatory business-setup gate. Port of SetupGate.jsx.
 *
 * Wrap the admin app with it and wrap the wizard route with it too — it reads
 * the current path and sends the seller whichever way is right:
 *   setup unfinished + anywhere else in /admin  -> the wizard
 *   setup finished    + the wizard              -> the dashboard
 *
 * Nothing renders until the session is known, so the dashboard never flashes
 * before the redirect, and a page refresh mid-boot is not treated as "not set
 * up yet". The server enforces the same rule; this only saves a wasted trip.
 */
const { user, workspace, booting, applySession } = useAuth();
const route = useRoute();
const router = useRouter();

const refreshing = ref(false);
let live = true;

/* A gated route answered 403 SETUP_REQUIRED, so the session in hand is stale.
   Re-read it; the redirect below then follows from the fresh workspace. */
function onBlocked() {
  if (refreshing.value) return;
  refreshing.value = true;

  api
    .get('/auth/me')
    .then((d) => {
      if (live) applySession(d);
    })
    .catch(() => {
      /* a 401 already signs the user out */
    })
    .finally(() => {
      refreshing.value = false;
    });
}

onMounted(() => window.addEventListener(SETUP_REQUIRED_EVENT, onBlocked));
onBeforeUnmount(() => {
  live = false;
  window.removeEventListener(SETUP_REQUIRED_EVENT, onBlocked);
});

// Still resolving the session — decide nothing yet.
const waiting = computed(() => booting.value || (user.value && !workspace.value));
const onWizard = computed(() => route.path === SETUP_PATH || route.path === `${SETUP_PATH}/`);

const decision = computed(() => {
  if (waiting.value) return 'waiting';
  // Signed out: the auth shell owns that redirect, not this one.
  if (!user.value) return 'pass';
  if (!isSetupDone(workspace.value)) return onWizard.value ? 'pass' : 'to-wizard';
  return onWizard.value ? 'to-admin' : 'pass';
});

watchEffect(() => {
  if (decision.value === 'to-wizard') router.replace(SETUP_PATH);
  else if (decision.value === 'to-admin') router.replace('/admin');
});
</script>

<template>
  <Booting v-if="decision === 'waiting'" />
  <slot v-else-if="decision === 'pass'" />
</template>
