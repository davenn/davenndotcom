const CACHE = 'davenn-v197';
const SHELL = [
  '/index.html',
  '/tracktimer.html',
  '/meetingtimer.html',
  '/toolshare.html',
  '/facebreaker.html',
  '/pomodoro.html',
  '/pomodoro-cast.html',
  '/reactiontest.html',
  '/crumple.html',
  '/videopoker.html',
  '/travelbuddy.html',
  '/dailytasks.html',
  '/diyprojects.html',
  '/signspotter.html',
  '/signbuddy.html',
  '/workapprover.html',
  '/wifichat.html',
  '/cribbage.html',
  '/buddybrawl.html',
  '/bowlbuddy.html',
  '/sheepshead.html',
  '/settlers.html',
  '/solitaire.html',
  '/sheepshead-cast.html',
  '/cribbage-cast.html',
  '/glucose.html',
  '/bgcast.html',
  '/nflpool.html',
  '/wildcatsxc.html',
  '/movielist.html',
  '/finance.html',
  '/gifts.html',
  '/secretsanta.html',
  '/buildbuddy.html',
  '/merrychristmaserik.html',
  '/notify.html',
  // Real file paths only. addAll() rejects as a whole if any single entry
  // fails, which would leave every app above uncached — so never list a
  // directory URL like '/docs/' here and rely on the server's index rule.
  '/docs/index.html',
  '/docs/architecture.html',
  '/docs/api.html',
  '/docs/glucose-api.html',
];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)));
  self.skipWaiting();
});

self.addEventListener('activate', e => {
  e.waitUntil(
    caches.keys().then(keys =>
      Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', e => {
  if (e.request.url.includes('/api.php')) return;

  // Network-first for HTML — always get fresh code, fall back to cache if offline
  // A page in a frame counts too: that is how the TV shows Buddy Brawl, Ski Patrol
  // and Cribbage, and from the cache it would play the version before the last deploy.
  if (e.request.destination === 'document' || e.request.destination === 'iframe') {
    e.respondWith(
      // no-cache: ask the server every time. It sends no Cache-Control, so browsers
      // would otherwise reuse an old copy for a while after a deploy.
      fetch(e.request, { cache: 'no-cache' })
        .then(res => {
          const clone = res.clone();
          caches.open(CACHE).then(c => c.put(e.request, clone));
          return res;
        })
        .catch(() => caches.match(e.request))
    );
    return;
  }

  // Cache-first for everything else (fonts, icons, etc.)
  e.respondWith(
    caches.match(e.request).then(cached => cached || fetch(e.request).then(res => {
      if (res && res.status === 200 && e.request.method === 'GET') {
        const clone = res.clone();
        caches.open(CACHE).then(c => c.put(e.request, clone));
      }
      return res;
    }))
  );
});

// Push notifications (Cribbage's and Sheepshead's turn notifications and
// Secret Santa's notices and messages, sent by api.php). The payload is { title, body,
// tag, url, icon }; icon defaults to Cribbage's. Nothing is shown while the page it
// belongs to is open on screen: the player can already see it's their turn.
self.addEventListener('push', e => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (err) {}
  const url = new URL(d.url || '/', self.location.origin);
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    if (wins.some(c => c.visibilityState === 'visible' && new URL(c.url).pathname === url.pathname)) return;
    await self.registration.showNotification(d.title || 'davenn.com', {
      body: d.body || '',
      tag: d.tag || undefined,
      renotify: !!d.tag,
      icon: d.icon || '/icons/cribbage-192.png',
      badge: '/icons/cribbage-badge.png',
      data: { url: url.href },
    });
  })());
});

// Tapping a notification brings the app's window forward if it's open,
// otherwise opens the page it points at.
self.addEventListener('notificationclick', e => {
  e.notification.close();
  const url = new URL((e.notification.data && e.notification.data.url) || '/', self.location.origin);
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    const win = wins.find(c => new URL(c.url).pathname === url.pathname);
    if (win) { await win.focus(); if ('navigate' in win) return win.navigate(url.href).catch(() => {}); return; }
    return self.clients.openWindow(url.href);
  })());
});
