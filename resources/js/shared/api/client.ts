/**
 * Cliente de la API v1 (docs/api.md).
 *
 * - Sesión por cookie (Sanctum en modo SPA): mismo dominio, sin tokens en JS.
 * - Escrituras con el token CSRF de la cookie XSRF-TOKEN; si venció (419),
 *   pide uno nuevo y reintenta una vez.
 * - PATCH como JSON Merge Patch (RFC 7396).
 * - `If-Match` en las escrituras que lo piden (concurrencia optimista) e
 *   `Idempotency-Key` en las acciones que no deben repetirse (POST).
 * - Errores RFC 9457 → ApiError, con los errores por campo listos para el
 *   formulario.
 * - Archivos (el CSV del reporte) con `download`, pidiendo el formato por
 *   `Accept`.
 * - `X-App-Version` de cada respuesta → aviso de versión nueva (appVersion.ts).
 */

import { reportServerVersion } from '@/shared/appVersion';

const BASE_URL = '/api/v1';

export type FieldErrors = Record<string, string[]>;

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export type QueryParams = Record<string, string | number | null | undefined>;

interface RequestOptions {
    query?: QueryParams | undefined;
    body?: unknown;
    /** Formulario con archivos (`multipart/form-data`) en lugar de JSON. */
    form?: FormData | undefined;
    signal?: AbortSignal | undefined;
    /** Cabeceras propias del endpoint, como `If-Match` o un `Accept` distinto de JSON. */
    headers?: Record<string, string> | undefined;
}

/** Opciones de una escritura. */
export interface WriteOptions {
    /** ETag de la versión que se editó (`"v3"`): si ya cambió, el servidor responde 412. */
    ifMatch?: string | undefined;
    /**
     * UUID de la acción: si se reintenta con la misma clave, el servidor
     * devuelve la respuesta original en vez de repetirla.
     */
    idempotencyKey?: string | undefined;
}

export class ApiError extends Error {
    readonly status: number;
    /** Código estable del Problem Details: es lo que el código usa para decidir. */
    readonly code: string;
    readonly title: string;
    readonly detail: string | null;
    readonly fieldErrors: FieldErrors;
    /** Para buscar la petición en el log del servidor. */
    readonly correlationId: string | null;

    constructor(init: {
        status: number;
        code: string;
        title: string;
        detail?: string | null;
        fieldErrors?: FieldErrors;
        correlationId?: string | null;
    }) {
        super(init.detail ?? init.title);
        this.name = 'ApiError';
        this.status = init.status;
        this.code = init.code;
        this.title = init.title;
        this.detail = init.detail ?? null;
        this.fieldErrors = init.fieldErrors ?? {};
        this.correlationId = init.correlationId ?? null;
    }

    get isNetworkError(): boolean {
        return this.status === 0;
    }
}

export function isApiError(error: unknown, status?: number): error is ApiError {
    return error instanceof ApiError && (status === undefined || error.status === status);
}

function readCookie(name: string): string | null {
    const prefix = `${name}=`;
    const cookie = document.cookie.split('; ').find((item) => item.startsWith(prefix));

    return cookie === undefined ? null : decodeURIComponent(cookie.slice(prefix.length));
}

/** Pide la cookie XSRF-TOKEN si aún no existe (o si venció). */
export async function ensureCsrfCookie(force = false): Promise<void> {
    if (!force && readCookie('XSRF-TOKEN') !== null) {
        return;
    }

    await fetch('/sanctum/csrf-cookie', {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
    });
}

function buildUrl(path: string, query: QueryParams | undefined): string {
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(query ?? {})) {
        if (value !== undefined && value !== null && value !== '') {
            params.set(key, String(value));
        }
    }

    const search = params.toString();

    return `${BASE_URL}${path}${search === '' ? '' : `?${search}`}`;
}

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function stringOr(value: unknown, fallback: string): string {
    return typeof value === 'string' ? value : fallback;
}

function parseFieldErrors(value: unknown): FieldErrors {
    if (!isRecord(value)) {
        return {};
    }

    const errors: FieldErrors = {};

    for (const [field, messages] of Object.entries(value)) {
        if (Array.isArray(messages)) {
            errors[field] = messages.filter((message): message is string => typeof message === 'string');
        }
    }

    return errors;
}

async function toApiError(response: Response): Promise<ApiError> {
    const body: unknown = await response.json().catch(() => null);

    if (!isRecord(body)) {
        return new ApiError({
            status: response.status,
            code: `HTTP_${response.status}`,
            title: 'Error inesperado del servidor',
        });
    }

    return new ApiError({
        status: response.status,
        code: stringOr(body.code, `HTTP_${response.status}`),
        title: stringOr(body.title, 'Error inesperado del servidor'),
        detail: typeof body.detail === 'string' ? body.detail : null,
        fieldErrors: parseFieldErrors(body.errors),
        correlationId: typeof body.correlationId === 'string' ? body.correlationId : null,
    });
}

