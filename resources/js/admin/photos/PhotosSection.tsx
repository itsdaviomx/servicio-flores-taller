import { useState, type ChangeEvent } from 'react';

import { isApiError } from '@/shared/api/client';
import { formatDateTime, plural } from '@/shared/format';
import { Button, buttonClass } from '@/shared/ui/Button';
import { CheckboxField, SelectField } from '@/shared/ui/fields';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { Sheet } from '@/shared/ui/Sheet';
import { ErrorState, LoadingState } from '@/shared/ui/states';
import { uuidv7 } from '@/shared/uuid';

import { Section } from '../quotes/parts';
import {
    photoUrl,
    useDeletePhoto,
    useOwnerPhotos,
    useUpdatePhoto,
    useUploadPhoto,
    type Photo,
    type PhotoKind,
    type PhotoOwner,
} from './api';
import { preparePhoto, takenAtOf } from './prepare';

export const KIND_LABELS: Record<PhotoKind, string> = {
    quote: 'Al cotizar',
    intake: 'Recepción',
    progress: 'Avance',
    delivery: 'Entrega',
};

const ORDER_KINDS = ['intake', 'progress', 'delivery'] as const satisfies readonly PhotoKind[];
const KIND_ORDER = ['quote', ...ORDER_KINDS] as const satisfies readonly PhotoKind[];
const ORDER_KIND_OPTIONS = ORDER_KINDS.map((kind) => ({ value: kind, label: KIND_LABELS[kind] }));

interface PendingUpload {
    key: string;
    file: File;
    kind: PhotoKind;
    takenAt: string | null;
    /** Ya reducida: un reintento no la vuelve a procesar. */
    image: Blob | null;
    status: 'waiting' | 'sending' | 'failed';
    error: string | null;
}

/** El motivo para mostrar: el del campo `file` si el servidor lo dio. */
function uploadError(error: unknown): string {
    if (isApiError(error)) {
        const fieldMessage = Object.values(error.fieldErrors).flat()[0];

        return fieldMessage ?? error.detail ?? error.title;
    }

    return 'No se pudo subir.';
}

/**
 * Fotos de una orden o de una cotización. En el iPad, «Agregar fotos» abre
 * la cámara o la galería; se reducen aquí y se suben una por una. Una orden
 * que salió de una cotización muestra también las fotos que se tomaron al
 * cotizar.
 */
