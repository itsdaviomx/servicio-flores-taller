import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

import { quoteKeys } from '../quotes/api';

/** Links del portal del cliente, del lado del taller (docs/api.md). */
export interface PortalLink {
    id: string;
    quoteId: string | null;
    workOrderId: string | null;
    active: boolean;
    createdAt: string;
    lastUsedAt: string | null;
    revokedAt: string | null;
    /** null mientras el trabajo sigue abierto. */
    expiresAt: string | null;
}

/** Solo en la respuesta del alta: el link completo, con el token. */
export interface CreatedPortalLink extends PortalLink {
    url: string;
}

/** De qué trabajo son los links: una cotización o una orden. */
export interface LinkOwner {
    type: 'quote' | 'order';
    id: string;
}

const linkKeys = {
    all: ['portal-links'] as const,
    forOwner: (owner: LinkOwner) => [...linkKeys.all, owner.type, owner.id] as const,
};

function ownerPath(owner: LinkOwner): string {
    return owner.type === 'order' ? `/work-orders/${owner.id}/links` : `/quotes/${owner.id}/links`;
}

/** Los links del trabajo (también los de su cotización u orden), el más nuevo primero. */
export function useOwnerLinks(owner: LinkOwner) {
    return useQuery({
        queryKey: linkKeys.forOwner(owner),
        queryFn: ({ signal }) => api.get<Paginated<PortalLink>>(ownerPath(owner), { query: { perPage: 20 }, signal }),
    });
}

export function useCreateLink(owner: LinkOwner) {
    const queryClient = useQueryClient();

    return useMutation({
        // Sin Idempotency-Key: así el token nunca se guarda en la tabla de respuestas.
        mutationFn: async () => (await api.post<Resource<CreatedPortalLink>>(ownerPath(owner), {})).data,
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: linkKeys.all });

            // Un borrador queda enviado al generar el link.
            if (owner.type === 'quote') {
                void queryClient.invalidateQueries({ queryKey: quoteKeys.all });
            }
        },
    });
}

export function useRevokeLink() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (link: PortalLink) => api.delete(`/portal-links/${link.id}`),
        onSuccess: () => queryClient.invalidateQueries({ queryKey: linkKeys.all }),
    });
}
