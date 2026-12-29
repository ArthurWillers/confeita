const CACHE_NAME = '{{ $cacheName }}';
const SHELL_ASSETS = [
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(SHELL_ASSETS))
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)))
        )
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') {
        return;
    }

    const url = new URL(event.request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    if (event.request.mode === 'navigate') {
        event.respondWith(
            fetch(event.request).catch(() =>
                new Response(
                    '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>Sem internet — Confeita</title><body style="font-family:system-ui,sans-serif;background:#FAF7F8;color:#22161B;padding:max(32px,env(safe-area-inset-top)) 20px 32px;text-align:center"><h1>Sem internet agora</h1><p style="color:#5C4952">Confira sua conexão e tente abrir o Confeita de novo.</p><button onclick="location.reload()" style="margin-top:16px;min-height:48px;padding:12px 24px;font-size:16px;font-weight:600;border-radius:12px;border:0;background:#9F2D45;color:#fff">Tentar de novo</button></body></html>',
                    { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
                )
            )
        );
        return;
    }

    if (url.pathname === '/manifest.webmanifest') {
        event.respondWith(
            fetch(event.request)
                .then((response) => {
                    if (response.ok) {
                        const copy = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(event.request, copy));
                    }
                    return response;
                })
                .catch(() => caches.match(event.request))
        );
        return;
    }

    if (SHELL_ASSETS.includes(url.pathname) || url.pathname.startsWith('/build/')) {
        event.respondWith(
            caches.match(event.request).then((cached) =>
                cached || fetch(event.request).then((response) => {
                    if (response.ok) {
                        const copy = response.clone();
                        caches.open(CACHE_NAME).then((cache) => cache.put(event.request, copy));
                    }
                    return response;
                })
            )
        );
    }
});
