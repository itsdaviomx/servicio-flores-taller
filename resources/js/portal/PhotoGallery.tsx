import { useState } from 'react';

import { formatDateTime } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { Sheet } from '@/shared/ui/Sheet';

import { photoUrl, type PhotoKind, type PortalPhoto } from './api';
import { PHOTO_KIND_LABELS } from './labels';
import { Card } from './parts';

const KIND_ORDER: readonly PhotoKind[] = ['quote', 'intake', 'progress', 'delivery'];

/** Las fotos que el taller marcó para el cliente, agrupadas como se tomaron. */
export function PhotoGallery({ photos }: { photos: PortalPhoto[] }) {
    const [viewing, setViewing] = useState<string | null>(null);
    const groups = KIND_ORDER.map((kind) => ({ kind, photos: photos.filter((photo) => photo.kind === kind) })).filter(
        (group) => group.photos.length > 0,
    );
    // El visor recorre las fotos en el orden en que se ven en la cuadrícula.
    const shown = groups.flatMap((group) => group.photos);
    const index = shown.findIndex((photo) => photo.id === viewing);
    const viewed = shown[index] ?? null;

    return (
        <Card title="Fotos">
            <div className="space-y-5">
                {groups.map((group) => (
                    <section key={group.kind} aria-label={PHOTO_KIND_LABELS[group.kind]}>
                        {groups.length > 1 && (
                            <h3 className="mb-2 font-medium text-slate-800">{PHOTO_KIND_LABELS[group.kind]}</h3>
                        )}
                        <ul className="grid grid-cols-3 gap-2">
                            {group.photos.map((photo) => (
                                <li key={photo.id}>
                                    <button
                                        type="button"
                                        onClick={() => setViewing(photo.id)}
                                        className="block aspect-square w-full overflow-hidden rounded-lg bg-slate-100 focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:outline-none"
                                    >
                                        <img
                                            src={photoUrl(photo.id, 'thumbnail')}
                                            alt={`${PHOTO_KIND_LABELS[photo.kind]}, ${formatDateTime(photo.takenAt)}`}
                                            loading="lazy"
                                            // Sanctum usa la sesión solo si la petición trae el origen.
                                            referrerPolicy="origin"
                                            className="size-full object-cover"
                                        />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>

            {viewed !== null && (
                <Sheet
                    open
                    title={`${PHOTO_KIND_LABELS[viewed.kind]} · ${formatDateTime(viewed.takenAt)}`}
                    onClose={() => setViewing(null)}
                    footer={
                        <>
                            {shown.length > 1 && (
                                <div className="grid grid-cols-2 gap-3 sm:mr-auto sm:flex">
                                    <Button onClick={() => setViewing(shown[index - 1]?.id ?? null)} disabled={index === 0}>
                                        ‹ Anterior
                                    </Button>
                                    <Button
                                        onClick={() => setViewing(shown[index + 1]?.id ?? null)}
                                        disabled={index === shown.length - 1}
                                    >
                                        Siguiente ›
                                    </Button>
                                </div>
                            )}
                            <Button variant="primary" onClick={() => setViewing(null)}>
                                Cerrar
                            </Button>
                        </>
                    }
                >
                    <img
                        key={viewed.id}
                        src={photoUrl(viewed.id, 'full')}
                        alt={`${PHOTO_KIND_LABELS[viewed.kind]}, ${formatDateTime(viewed.takenAt)}`}
                        referrerPolicy="origin"
                        className="h-full min-h-64 w-full rounded-lg bg-slate-100 object-contain"
                    />
                </Sheet>
            )}
        </Card>
    );
}
