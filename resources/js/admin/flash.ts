import { useLocation } from 'react-router';

/**
 * Aviso de una sola pantalla después de navegar ("Cliente registrado."),
 * guardado en el estado de la navegación: no ensucia la URL.
 */
export function flash(message: string): { flash: string } {
    return { flash: message };
}

export function useFlash(): string | null {
    const { state } = useLocation();

    return typeof state === 'object' && state !== null && 'flash' in state && typeof state.flash === 'string'
        ? state.flash
        : null;
}
