<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowRight } from 'lucide-vue-next';
import { api } from '../lib/api';
import { useAuth } from '../stores/auth';
import { toast } from '../stores/toast';
import Button from '../components/ui/Button.vue';
import Field from '../components/ui/Field.vue';

const props = defineProps({
  mode: { type: String, required: true },
});

const { applySession } = useAuth();
const route = useRoute();
const router = useRouter();

const COPY = {
  login: { title: 'Welcome back', sub: 'Sign in to open your workspace.', cta: 'Sign in' },
  register: { title: 'Start free', sub: 'Track up to 30 SKUs on the Free plan. No card needed.', cta: 'Create my workspace' },
  forgot: { title: 'Reset your password', sub: "Enter your email and we'll issue a reset link.", cta: 'Send reset link' },
  reset: { title: 'Choose a new password', sub: 'Pick something with 8+ characters.', cta: 'Save password' },
  invite: { title: "You're invited", sub: 'Set a password to join your team on Zenvory.', cta: 'Join workspace' },
};

const c = computed(() => COPY[props.mode]);
const tokenParam = computed(() => route.query.token || '');

/* The brand panel's four bars — the leak meter, told as a static story. */
const rows = [
  { label: 'Gross sales', w: '100%', c: 'bg-white/25' },
  { label: 'Marketplace fees', w: '74%', c: 'bg-white/35' },
  { label: 'Product + packing cost', w: '46%', c: 'bg-white/50' },
  { label: 'Net profit — yours to keep', w: '27%', c: 'bg-gold' },
];

const form = ref({});
const busy = ref(false);
const devToken = ref(null);

async function submit() {
  busy.value = true;
  try {
    const f = form.value;

    if (props.mode === 'login') {
      applySession(await api.post('/auth/login', { email: f.email, password: f.password }));
    } else if (props.mode === 'register') {
      applySession(await api.post('/auth/register', f));
      toast.ok('Workspace created — welcome aboard');
    } else if (props.mode === 'forgot') {
      const d = await api.post('/auth/forgot', { email: f.email });
      devToken.value = d.dev_reset_token || null;
      toast.info('If that email exists, a reset link is on its way');
    } else if (props.mode === 'reset') {
      await api.post('/auth/reset', { token: tokenParam.value || f.token, password: f.password });
      toast.ok('Password updated — sign in with it now');
      router.push('/login');
    } else if (props.mode === 'invite') {
      applySession(await api.post('/auth/accept-invite', { token: tokenParam.value, password: f.password }));
      toast.ok("You're in");
    }
  } catch (err) {
    toast.err(err.message);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="min-h-screen grid lg:grid-cols-2 bg-paper">
    <!-- BrandPanel -->
    <div
      class="relative hidden lg:flex flex-col justify-between overflow-hidden bg-teal-deep text-white p-10 rounded-r-[28px]"
    >
      <div class="flex items-center gap-2.5">
        <span class="grid h-9 w-9 place-items-center rounded-xl bg-white/15">
          <svg
            viewBox="0 0 24 24"
            width="18"
            height="18"
            fill="none"
            stroke="currentColor"
            stroke-width="2.4"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M4 16l4.2-7.5L11.5 14l2.6-3.5L18 16" />
          </svg>
        </span>
        <span class="font-display font-bold text-[22px] tracking-tight">zenvory</span>
      </div>

      <div>
        <h2 class="font-display font-bold text-[34px] leading-[1.12] tracking-tight max-w-md">
          Every order, return, and rupee — accounted for.
        </h2>
        <p class="mt-3 text-white/75 max-w-md text-[15px]">
          Upload your marketplace reports. Zenvory reconciles orders with settlements and returns, flags the leaks, and
          shows real profit per SKU — no spreadsheets, no API setup.
        </p>
        <div class="mt-8 space-y-2.5 max-w-md" aria-hidden="true">
          <div v-for="(r, i) in rows" :key="r.label">
            <div class="flex justify-between text-[11.5px] text-white/70 mb-1">
              <span>{{ r.label }}</span>
            </div>
            <div :class="['fill-x h-3 rounded', r.c]" :style="{ width: r.w, animationDelay: `${0.15 * i}s` }" />
          </div>
        </div>
      </div>

      <p class="text-[12.5px] text-white/55">
        Works with report files from Meesho today — more marketplaces on the way.
      </p>
    </div>

    <div class="flex items-center justify-center p-6 sm:p-10">
      <div class="w-full max-w-[380px] rise">
        <div class="lg:hidden mb-8 flex items-center gap-2">
          <span class="grid h-8 w-8 place-items-center rounded-lg bg-teal text-white">
            <svg
              viewBox="0 0 24 24"
              width="16"
              height="16"
              fill="none"
              stroke="currentColor"
              stroke-width="2.4"
              stroke-linecap="round"
              stroke-linejoin="round"
            >
              <path d="M4 16l4.2-7.5L11.5 14l2.6-3.5L18 16" />
            </svg>
          </span>
          <span class="font-display font-bold text-[19px]">zenvory</span>
        </div>

        <h1 class="font-display font-bold text-[27px] tracking-tight">{{ c.title }}</h1>
        <p class="text-sub text-[13.5px] mt-1">{{ c.sub }}</p>

        <form class="mt-7 space-y-4" @submit.prevent="submit">
          <template v-if="mode === 'register'">
            <Field label="Your name">
              <input v-model="form.name" class="field" required placeholder="Meera Shah" />
            </Field>
            <Field label="Business name" hint="You can change this later in Settings.">
              <input v-model="form.business_name" class="field" placeholder="Meera Textiles" />
            </Field>
            <Field label="Phone">
              <input v-model="form.phone" class="field" placeholder="98765 43210" />
            </Field>
          </template>

          <Field v-if="mode === 'login' || mode === 'register' || mode === 'forgot'" label="Email">
            <input
              v-model="form.email"
              class="field"
              type="email"
              required
              placeholder="you@store.in"
              autocomplete="email"
            />
          </Field>

          <Field
            v-if="mode !== 'forgot'"
            :label="mode === 'reset' || mode === 'invite' ? 'New password' : 'Password'"
            :hint="mode !== 'login' ? '8+ characters' : ''"
          >
            <input
              v-model="form.password"
              class="field"
              type="password"
              required
              :minlength="mode === 'login' ? 1 : 8"
              :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
            />
          </Field>

          <Field v-if="mode === 'reset' && !tokenParam" label="Reset token">
            <input v-model="form.token" class="field" required />
          </Field>

          <Button size="lg" class="w-full" :busy="busy" :icon="ArrowRight">{{ c.cta }}</Button>
        </form>

        <p v-if="devToken" class="mt-4 text-[12.5px] card p-3 bg-teal-tint/60">
          Dev mode:
          <RouterLink class="text-teal-deep font-medium underline" :to="`/reset-password?token=${devToken}`">
            open the reset link
          </RouterLink>
        </p>

        <div class="mt-6 text-[13px] text-sub space-y-1.5">
          <template v-if="mode === 'login'">
            <p>
              New here?
              <RouterLink to="/register" class="text-teal-deep font-medium">Create a free workspace</RouterLink>
            </p>
            <p><RouterLink to="/forgot" class="hover:text-ink">Forgot your password?</RouterLink></p>
            <p class="pt-3 border-t hairline !mt-4 text-sub/80">
              Demo: <span class="num">demo@zenvory.app / demo1234</span>
            </p>
          </template>
          <p v-else>
            Already set up? <RouterLink to="/login" class="text-teal-deep font-medium">Sign in</RouterLink>
          </p>
        </div>
      </div>
    </div>
  </div>
</template>
