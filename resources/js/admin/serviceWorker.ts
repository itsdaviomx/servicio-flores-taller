/**
 * Registra `public/sw.js`: la app abre rápido y, sin internet, muestra
 * "Sin conexión" en lugar del error del navegador. Solo con el build de
 * producción; en desarrollo los archivos los sirve Vite.
 */
export function registerServiceWorker(): void {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        // Sin service worker la app funciona igual: no hay nada que avisar.
        navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' }).catch(() => undefined);
    });
}
