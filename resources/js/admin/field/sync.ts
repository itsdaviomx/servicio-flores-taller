import { useEffect, useSyncExternalStore } from 'react';

import { api, isApiError, type Resource } from '@/shared/api/client';

import { customerKeys, vehicleKeys, type Customer, type Vehicle } from '../customers/api';
import { allFields } from '../customers/formValues';
import { quoteKeys, type Quote } from '../quotes/api';
import { allTerms, itemFields, newRow } from '../quotes/formValues';
import { queryClient } from '../queryClient';
import { sessionKey, type SessionUser } from '../session';
import {
    captureCustomerName,
    capturePhotos,
    deleteCapture,
    deletePhoto,
    getCapture,
    isEditing,
    listCaptures,
    updateCapture,
    type Capture,
    type CaptureStep,
} from './captures';

/**
 * Sube las capturas listas, una por una y en orden: cliente, vehículo,
 * cotización y fotos. Cada paso queda anotado en el iPad al terminar, así
 * que si se corta la señal se sigue donde se quedó, y lo que se repite no se
 * duplica: las altas son `PUT` con el UUID del iPad y cada foto lleva su
 * `Idempotency-Key`. Al terminar, la captura se borra del iPad.
 *
 * - Sin red, un 5xx, un 429 o un 401: se detiene todo y se reintenta después
 *   (con un 401, después de iniciar sesión).
 * - Otro 4xx (un 422, un 409): esa captura queda con el problema anotado
 *   para que alguien lo corrija, y se sigue con las demás.
 */

export interface UploadedCapture {
    quoteId: string;
    quoteNumber: string | null;
    customerName: string;
}

export interface SyncState {
    /** La captura que se está subiendo. */
    current: string | null;
    /** La última vuelta se cortó por la red o el servidor. */
    interrupted: boolean;
    /** Las que se subieron mientras la app estuvo abierta. */
    uploaded: UploadedCapture[];
}

let state: SyncState = { current: null, interrupted: false, uploaded: [] };
const listeners = new Set<() => void>();

