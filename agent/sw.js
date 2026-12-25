// Galamaal.online - Delivery Agent Service Worker
const CACHE_NAME = 'galamaal-agent-v4';
const ASSETS_TO_CACHE = [
  '/agent/index.php',
  '/agent/report.php',
  '/admin/assets/admin.css',
  '/admin/assets/admin.js?v=3',
  '/assets/sounds/new_assignment.wav'
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME).then(cache => {
      return cache.addAll(ASSETS_TO_CACHE).catch(() => {});
    })
  );
  self.skipWaiting();
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys => {
      return Promise.all(
        keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k))
      );
    })
  );
  self.clients.claim();
});

self.addEventListener('fetch', event => {
  // Network-first strategy for dynamic agent orders & location endpoints
  if (event.request.method !== 'GET' || event.request.url.includes('/location_update.php') || event.request.url.includes('/availability_action.php') || event.request.url.includes('/order_counts.php')) {
    return;
  }
  
  event.respondWith(
    fetch(event.request).catch(() => {
      return caches.match(event.request);
    })
  );
});
