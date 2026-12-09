import { useQuery, type QueryKey } from '@tanstack/react-query';

import type { FieldErrors } from '@/shared/api/client';
import { uuidv7 } from '@/shared/uuid';

import { customerFormValues, vehicleFormValues, type CustomerFormValues, type VehicleFormValues } from '../customers/formValues';
import { termValues, type ItemRow, type TermValues } from '../quotes/formValues';
import { queryClient } from '../queryClient';
import { getAll, getRecord, putRecord, transaction, updateRecord } from './db';

/**
 * Capturas en campo (docs/arquitectura.md, "Captura en campo"): un cliente
 * nuevo, su vehículo, la cotización borrador y sus fotos, guardados en el
 * iPad hasta subirlos. Los IDs (UUIDv7) se generan aquí al empezar: subir
 * con `PUT` y la misma `Idempotency-Key` hace que reintentar no duplique.
 * Lo que se guarda es lo que muestra el formulario (texto); se convierte al
 * formato de la API al subir.
 */

export type CaptureStep = 'customer' | 'vehicle' | 'quote' | 'photos';

/** Cómo se nombra cada parte en los mensajes: "El servidor no aceptó el cliente". */
export const STEP_LABELS: Record<CaptureStep, string> = {
    customer: 'el cliente',
    vehicle: 'el vehículo',
    quote: 'la cotización',
    photos: 'una foto',
};

/** Por qué el servidor no aceptó una parte. Se corrige y se vuelve a guardar. */
export interface CaptureProblem {
    step: CaptureStep;
    /** La foto que no aceptó, si el problema es de una foto. */
    photoId: string | null;
    message: string;
    fieldErrors: FieldErrors;
}

/** Una partida como en el formulario, sin la llave de React. */
export type StoredItem = Omit<ItemRow, 'key'>;

export interface Capture {
    id: string;
    /** `draft`: se sigue capturando. `ready`: se sube en cuanto haya conexión. */
    status: 'draft' | 'ready';
    createdAt: string;
    updatedAt: string;
    customer: { id: string; values: CustomerFormValues };
    vehicle: { id: string; values: VehicleFormValues };
    quote: { id: string; terms: TermValues; items: StoredItem[] };
    /** Lo que ya está en el servidor: esa parte ya no se cambia desde aquí. */
    uploaded: { customer: boolean; vehicle: boolean; quote: boolean };
    /** El folio que asignó el servidor a la cotización. */
    quoteNumber: string | null;
    problem: CaptureProblem | null;
}

export interface CapturePhoto {
    /** También es la `Idempotency-Key` de la subida. */
    id: string;
    captureId: string;
    /** El JPEG ya reducido. Como ArrayBuffer, que todo navegador guarda en IndexedDB. */
    data: ArrayBuffer;
    type: string;
    takenAt: string | null;
    addedAt: string;
}

export const fieldKeys = {
    all: ['field'] as const,
    captures: () => [...fieldKeys.all, 'captures'] as const,
    capture: (id: string) => [...fieldKeys.all, 'capture', id] as const,
    photos: (captureId: string) => [...fieldKeys.all, 'photos', captureId] as const,
    photoCounts: () => [...fieldKeys.all, 'photo-counts'] as const,
};

// Otra pestaña con la app abierta se entera de los cambios.
const channel = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel('taller-campo');

function refresh(keys: QueryKey[]): void {
    for (const queryKey of keys) {
        void queryClient.invalidateQueries({ queryKey });
    }
}

channel?.addEventListener('message', (event: MessageEvent<QueryKey[]>) => refresh(event.data));

/** Se vuelve a leer solo lo que cambió: las fotos pesan y no se releen al escribir un campo. */
function changed(...keys: QueryKey[]): void {
    refresh(keys);
    channel?.postMessage(keys);
}

const captureChanged = (id: string) => changed(fieldKeys.captures(), fieldKeys.capture(id));
const photosChanged = (captureId: string) => changed(fieldKeys.photos(captureId), fieldKeys.photoCounts());

// Lo que se abre en el formulario: la sincronización no lo toca mientras tanto.
const editing = new Set<string>();

export function startEditing(id: string): void {
    editing.add(id);
}

export function stopEditing(id: string): void {
    editing.delete(id);
}

export function isEditing(id: string): boolean {
    return editing.has(id);
}

/** Que el navegador no borre la base si le falta espacio (sin esto, Safari puede). */
function keepStorage(): void {
    void navigator.storage?.persist?.().catch(() => false);
}