export function PhotosSection({
    owner,
    defaultKind = 'quote',
    sourceQuoteId = null,
}: {
    owner: PhotoOwner;
    /** En una orden, el tipo que se propone para las fotos nuevas. */
    defaultKind?: PhotoKind;
    sourceQuoteId?: string | null;
}) {
    const photos = useOwnerPhotos(owner);
    const quotePhotos = useOwnerPhotos({ type: 'quote', id: sourceQuoteId ?? '' }, sourceQuoteId !== null);
    const upload = useUploadPhoto(owner);
    // Sin elegir, sigue a la etapa de la orden (cambia si la orden avanza).
    const [chosenKind, setKind] = useState<PhotoKind | null>(null);
    const kind = owner.type === 'quote' ? 'quote' : (chosenKind ?? defaultKind);
    const [pending, setPending] = useState<PendingUpload[]>([]);
    const [viewing, setViewing] = useState<string | null>(null);

    const own = photos.data?.pages.flatMap((page) => page.data) ?? [];
    const fromQuote = sourceQuoteId === null ? [] : (quotePhotos.data?.pages.flatMap((page) => page.data) ?? []);
    const all = [...fromQuote, ...own];
    const total = (photos.data?.pages[0]?.meta.total ?? 0) + (sourceQuoteId === null ? 0 : (quotePhotos.data?.pages[0]?.meta.total ?? 0));
    const groups = KIND_ORDER.map((groupKind) => ({ kind: groupKind, photos: all.filter((photo) => photo.kind === groupKind) })).filter(
        (group) => group.photos.length > 0,
    );
    const sending = pending.filter((item) => item.status !== 'failed');
    const failed = pending.filter((item) => item.status === 'failed');

    function change(key: string, changes: Partial<PendingUpload>) {
        setPending((items) => items.map((item) => (item.key === key ? { ...item, ...changes } : item)));
    }

    async function send(item: PendingUpload) {
        change(item.key, { status: 'sending', error: null });
        let image = item.image;

        try {
            image ??= await preparePhoto(item.file);
            await upload.mutateAsync({ image, kind: item.kind, takenAt: item.takenAt, idempotencyKey: item.key });
            setPending((items) => items.filter((other) => other.key !== item.key));
        } catch (error) {
            change(item.key, { status: 'failed', image, error: uploadError(error) });
        }
    }

    async function sendAll(items: PendingUpload[]) {
        for (const item of items) {
            await send(item);
        }
    }

    function pick(event: ChangeEvent<HTMLInputElement>) {
        const files = Array.from(event.target.files ?? []);
        // Así se pueden volver a elegir las mismas.
        event.target.value = '';

        const items = files.map(
            (file): PendingUpload => ({
                key: uuidv7(),
                file,
                kind,
                takenAt: takenAtOf(file),
                image: null,
                status: 'waiting',
                error: null,
            }),
        );

        setPending((current) => [...current, ...items]);
        void sendAll(items);
    }

    // El visor avanza en el orden en que se ven: por tipo y luego por hora.
    const shown = groups.flatMap((group) => group.photos);
    const viewed = shown.find((photo) => photo.id === viewing) ?? null;
    const viewedIndex = viewed === null ? -1 : shown.indexOf(viewed);

    return (
        <Section title={total > 0 ? `Fotos (${total})` : 'Fotos'}>
            <div className="@container space-y-4">
                {owner.type === 'order' && (
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium text-slate-700">Las fotos nuevas son de</legend>
                        <div className="inline-flex rounded-lg border border-slate-300 bg-slate-50 p-1">
                            {ORDER_KINDS.map((option) => (
                                <label
                                    key={option}
                                    className={`flex min-h-11 cursor-pointer items-center rounded-md px-4 text-sm font-medium has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-blue-600 ${
                                        kind === option ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-700'
                                    }`}
                                >
                                    <input
                                        type="radio"
                                        name={`photo-kind-${owner.id}`}
                                        value={option}
                                        checked={kind === option}
                                        onChange={() => setKind(option)}
                                        className="sr-only"
                                    />
                                    {KIND_LABELS[option]}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                )}

                <label className={buttonClass('primary', 'w-full cursor-pointer has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-blue-600 sm:w-auto')}>
                    <input type="file" accept="image/*" multiple onChange={pick} className="sr-only" />
                    Agregar fotos
                </label>

                {sending.length > 0 && (
                    <p role="status" className="flex items-center gap-3 text-slate-700">
                        <span className="size-5 animate-spin rounded-full border-2 border-slate-300 border-t-blue-700" aria-hidden="true" />
                        Subiendo {plural(sending.length, 'foto', 'fotos')}…
                    </p>
                )}

                {failed.length > 0 && (
                    <div role="alert" className="rounded-xl border border-red-200 bg-red-50 p-4 text-red-900">
                        <p className="font-semibold">No se {failed.length === 1 ? 'subió 1 foto' : `subieron ${failed.length} fotos`}</p>
                        <ul className="mt-1 list-disc pl-5">
                            {failed.map((item) => (
                                <li key={item.key}>
                                    {item.file.name}: {item.error}
                                </li>
                            ))}
                        </ul>
                        <div className="mt-3 flex flex-wrap gap-2">
                            <Button onClick={() => void sendAll(failed)}>Reintentar</Button>
                            <Button variant="ghost" onClick={() => setPending((items) => items.filter((item) => item.status !== 'failed'))}>
                                Descartar
                            </Button>
                        </div>
                    </div>
                )}

                {photos.isPending ? (
                    <LoadingState />
                ) : photos.isError ? (
                    <ErrorState error={photos.error} onRetry={() => void photos.refetch()} />
                ) : groups.length === 0 ? (
                    <p className="text-slate-600">
                        Aún no hay fotos.{' '}
                        {owner.type === 'order'
                            ? 'Toma las de recepción al recibir el carro: son la prueba de cómo llegó.'
                            : 'Las del daño ayudan a explicar la cotización.'}
                    </p>
                ) : (
                    groups.map((group) => (
                        <section key={group.kind} aria-label={KIND_LABELS[group.kind]}>
                            {/* En una cotización todas son del mismo tipo. */}
                            {owner.type === 'order' && (
                                <h3 className="mb-2 font-medium text-slate-800">
                                    {KIND_LABELS[group.kind]} <span className="font-normal text-slate-600">({group.photos.length})</span>
                                </h3>
                            )}
                            <ul className="grid grid-cols-3 gap-2 @lg:grid-cols-4 @2xl:grid-cols-6">
                                {group.photos.map((photo) => (
                                    <li key={photo.id}>
                                        <Thumbnail photo={photo} onOpen={() => setViewing(photo.id)} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))
                )}

                {photos.hasNextPage && (
                    <Button className="w-full" onClick={() => void photos.fetchNextPage()} disabled={photos.isFetchingNextPage}>
                        {photos.isFetchingNextPage ? 'Cargando…' : 'Ver más fotos'}
                    </Button>
                )}
            </div>

            {viewed !== null && (
                <PhotoViewer
                    key={viewed.id}
                    photo={viewed}
                    onClose={() => setViewing(null)}
                    onPrevious={viewedIndex > 0 ? () => setViewing(shown[viewedIndex - 1]?.id ?? null) : undefined}
                    onNext={viewedIndex < shown.length - 1 ? () => setViewing(shown[viewedIndex + 1]?.id ?? null) : undefined}
                />
            )}
        </Section>
    );
}

function Thumbnail({ photo, onOpen }: { photo: Photo; onOpen: () => void }) {
    return (
        <button
            type="button"
            onClick={onOpen}
            className="relative block aspect-square w-full overflow-hidden rounded-lg border border-slate-200 bg-slate-100 focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:outline-none"
        >
            <img
                src={photoUrl(photo.id, 'thumbnail')}
                alt={`${KIND_LABELS[photo.kind]}, ${formatDateTime(photo.takenAt)}`}
                loading="lazy"
                // Como la API: Sanctum usa la sesión solo si la petición trae el origen.
                referrerPolicy="origin"
                className="size-full object-cover"
            />
            {photo.visibleToCustomer && (
                <span className="absolute bottom-1 left-1 rounded-full bg-emerald-700 px-2 py-0.5 text-xs font-medium text-white">
                    La ve el cliente
                </span>
            )}
        </button>
    );
}

function PhotoViewer({
    photo,
    onClose,
    onPrevious,
    onNext,
}: {
    photo: Photo;
    onClose: () => void;
    onPrevious: (() => void) | undefined;
    onNext: (() => void) | undefined;
}) {
    const update = useUpdatePhoto();
    const remove = useDeletePhoto();
    const [confirming, setConfirming] = useState(false);
    const error = update.error ?? remove.error;
    // Mientras se guarda, ya con el cambio: en una red lenta el toque se nota al instante.
    const current = update.isPending ? { ...photo, ...update.variables.changes } : photo;

    return (
        <>
            <Sheet
                open
                title={`${KIND_LABELS[current.kind]} · ${formatDateTime(photo.takenAt)}`}
                onClose={onClose}
                footer={
                    <>
                        <Button variant="ghost" className="text-red-700 hover:bg-red-50 sm:mr-auto" onClick={() => setConfirming(true)}>
                            Borrar
                        </Button>
                        <div className="grid grid-cols-2 gap-3 sm:flex">
                            <Button onClick={onPrevious} disabled={onPrevious === undefined}>
                                ‹ Anterior
                            </Button>
                            <Button onClick={onNext} disabled={onNext === undefined}>
                                Siguiente ›
                            </Button>
                        </div>
                        <Button variant="primary" onClick={onClose}>
                            Cerrar
                        </Button>
                    </>
                }
            >
                {/* La foto ocupa lo que dejan los controles: una vertical no los empuja fuera de la vista. */}
                <div className="flex h-full flex-col gap-4">
                    <img
                        src={photoUrl(photo.id, 'full')}
                        alt={`${KIND_LABELS[photo.kind]}, ${formatDateTime(photo.takenAt)}`}
                        referrerPolicy="origin"
                        className="min-h-64 w-full flex-1 rounded-lg bg-slate-100 object-contain"
                    />

                    {error !== null && (
                        <p role="alert" className="rounded-lg bg-red-50 p-3 text-red-900">
                            {isApiError(error) ? (error.detail ?? error.title) : 'No se pudo guardar el cambio.'}
                        </p>
                    )}

                    <CheckboxField
                        name="visibleToCustomer"
                        label="El cliente la ve en el portal"
                        hint="Por omisión, las fotos son solo para el taller."
                        checked={current.visibleToCustomer}
                        onChange={(visibleToCustomer) => update.mutate({ photo, changes: { visibleToCustomer } })}
                    />

                    {photo.kind !== 'quote' && (
                        <SelectField
                            name="kind"
                            label="Es de"
                            options={ORDER_KIND_OPTIONS}
                            emptyLabel="Elige uno"
                            value={current.kind}
                            onChange={(value) => update.mutate({ photo, changes: { kind: value as PhotoKind } })}
                        />
                    )}
                </div>
            </Sheet>

            <ConfirmDialog
                open={confirming}
                title="¿Borrar esta foto?"
                confirmLabel="Borrar foto"
                pending={remove.isPending}
                onConfirm={() =>
                    remove.mutate(photo, {
                        onSuccess: () => {
                            setConfirming(false);
                            onClose();
                        },
                    })
                }
                onCancel={() => setConfirming(false)}
            >
                Se borra del taller y del portal del cliente. No se puede deshacer.
            </ConfirmDialog>
        </>
    );
}
