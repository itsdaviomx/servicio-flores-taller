import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

/** Contrato JSON de /api/v1/customers y /api/v1/vehicles (docs/api.md). */
export interface Vehicle {
    id: string;
    customerId: string;
    customerName: string;
    make: string;
    model: string;
    year: number | null;
    color: string | null;
    paintCode: string | null;
    plate: string | null;
    vin: string | null;
    notes: string | null;
    createdAt: string;
    updatedAt: string;
}

export interface Customer {
    id: string;
    name: string;
    phone: string | null;
    whatsapp: string | null;
    email: string | null;
    notes: string | null;
    taxId: string | null;
    legalName: string | null;
    taxRegime: string | null;
    taxZip: string | null;
    cfdiUse: string | null;
    vehicleCount: number;
    createdAt: string;
    updatedAt: string;
    vehicles?: Vehicle[];
}

export type CustomerSort = 'name' | '-createdAt';
export type VehicleSort = '-createdAt' | 'make' | '-year';

/** Cuerpo de escritura: texto o null (null borra el valor). */
export type WriteFields = Record<string, string | number | null>;

const PER_PAGE = 25;

export const customerKeys = {
    all: ['customers'] as const,
    lists: () => [...customerKeys.all, 'list'] as const,
    list: (q: string, sort: CustomerSort) => [...customerKeys.lists(), { q, sort }] as const,
    detail: (id: string) => [...customerKeys.all, 'detail', id] as const,
};

export const vehicleKeys = {
    all: ['vehicles'] as const,
    lists: () => [...vehicleKeys.all, 'list'] as const,
    list: (q: string, sort: VehicleSort) => [...vehicleKeys.lists(), { q, sort }] as const,
    detail: (id: string) => [...vehicleKeys.all, 'detail', id] as const,
};

function nextPage(last: Paginated<unknown>): number | undefined {
    return last.meta.currentPage < last.meta.lastPage ? last.meta.currentPage + 1 : undefined;
}

export function useCustomerList(q: string, sort: CustomerSort) {
    return useInfiniteQuery({
        queryKey: customerKeys.list(q, sort),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<Customer>>('/customers', { query: { page: pageParam, perPage: PER_PAGE, q, sort }, signal }),
        initialPageParam: 1,
        getNextPageParam: nextPage,
        placeholderData: keepPreviousData,
    });
}

export function useVehicleList(q: string, sort: VehicleSort) {
    return useInfiniteQuery({
        queryKey: vehicleKeys.list(q, sort),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<Vehicle>>('/vehicles', { query: { page: pageParam, perPage: PER_PAGE, q, sort }, signal }),
        initialPageParam: 1,
        getNextPageParam: nextPage,
        placeholderData: keepPreviousData,
    });
}

/** Cliente con sus vehículos. */
export function useCustomer(id: string) {
    return useQuery({
        queryKey: customerKeys.detail(id),
        queryFn: async ({ signal }) =>
            (await api.get<Resource<Customer>>(`/customers/${id}`, { query: { include: 'vehicles' }, signal })).data,
    });
}

export function useVehicle(id: string) {
    return useQuery({
        queryKey: vehicleKeys.detail(id),
        queryFn: async ({ signal }) => (await api.get<Resource<Vehicle>>(`/vehicles/${id}`, { signal })).data,
    });
}

/**
 * Altas y cambios. Las altas usan PUT con un UUID generado en el iPad:
 * repetir la petición (red inestable, doble toque) no duplica el registro.
 */
export function useSaveCustomer() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async ({ id, create, fields }: { id: string; create: boolean; fields: WriteFields }) =>
            (create
                ? await api.put<Resource<Customer>>(`/customers/${id}`, fields)
                : await api.patch<Resource<Customer>>(`/customers/${id}`, fields)
            ).data,
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: customerKeys.all });
            // Los vehículos muestran el nombre del dueño.
            void queryClient.invalidateQueries({ queryKey: vehicleKeys.all });
        },
    });
}

export function useDeleteCustomer() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (id: string) => api.delete(`/customers/${id}`),
        onSuccess: (_, id) => {
            queryClient.removeQueries({ queryKey: customerKeys.detail(id) });
            void queryClient.invalidateQueries({ queryKey: customerKeys.lists() });
            // Sus vehículos también se dieron de baja.
            void queryClient.invalidateQueries({ queryKey: vehicleKeys.all });
        },
    });
}

export function useSaveVehicle() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async ({ id, create, fields }: { id: string; create: boolean; fields: WriteFields }) =>
            (create
                ? await api.put<Resource<Vehicle>>(`/vehicles/${id}`, fields)
                : await api.patch<Resource<Vehicle>>(`/vehicles/${id}`, fields)
            ).data,
        onSuccess: (vehicle) => {
            queryClient.setQueryData(vehicleKeys.detail(vehicle.id), vehicle);
            void queryClient.invalidateQueries({ queryKey: vehicleKeys.lists() });
            // Cambia la lista de vehículos y el conteo del dueño.
            void queryClient.invalidateQueries({ queryKey: customerKeys.all });
        },
    });
}

export function useDeleteVehicle() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (vehicle: Vehicle) => api.delete(`/vehicles/${vehicle.id}`),
        onSuccess: (_, vehicle) => {
            queryClient.removeQueries({ queryKey: vehicleKeys.detail(vehicle.id) });
            void queryClient.invalidateQueries({ queryKey: vehicleKeys.lists() });
            void queryClient.invalidateQueries({ queryKey: customerKeys.all });
        },
    });
}
