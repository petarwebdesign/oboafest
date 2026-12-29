/* Oboa Fest service worker — offline app shell. Bump VERSION on each deploy. */
const VERSION = "oboafest-v206";
const SHELL = ["./", "./index.html", "./manifest.webmanifest", "./icons/icon.svg", "./img/logo-round-256.webp?v=3", "./icons/icon-192.png", "./icons/icon-512.png", "./img/hero.avif", "./img/story.avif", "./img/path-masterclass.avif", "./img/path-concerts.avif", "./img/path-workshops.avif", "./img/posters/2026.jpg", "./fonts/dm-sans-latin.woff2", "./fonts/dm-sans-latin-ext.woff2"];

self.addEventListener("install", e => {
  e.waitUntil(caches.open(VERSION).then(c => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener("activate", e => {
  e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== VERSION).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener("fetch", e => {
  const req = e.request;
  if (req.method !== "GET") return;
  const url = new URL(req.url);

  // Pages: network first so content updates show, cache as fallback offline.
  if (req.mode === "navigate") {
    e.respondWith(fetch(req).then(r => { const copy = r.clone(); caches.open(VERSION).then(c => c.put("./index.html", copy)); return r; })
      .catch(() => caches.match("./index.html")));
    return;
  }

  // Same-origin assets and Google Fonts: cache first, then network.
  if (url.origin === location.origin || /fonts\.(googleapis|gstatic)\.com$/.test(url.hostname)) {
    e.respondWith(caches.match(req).then(hit => hit || fetch(req).then(r => {
      if (r.ok || r.type === "opaque") { const copy = r.clone(); caches.open(VERSION).then(c => c.put(req, copy)); }
      return r;
    })));
  }
});
