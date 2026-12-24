// 🛡️ FFT Pahara — service worker: shows the notifications the VPS sends (also when the app is closed) and keeps the app shell offline.
const CACHE = 'pahara-v1';
const SHELL = ['/pahara/', '/pahara/app.js?v=1', '/pahara/icon-192.png', '/pahara/badge.png', '/pahara/manifest.json'];

self.addEventListener('install', (e) => { e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).catch(() => {})); self.skipWaiting(); });
self.addEventListener('activate', (e) => { e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())); });

self.addEventListener('fetch', (e) => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || !u.pathname.startsWith('/pahara/')) return;   // the API is never cached
  e.respondWith(fetch(e.request).then((r) => { const c = r.clone(); caches.open(CACHE).then((x) => x.put(e.request, c)).catch(() => {}); return r; })
    .catch(() => caches.match(e.request).then((r) => r || caches.match('/pahara/'))));
});

self.addEventListener('push', (e) => {
  let d = {}; try { d = e.data ? e.data.json() : {}; } catch (_) { d = { title: 'FFT Pahara', body: e.data ? e.data.text() : '' }; }
  const urgent = d.lvl === 'bad' || d.lvl === 'down';
  e.waitUntil(self.registration.showNotification(d.title || 'FFT Pahara', {
    body: d.body || '', icon: '/pahara/icon-192.png', badge: '/pahara/badge.png', tag: d.tag || ('ph-' + (d.id || Date.now())),
    renotify: true, requireInteraction: urgent, vibrate: urgent ? [300, 120, 300, 120, 300] : [150], data: { url: '/pahara/' + (d.tab ? '#' + d.tab : '') },
  }));
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = (e.notification.data && e.notification.data.url) || '/pahara/';
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((ws) => {
    for (const w of ws) if (w.url.includes('/pahara/')) { w.focus(); w.postMessage('refresh'); return; }
    return self.clients.openWindow(url);
  }));
});
