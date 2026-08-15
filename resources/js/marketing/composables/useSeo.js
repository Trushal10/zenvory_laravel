import { onBeforeUnmount, watchEffect } from 'vue';

/**
 * Document head for the marketing pages — no dependency, no provider.
 * Port of the React <Seo> component.
 *
 * Sets the title, upserts the meta description, the canonical link and the three
 * Open Graph tags, and injects optional JSON-LD. The JSON-LD script is the only
 * node this owns outright, so it is the only one removed on unmount: title,
 * description and canonical are always overwritten by the next page.
 *
 * Every document access is guarded — nothing here assumes a browser.
 */
const ORIGIN = 'https://zenvory.in';
const JSONLD_MARK = 'data-zv-jsonld';

function absolute(path) {
  if (!path) return ORIGIN;
  if (/^https?:\/\//.test(path)) return path;

  return `${ORIGIN}${path.startsWith('/') ? path : `/${path}`}`;
}

function upsertMeta(attr, key, content) {
  if (!content) return;

  const head = document.head;
  let node = head.querySelector(`meta[${attr}="${key}"]`);

  if (!node) {
    node = document.createElement('meta');
    node.setAttribute(attr, key);
    head.appendChild(node);
  }

  node.setAttribute('content', content);
}

function upsertCanonical(href) {
  const head = document.head;
  let node = head.querySelector('link[rel="canonical"]');

  if (!node) {
    node = document.createElement('link');
    node.setAttribute('rel', 'canonical');
    head.appendChild(node);
  }

  node.setAttribute('href', href);
}

export function useSeo({ title, description, path = '/', jsonLd = null }) {
  let script = null;

  watchEffect(() => {
    if (typeof document === 'undefined') return;

    const url = absolute(path);

    if (title) document.title = title;

    upsertMeta('name', 'description', description);
    upsertCanonical(url);
    upsertMeta('property', 'og:type', 'website');
    upsertMeta('property', 'og:site_name', 'Zenvory');
    upsertMeta('property', 'og:title', title);
    upsertMeta('property', 'og:description', description);
    upsertMeta('property', 'og:url', url);

    if (jsonLd && !script) {
      script = document.createElement('script');
      script.type = 'application/ld+json';
      script.setAttribute(JSONLD_MARK, '');
      script.textContent = JSON.stringify(jsonLd);
      document.head.appendChild(script);
    }
  });

  onBeforeUnmount(() => {
    if (script?.parentNode) script.parentNode.removeChild(script);
    script = null;
  });
}

export default useSeo;
