import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

import { orderKeys, type WorkOrderStatus } from '../orders/api';

/** Contrato JSON de colaboradores y asignaciones (docs/api.md). Dinero como texto decimal, con IVA. */
export type Specialty = 'bodywork' | 'paint' | 'mechanical' | 'upholstery' | 'glass' | 'other';

/** `collaborator`: el carro sale a su taller; `shop`: el maestro viene. */
export type VehicleLocation = 'collaborator' | 'shop';

export type AssignmentStatus = 'open' | 'done' | 'cancelled';

export interface Collaborator {
    id: string;
    contactName: string;
    workshopName: string | null;
    specialty: Specialty;
    phone: string | null;
    whatsapp: string | null;
    address: string | null;
    mapsUrl: string | null;
    notes: string | null;
    active: boolean;
    /** Cuántos trabajos tiene abiertos. */
    openAssignments: number;
    createdAt: string;
    updatedAt: string;
}

/** Lo que trae cada asignación de su colaborador. */
export type CollaboratorSummary = Pick<
    Collaborator,
    'id' | 'contactName' | 'workshopName' | 'specialty' | 'phone' | 'whatsapp'
>;

export interface Assignment {
    id: string;
    workOrder: { id: string; number: string; status: WorkOrderStatus };
    customerName: string;
    vehicle: { make: string; model: string; year: number | null; plate: string | null };
    collaborator: CollaboratorSummary;
    scope: string;
    vehicleLocation: VehicleLocation;
    status: AssignmentStatus;
    sentOn: string;
    expectedBackOn: string | null;
    finishedOn: string | null;
    agreedCost: string | null;
    notes: string | null;
    cancelledAt: string | null;
    cancellationReason: string | null;
    version: number;
    createdAt: string;
    updatedAt: string;
}

/** Cuerpo de escritura: null borra el valor. */
// Tipo, no interfaz: el Merge Patch del cliente pide un objeto indexable.
export type CollaboratorFields = Partial<
    Record<'contactName' | 'workshopName' | 'specialty' | 'phone' | 'whatsapp' | 'address' | 'mapsUrl' | 'notes', string | null>
> & { active?: boolean };

export type AssignmentFields = Record<
    'collaboratorId' | 'scope' | 'vehicleLocation' | 'sentOn' | 'expectedBackOn' | 'agreedCost' | 'notes',
    string | null
>;

/** Qué colaboradores mostrar: los que reciben trabajos, los pausados o todos. */
export type CollaboratorStatus = 'active' | 'inactive' | 'all';
export type CollaboratorSort = 'name' | 'workshopName' | '-createdAt';

/** Dónde se hace lo abierto: todo, los carros que salieron o los maestros que vinieron. */
export type LocationFilter = 'all' | VehicleLocation;
export type AssignmentSort = 'expectedBackOn' | '-sentOn';

const PER_PAGE = 25;
/** El máximo que da la API por página. */
const MAX_PAGE = 100;

const ACTIVE_FILTER: Record<CollaboratorStatus, string | undefined> = {
    active: 'true',
    inactive: 'false',
    all: undefined,
};

export const collaboratorKeys = {
    all: ['collaborators'] as const,
    lists: () => [...collaboratorKeys.all, 'list'] as const,
    list: (filters: Record<string, string>) => [...collaboratorKeys.lists(), filters] as const,
    detail: (id: string) => [...collaboratorKeys.all, 'detail', id] as const,
};

export const assignmentKeys = {
    all: ['assignments'] as const,
    forOrder: (orderId: string) => [...assignmentKeys.all, 'order', orderId] as const,
    list: (filters: Record<string, string>) => [...assignmentKeys.all, 'list', filters] as const,
};

function nextPage(last: Paginated<unknown>): number | undefined {
    return last.meta.currentPage < last.meta.lastPage ? last.meta.currentPage + 1 : undefined;
}

export function useCollaboratorList(q: string, status: CollaboratorStatus, specialty: Specialty | 'all', sort: CollaboratorSort) {
    return useInfiniteQuery({
        queryKey: collaboratorKeys.list({ q, status, specialty, sort }),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<Collaborator>>('/collaborators', {
                query: {
                    page: pageParam,
                    perPage: PER_PAGE,
                    q,
                    sort,
                    'filter[active]': ACTIVE_FILTER[status],
                    'filter[specialty]': specialty === 'all' ? undefined : specialty,
                },
                signal,
            }),
        initialPageParam: 1,
        getNextPageParam: nextPage,
        placeholderData: keepPreviousData,
    });
}

/** A quién se le puede mandar trabajo: los activos, por nombre. Un taller tiene pocos. */
export function useAssignableCollaborators() {
    return useQuery({
        queryKey: collaboratorKeys.list({ picker: 'active' }),
        queryFn: async ({ signal }) =>
            (
                await api.get<Paginated<Collaborator>>('/collaborators', {
                    query: { perPage: MAX_PAGE, sort: 'name', 'filter[active]': 'true' },
                    signal,
                })
            ).data,
    });
}

export function useCollaborator(id: string) {
    return useQuery({
        queryKey: collaboratorKeys.detail(id),
        queryFn: async ({ signal }) => (await api.get<Resource<Collaborator>>(`/collaborators/${id}`, { signal })).data,
    });
}

/**
 * Alta (POST, el servidor asigna el ID) o cambios (PATCH). Como el catálogo,
 * se capturan en el taller con conexión.
 */
