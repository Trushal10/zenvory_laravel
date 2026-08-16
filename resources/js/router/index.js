import { createRouter, createWebHistory } from 'vue-router';

/* ---- shells (the wrappers React expressed as element={<Guard>…</Guard>}) ---- */
import MarketingShell from '../marketing/components/layout/MarketingShell.vue';
import AuthShell from '../components/AuthShell.vue';
import AdminShell from '../components/AdminShell.vue';
import SetupShell from '../components/SetupShell.vue';

/* ---- marketing (public) ---- */
import Home from '../marketing/pages/Home.vue';
import About from '../marketing/pages/About.vue';
import Contact from '../marketing/pages/Contact.vue';
import MarketingPricing from '../marketing/pages/Pricing.vue';
import Guides from '../marketing/pages/Guides.vue';
import NotFound from '../marketing/pages/NotFound.vue';

/* ---- auth ---- */
import AuthPage from '../pages/Auth.vue';

/* ---- product ---- */
import Dashboard from '../pages/Dashboard.vue';
import Orders from '../pages/Orders.vue';
import Returns from '../pages/Returns.vue';
import Claims from '../pages/Claims.vue';
import Inventory from '../pages/Inventory.vue';
import Jobworks from '../pages/Jobworks.vue';
import Pnl from '../pages/Pnl.vue';
import ImportCenter from '../pages/ImportCenter.vue';
import Reports from '../pages/Reports.vue';
import Alerts from '../pages/Alerts.vue';
import Team from '../pages/Team.vue';
import SettingsPage from '../pages/Settings.vue';
import SetupWizard from '../pages/SetupWizard.vue';
import Insights from '../pages/Insights.vue';
import AiManager from '../pages/AiManager.vue';
import Catalogs from '../pages/Catalogs.vue';
import Mapping from '../pages/Mapping.vue';
import Payments from '../pages/Payments.vue';
import Tasks from '../pages/Tasks.vue';

/* The label cropper pulls in pdfjs-dist, pdf-lib and jszip — together far larger
   than the rest of the app. Lazy so none of that weight reaches a visitor who
   never opens the tool. */
const ShippingLabelCropper = () => import('../marketing/pages/tools/ShippingLabelCropper.vue');

const routes = [
  /* ---------- marketing: public, owns the root ---------- */
  {
    path: '/',
    component: MarketingShell,
    children: [
      { path: '', component: Home },
      { path: 'about', component: About },
      { path: 'contact', component: Contact },
      { path: 'pricing', component: MarketingPricing },
      { path: 'guides', component: Guides },
      { path: 'tools/shipping-label-cropper', component: ShippingLabelCropper },
      // The 404 lives inside the marketing frame, exactly as it did in React.
      { path: ':pathMatch(.*)*', component: NotFound },
    ],
  },

  /* ---------- auth ----------
     AuthShell keeps a signed-in visitor out of these screens; signing in lands
     on /admin, because "/" now belongs to the marketing site. */
  {
    path: '/',
    component: AuthShell,
    children: [
      { path: 'login', component: AuthPage, props: { mode: 'login' } },
      { path: 'register', component: AuthPage, props: { mode: 'register' } },
      { path: 'forgot', component: AuthPage, props: { mode: 'forgot' } },
      { path: 'reset-password', component: AuthPage, props: { mode: 'reset' } },
      { path: 'accept-invite', component: AuthPage, props: { mode: 'invite' } },
    ],
  },

  /* ---------- business setup ----------
       Deliberately OUTSIDE the admin layout group: SetupWizard is a full-page
       screen with its own header and sign-out, so nesting it inside Layout would
       stack a sidebar the seller cannot use on top of it. SetupShell sends a
       finished workspace back to /admin, so this is only reachable while setup
       is outstanding. */
  {
    path: '/admin/setup',
    component: SetupShell,
    children: [{ path: '', component: SetupWizard }],
  },

  /* ---------- admin app: protected, and closed until business setup is done ---------- */
  {
    path: '/admin',
    component: AdminShell,
    children: [
      { path: '', component: Dashboard },
      { path: 'insights', component: Insights },
      { path: 'ai', component: AiManager },
      { path: 'catalogs', component: Catalogs },
      { path: 'mapping', component: Mapping },
      { path: 'orders', component: Orders },
      { path: 'returns', component: Returns },
      { path: 'claims', component: Claims },
      { path: 'tasks', component: Tasks },
      { path: 'inventory', component: Inventory },
      { path: 'jobworks', component: Jobworks },
      { path: 'payments', component: Payments },
      { path: 'pnl', component: Pnl },
      { path: 'import', component: ImportCenter },
      { path: 'reports', component: Reports },
      { path: 'alerts', component: Alerts },
      { path: 'team', component: Team },
      { path: 'settings', component: SettingsPage },
    ],
  },
];

export const router = createRouter({
  history: createWebHistory(),
  routes,

  /**
   * The <ScrollToTop> component React mounted at the app root, expressed as the
   * router option built for it. A hash keeps its anchor — /#how has to land on
   * that section, which is why every marketing <Section> carries scroll-mt-24 —
   * and every other navigation starts at the top.
   */
  scrollBehavior(to) {
    if (to.hash) return { el: to.hash };
    return { top: 0 };
  },
});

export default router;
