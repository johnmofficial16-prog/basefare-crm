/* Cab app for the vendor and the staff: opens with no internet, and shows alerts.
   Names, numbers and days are never kept here: only the empty page and its files. */
'use strict';
const CACHE = 'ride-1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(
  caches.keys().then((all) => Promise.all(all.filter((k) => k.startsWith('ride-') && k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())
));

const save = (key, res) => {
  if (res && (res.ok || res.type === 'opaque')) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(key, copy)).catch(() => {}); }
  return res;
};

self.addEventListener('fetch', (e) => {
  const req = e.request, url = new URL(req.url), own = url.origin === self.location.origin;
  if (req.method !== 'GET') return;
  if (own && /^\/ride\/(api|file|upload)/.test(url.pathname)) return;   // always live
  if (req.mode === 'navigate' && own && /^\/ride(\/|$)/.test(url.pathname)) {
    // Every address of the app is the same page, so one kept copy serves them all
    e.respondWith(fetch(req).then((r) => (r.ok ? save('/ride', r) : caches.match('/ride').then((k) => k || r)), () => caches.match('/ride').then((k) => k || Response.error())));
    return;
  }
  if ((own && url.pathname.startsWith('/assets/ride/')) || url.hostname === 'fonts.gstatic.com') {
    e.respondWith(caches.match(req).then((k) => k || fetch(req).then((r) => save(req, r))));   // the address changes when the file does
    return;
  }
  if (url.hostname === 'fonts.googleapis.com') {
    e.respondWith(caches.match(req).then((k) => { const live = fetch(req).then((r) => save(req, r)); if (k) { live.catch(() => {}); return k; } return live; }));
  }
});

// The app sends the list of its own files once it runs
self.addEventListener('message', (e) => {
  if (!Array.isArray(e.data)) return;
  e.waitUntil(caches.open(CACHE).then((c) => Promise.all(e.data.filter((u) => typeof u === 'string').map((u) => c.match(u).then((k) => (k && u !== '/ride' ? null : fetch(u).then((r) => (r.ok || r.type === 'opaque' ? c.put(u, r) : null)))).catch(() => {})))));
});

// The alert itself is empty: the words are fetched here, so nothing passes through Google or Apple
self.addEventListener('push', (e) => e.waitUntil(
  fetch('/ride/api/notices', { headers: { 'X-Ride': '1' }, credentials: 'same-origin' }).then((r) => r.json()).then((j) => (j.ok && j.notices.length ? j.notices : null)).catch(() => null).then((list) => {
    const n = list ? list[0] : { id: 0, title: 'Cab', body: 'Open the app to see the news.' };
    return self.registration.showNotification(n.title, { body: n.body, icon: '/assets/ride/icon-192.png', tag: 'ride-' + n.id, vibrate: [200, 100, 200] })
      .then(() => self.clients.matchAll({ type: 'window' })).then((open) => open.forEach((c) => c.postMessage('news')));
  })
));
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((open) => {
    const here = open.find((c) => /^\/ride(\/|$)/.test(new URL(c.url).pathname));
    return here ? here.focus() : self.clients.openWindow('/ride');
  }));
});
