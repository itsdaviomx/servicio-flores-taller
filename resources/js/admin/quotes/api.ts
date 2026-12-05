import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

/** Contrato JSON de /api/v1/quotes (docs/api.md). Dinero y cantidades como texto decimal. */
export type QuoteStatus = 'draft' | 'sent' | 'accepted' | 'rejected' | 'expired';

export interface QuoteItem {
    serviceId: string | null;
    description: string;
    quantity: string;
    unitPrice: string;
    amount: string;
}

export interface Quote {
    id: string;
    number: string;
    status: QuoteStatus;
    customerId: string;
    customerName: string | null;
    vehicleId: string;
    vehicle: { make: string | null; model: string | null; year: number | null; plate: string | null };
    issuedOn: string;
    validUntil: string | null;
    subtotal: string;
    discount: string;
    total: string;
    notes: string | null;
    internalNotes: string | null;
    version: number;
    sentAt: string | null;
    decidedAt: string | null;
    createdAt: string;
    updatedAt: string;
    /** Solo en el detalle. */
    items?: QuoteItem[];
}

export type QuoteSort = '-createdAt' | '-issuedOn' | '-number' | '-total';
export type QuoteStatusFilter = 'all' | QuoteStatus;

/** Partida tal como se envía: texto o null; el servidor valida y calcula. */
export interface QuoteItemFields {
    serviceId: string | null;
    description: string | null;
    quantity: string | null;
    unitPrice: string | null;
}

export type QuoteTermFields = Partial<
    Record<'issuedOn' | 'validUntil' | 'discount' | 'notes' | 'internalNotes', string | null>
>;

export type NewQuoteFields = QuoteTermFields & { vehicleId: string | null; items: QuoteItemFields[] };

/** Merge Patch: condiciones que cambiaron y, si cambiaron, todas las partidas. */
export type QuoteChanges = QuoteTermFields & { items?: QuoteItemFields[] };

const PER_PAGE = 25;

export const quoteKeys = {
    all: ['quotes'] as const,
    lists: () => [...quoteKeys.all, 'list'] as const,
    list: (filters: { q: string; status: QuoteStatusFilter; sort: QuoteSort; customerId?: string }) =>
        [...quoteKeys.lists(), filters] as const,
    detail: (id: string) => [...quoteKeys.all, 'detail', id] as const,
};

/** `"v3"`: la versión que se está editando, para `If-Match`. */
export function entityTag(quote: Pick<Quote, 'version'>): string {
    return `"v${quote.version}"`;
}

export function useQuoteList(q: string, status: QuoteStatusFilter, sort: QuoteSort) {
    return useInfiniteQuery({
        queryKey: quoteKeys.list({ q, status, sort }),
        queryFn: ({ pageParam, signal }) =>
            api.get<Paginated<Quote>>('/quotes', {
                query: {
                    page: pageParam,
                    perPage: PER_PAGE,
                    q,
                    sort,
                    'filter[status]': status === 'all' ? undefined : status,
                },
                signal,
            }),
        initialPageParam: 1,
        getNextPageParam: (last) =>
            last.meta.currentPage < last.meta.lastPage ? last.meta.currentPage + 1 : undefined,
        placeholderData: keepPreviousData,
    });
}

/** Las más recientes de un cliente, para su ficha. */
export function useCustomerQuotes(customerId: string, limit = 5) {
    return useQuery({
        queryKey: quoteKeys.list({ q: '', status: 'all', sort: '-createdAt', customerId }),
        queryFn: ({ signal }) =>
            api.get<Paginated<Quote>>('/quotes', {
                query: { perPage: limit, sort: '-createdAt', 'filter[customerId]': customerId },
                signal,
            }),
    });
}

export function useQuote(id: string) {
    return useQuery({
        queryKey: quoteKeys.detail(id),
        queryFn: async ({ signal }) => (await api.get<Resource<Quote>>(`/quotes/${id}`, { signal })).data,
    });
}

/**
 * Alta con PUT y un UUID generado en el iPad (repetir "Guardar" no duplica)
 * o cambios con PATCH sobre la versión que se abrió (`If-Match`).
 */
export function useSaveQuote() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: async (
            save:
                | { id: string; create: true; fields: NewQuoteFields }
                | { id: string; create: false; version: number; changes: QuoteChanges },
        ) =>
            (save.create
                ? await api.put<Resource<Quote>>(`/quotes/${save.id}`, save.fields)
                : await api.patch<Resource<Quote>>(`/quotes/${save.id}`, save.changes, {
                      ifMatch: entityTag(save),
                  })
            ).data,
        onSuccess: (quote) => {
            queryClient.setQueryData(quoteKeys.detail(quote.id), quote);
            void queryClient.invalidateQueries({ queryKey: quoteKeys.lists() });
        },
    });
}

export function useDeleteQuote() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (quote: Quote) => api.delete(`/quotes/${quote.id}`, { ifMatch: entityTag(quote) }),
        onSuccess: (_, quote) => {
            queryClient.removeQueries({ queryKey: quoteKeys.detail(quote.id) });
            void queryClient.invalidateQueries({ queryKey: quoteKeys.lists() });
        },
    });
}
