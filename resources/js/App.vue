<script setup>
import { onMounted } from 'vue';
import { restoreSession } from './stores/auth';
import ToastHost from './components/ToastHost.vue';

/**
 * The app root.
 *
 * Resolving the stored token is kicked off here rather than awaited before
 * mount, which is what the React AuthProvider did: `booting` stays true while
 * /auth/me is in flight and the route shells show the "Opening your workspace"
 * screen, so a guarded route never flashes the wrong thing and a mid-boot
 * refresh is not mistaken for a signed-out visitor.
 */
onMounted(() => {
  restoreSession();
});
</script>

<template>
  <router-view />
  <ToastHost />
</template>
