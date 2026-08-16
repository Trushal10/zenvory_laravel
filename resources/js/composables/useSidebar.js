import { ref, watchEffect } from 'vue';

/**
 * Collapsed / expanded state for the desktop sidebar.
 *
 * Module-level for the same reason `useTheme` is: the topbar button toggles it,
 * the sidebar reads it and <SideNav> changes shape from it, and three components
 * holding their own copy would immediately disagree.
 *
 * Persisted, because this is a workspace preference rather than a per-visit
 * one. A seller working on a 13-inch laptop collapses the rail once to get the
 * width back for the orders table, and expects it to still be collapsed
 * tomorrow — exactly the way the theme choice sticks.
 *
 * Deliberately affects DESKTOP ONLY. The sidebar below `lg` is a sheet that
 * opens over the page and closes on navigation, which is a different control
 * with a different job; collapsing has no meaning there and `Layout` scopes the
 * whole thing behind `lg:` for that reason.
 */
const collapsed = ref(localStorage.getItem('zv_sidebar') === 'collapsed');

watchEffect(() => {
  localStorage.setItem('zv_sidebar', collapsed.value ? 'collapsed' : 'expanded');
});

export function useSidebar() {
  return {
    collapsed,
    toggle: () => {
      collapsed.value = !collapsed.value;
    },
  };
}

export default useSidebar;