export async function createCapture(now: Date = new Date()): Promise<Capture> {
    const capture: Capture = {
        id: uuidv7(),
        status: 'draft',
        createdAt: now.toISOString(),
        updatedAt: now.toISOString(),
        customer: { id: uuidv7(), values: customerFormValues() },
        vehicle: { id: uuidv7(), values: vehicleFormValues() },
        // La fecha va fija desde hoy: el servidor reconoce la misma alta si se repite otro día.
        quote: { id: uuidv7(), terms: termValues(), items: [] },
        uploaded: { customer: false, vehicle: false, quote: false },
        quoteNumber: null,
        problem: null,
    };

    await putRecord('captures', capture);
    keepStorage();
    captureChanged(capture.id);

    return capture;
}

export async function listCaptures(): Promise<Capture[]> {
    const captures = await getAll<Capture>('captures');

    return captures.sort((a, b) => a.createdAt.localeCompare(b.createdAt));
}

export function getCapture(id: string): Promise<Capture | undefined> {
    return getRecord<Capture>('captures', id);
}

/** Cambia la captura sobre lo último guardado (ver `updateRecord`). */
export async function updateCapture(id: string, change: (capture: Capture) => Capture | undefined): Promise<Capture | undefined> {
    const updated = await updateRecord<Capture>('captures', id, change);
    captureChanged(id);

    return updated;
}

/** Borra la captura y sus fotos del iPad. */
export async function deleteCapture(id: string): Promise<void> {
    await transaction<void>(['captures', 'photos'], 'readwrite', (tx, finish) => {
        tx.objectStore('captures').delete(id);
        const photos = tx.objectStore('photos');
        const keys = photos.index('captureId').getAllKeys(id);
        keys.onsuccess = () => {
            for (const key of keys.result) {
                photos.delete(key);
            }

            finish(undefined);
        };
    });
    changed(fieldKeys.all);
}

export async function addPhoto(photo: CapturePhoto): Promise<void> {
    await putRecord('photos', photo);
    photosChanged(photo.captureId);
}

export async function deletePhoto(photo: Pick<CapturePhoto, 'id' | 'captureId'>): Promise<void> {
    await transaction<void>('photos', 'readwrite', (tx, finish) => {
        tx.objectStore('photos').delete(photo.id);
        finish(undefined);
    });
    photosChanged(photo.captureId);
}

export async function capturePhotos(captureId: string): Promise<CapturePhoto[]> {
    const photos = await getAll<CapturePhoto>('photos', { name: 'captureId', value: captureId });

    return photos.sort((a, b) => a.addedAt.localeCompare(b.addedAt));
}

/** Cuántas fotos tiene cada captura, sin leer las imágenes. */
function photoCounts(): Promise<Map<string, number>> {
    return transaction<Map<string, number>>('photos', 'readonly', (tx, finish) => {
        const counts = new Map<string, number>();
        const cursor = tx.objectStore('photos').index('captureId').openKeyCursor();

        cursor.onsuccess = () => {
            const current = cursor.result;

            if (current === null) {
                finish(counts);

                return;
            }

            const captureId = String(current.key);
            counts.set(captureId, (counts.get(captureId) ?? 0) + 1);
            current.continue();
        };
    });
}

// Datos del iPad, no de la red: se leen aun sin conexión y solo cambian con `changed()`.
const local = { networkMode: 'always', staleTime: Infinity, retry: false } as const;

export function useCaptures() {
    return useQuery({ queryKey: fieldKeys.captures(), queryFn: listCaptures, ...local });
}

export function useCapture(id: string) {
    return useQuery({ queryKey: fieldKeys.capture(id), queryFn: async () => (await getCapture(id)) ?? null, ...local });
}

export function useCapturePhotos(captureId: string) {
    return useQuery({ queryKey: fieldKeys.photos(captureId), queryFn: () => capturePhotos(captureId), ...local });
}

export function usePhotoCounts() {
    return useQuery({ queryKey: fieldKeys.photoCounts(), queryFn: photoCounts, ...local });
}

/** "Ana López" o, si aún no tiene nombre, "Sin nombre". */
export function captureCustomerName(capture: Capture): string {
    return capture.customer.values.name.trim() || 'Sin nombre';
}

/** "Nissan Versa 2019", con lo que se haya capturado. */
export function captureVehicleTitle(capture: Capture): string {
    const { make, model, year } = capture.vehicle.values;

    return [make, model, year].map((part) => part.trim()).filter((part) => part !== '').join(' ');
}

/** ¿Nada capturado todavía? (La fecha de la cotización ya viene puesta.) */
export function isBlank(capture: Capture, photos: number): boolean {
    const terms = Object.entries(capture.quote.terms)
        .filter(([field]) => field !== 'issuedOn')
        .map(([, text]) => text);
    const texts = [...Object.values(capture.customer.values), ...Object.values(capture.vehicle.values), ...terms];

    return photos === 0 && capture.quote.items.length === 0 && texts.every((text) => text.trim() === '');
}
