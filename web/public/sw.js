const CACHE = 'earn-geoportal-v12';
const OFFLINE_ASSETS = [
  '/survey.css',
  '/survey.js',
  '/field-points.js',
  '/planner.js',
  '/grid.js',
  '/manifest.webmanifest',
  '/map-data/uganda-overview.geojson',
  '/map-data/north/districts.json'
];

self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(OFFLINE_ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', event => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key.startsWith('earn-geoportal-') && key !== CACHE).map(key => caches.delete(key))).then(() => self.clients.claim())));
});

self.addEventListener('fetch', event => {
  const url = new URL(event.request.url);
  if (event.request.method === 'GET' && url.origin === self.location.origin &&
      (url.pathname === '/offline-map' || url.pathname === '/grid.js' || url.pathname === '/atlas.js' || url.pathname === '/globe.js' || url.pathname.startsWith('/vendor/cesium/') || url.pathname.startsWith('/maplibre/') || url.pathname.startsWith('/map-data/north/'))) {
    event.respondWith(fetch(event.request).catch(async () => (await caches.match(event.request,{ignoreSearch:true})) || Response.error()));
    return;
  }
  if (event.request.method !== 'GET' || url.origin !== self.location.origin || !OFFLINE_ASSETS.includes(url.pathname)) return;
  event.respondWith(
    fetch(event.request).then(response => {
      if (response.ok) {
        const copy = response.clone();
        caches.open(CACHE).then(cache => cache.put(event.request, copy));
      }
      return response;
    }).catch(() => caches.match(event.request).then(cached => cached || Response.error()))
  );
});
