/* Roblox Kick service worker — cache the game files so it works offline. */
var CACHE = 'robloxkick-v1';
var FILES = [
  '/robloxkick/',
  '/robloxkick/index.html',
  '/robloxkick/robloxkick.css',
  '/robloxkick/robloxkick.js',
  '/robloxkick/manifest.json',
  '/robloxkick/icon.svg'
];
self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(FILES); }));
});
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }));
});
self.addEventListener('fetch', function (e) {
  e.respondWith(caches.match(e.request).then(function (r) { return r || fetch(e.request); }));
});
