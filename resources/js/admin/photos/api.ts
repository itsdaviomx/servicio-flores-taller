import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

/** Contrato JSON de /api/v1/…/photos (docs/api.md). */
export type PhotoKind = 'quote' | 'intake' | 'progress' | 'delivery';

export interface Photo {
    id: string;
    vehicleId: string;
    workOrderId: string | null;
    quoteId: string | null;
    kind: PhotoKind;
    width: number;
    height: number;
    bytes: number;
    visibleToCustomer: boolean;
    takenAt: string;
    createdAt: string;
}

/** De quién son las fotos: una orden o una cotización. */
export interface PhotoOwner {
    type: 'order' | 'quote';
    id: string;
}

/** Lo que cambia en `PATCH /photos/{id}`. */
export type PhotoChanges = { kind?: PhotoKind; visibleToCustomer?: boolean };

const PER_PAGE = 60;

export const photoKeys = {
    all: ['photos'] as const,
    forOwner: (owner: PhotoOwner) => [...photoKeys.all, owner.type, owner.id] as const,
};

function ownerPath(owner: PhotoOwner): string {
    return owner.type === 'order' ? `/work-orders/${owner.id}/photos` : `/quotes/${owner.id}/photos`;
}

/** El JPEG de la foto; las `<img>` la piden con la sesión, como la API. */
export function photoUrl(id: string, size: 'full' | 'thumbnail'): string {
    return `/api/v1/photos/${id}/file${size === 'thumbnail' ? '?size=thumbnail' : ''}`;
}

/** Fotos de la orden o cotización, en el orden en que se tomaron. */
export function useOwnerPhotos(owner: PhotoOwner, enabled = true) {
    return useInfiniteQuery({
        queryKey: photoKeys.forOwner(owner),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<Photo>>(ownerPath(owner), { query: { page: pageParam, perPage: PER_PAGE, sort: 'takenAt' }, signal }),
        initialPageParam: 1,
        getNextPageParam: (last) => (last.meta.currentPage < last.meta.lastPage ? last.meta.currentPage + 1 : undefined),
        enabled,
    });
}

export interface PhotoUpload {
    /** Ya reducida en el navegador (o el archivo original si no se pudo). */
    image: Blob;
    kind: PhotoKind;
    takenAt: string | null;
    /** Una por foto elegida: reintentar no la sube dos veces. */
    idempotencyKey: string;
}

export function useUploadPhoto(owner: PhotoOwner) {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (upload: PhotoUpload) => {
            const form = new FormData();
            form.append('file', upload.image, 'foto.jpg');
            form.append('kind', upload.kind);

            if (upload.takenAt !== null) {
                form.append('takenAt', upload.takenAt);
            }

            return (await api.upload<Resource<Photo>>(ownerPath(owner), form, { idempotencyKey: upload.idempotencyKey })).data;
        },
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: photoKeys.forOwner(owner) }),
    });
}

export function useUpdatePhoto() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (input: { photo: Photo; changes: PhotoChanges }) =>
            (await api.patch<Resource<Photo>>(`/photos/${input.photo.id}`, input.changes)).data,
        // Sigue pendiente hasta que llega la lista nueva: el visor muestra el cambio sin parpadeo.
        onSuccess: () => queryClient.invalidateQueries({ queryKey: photoKeys.all }),
    });
}

export function useDeletePhoto() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (photo: Photo) => api.delete(`/photos/${photo.id}`),
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: photoKeys.all }),
    });
}
