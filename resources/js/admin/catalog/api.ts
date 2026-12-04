import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

/** Contrato JSON de /api/v1/services (docs/api.md). */
export interface Service {
    id: string;
    name: string;
    category: string;
    /** Precio sugerido con IVA, como texto decimal ("1250.00"). */
    referencePrice: string | null;
    sortOrder: number;
    active: boolean;
    createdAt: string;
    updatedAt: string;
}

/** Qué servicios mostrar: todos, los que se ofrecen al cotizar o los pausados. */
export type ServiceStatus = 'all' | 'active' | 'inactive';

/** Cuerpo de escritura: null borra el precio o regresa el orden a 0. */
export type ServiceFields = Partial<Record<'name' | 'category' | 'referencePrice', string | null>> & {
    sortOrder?: number | string | null;
    active?: boolean;
};

// Un taller tiene decenas de servicios: casi siempre llegan en una página.
const PER_PAGE = 100;

const ACTIVE_FILTER: Record<ServiceStatus, string | undefined> = {
    all: undefined,
    active: 'true',
    inactive: 'false',
};

export const serviceKeys = {
    all: ['services'] as const,
    lists: () => [...serviceKeys.all, 'list'] as const,
    list: (q: string, status: ServiceStatus) => [...serviceKeys.lists(), { q, status }] as const,
    detail: (id: string) => [...serviceKeys.all, 'detail', id] as const,
};

/** Ordenada como se ofrece al cotizar: categoría, orden y nombre. */
export function useServiceList(q: string, status: ServiceStatus) {
    return useInfiniteQuery({
        queryKey: serviceKeys.list(q, status),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<Service>>('/services', {
                query: { page: pageParam, perPage: PER_PAGE, q, 'filter[active]': ACTIVE_FILTER[status] },
                signal,
            }),
        initialPageParam: 1,
        getNextPageParam: (last) =>
            last.meta.currentPage < last.meta.lastPage ? last.meta.currentPage + 1 : undefined,
        placeholderData: keepPreviousData,
    });
}

/**
 * Categorías ya usadas, para sugerirlas al capturar. Salen de la primera
 * página de la lista completa (la misma caché que la pantalla del catálogo).
 */
export function useServiceCategories(): string[] {
    const list = useServiceList('', 'all');
    const services = list.data?.pages[0]?.data ?? [];

    return [...new Set(services.map((service) => service.category))];
}

export function useService(id: string) {
    return useQuery({
        queryKey: serviceKeys.detail(id),
        queryFn: async ({ signal }) => (await api.get<Resource<Service>>(`/services/${id}`, { signal })).data,
    });
}

/**
 * Alta (POST, el servidor asigna el ID) o cambios (PATCH). El catálogo se
 * edita en el taller con conexión, así que no usa PUT con ID del iPad.
 */
export function useSaveService() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async ({ id, fields }: { id: string | null; fields: ServiceFields }) =>
            (id === null
                ? await api.post<Resource<Service>>('/services', fields)
                : await api.patch<Resource<Service>>(`/services/${id}`, fields)
            ).data,
        onSuccess: (service) => {
            queryClient.setQueryData(serviceKeys.detail(service.id), service);
            void queryClient.invalidateQueries({ queryKey: serviceKeys.lists() });
        },
    });
}

export function useDeleteService() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (id: string) => api.delete(`/services/${id}`),
        onSuccess: (_, id) => {
            queryClient.removeQueries({ queryKey: serviceKeys.detail(id) });
            void queryClient.invalidateQueries({ queryKey: serviceKeys.lists() });
        },
    });
}
