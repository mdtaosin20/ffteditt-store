/* Star Cup service worker — cache the game files so it works offline. */
var CACHE = 'starcup-v1';
var FILES = [
  '/starcup/',
  '/starcup/index.html',
  '/starcup/starcup.css',
  '/starcup/starcup.js',
  '/starcup/manifest.json',
  '/starcup/icon.svg'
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
