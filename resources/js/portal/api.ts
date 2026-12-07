import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';

import { api, isApiError, type Resource } from '@/shared/api/client';
import type { Item } from '@/shared/ui/ItemsTable';

/** API del portal del cliente (docs/api.md, "Portal del cliente"). */

export type QuoteStatus = 'draft' | 'sent' | 'accepted' | 'rejected' | 'expired';
export type DecisionOutcome = 'accepted' | 'rejected';
export type OrderStatus = 'received' | 'bodywork' | 'prep' | 'paint' | 'finishing' | 'ready' | 'delivered' | 'cancelled';
export type HoldReason = 'parts' | 'authorization';
export type PhotoKind = 'quote' | 'intake' | 'progress' | 'delivery';

export interface PortalQuote {
    number: string;
    status: QuoteStatus;
    issuedOn: string;
    validUntil: string | null;
    items: Item[];
    subtotal: string;
    discount: string;
    total: string;
    notes: string | null;
    version: number;
    decision: DecisionOutcome | null;
    decidedAt: string | null;
}

export interface PortalStage {
    status: OrderStatus;
    holdReason: HoldReason | null;
    note: string | null;
    at: string;
}

export interface PortalOrder {
    number: string;
    status: OrderStatus;
    holdReason: HoldReason | null;
    receivedAt: string;
    promisedOn: string | null;
    deliveredAt: string | null;
    items: Item[];
    subtotal: string;
    discount: string;
    total: string;
    paid: string;
    balance: string;
    /** Del primero al último. */
    history: PortalStage[];
}

export interface PortalPhoto {
    id: string;
    kind: PhotoKind;
    width: number;
    height: number;
    takenAt: string;
}

export interface PortalJob {
    workshop: { name: string; phone: string | null };
    customerName: string;
    vehicle: { make: string; model: string; year: number | null; color: string | null; plate: string | null };
    quote: PortalQuote | null;
    workOrder: PortalOrder | null;
    photos: PortalPhoto[];
    /** Cuándo deja de servir el link; null mientras el trabajo sigue abierto. */
    expiresAt: string | null;
}

const jobKey = ['portal', 'job'] as const;

/**
 * El token del link, mientras no se haya cambiado por la sesión. Llega en el
 * fragmento (`/portal#token`), que el navegador nunca manda al servidor.
 */
let pendingToken: string | null = null;

/** Si la página se abrió desde un link (con token), aunque ya se haya usado. */
let openedFromLink = false;

/** Lee el token del fragmento y lo quita de la barra (y del historial) antes de pintar nada. */
export function takeTokenFromUrl(): void {
    const token = window.location.hash.slice(1);

    if (token !== '') {
        pendingToken = token;
        openedFromLink = true;
        window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
    }
}

/**
 * Otro link abierto con el portal ya cargado en la pestaña: solo cambia el
 * fragmento y la página no se recarga. Se toma el token nuevo y se vuelve a
 * cargar el trabajo.
 */
export function listenForNewLinks(queryClient: QueryClient): void {
    window.addEventListener('hashchange', () => {
        if (window.location.hash.length > 1) {
            takeTokenFromUrl();
            void queryClient.resetQueries({ queryKey: jobKey });
        }
    });
}

/** Sin token (por ejemplo, al recargar la página) vale la sesión que ya hay. */
export function openedWithToken(): boolean {
    return openedFromLink;
}

/** Cambia el token por la sesión: una vez, salvo que falle la red o el servidor. */
async function enter(): Promise<void> {
    const token = pendingToken;

    if (token === null) {
        return;
    }

    try {
        await api.post<undefined>('/portal/session', { token });
        pendingToken = null;
    } catch (error) {
        // Un link inválido no se vuelve válido al repetirlo.
        if (isApiError(error) && !error.isNetworkError && error.status < 500) {
            pendingToken = null;
        }

        throw error;
    }
}

export function usePortalJob() {
    return useQuery({
        queryKey: jobKey,
        queryFn: async ({ signal }) => {
            await enter();

            return (await api.get<Resource<PortalJob>>('/portal/job', { signal })).data;
        },
    });
}

export interface DecisionAttempt {
    quote: PortalQuote;
    outcome: DecisionOutcome;
    reason: string;
    idempotencyKey: string;
}

/** Aceptar o rechazar la versión que vio el cliente; si cambió, 412. */
export function useDecideQuote() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: ({ quote, outcome, reason, idempotencyKey }: DecisionAttempt) =>
            api.post<Resource<PortalJob>>(
                '/portal/quote/decisions',
                { decision: outcome, reason: outcome === 'rejected' && reason.trim() !== '' ? reason.trim() : null },
                { ifMatch: `"v${quote.version}"`, idempotencyKey },
            ),
        onSuccess: (response) => queryClient.setQueryData(jobKey, response.data),
    });
}

export function useReloadJob() {
    const queryClient = useQueryClient();

    return () => queryClient.invalidateQueries({ queryKey: jobKey });
}

/** El JPEG de una foto: la sesión del portal decide si se puede ver. */
export function photoUrl(id: string, size: 'full' | 'thumbnail'): string {
    return `/api/v1/portal/photos/${id}/file?size=${size}`;
}
