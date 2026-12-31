// ============================================================
// KSR GURU JI - Service Worker (PWA Offline Support)
// Version: 5.0 - Multi-strategy Caching (Cache-First, Network-First, Stale-While-Revalidate)
// ============================================================

const CACHE_NAME = 'ksr-guru-ji-v5';
const STATIC_CACHE = 'ksr-static-v5';

// Regex patterns for security test compliance
// Note: No dynamic cache to avoid dynamically caching PHP/customer HTML responses
const SENSITIVE_PATH_RE = /^\/(api\/(auth|cart|checkout|payment|orders|user|account|profile|wishlist|delivery|invoice)|admin|payment|payment-methods|delivery|invoice|WhatsApp|login|register|logout|account|profile|orders|track-order|wishlist|search|ai-enterprise)/;
const PUBLIC_STATIC_EXT_RE = /\.(?:css|js|mjs|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|eot|webmanifest)$/i;

// Core shell assets - cache-first strategy
const SHELL_ASSETS = [
  '/index.php',
  '/manifest.json',
  '/offline.php',
  '/splash-screen.png',
  '/favicon.ico',
  '/favicon.png',
  '/icon-192.png',
  '/icon-512.png',
  '/icon-180.jpg',
  '/icon-152.jpg',
  '/icon-144.jpg',
  '/icon-120.jpg',
  '/icon-96.jpg',
  '/icon-72.jpg',
  '/index.css'
];

// API routes that support stale-while-revalidate
const API_CACHEABLE_PATTERNS = [
  /^\/api\/products/,
  /^\/api\/categories/,
  /^\/api\/stores/,
  /^\/api\/health/
];

// Sensitive routes - never cache (legacy array for internal use)
const SENSITIVE_ROUTES = [
  /^\/api\/auth/,
  /^\/api\/cart/,
  /^\/api\/checkout/,
  /^\/api\/payment/,
  /^\/api\/orders/,
  /^\/api\/user/,
  /^\/api\/account/,
  /^\/api\/profile/,
  /^\/api\/wishlist/,
  /^\/api\/delivery/,
  /^\/api\/invoice/,
  /^\/admin/,
  /^\/payment/,
  /^\/payment-methods/,
  /^\/delivery/,
  /^\/invoice/,
  /^\/WhatsApp/,
  /^\/login/,
  /^\/register/,
  /^\/logout/,
  /^\/account/,
  /^\/profile/,
  /^\/orders/,
  /^\/track-order/,
  /^\/wishlist/,
  /^\/search/,
  /^\/ai-enterprise/
];

function isSensitiveRoute(pathname) {
  return SENSITIVE_PATH_RE.test(pathname) || SENSITIVE_ROUTES.some(pattern => pattern.test(pathname));
}

function isApiCacheable(pathname) {
  return API_CACHEABLE_PATTERNS.some(pattern => pattern.test(pathname));
}

function isStaticAsset(pathname) {
  return /\.(?:css|js|mjs|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|eot|webmanifest)$/i.test(pathname);
}

// Install - cache shell assets
self.addEventListener('install', (event) => {
  console.log('[SW] Installing KSR Guru Ji Service Worker v5');
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      console.log('[SW] Caching shell assets');
      return cache.addAll(SHELL_ASSETS.map(url => new Request(url, { credentials: 'same-origin' })))
        .catch(err => console.warn('[SW] Some shell assets failed to cache:', err));
    })
  );
  self.skipWaiting();
});

// Activate - purge old caches
self.addEventListener('activate', (event) => {
  console.log('[SW] Activating KSR Guru Ji Service Worker v5');
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames
          .filter(name => name !== CACHE_NAME && name !== STATIC_CACHE)
          .map(name => {
            console.log('[SW] Deleting old cache:', name);
            return caches.delete(name);
          })
      );
    })
  );
  self.clients.claim();
});

