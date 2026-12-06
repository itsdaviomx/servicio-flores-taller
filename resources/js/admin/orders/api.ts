import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

import { quoteKeys, type QuoteItem, type QuoteItemFields } from '../quotes/api';

/** Contrato JSON de /api/v1/work-orders (docs/api.md). Dinero y cantidades como texto decimal. */
export type WorkOrderStatus =
    | 'received'
    | 'bodywork'
    | 'prep'
    | 'paint'
    | 'finishing'
    | 'ready'
    | 'delivered'
    | 'cancelled';

export type HoldReason = 'parts' | 'authorization';

/** La asignación abierta que sacó el carro del taller: con quién está y desde cuándo. */
export interface OffsiteAssignment {
    assignmentId: string;
    collaboratorId: string;
    contactName: string;
    workshopName: string | null;
    sentOn: string;
    expectedBackOn: string | null;
}

export interface WorkOrder {
    id: string;
    number: string;
    status: WorkOrderStatus;
    holdReason: HoldReason | null;
    quoteId: string | null;
    quoteNumber: string | null;
    customerId: string;
    customerName: string;
    vehicleId: string;
    vehicle: { make: string; model: string; year: number | null; plate: string | null };
    receivedAt: string;
    promisedOn: string | null;
    deliveredAt: string | null;
    mileage: number | null;
    /** Gasolina en octavos: 0 vacío, 8 lleno. */
    fuelEighths: number | null;
    existingDamage: string | null;
    belongings: string | null;
    subtotal: string;
    discount: string;
    total: string;
    /** Suma de los pagos no cancelados. */
    paid: string;
    /** `total − paid`; negativo si se pagó de más. */
    balance: string;
    /** null si el carro está en el taller. */
    atCollaborator: OffsiteAssignment | null;
    notes: string | null;
    version: number;
    createdAt: string;
    updatedAt: string;
    /** Solo en el detalle. Mismo contrato que las partidas de cotización. */
    items?: QuoteItem[];
}

export interface StatusChange {
    /** null en el primero: al recibir el carro no hay etapa anterior. */
    fromStatus: WorkOrderStatus | null;
    toStatus: WorkOrderStatus;
    holdReason: HoldReason | null;
    note: string | null;
    visibleToCustomer: boolean;
    changedAt: string;
}

/**
 * `open` = las que siguen en el taller; `overdue` = abiertas con la entrega ya
 * pasada; `owing` = no canceladas con saldo pendiente, entregadas incluidas;
 * `deliveredOwing` = el carro ya se fue y falta cobrar; `atCollaborator` = el
 * carro está con un colaborador.
 */
export type OrderFilter = 'open' | 'overdue' | 'owing' | 'deliveredOwing' | 'atCollaborator' | 'all' | WorkOrderStatus;
export type OrderSort = '-receivedAt' | 'promisedOn' | '-number' | '-total';

/** Recepción, entrega estimada, descuento y notas tal como se envían. */
// Tipo, no interfaz: el Merge Patch del cliente pide un objeto indexable.
export type WorkOrderDetailFields = {
    promisedOn?: string | null;
    /** Entero; si lo capturado no es un número, va como texto y el servidor lo señala. */
    mileage?: number | string | null;
    fuelEighths?: number | null;
    existingDamage?: string | null;
    belongings?: string | null;
    notes?: string | null;
    discount?: string | null;
};

export type NewWorkOrderFields = WorkOrderDetailFields & { vehicleId: string | null; items: QuoteItemFields[] };

/** Merge Patch: lo que cambió y, si cambiaron, todas las partidas. */
export type WorkOrderChanges = WorkOrderDetailFields & { items?: QuoteItemFields[] };

export interface StageChangeFields {
    status: WorkOrderStatus;
    holdReason: HoldReason | null;
    note: string | null;
    visibleToCustomer: boolean;
}

const PER_PAGE = 25;

export const orderKeys = {
    all: ['work-orders'] as const,
    lists: () => [...orderKeys.all, 'list'] as const,
    list: (filters: { q: string; filter: OrderFilter; sort: OrderSort }) => [...orderKeys.lists(), filters] as const,
    detail: (id: string) => [...orderKeys.all, 'detail', id] as const,
    history: (id: string) => [...orderKeys.all, 'history', id] as const,
};

/** `"v3"`: la versión que se está editando, para `If-Match`. */
function entityTag(order: Pick<WorkOrder, 'version'>): string {
    return `"v${order.version}"`;
}

