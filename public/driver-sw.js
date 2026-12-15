/* Cab driver app: opens with no internet, and shows reminders.
   Only pages under /driver/ use it. The days themselves are never kept here. */
'use strict';
const CACHE = 'cab-app-1';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(
  caches.keys().then((all) => Promise.all(all.filter((k) => k.startsWith('cab-app-') && k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())
));

const save = (req, res) => {
  if (res && (res.ok || res.type === 'opaque')) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(req, copy)).catch(() => {}); }
  return res;
};

self.addEventListener('fetch', (e) => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET') return;
  const own = url.origin === self.location.origin;
  if (own && /^\/driver\/[^/]+\/(data|save)$/.test(url.pathname)) return;   // always live

  if (req.mode === 'navigate' && own && url.pathname.startsWith('/driver/')) {
    // The page: fresh when there is internet, otherwise the one kept from last time
    e.respondWith(new Promise((resolve) => {
      let done = false;
      const give = (r) => { if (!done && r) { done = true; resolve(r); } };
      const kept = () => caches.match(req, { ignoreSearch: true });
      const slow = setTimeout(() => kept().then(give), 4000);
      fetch(req).then((r) => { clearTimeout(slow); if (r.ok || r.status === 404) { save(req, r); give(r); } else kept().then((k) => give(k || r)); },   // a firewall or server error page: show the kept app instead
        () => { clearTimeout(slow); kept().then((k) => give(k || Response.error())); });
    }));
    return;
  }
  if ((own && url.pathname.startsWith('/assets/driver/')) || url.hostname === 'fonts.gstatic.com') {
    e.respondWith(caches.match(req).then((k) => k || fetch(req).then((r) => save(req, r))));   // the address changes when the file does
    return;
  }
  if (url.hostname === 'fonts.googleapis.com') {
    e.respondWith(caches.match(req).then((k) => { const live = fetch(req).then((r) => save(req, r)); if (k) { live.catch(() => {}); return k; } return live; }));
  }
});

const words = () => caches.match('/driver-words').then((r) => (r ? r.json() : null)).catch(() => null);
self.addEventListener('push', (e) => e.waitUntil(words().then((w) => self.registration.showNotification(w ? w.title : 'ਕੈਬ / कैब', {
  body: w ? w.body : 'ਪਿਕ ਜਾਂ ਡਰਾਪ ਭਰਨਾ ਬਾਕੀ ਹੈ। / पिक या ड्रॉप भरना बाकी है।', icon: '/assets/driver/icon-192.png', tag: 'cab', renotify: true, vibrate: [200, 100, 200]
}))));
self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  e.waitUntil(Promise.all([words(), self.clients.matchAll({ type: 'window', includeUncontrolled: true })]).then(([w, open]) => {
    const here = open.find((c) => new URL(c.url).pathname.startsWith('/driver/'));
    return here ? here.focus() : (w ? self.clients.openWindow(w.url) : null);
  }));
});