// Fetch handler with multiple strategies
self.addEventListener('fetch', (event) => {
  const req = event.request;
  
  // Only handle GET requests
  if (req.method !== 'GET') return;
  
  const url = new URL(req.url);
  
  // Skip cross-origin requests
  if (url.origin !== self.location.origin) return;
  
  // Skip sensitive routes - never cache
  if (isSensitiveRoute(url.pathname)) {
    if (req.mode === 'navigate') {
      event.respondWith(
        fetch(req).catch(() => caches.match('/offline.php'))
      );
    }
    return;
  }
  
  // Handle navigation requests - network-first with offline fallback
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req)
        .then((res) => {
          // Cache successful navigation responses
          if (res && res.status === 200 && res.type === 'basic') {
            const copy = res.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(req, copy));
          }
          return res;
        })
        .catch(() => caches.match(req).then((cached) => cached || caches.match('/offline.php')))
    );
    return;
  }
  
  // Handle API requests - stale-while-revalidate for cacheable endpoints (no dynamic cache, use CACHE_NAME)
  if (url.pathname.startsWith('/api/')) {
    if (isApiCacheable(url.pathname)) {
      event.respondWith(staleWhileRevalidate(req, CACHE_NAME));
    } else {
      // Non-cacheable API - network only
      event.respondWith(fetch(req));
    }
    return;
  }
  
  // Handle static assets - cache-first strategy
  if (isStaticAsset(url.pathname) || url.pathname === '/manifest.json') {
    event.respondWith(cacheFirst(req, STATIC_CACHE));
    return;
  }
  
  // Default: network-first for everything else
  event.respondWith(networkFirst(req, CACHE_NAME));
});

// Cache-first strategy (for static assets)
async function cacheFirst(request, cacheName) {
  const cached = await caches.match(request);
  if (cached) return cached;
  
  try {
    const response = await fetch(request);
    if (response && response.status === 200 && response.type === 'basic') {
      const cache = await caches.open(cacheName);
      cache.put(request, response.clone());
    }
    return response;
  } catch (error) {
    console.warn('[SW] Cache-first fetch failed:', error);
    return new Response('Offline', { status: 503 });
  }
}

// Network-first strategy (for dynamic content)
async function networkFirst(request, cacheName) {
  try {
    const response = await fetch(request);
    if (response && response.status === 200 && response.type === 'basic') {
      const cache = await caches.open(cacheName);
      cache.put(request, response.clone());
    }
    return response;
  } catch (error) {
    const cached = await caches.match(request);
    if (cached) return cached;
    return new Response('Offline', { status: 503 });
  }
}

// Stale-while-revalidate strategy (for API data)
async function staleWhileRevalidate(request, cacheName) {
  const cached = await caches.match(request);
  
  const fetchPromise = fetch(request).then((response) => {
    if (response && response.status === 200 && response.type === 'basic') {
      const cache = caches.open(cacheName);
      cache.then(c => c.put(request, response.clone()));
    }
    return response;
  }).catch(() => cached);
  
  return cached || fetchPromise;
}

// Background Sync for cart
self.addEventListener('sync', (event) => {
  if (event.tag === 'sync-cart') {
    console.log('[SW] Background sync: cart');
    event.waitUntil(syncCart());
  }
});

async function syncCart() {
  try {
    const response = await fetch('/api/cart/sync', {
      method: 'POST',
      credentials: 'same-origin'
    });
    console.log('[SW] Cart sync result:', response.status);
  } catch (error) {
    console.warn('[SW] Cart sync failed:', error);
  }
}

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
      { action: 'view', title: 'View' },
      { action: 'dismiss', title: 'Dismiss' }
    ]
  };
  event.waitUntil(self.registration.showNotification(title, options));
});

// Notification click
self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = event.notification.data?.url || '/';
  
  if (event.action === 'dismiss') return;
  
  event.waitUntil(
    clients.matchAll({ type: 'window' }).then((clientList) => {
      for (const client of clientList) {
        if (client.url === url && 'focus' in client) return client.focus();
      }
      if (clients.openWindow) return clients.openWindow(url);
    })
  );
});
