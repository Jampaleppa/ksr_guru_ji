// ============================================================
// KSR GURU JI - Service Worker (PWA Offline Support)
// Version: 4.0 - Strict Public Static Asset Caching Only
// ============================================================

const CACHE_NAME = 'ksr-guru-ji-v4';
const STATIC_CACHE = 'ksr-static-v4';

// Cache public static assets ONLY — never cache account, checkout, cart, payment, order, or tracking routes
const STATIC_FILES = [
  '/index.css',
  '/manifest.json',
  '/favicon.ico',
  '/favicon.png',
  '/icon-192.png',
  '/icon-512.png',
  '/offline.php'
];

const PUBLIC_STATIC_EXT_RE = /\.(?:css|js|mjs|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|eot|webmanifest)$/i;
const SENSITIVE_PATH_RE = /^\/(?:admin|api|payment|payment-methods|delivery|invoice|WhatsApp|cart|checkout|login|register|logout|account|profile|orders|track-order|wishlist|search|ai-enterprise)(?:[\/.]|$)/i;

function isSensitiveOrDynamicRequest(url) {
  const path = url.pathname;
  return (
    SENSITIVE_PATH_RE.test(path) ||
    path.endsWith('.php') ||
    path === '/' ||
    path.toLowerCase().includes('ajax') ||
    path.toLowerCase().includes('razorpay')
  );
}

// Install - cache public static assets
self.addEventListener('install', (event) => {
  console.log('[SW] Installing KSR Guru Ji Service Worker v4');
  event.waitUntil(
    caches.open(STATIC_CACHE).then((cache) => {
      console.log('[SW] Caching public static files');
      return cache.addAll(STATIC_FILES.map(url => new Request(url, { credentials: 'same-origin' })))
        .catch(err => console.warn('[SW] Some static files failed to cache:', err));
    })
  );
  self.skipWaiting();
});

// Activate - purge all legacy and dynamic caches
self.addEventListener('activate', (event) => {
  console.log('[SW] Activating KSR Guru Ji Service Worker v4');
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames
          .filter(name => name !== STATIC_CACHE)
          .map(name => {
            console.log('[SW] Deleting old/dynamic cache:', name);
            return caches.delete(name);
          })
      );
    })
  );
  self.clients.claim();
});

// Fetch - public static assets only; bypass & never cache dynamic/authenticated/customer routes
self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);

  if (event.request.method !== 'GET' || url.origin !== self.location.origin) {
    return;
  }

  // Never store any PHP, navigation, account, checkout, cart, payment, order, or tracking response in SW cache
  if (isSensitiveOrDynamicRequest(url) || event.request.mode === 'navigate') {
    if (
      event.request.mode === 'navigate' &&
      !url.pathname.startsWith('/admin') &&
      !url.pathname.startsWith('/api')
    ) {
      event.respondWith(
        fetch(event.request).catch(() => caches.match('/offline.php'))
      );
    }
    return;
  }

  // Allowlist: only cache explicit public static asset files without auth cookies or private/no-store headers
  if (!PUBLIC_STATIC_EXT_RE.test(url.pathname) && url.pathname !== '/manifest.json') {
    return;
  }

  event.respondWith(
    caches.match(event.request).then((cached) => {
      if (cached) return cached;
      return fetch(event.request).then((response) => {
        const cacheControl = response ? (response.headers.get('Cache-Control') || '') : '';
        if (
          response &&
          response.status === 200 &&
          response.type === 'basic' &&
          !response.headers.has('Set-Cookie') &&
          !/\b(no-store|private)\b/i.test(cacheControl)
        ) {
          const cloned = response.clone();
          caches.open(STATIC_CACHE).then(cache => cache.put(event.request, cloned));
        }
        return response;
      });
    })
  );
});

// Background Sync for cart
self.addEventListener('sync', (event) => {
  if (event.tag === 'sync-cart') {
    console.log('[SW] Background sync: cart');
  }
});

// Push notifications
self.addEventListener('push', (event) => {
  const data = event.data ? event.data.json() : {};
  const title = data.title || 'KSR Guru Ji';
  const options = {
    body: data.body || 'You have a new notification from KSR Guru Ji!',
    icon: '/icon-192.png',
    badge: '/icon-72.jpg',
    vibrate: [200, 100, 200],
    tag: data.tag || 'ksr-notification',
    data: { url: data.url || '/' },
    actions: [
      { action: 'view', title: 'View', icon: '/icon-72.jpg' },
      { action: 'dismiss', title: 'Dismiss' }
    ]
  };
  event.waitUntil(self.registration.showNotification(title, options));
});

// Notification click
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = event.notification.data?.url || '/';
  event.waitUntil(
    clients.matchAll({ type: 'window' }).then((clientList) => {
      for (const client of clientList) {
        if (client.url === url && 'focus' in client) return client.focus();
      }
      if (clients.openWindow) return clients.openWindow(url);
    })
  );
});
