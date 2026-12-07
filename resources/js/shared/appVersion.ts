import { useSyncExternalStore } from 'react';

/**
 * ¿Se subió una versión nueva de la app mientras esta página estaba abierta?
 *
 * La página trae su versión en `<meta name="app-version">` y la API manda la
 * del servidor en `X-App-Version`. Si difieren, la app ofrece recargar. Sin
 * meta (desarrollo con Vite, portal del cliente) nunca avisa.
 */

let loaded: string | null | undefined;
let outdated = false;
const listeners = new Set<() => void>();

function loadedVersion(): string | null {
    loaded ??= document.querySelector<HTMLMetaElement>('meta[name="app-version"]')?.content ?? null;

    return loaded;
}

/** La llama el cliente HTTP con la cabecera de cada respuesta. */
export function reportServerVersion(version: string | null): void {
    const current = loadedVersion();

    if (outdated || current === null || version === null || version === current) {
        return;
    }

    outdated = true;
    listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export function useUpdateAvailable(): boolean {
    return useSyncExternalStore(subscribe, () => outdated);
}
