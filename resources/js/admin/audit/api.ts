import { useInfiniteQuery } from '@tanstack/react-query';

import { api, type Paginated } from '@/shared/api/client';

/** La bitácora (docs/api.md, "Bitácora"): solo se consulta. */
export type AuditEntity = 'customer' | 'vehicle' | 'quote' | 'work_order' | 'payment' | 'assignment' | 'portal_link' | 'photo';

export type AuditAction = 'created' | 'updated' | 'deleted' | 'cancelled' | 'accepted' | 'rejected' | 'revoked';

export interface AuditChange {
    field: string;
    /** null: no tenía valor (o es un alta). */
    from: string | null;
    /** null: se quedó sin valor (o es una baja). */
    to: string | null;
}

export interface AuditEntry {
    id: number;
    entity: AuditEntity;
    entityId: string;
    action: AuditAction;
    /** Cómo se llamaba lo que cambió: "Juan Pérez", "COT-2026-0001", "$1,500.00". */
    subject: string | null;
    actor: { type: 'user' | 'portal' | 'system'; name: string | null };
    workOrder: { id: string; number: string | null } | null;
    quote: { id: string; number: string | null } | null;
    changes: AuditChange[];
    correlationId: string | null;
    createdAt: string;
}

export interface AuditFilters {
    /** Uno o varios tipos separados por coma: "customer,vehicle". */
    entity?: string;
    workOrderId?: string;
    quoteId?: string;
    /** Días del taller, "2026-12-05". */
    from?: string;
    to?: string;
}

export const auditKeys = {
    all: ['audit-logs'] as const,
    list: (filters: AuditFilters) => [...auditKeys.all, filters] as const,
};

/** Del cambio más reciente al más viejo. */
export function useAuditLog(filters: AuditFilters, perPage = 20) {
    return useInfiniteQuery({
        queryKey: auditKeys.list(filters),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<AuditEntry>>('/audit-logs', {
                query: {
                    page: pageParam,
                    perPage,
                    ...Object.fromEntries(Object.entries(filters).map(([name, value]) => [`filter[${name}]`, value])),
                },
                signal,
            }),
        initialPageParam: 1,
        getNextPageParam: (last) => (last.meta.currentPage < last.meta.lastPage ? last.meta.currentPage + 1 : undefined),
    });
}
