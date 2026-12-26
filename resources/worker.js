/* Keeps the app itself on the device, so it opens without internet, and shows notifications. Data is never kept here. */
const NAME = 'academy-__VERSION__', FILES = "__FILES__", ROOT = '__ROOT__'
self.addEventListener('install', (e) => e.waitUntil(caches.open(NAME).then((c) => c.addAll([ROOT, ...FILES])).then(() => self.skipWaiting())))
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((all) => Promise.all(all.filter((k) => k.startsWith('academy-') && k !== NAME && k !== 'academy-fonts').map((k) => caches.delete(k)))).then(() => self.clients.claim())))
self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url)
  if (e.request.method !== 'GET' || !e.request.url.startsWith(ROOT)) return
  const path = '/' + e.request.url.slice(ROOT.length)
  if (/^\/(api|site|login|sso|iclock|media|brand|mark|manifest|sw\.js|up)/.test(path)) return
  // Letters that were chosen once stay; they never change under the same name.
  if (path.startsWith('/fonts/')) return e.respondWith(caches.open('academy-fonts').then(async (c) => (await c.match(e.request)) || fetch(e.request).then((r) => { r.ok && c.put(e.request, r.clone()); return r })))
  if (path.startsWith('/build/')) return e.respondWith(caches.match(e.request).then((r) => r || fetch(e.request)))
  if (e.request.mode === 'navigate') e.respondWith(fetch(e.request).catch(async () => (await caches.match(ROOT)) || Response.error()))
})
self.addEventListener('push', (e) => {
  let d = {}
  try { d = e.data.json() } catch { /* an empty call */ }
  e.waitUntil(self.registration.showNotification(d.title || '', { body: d.body || '', tag: 'n' + (d.id || ''), data: { link: d.link || '/' } }))
})
self.addEventListener('notificationclick', (e) => {
  e.notification.close()
  const to = ROOT.replace(/\/$/, '') + (e.notification.data.link || '/')
  e.waitUntil(self.clients.matchAll({ type: 'window' }).then((all) => { const one = all.find((c) => c.url.startsWith(ROOT)); return one ? one.focus().then((c) => c.navigate(to)) : self.clients.openWindow(to) }))
})
