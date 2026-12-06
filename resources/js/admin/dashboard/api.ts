import { useQuery } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

import { assignmentKeys, type Assignment } from '../collaborators/api';
import { orderFilterQuery, orderKeys, type OrderFilter, type OrderSort, type WorkOrder } from '../orders/api';

/** Etapas en que el carro sigue en el taller. */
export type OpenStatus = 'received' | 'bodywork' | 'prep' | 'paint' | 'finishing' | 'ready';

/** Lo que falta cobrar a varias órdenes juntas. */
export interface OutstandingBalance {
    amount: string;
    orders: number;
}

/** Contrato de GET /api/v1/dashboard (docs/api.md): los números de hoy en el taller. */
export interface Dashboard {
    /** El día del taller con que se calculó, "AAAA-MM-DD". */
    date: string;
    inShop: number;
    byStatus: Record<OpenStatus, number>;
    onHold: number;
    overdue: number;
    dueToday: number;
    atCollaborators: { vehicles: number; late: number };
    receivable: OutstandingBalance;
    deliveredOwing: OutstandingBalance;
}

/** Cuántas filas muestra cada lista del Inicio; el resto, en su pantalla. */
export const PREVIEW_SIZE = 5;

// El Inicio se vuelve a pedir cada vez que se abre o se regresa a la app:
// lo cambian las órdenes, los pagos y los colaboradores, también desde otro equipo.
const fresh = { staleTime: 0 } as const;

export function useDashboard() {
    return useQuery({
        queryKey: ['dashboard'],
        queryFn: async ({ signal }) => (await api.get<Resource<Dashboard>>('/dashboard', { signal })).data,
        ...fresh,
    });
}

/** Las primeras órdenes de un filtro; bajo las listas de órdenes, para que un cambio las refresque. */
export function useOrderPreview(filter: OrderFilter, sort: OrderSort) {
    return useQuery({
        queryKey: [...orderKeys.lists(), 'preview', { filter, sort }],
        queryFn: ({ signal }) =>
            api.get<Paginated<WorkOrder>>('/work-orders', {
                query: { perPage: PREVIEW_SIZE, sort, ...orderFilterQuery(filter) },
                signal,
            }),
        ...fresh,
    });
}

/** Los carros que están en el taller de un colaborador, los que regresan primero arriba. */
export function useVehiclesOutPreview() {
    return useQuery({
        queryKey: assignmentKeys.list({ open: 'true', location: 'collaborator', sort: 'expectedBackOn', preview: 'true' }),
        queryFn: ({ signal }) =>
            api.get<Paginated<Assignment>>('/assignments', {
                query: {
                    perPage: PREVIEW_SIZE,
                    sort: 'expectedBackOn',
                    'filter[open]': 'true',
                    'filter[vehicleLocation]': 'collaborator',
                },
                signal,
            }),
        ...fresh,
    });
}
