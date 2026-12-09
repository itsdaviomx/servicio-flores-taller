/*
 * Service worker de la app interna (docs/arquitectura.md, "PWA").
 *
 * Guarda la app, nunca datos: las respuestas de la API no se guardan aquí.
 * (Lo que se captura sin conexión lo guarda la app en IndexedDB.)
 *
 * - Páginas de la app: de la red y, si responde, se guarda una copia; todas
 *   las rutas son el mismo HTML. Sin conexión, o si la red tarda más de
 *   NAVIGATION_TIMEOUT, se abre esa copia, para la captura en campo. Sin copia,
 *   /offline.html.
 * - Al instalarse guarda de una vez la página y los archivos que carga: así
 *   abre sin conexión desde la primera visita.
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

const VERSION = 3;
const SHELL_CACHE = `shell-v${VERSION}`;
const ASSETS_CACHE = `assets-v${VERSION}`;
const OWN_CACHE = /^(shell|assets)-v\d+$/;
const OFFLINE_URL = '/offline.html';
// La app: Laravel entrega el mismo HTML en todas sus rutas (routes/web.php).
const APP_URL = '/';
const NAVIGATION_TIMEOUT = 4000;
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
        (async () => {
            const cache = await caches.open(SHELL_CACHE);
            await cache.add(new Request(OFFLINE_URL, { cache: 'reload' }));
            // Si no se puede (sin red), se guarda en la siguiente visita.
            await fetch(new Request(APP_URL, { cache: 'reload' }))
                .then((response) => storeApp(response))
                .catch(() => undefined);
            await self.skipWaiting();
        })(),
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
        event.respondWith(page(event));

        return;
    }

    if (url.pathname.startsWith('/build/assets/')) {
        event.respondWith(asset(event));
    }
});

/**
 * Una página de la app: de la red, guardando una copia. Sin red (o si tarda y
 * hay copia), la copia; sin copia, /offline.html.
 */
async function page(event) {
    const fromNetwork = fetch(event.request).then((response) => {
        keep(event, storeApp(response.clone()));

        return response;
    });
    const saved = await fromShell(APP_URL);

    if (saved === undefined) {
        return fromNetwork.catch(() => offlinePage());
    }

    // Con mala señal la página puede tardar mucho: después de un rato, la copia.
    const timeout = new Promise((resolve) => setTimeout(() => resolve(saved), NAVIGATION_TIMEOUT));

    return Promise.race([fromNetwork, timeout]).catch(() => saved);
}

async function offlinePage() {
    return (await fromShell(OFFLINE_URL)) ?? Response.error();
}

async function fromShell(url) {
    try {
        return await caches.match(url, { cacheName: SHELL_CACHE });
    } catch {
        return undefined;
    }
}

/**
 * Guarda la página de la app si es la página (200, HTML, sin redirección; no
 * un error ni el mantenimiento) y los archivos de /build/assets/ que carga.
 * La copia trae su CSP con el mismo nonce que su HTML, así que abre igual.
 */
async function storeApp(response) {
    const type = (response.headers.get('Content-Type') ?? '').toLowerCase();

    if (!response.ok || response.type !== 'basic' || response.redirected || !type.includes('text/html')) {
        return;
    }

    try {
        const html = await response.clone().text();
        const assets = [...new Set(html.match(/\/build\/assets\/[\w.-]+/g) ?? [])];

        await Promise.all(assets.map((path) => precache(path)));
        await (await caches.open(SHELL_CACHE)).put(APP_URL, response);
    } catch {
        // Sin espacio o sin red a la mitad: se intenta en la siguiente visita.
    }
}

async function precache(path) {
    const request = new Request(path);

    if ((await fromCache(request)) !== undefined) {
        return;
    }

    const response = await fetch(request);

    if (isAsset(request, response)) {
        await store(request, response);
    }
}

/** Que el navegador no corte una escritura en caché que sigue después de responder. */
function keep(event, promise) {
    try {
        event.waitUntil(promise);
    } catch {
        // El evento ya terminó: se guarda igual, sin esperar.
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
        keep(event, store(request, response.clone()));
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
