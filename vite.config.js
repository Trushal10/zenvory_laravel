import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

/**
 * Tailwind is wired through PostCSS (postcss.config.js), not @tailwindcss/vite.
 * That is deliberate: this project reuses the React build's tailwind.config.js
 * verbatim — the CSS-variable colours with `<alpha-value>`, the marketing
 * display scale, the shadow and radius extensions — and that is a Tailwind v3
 * JS config. Running it through the v4 Vite plugin would mean rewriting the
 * theme in CSS and re-deriving every generated class, which is exactly the kind
 * of drift a like-for-like port must not introduce.
 */
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/styles.css', 'resources/js/app.js'],
            refresh: true,
        }),
        vue(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
