import { createApp } from 'vue';
import App from './App.vue';
import router from './router';

/**
 * Boot. The React entry mounted <BrowserRouter><AuthProvider><ToastProvider>
 * around <App/>; here the router is a plugin and the two "providers" are
 * module-scope stores (stores/auth.js, stores/toast.js) that need no wrapper
 * component at all — App.vue only has to render the toast host.
 *
 * React.StrictMode's double-invoke has no Vue equivalent and nothing here
 * depended on it.
 */
createApp(App).use(router).mount('#root');
