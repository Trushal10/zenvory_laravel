<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Bell, Sun, Moon, LogOut, Menu, X, Search, PanelLeftClose, PanelLeftOpen } from 'lucide-vue-next';
import { useAuth } from '../stores/auth';
import { useTheme } from '../composables/useTheme';
import { useSidebar } from '../composables/useSidebar';
import { api } from '../lib/api';
import Brand from './Brand.vue';
import SideNav from './SideNav.vue';

/** The product app's frame: sidebar, topbar, and the routed page. Port of Layout.jsx. */
const { user, workspace, signOut } = useAuth();
const { dark, toggle } = useTheme();
const { collapsed, toggle: toggleSidebar } = useSidebar();
const router = useRouter();

const mobileOpen = ref(false);
const unread = ref(0);
const q = ref('');

let timer = null;
let live = true;

const loadUnread = () =>
  api
    .get('/alerts?limit=1&unread=1')
    .then((d) => {
      if (live) unread.value = d.unread;
    })
    .catch(() => {});

onMounted(() => {
  loadUnread();
  timer = setInterval(loadUnread, 45000);
});

onBeforeUnmount(() => {
  live = false;
  clearInterval(timer);
});

function submitSearch() {
  if (q.value.trim()) router.push(`/admin/orders?q=${encodeURIComponent(q.value.trim())}`);
  q.value = '';
}
</script>

<template>
  <div class="min-h-screen flex">
    <!-- sidebar — desktop. Collapses to a 64px icon rail; the width is the only
         thing that animates, and `motion-safe:` leaves it instant for anyone who
         asked for less motion. -->
    <aside
      id="zv-sidenav"
      :class="[
        'hidden lg:flex shrink-0 flex-col gap-6 border-r hairline bg-card/60 py-5',
        'sticky top-0 h-screen overflow-y-auto overflow-x-hidden scroll-slim',
        'motion-safe:transition-[width] motion-safe:duration-200 motion-safe:ease-out',
        collapsed ? 'w-[64px] px-2' : 'w-[232px] px-3',
      ]"
    >
      <Brand :compact="collapsed" />
      <SideNav :collapsed="collapsed" />
    </aside>

    <!-- sidebar — mobile sheet -->
    <div v-if="mobileOpen" class="fixed inset-0 z-[60] lg:hidden">
      <div class="absolute inset-0 bg-ink/40" @click="mobileOpen = false" />
      <div
        class="drawer-in absolute left-0 top-0 h-full w-[260px] bg-card border-r hairline p-4 flex flex-col gap-6 overflow-y-auto"
      >
        <div class="flex items-center justify-between">
          <Brand />
          <button class="p-1 text-sub" aria-label="Close menu" @click="mobileOpen = false">
            <X :size="18" />
          </button>
        </div>
        <SideNav @navigate="mobileOpen = false" />
      </div>
    </div>

    <div class="flex-1 min-w-0 flex flex-col">
      <!-- topbar -->
      <header class="sticky top-0 z-[50] border-b hairline bg-paper/85 backdrop-blur">
        <div class="flex items-center gap-3 px-4 sm:px-6 h-[58px]">
          <button class="lg:hidden p-1.5 -ml-1 text-sub" aria-label="Open menu" @click="mobileOpen = true">
            <Menu :size="19" />
          </button>

          <!-- Desktop collapse, in the slot the mobile menu button occupies
               below `lg` — one place to look for "the sidebar control" at any
               width. aria-expanded describes the sidebar, so the button reports
               the state it controls rather than its own. -->
          <button
            class="hidden lg:block p-1.5 -ml-1 rounded-lg text-sub hover:text-ink hover:bg-ink/[.05]"
            :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
            :aria-expanded="!collapsed"
            aria-controls="zv-sidenav"
            @click="toggleSidebar"
          >
            <PanelLeftOpen v-if="collapsed" :size="18" />
            <PanelLeftClose v-else :size="18" />
          </button>

          <div class="hidden sm:block">
            <p class="text-[12px] text-sub leading-none">Workspace</p>
            <p class="font-display font-semibold text-[15px] leading-tight">{{ workspace?.name }}</p>
          </div>

          <form class="ml-auto relative w-full max-w-[300px]" @submit.prevent="submitSearch">
            <Search :size="15" class="absolute left-3 top-1/2 -translate-y-1/2 text-sub" />
            <input
              v-model="q"
              placeholder="Find a sub-order or SKU…"
              class="field !py-1.5 !pl-9 !bg-card/70"
              aria-label="Search orders"
            />
          </form>

          <button
            class="relative p-2 rounded-lg text-sub hover:text-ink hover:bg-ink/[.05]"
            :aria-label="`Alerts${unread ? `, ${unread} unread` : ''}`"
            @click="router.push('/admin/alerts')"
          >
            <Bell :size="17" />
            <span
              v-if="unread > 0"
              class="absolute -top-0.5 -right-0.5 min-w-[17px] h-[17px] px-1 rounded-full bg-loss text-white text-[10px] font-bold grid place-items-center num"
            >
              {{ unread > 99 ? '99+' : unread }}
            </span>
          </button>

          <button
            class="p-2 rounded-lg text-sub hover:text-ink hover:bg-ink/[.05]"
            aria-label="Toggle theme"
            @click="toggle"
          >
            <Sun v-if="dark" :size="17" />
            <Moon v-else :size="17" />
          </button>

          <div class="h-6 w-px bg-ink/10 mx-0.5 hidden sm:block" />

          <div class="hidden sm:flex items-center gap-2.5">
            <span
              class="grid h-8 w-8 place-items-center rounded-full bg-teal-tint text-teal-deep font-display font-bold text-[13px]"
            >
              {{ user?.name?.[0]?.toUpperCase() }}
            </span>
            <div class="leading-tight">
              <p class="text-[13px] font-medium">{{ user?.name }}</p>
              <p class="text-[11px] text-sub capitalize">{{ user?.role }}</p>
            </div>
          </div>

          <button
            class="p-2 rounded-lg text-sub hover:text-loss hover:bg-loss/[.07]"
            aria-label="Sign out"
            @click="signOut"
          >
            <LogOut :size="17" />
          </button>
        </div>
      </header>

      <main class="flex-1 px-4 sm:px-6 py-6 max-w-[1440px] w-full mx-auto">
        <router-view />
      </main>
    </div>
  </div>
</template>