function setState(changes: Partial<SyncState>): void {
    state = { ...state, ...changes };
    listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export function useSyncState(): SyncState {
    return useSyncExternalStore(subscribe, () => state);
}

/** Se cortó la vuelta: sin red, el servidor falló o venció la sesión. */
class Interrupted extends Error {}

let running: Promise<void> | null = null;

/** Sube lo pendiente. Si ya hay una vuelta en curso, espera esa. */
export function syncCaptures(): Promise<void> {
    running ??= withLock(run).finally(() => {
        running = null;
    });

    return running;
}

/** Una sola pestaña sube a la vez; las demás no esperan. */
async function withLock(task: () => Promise<void>): Promise<void> {
    if (navigator.locks === undefined) {
        return task();
    }

    await navigator.locks.request('taller-campo-sync', { ifAvailable: true }, async (lock) => {
        if (lock !== null) {
            await task();
        }
    });
}

async function run(): Promise<void> {
    const ready = (await listCaptures()).filter((capture) => capture.status === 'ready' && capture.problem === null);

    if (ready.length === 0) {
        if (state.interrupted) {
            setState({ interrupted: false });
        }

        return;
    }

    try {
        for (const capture of ready) {
            if (!isEditing(capture.id)) {
                setState({ current: capture.id });
                await upload(capture.id);
            }
        }

        setState({ interrupted: false });
    } catch (error) {
        if (!(error instanceof Interrupted)) {
            console.error('No se pudo subir la captura.', error);
        }

        setState({ interrupted: true });
    } finally {
        setState({ current: null });
    }
}

/** Un paso con el servidor. null: el servidor no lo aceptó (problema anotado). */
async function attempt<T>(capture: Capture, step: CaptureStep, photoId: string | null, send: () => Promise<T>): Promise<T | null> {
    try {
        return await send();
    } catch (error) {
        if (!isApiError(error) || error.isNetworkError || error.status >= 500 || error.status === 429) {
            throw new Interrupted();
        }

        if (error.status === 401) {
            // RequireSession manda al login; al volver, se sigue desde aquí.
            queryClient.setQueryData(sessionKey, null);
            throw new Interrupted();
        }

        await updateCapture(capture.id, (current) => ({
            ...current,
            problem: { step, photoId, message: error.detail ?? error.title, fieldErrors: error.fieldErrors },
        }));

        return null;
    }
}

/** Anota un paso hecho y devuelve la captura al día (o null si ya no está o la están editando). */
async function done(id: string, change: (capture: Capture) => Capture): Promise<Capture | null> {
    const capture = await updateCapture(id, change);

    return capture === undefined || isEditing(id) ? null : capture;
}

async function upload(id: string): Promise<void> {
    let capture: Capture | null = (await getCapture(id)) ?? null;

    if (capture !== null && !capture.uploaded.customer) {
        const { customer } = capture;
        const saved = await attempt(capture, 'customer', null, () =>
            api.put<Resource<Customer>>(`/customers/${customer.id}`, allFields(customer.values)),
        );
        capture = saved === null ? null : await done(id, (current) => ({ ...current, uploaded: { ...current.uploaded, customer: true } }));
    }

    if (capture !== null && !capture.uploaded.vehicle) {
        const { vehicle, customer } = capture;
        const saved = await attempt(capture, 'vehicle', null, () =>
            api.put<Resource<Vehicle>>(`/vehicles/${vehicle.id}`, { ...allFields(vehicle.values), customerId: customer.id }),
        );
        capture = saved === null ? null : await done(id, (current) => ({ ...current, uploaded: { ...current.uploaded, vehicle: true } }));
    }

    if (capture !== null && !capture.uploaded.quote) {
        const saved = await uploadQuote(capture);
        capture =
            saved === null
                ? null
                : await done(id, (current) => ({ ...current, quoteNumber: saved.number, uploaded: { ...current.uploaded, quote: true } }));
    }

    if (capture === null) {
        return;
    }

    for (const photo of await capturePhotos(id)) {
        if (isEditing(id)) {
            return;
        }

        const form = new FormData();
        form.append('file', new Blob([photo.data], { type: photo.type }), 'foto.jpg');
        form.append('kind', 'quote');

        if (photo.takenAt !== null) {
            form.append('takenAt', photo.takenAt);
        }

        const quoteId = capture.quote.id;
        const saved = await attempt(capture, 'photos', photo.id, () =>
            api.upload<Resource<unknown>>(`/quotes/${quoteId}/photos`, form, { idempotencyKey: photo.id }),
        );

        if (saved === null) {
            return;
        }

        await deletePhoto(photo);
    }

    await deleteCapture(id);
    setState({
        uploaded: [
            ...state.uploaded.filter((item) => item.quoteId !== capture.quote.id),
            { quoteId: capture.quote.id, quoteNumber: capture.quoteNumber, customerName: captureCustomerName(capture) },
        ],
    });

    // Las listas de la app ya incluyen lo que se subió.
    for (const key of [customerKeys.all, vehicleKeys.all, quoteKeys.all]) {
        void queryClient.invalidateQueries({ queryKey: key });
    }
}

/**
 * La cotización. Si el servidor ya la tiene con otro contenido (el primer
 * envío llegó, pero la respuesta se perdió y después se editó aquí), se
 * queda la del servidor: es la que ya tiene folio.
 */
function uploadQuote(capture: Capture): Promise<Quote | null> {
    const { quote, vehicle } = capture;
    const body = { vehicleId: vehicle.id, ...allTerms(quote.terms), items: itemFields(quote.items.map((item) => newRow(item))) };

    return attempt(capture, 'quote', null, async () => {
        try {
            return (await api.put<Resource<Quote>>(`/quotes/${quote.id}`, body)).data;
        } catch (error) {
            if (isApiError(error, 409) && error.code === 'QUOTE_ALREADY_EXISTS') {
                return (await api.get<Resource<Quote>>(`/quotes/${quote.id}`)).data;
            }

            throw error;
        }
    });
}

/**
 * Mientras la app está abierta con sesión: sube al abrir, al volver la red,
 * al regresar a la app y cada minuto. Si la sesión es la del iPad sin
 * conexión (`offline`), de paso pregunta al servidor si sigue vigente.
 */
export function useFieldSync(enabled: boolean): void {
    useEffect(() => {
        if (!enabled) {
            return;
        }

        function tick() {
            if (queryClient.getQueryData<SessionUser | null>(sessionKey)?.offline === true) {
                void queryClient.invalidateQueries({ queryKey: sessionKey });
            }

            void syncCaptures();
        }

        function onVisible() {
            if (document.visibilityState === 'visible') {
                tick();
            }
        }

        tick();
        window.addEventListener('online', tick);
        document.addEventListener('visibilitychange', onVisible);
        const timer = window.setInterval(tick, 60_000);

        return () => {
            window.removeEventListener('online', tick);
            document.removeEventListener('visibilitychange', onVisible);
            window.clearInterval(timer);
        };
    }, [enabled]);
}
