/*
 * Service worker Aplikasi Panitia Ujian.
 * - Hanya aset statis (assets/) yang disimpan di cache.
 * - Halaman PHP, data, dan berkas soal TIDAK pernah disimpan di perangkat;
 *   selalu diambil dari server. Bila koneksi putus, tampil halaman offline.
 * Naikkan VERSI bila isi berkas ini atau offline.html berubah.
 */
const VERSI = 'v1';
const CACHE = 'panitia-ujian-' + VERSI;
const OFFLINE = 'offline.html';
const PRECACHE = [OFFLINE, 'assets/icons/panitia-192.png', 'assets/icons/peserta-192.png', 'assets/icons/pengawas-192.png'];
const BASE = new URL('./', self.location).pathname;

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((c) => c.addAll(PRECACHE.map((u) => new Request(u, { cache: 'reload' })))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('panitia-ujian-') && k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

/** Cache-first untuk aset statis; versi lama (query ?v= berbeda) dibuang. */
async function asetStatis(req) {
  const cache = await caches.open(CACHE);
  const hit = await cache.match(req);
  if (hit) return hit;
  const res = await fetch(req);
  if (res.ok && res.type === 'basic') {
    const path = new URL(req.url).pathname;
    for (const k of await cache.keys()) {
      if (new URL(k.url).pathname === path && k.url !== req.url) await cache.delete(k);
    }
    await cache.put(req, res.clone());
  }
  return res;
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin || !url.pathname.startsWith(BASE)) return;
  const rel = url.pathname.slice(BASE.length);

  if (rel.startsWith('assets/')) {
    event.respondWith(asetStatis(req));
    return;
  }
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
  }
  // permintaan lain (PHP, unduhan soal, manifest) langsung ke jaringan
});