/** El filtro de la lista como parámetros de `/work-orders`. */
export function orderFilterQuery(filter: OrderFilter): Record<string, string> {
    if (filter === 'all') {
        return {};
    }

    if (filter === 'deliveredOwing') {
        return { 'filter[status]': 'delivered', 'filter[owing]': 'true' };
    }

    if (filter === 'atCollaborator') {
        return { 'filter[location]': 'collaborator' };
    }

    // El servidor ya limita las atrasadas a las abiertas y las que deben a las no canceladas.
    if (filter === 'overdue' || filter === 'owing') {
        return { [`filter[${filter}]`]: 'true' };
    }

    return { 'filter[status]': filter };
}

export function useOrderList(q: string, filter: OrderFilter, sort: OrderSort) {
    return useInfiniteQuery({
        queryKey: orderKeys.list({ q, filter, sort }),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<WorkOrder>>('/work-orders', {
                query: { page: pageParam, perPage: PER_PAGE, q, sort, ...orderFilterQuery(filter) },
                signal,
            }),
        initialPageParam: 1,
        getNextPageParam: (last) =>
            last.meta.currentPage < last.meta.lastPage ? last.meta.currentPage + 1 : undefined,
        placeholderData: keepPreviousData,
    });
}

export function useOrder(id: string) {
    return useQuery({
        queryKey: orderKeys.detail(id),
        queryFn: async ({ signal }) => (await api.get<Resource<WorkOrder>>(`/work-orders/${id}`, { signal })).data,
    });
}

/** Historial de etapas, del más reciente al primero. */
export function useStatusHistory(id: string) {
    return useInfiniteQuery({
        queryKey: orderKeys.history(id),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<StatusChange>>(`/work-orders/${id}/status-changes`, {
                query: { page: pageParam, perPage: 20, sort: '-changedAt' },
                signal,
            }),
        initialPageParam: 1,
        getNextPageParam: (last) =>
            last.meta.currentPage < last.meta.lastPage ? last.meta.currentPage + 1 : undefined,
    });
}

/** Lo que una orden nueva o cambiada deja viejo en la caché. */
function useStoreOrder() {
    const queryClient = useQueryClient();

    return (order: WorkOrder) => {
        queryClient.setQueryData(orderKeys.detail(order.id), order);
        void queryClient.invalidateQueries({ queryKey: orderKeys.lists() });
        void queryClient.invalidateQueries({ queryKey: orderKeys.history(order.id) });
    };
}

/**
 * Alta de una orden sin cotización. La clave de idempotencia es del
 * formulario: si "Guardar" se repite tras un corte de red, no se abren dos.
 */
export function useCreateOrder() {
    const store = useStoreOrder();

    return useMutation({
        mutationFn: async (input: { fields: NewWorkOrderFields; idempotencyKey: string }) =>
            (await api.post<Resource<WorkOrder>>('/work-orders', input.fields, { idempotencyKey: input.idempotencyKey }))
                .data,
        onSuccess: store,
    });
}

/** El carro de una cotización aceptada llega: la orden copia sus partidas. */
export function useReceiveQuote() {
    const store = useStoreOrder();
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (input: { quoteId: string; fields: WorkOrderDetailFields; idempotencyKey: string }) =>
            (
                await api.post<Resource<WorkOrder>>(`/quotes/${input.quoteId}/work-order`, input.fields, {
                    idempotencyKey: input.idempotencyKey,
                })
            ).data,
        onSuccess: (order, input) => {
            store(order);
            // La cotización ahora dice a qué orden pasó.
            void queryClient.invalidateQueries({ queryKey: quoteKeys.detail(input.quoteId) });
        },
    });
}

export function useUpdateOrder() {
    const store = useStoreOrder();

    return useMutation({
        mutationFn: async (input: { order: WorkOrder; changes: WorkOrderChanges }) =>
            (
                await api.patch<Resource<WorkOrder>>(`/work-orders/${input.order.id}`, input.changes, {
                    ifMatch: entityTag(input.order),
                })
            ).data,
        onSuccess: store,
    });
}

/** Nueva etapa o espera, sobre la versión que se está viendo. */
export function useChangeStage() {
    const store = useStoreOrder();

    return useMutation({
        mutationFn: async (input: { order: WorkOrder; change: StageChangeFields }) =>
            (
                await api.post<Resource<WorkOrder>>(`/work-orders/${input.order.id}/status-changes`, input.change, {
                    ifMatch: entityTag(input.order),
                })
            ).data,
        onSuccess: store,
    });
}
