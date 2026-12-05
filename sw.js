// Service worker : met en cache les fichiers statiques, pages toujours à jour depuis le réseau.
const CACHE = 'enveloppes-v4';
const STATIC = ['assets/app.css', 'assets/app.js', 'assets/icons/icon-192.png', 'assets/icons/icon.svg', 'manifest.webmanifest', '?p=hors-ligne'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(STATIC)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET' || new URL(req.url).origin !== location.origin) return;
  const url = new URL(req.url);
  if (url.searchParams.get('p') === 'etat') return; // état en direct : jamais en cache
  if (url.pathname.includes('/assets/')) {
    // L'adresse contient ?v=<date du fichier> : une nouvelle version a une nouvelle adresse et vient du réseau.
    e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
      if (res.ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)); }
      return res;
    }).catch(() => caches.match(req, { ignoreSearch: true }))));
    return;
  }
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match('?p=hors-ligne')));
  }
});
