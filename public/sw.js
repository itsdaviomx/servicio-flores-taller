/*
 * Service worker de la app interna (docs/arquitectura.md, "PWA").
 *
 * Guarda la app, nunca datos: la API trae datos personales y no se guarda en
 * ningún lado del navegador.
 *
 * - Páginas de la app: siempre de la red. Sin conexión, /offline.html.
 * - /build/assets/* que pide la app interna: llevan una huella en el nombre,
 *   así que nunca cambian; se sirven de la caché y se conservan los más
 *   recientes. Solo se guarda una respuesta que de verdad es el archivo
 *   (200 del mismo origen, con el tipo que corresponde a la extensión).
 * - Todo lo demás (API, sesión, fotos, el portal del cliente y sus archivos)
 *   va directo a la red.
 *
 * La caché es opcional: si falla (sin espacio, modo privado), la respuesta de
 * la red se entrega igual.
 *
 * Al cambiar este archivo, sube VERSION: el navegador instala el nuevo, que
 * empieza con cachés vacías y borra las de versiones anteriores (solo las
 * suyas: `shell-vN` y `assets-vN`).
 */

const VERSION = 2;
const SHELL_CACHE = `shell-v${VERSION}`;
const ASSETS_CACHE = `assets-v${VERSION}`;
const OWN_CACHE = /^(shell|assets)-v\d+$/;
const OFFLINE_URL = '/offline.html';
const MAX_ASSETS = 60;

// Tipo esperado según la extensión. Con otra extensión, basta con que no sea
// HTML (la página de la app o un error).
const ASSET_TYPES = { '.js': 'javascript', '.mjs': 'javascript', '.css': 'text/css' };

// Lo que no es de la app interna, igual que en routes/web.php: el navegador
// lo maneja como siempre.
function isOutsideApp(pathname) {
    return pathname === '/up' || ['/api/', '/sanctum/', '/portal', '/p/'].some((prefix) => pathname.startsWith(prefix));
}

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(SHELL_CACHE)
            .then((cache) => cache.add(new Request(OFFLINE_URL, { cache: 'reload' })))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => OWN_CACHE.test(key) && key !== SHELL_CACHE && key !== ASSETS_CACHE)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin || isOutsideApp(url.pathname)) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => offlinePage()));

        return;
    }

    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(asset(event));
    }
});

async function offlinePage() {
    try {
        return (await caches.match(OFFLINE_URL, { cacheName: SHELL_CACHE })) ?? Response.error();
    } catch {
        return Response.error();
    }
}

async function asset(event) {
    const { request } = event;

    // La página que lo pide es del portal: de paso, sin guardar nada.
    if (await requestedOutsideApp(event)) {
        return fetch(request);
    }

    const cached = await fromCache(request);

    if (cached !== undefined) {
        return cached;
    }

    const response = await fetch(request);

    if (isAsset(request, response)) {
        const stored = store(request, response.clone());

        try {
            event.waitUntil(stored);
        } catch {
            // El evento ya terminó: se guarda igual, sin esperar.
        }
    }

    return response;
}

async function requestedOutsideApp(event) {
    if (!event.clientId) {
        return false;
    }

    const client = await self.clients.get(event.clientId).catch(() => undefined);

    return client !== undefined && isOutsideApp(new URL(client.url).pathname);
}

/** ¿Es el archivo pedido y no la página de la app, un error o una redirección? */
function isAsset(request, response) {
    if (!response.ok || response.type !== 'basic' || response.redirected) {
        return false;
    }

    const type = (response.headers.get('Content-Type') ?? '').toLowerCase();
    const extension = /\.[a-z0-9]+$/i.exec(new URL(request.url).pathname)?.[0].toLowerCase() ?? '';
    const expected = ASSET_TYPES[extension];

    return expected === undefined ? !type.includes('text/html') : type.includes(expected);
}

async function fromCache(request) {
    try {
        const cache = await caches.open(ASSETS_CACHE);
        const cached = await cache.match(request);

        if (cached === undefined || isAsset(request, cached)) {
            return cached;
        }

        // Algo que no es el archivo (HTML guardado por error): fuera, y a la red.
        await cache.delete(request);
    } catch {
        // Sin caché disponible: a la red.
    }

    return undefined;
}

async function store(request, response) {
    try {
        const cache = await caches.open(ASSETS_CACHE);

        await cache.put(request, response);
        await trim(cache);
    } catch {
        // Sin espacio u otra falla: la app sigue con la red.
    }
}

/** Borra los más viejos (las llaves salen en orden de llegada). */
async function trim(cache) {
    const keys = await cache.keys();

    await Promise.all(keys.slice(0, Math.max(0, keys.length - MAX_ASSETS)).map((key) => cache.delete(key)));
}