export function useSaveCollaborator() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async ({ id, fields }: { id: string | null; fields: CollaboratorFields }) =>
            (id === null
                ? await api.post<Resource<Collaborator>>('/collaborators', fields)
                : await api.patch<Resource<Collaborator>>(`/collaborators/${id}`, fields)
            ).data,
        onSuccess: (collaborator) => {
            queryClient.setQueryData(collaboratorKeys.detail(collaborator.id), collaborator);
            void queryClient.invalidateQueries({ queryKey: collaboratorKeys.lists() });
            // Su nombre sale en las asignaciones y en "con quién está el carro".
            void queryClient.invalidateQueries({ queryKey: assignmentKeys.all });
            void queryClient.invalidateQueries({ queryKey: orderKeys.all });
        },
    });
}

export function useDeleteCollaborator() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (id: string) => api.delete(`/collaborators/${id}`),
        onSuccess: (_, id) => {
            queryClient.removeQueries({ queryKey: collaboratorKeys.detail(id) });
            void queryClient.invalidateQueries({ queryKey: collaboratorKeys.lists() });
        },
    });
}

/** Las de una orden, de la primera a la última, cerradas incluidas. */
export function useOrderAssignments(orderId: string) {
    return useQuery({
        queryKey: assignmentKeys.forOrder(orderId),
        queryFn: ({ signal }) =>
            api.get<Paginated<Assignment>>(`/work-orders/${orderId}/assignments`, {
                query: { perPage: MAX_PAGE, sort: 'sentOn' },
                signal,
            }),
    });
}

/** Lo que está con cada maestro ahora: "¿dónde están los carros?". */
export function useOpenAssignments(location: LocationFilter, sort: AssignmentSort) {
    return useInfiniteQuery({
        queryKey: assignmentKeys.list({ open: 'true', location, sort }),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<Assignment>>('/assignments', {
                query: {
                    page: pageParam,
                    perPage: PER_PAGE,
                    sort,
                    'filter[open]': 'true',
                    'filter[vehicleLocation]': location === 'all' ? undefined : location,
                },
                signal,
            }),
        initialPageParam: 1,
        getNextPageParam: nextPage,
        placeholderData: keepPreviousData,
    });
}

/** Todo lo que se le ha mandado a un colaborador, lo más reciente primero. */
export function useCollaboratorAssignments(collaboratorId: string) {
    return useInfiniteQuery({
        queryKey: assignmentKeys.list({ collaboratorId }),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<Assignment>>('/assignments', {
                query: { page: pageParam, perPage: 10, sort: '-sentOn', 'filter[collaboratorId]': collaboratorId },
                signal,
            }),
        initialPageParam: 1,
        getNextPageParam: nextPage,
    });
}

/**
 * Una asignación nueva o cambiada mueve el carro (la orden y sus listas) y
 * los trabajos abiertos de cada colaborador.
 */
function useRefreshAfterAssignment() {
    const queryClient = useQueryClient();

    return (assignment: Assignment) => {
        void queryClient.invalidateQueries({ queryKey: assignmentKeys.all });
        void queryClient.invalidateQueries({ queryKey: collaboratorKeys.all });
        void queryClient.invalidateQueries({ queryKey: orderKeys.detail(assignment.workOrder.id) });
        void queryClient.invalidateQueries({ queryKey: orderKeys.lists() });
    };
}

/** `"v3"`: la versión que se está viendo, para `If-Match`. */
function entityTag(assignment: Pick<Assignment, 'version'>): string {
    return `"v${assignment.version}"`;
}

/**
 * Manda trabajo a un colaborador. La clave de idempotencia es del panel: si
 * "Mandar" se repite tras un corte de red, no se registra dos veces.
 */
export function useAssignWork() {
    const refresh = useRefreshAfterAssignment();

    return useMutation({
        mutationFn: async (input: { orderId: string; fields: AssignmentFields; idempotencyKey: string }) =>
            (
                await api.post<Resource<Assignment>>(`/work-orders/${input.orderId}/assignments`, input.fields, {
                    idempotencyKey: input.idempotencyKey,
                })
            ).data,
        onSuccess: refresh,
    });
}

export function useUpdateAssignment() {
    const refresh = useRefreshAfterAssignment();

    return useMutation({
        mutationFn: async (input: { assignment: Assignment; changes: Partial<AssignmentFields> }) =>
            (
                await api.patch<Resource<Assignment>>(`/assignments/${input.assignment.id}`, input.changes, {
                    ifMatch: entityTag(input.assignment),
                })
            ).data,
        onSuccess: refresh,
    });
}

/** El carro regresó o el maestro acabó, el día indicado. */
export function useFinishAssignment() {
    const refresh = useRefreshAfterAssignment();

    return useMutation({
        mutationFn: async (input: { assignment: Assignment; finishedOn: string | null }) =>
            (
                await api.post<Resource<Assignment>>(
                    `/assignments/${input.assignment.id}/completion`,
                    { finishedOn: input.finishedOn },
                    { ifMatch: entityTag(input.assignment) },
                )
            ).data,
        onSuccess: refresh,
    });
}

export function useCancelAssignment() {
    const refresh = useRefreshAfterAssignment();

    return useMutation({
        mutationFn: async (input: { assignment: Assignment; reason: string }) =>
            (
                await api.post<Resource<Assignment>>(
                    `/assignments/${input.assignment.id}/cancellation`,
                    { reason: input.reason },
                    { ifMatch: entityTag(input.assignment) },
                )
            ).data,
        onSuccess: refresh,
    });
}
