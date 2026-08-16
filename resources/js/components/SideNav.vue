<script setup>
import {
  LayoutGrid, Package, RotateCcw, ShieldAlert, Boxes, Hammer, TrendingUp,
  FileDown, UploadCloud, Bell, Users, Settings,
  BarChart3, Sparkles, LayoutList, Link2, CheckSquare, IndianRupee,
} from 'lucide-vue-next';
import { useAuth } from '../stores/auth';
import Chip from './ui/Chip.vue';

defineEmits(['navigate']);

const { workspace, can } = useAuth();

const NAV = [
  {
    group: 'Overview',
    items: [
      { to: '/admin', icon: LayoutGrid, label: 'Dashboard', end: true },
      { to: '/admin/insights', icon: BarChart3, label: 'Seller insights' },
      { to: '/admin/ai', icon: Sparkles, label: 'AI manager', perm: 'use_ai' },
    ],
  },
  {
    group: 'Listings',
    items: [
      { to: '/admin/catalogs', icon: LayoutList, label: 'Catalogs', perm: 'manage_catalogs' },
      { to: '/admin/mapping', icon: Link2, label: 'Mapping', perm: 'manage_mapping' },
    ],
  },
  {
    group: 'Operations',
    items: [
      { to: '/admin/orders', icon: Package, label: 'Orders' },
      { to: '/admin/returns', icon: RotateCcw, label: 'Returns' },
      { to: '/admin/claims', icon: ShieldAlert, label: 'Claims' },
      { to: '/admin/tasks', icon: CheckSquare, label: 'Tasks' },
    ],
  },
  {
    group: 'Stock',
    items: [
      { to: '/admin/inventory', icon: Boxes, label: 'Inventory' },
      { to: '/admin/jobworks', icon: Hammer, label: 'Job works' },
    ],
  },
  {
    group: 'Money',
    items: [
      { to: '/admin/payments', icon: IndianRupee, label: 'Payments' },
      { to: '/admin/pnl', icon: TrendingUp, label: 'Profit & loss' },
      { to: '/admin/reports', icon: FileDown, label: 'Reports' },
    ],
  },
  {
    group: 'Workspace',
    items: [
      { to: '/admin/import', icon: UploadCloud, label: 'Import data', perm: 'import_data' },
      { to: '/admin/alerts', icon: Bell, label: 'Alerts' },
      { to: '/admin/team', icon: Users, label: 'Team' },
      { to: '/admin/settings', icon: Settings, label: 'Settings' },
    ],
  },
];

const visible = (items) => items.filter((i) => !i.perm || can(i.perm));

const skuPct = (ws) => `${Math.min(100, (ws.sku_count / ws.sku_limit) * 100)}%`;
</script>

<template>
  <nav class="flex flex-col gap-5">
    <div v-for="g in NAV" :key="g.group">
      <p class="px-3 mb-1.5 text-[10.5px] font-semibold uppercase tracking-[0.16em] text-sub/70">
        {{ g.group }}
      </p>
      <div class="flex flex-col gap-0.5">
        <!-- `custom` so the active rule can be exact for /admin (React's `end`)
             and prefix-matched for every child route, as NavLink did. -->
        <RouterLink
          v-for="i in visible(g.items)"
          :key="i.to"
          v-slot="{ href, navigate, isActive, isExactActive }"
          :to="i.to"
          custom
        >
          <a
            :href="href"
            :class="[
              'group flex items-center gap-2.5 rounded-lg px-3 py-2 text-[13.5px] font-medium transition',
              (i.end ? isExactActive : isActive)
                ? 'bg-teal-tint text-teal-deep'
                : 'text-sub hover:text-ink hover:bg-ink/[.05]',
            ]"
            @click="
              (e) => {
                navigate(e);
                $emit('navigate');
              }
            "
          >
            <component :is="i.icon" :size="16.5" :stroke-width="2.1" />
            {{ i.label }}
          </a>
        </RouterLink>
      </div>
    </div>

    <div v-if="workspace" class="mt-auto card p-3 bg-paper/60">
      <p class="text-[11px] uppercase tracking-wider text-sub/80 font-semibold">Plan</p>
      <div class="mt-1 flex items-center justify-between">
        <Chip tone="warn" class="!text-[11.5px]">{{ workspace.plan_info?.label }}</Chip>
        <span class="num text-[12px] text-sub"> {{ workspace.sku_count }}/{{ workspace.sku_limit }} SKUs </span>
      </div>
      <div class="mt-2 h-1.5 rounded-full bg-ink/[.07] overflow-hidden">
        <div class="h-full bg-gold rounded-full" :style="{ width: skuPct(workspace) }" />
      </div>
    </div>
  </nav>
</template>