async function send(method: Method, path: string, options: RequestOptions, retried = false): Promise<Response> {
    const writes = method !== 'GET';
    const headers: Record<string, string> = { Accept: 'application/json', ...options.headers };

    if (writes) {
        // Sin red falla también la petición de abajo, que da el NETWORK_ERROR de siempre.
        await ensureCsrfCookie().catch(() => undefined);
        headers['X-XSRF-TOKEN'] = readCookie('XSRF-TOKEN') ?? '';
    }

    // Con un formulario, el navegador pone `multipart/form-data` y su separador.
    if (options.body !== undefined && options.form === undefined) {
        headers['Content-Type'] = method === 'PATCH' ? 'application/merge-patch+json' : 'application/json';
    }

    let response: Response;

    try {
        response = await fetch(buildUrl(path, options.query), {
            method,
            headers,
            credentials: 'same-origin',
            // Sanctum solo usa la sesión si la petición trae Origin o Referer. Un GET
            // al mismo origen no lleva Origin y la página es `no-referrer`, así que
            // aquí se manda el Referer con solo el origen (sin ruta ni búsqueda).
            referrerPolicy: 'origin',
            body: options.form ?? (options.body === undefined ? null : JSON.stringify(options.body)),
            signal: options.signal ?? null,
        });
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            throw error;
        }

        throw new ApiError({
            status: 0,
            code: 'NETWORK_ERROR',
            title: 'Sin conexión con el servidor',
            detail: 'Revisa el internet e intenta de nuevo.',
        });
    }

    reportServerVersion(response.headers.get('X-App-Version'));

    // El token CSRF venció (sesión larga en el iPad): uno nuevo y otro intento.
    if (response.status === 419 && writes && !retried) {
        await ensureCsrfCookie(true).catch(() => undefined);

        return send(method, path, options, true);
    }

    return response;
}

async function request<T>(method: Method, path: string, options: RequestOptions = {}): Promise<T> {
    const response = await send(method, path, options);

    if (!response.ok) {
        throw await toApiError(response);
    }

    if (response.status === 204) {
        return undefined as T;
    }

    return (await response.json()) as T;
}

/** Un archivo descargado y el nombre que propone el servidor (`Content-Disposition`). */
export interface DownloadedFile {
    blob: Blob;
    filename: string | null;
}

async function download(
    path: string,
    options: { accept: string; query?: QueryParams | undefined; signal?: AbortSignal | undefined },
): Promise<DownloadedFile> {
    const response = await send('GET', path, { query: options.query, signal: options.signal, headers: { Accept: options.accept } });

    if (!response.ok) {
        throw await toApiError(response);
    }

    const disposition = response.headers.get('Content-Disposition') ?? '';

    return { blob: await response.blob(), filename: /filename="([^"]+)"/.exec(disposition)?.[1] ?? null };
}

function writeHeaders(options: WriteOptions | undefined): Record<string, string> {
    const headers: Record<string, string> = {};

    if (options?.ifMatch !== undefined) {
        headers['If-Match'] = options.ifMatch;
    }

    if (options?.idempotencyKey !== undefined) {
        headers['Idempotency-Key'] = options.idempotencyKey;
    }

    return headers;
}

export const api = {
    get: <T>(path: string, options?: Pick<RequestOptions, 'query' | 'signal'>) => request<T>('GET', path, options),
    post: <T>(path: string, body: unknown, options?: WriteOptions) =>
        request<T>('POST', path, { body, headers: writeHeaders(options) }),
    put: <T>(path: string, body: unknown, options?: WriteOptions) =>
        request<T>('PUT', path, { body, headers: writeHeaders(options) }),
    /** JSON Merge Patch: solo lo que cambia; `null` borra el valor. */
    patch: <T>(path: string, changes: Record<string, unknown>, options?: WriteOptions) =>
        request<T>('PATCH', path, { body: changes, headers: writeHeaders(options) }),
    delete: (path: string, options?: WriteOptions) =>
        request<undefined>('DELETE', path, { headers: writeHeaders(options) }),
    /** POST de un formulario con archivos (las fotos). */
    upload: <T>(path: string, form: FormData, options?: WriteOptions) =>
        request<T>('POST', path, { form, headers: writeHeaders(options) }),
    /** GET de un archivo en otro formato (`accept: 'text/csv'`). */
    download,
};

/** `{ data: … }` de un recurso individual. */
export interface Resource<T> {
    data: T;
}

/** Colección paginada (docs/api.md). */
export interface Paginated<T> {
    data: T[];
    meta: { currentPage: number; perPage: number; total: number; lastPage: number };
    links: { first: string; prev: string | null; next: string | null; last: string };
}
