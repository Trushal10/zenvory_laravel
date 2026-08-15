import { ref, watchEffect } from 'vue';

/**
 * Light/dark for the product app. Port of the React `useTheme` hook.
 *
 * The flag is module-level, not per-component: the topbar toggle and anything
 * else reading it must agree, and React's hook only worked because a single
 * component owned it. The class goes on <html>, which is what
 * `darkMode: 'class'` in tailwind.config.js keys off.
 *
 * The marketing pages are unaffected — `.marketing-scope` in styles.css pins
 * every themed variable to its light value for that subtree.
 */
const dark = ref(localStorage.getItem('zv_theme') === 'dark');

watchEffect(() => {
  document.documentElement.classList.toggle('dark', dark.value);
  localStorage.setItem('zv_theme', dark.value ? 'dark' : 'light');
});

export function useTheme() {
  return {
    dark,
    toggle: () => {
      dark.value = !dark.value;
    },
  };
}
