const CACHE_NAME = 'il-paradiso-admin-v2';
const OFFLINE_URL = '/admin-offline.html';

// Rotte che generano un PDF da scaricare: non vanno mai intercettate. Se il
// service worker risponde a una navigazione con respondWith(), il browser la
// tratta come il caricamento di una pagina e ignora l'header "Content-Disposition:
// attachment", quindi nella PWA (senza barra del browser) il PDF si apre e basta,
// senza alcun download. Lasciandole passare, le gestisce direttamente la rete.
const DOWNLOAD_PATH_PATTERNS = [
    /^\/admin\/orders\/\d+\/delivery-document$/,
    /^\/admin\/delivery-documents\/export$/,
    /^\/admin\/delivery-documents\/\d+$/,
    /^\/admin\/products\/catalog-pdf$/,
    /^\/admin\/daily-summary\/pdf$/,
];

const PRECACHE_URLS = [
    OFFLINE_URL,
    '/admin-manifest.webmanifest',
    '/assets/pwa/admin/icon-192.png',
    '/assets/pwa/admin/icon-512.png',
    '/assets/pwa/admin/maskable-192.png',
    '/assets/pwa/admin/maskable-512.png',
    '/assets/pwa/admin/apple-touch-icon.png'
];

self.addEventListener('install', event => {
    event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.addAll(PRECACHE_URLS)));
    self.skipWaiting();
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys()
            .then(keys => Promise.all(keys.filter(key => key.startsWith('il-paradiso-admin-') && key !== CACHE_NAME).map(key => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    const request = event.request;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    if (DOWNLOAD_PATH_PATTERNS.some(pattern => pattern.test(url.pathname))) {
        return;
    }

    if (request.mode === 'navigate' && url.pathname.startsWith('/admin')) {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));

        return;
    }

    if (PRECACHE_URLS.includes(url.pathname)) {
        event.respondWith(caches.match(request).then(response => response || fetch(request)));
    }
});
