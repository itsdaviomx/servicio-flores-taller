import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api, type Paginated, type Resource } from '@/shared/api/client';

import { orderKeys } from '../orders/api';

/** Contrato JSON de pagos (docs/api.md). Dinero como texto decimal, con IVA incluido. */
export type PaymentMethod = 'cash' | 'transfer' | 'card';

export interface Payment {
    id: string;
    /** La cuenta de la orden después de todos sus pagos vigentes. */
    workOrder: { id: string; number: string; total: string; paid: string; balance: string };
    amount: string;
    paidOn: string;
    method: PaymentMethod;
    isDeposit: boolean;
    invoiced: boolean;
    invoiceNumber: string | null;
    notes: string | null;
    cancelledAt: string | null;
    cancellationReason: string | null;
    version: number;
    createdAt: string;
    updatedAt: string;
}

/** Lo que se corrige de un pago; el monto solo va en el alta. */
// Tipo, no interfaz: el Merge Patch del cliente pide un objeto indexable.
export type PaymentDetailFields = {
    paidOn: string | null;
    method: PaymentMethod | null;
    isDeposit: boolean;
    invoiced: boolean;
    invoiceNumber: string | null;
    notes: string | null;
};

export type NewPaymentFields = PaymentDetailFields & { amount: string };

export interface ReportedPayment {
    id: string;
    paidOn: string;
    workOrderId: string;
    workOrderNumber: string;
    customerName: string;
    customerTaxId: string | null;
    vehicle: { make: string; model: string; year: number | null; plate: string | null };
    method: PaymentMethod;
    isDeposit: boolean;
    invoiced: boolean;
    invoiceNumber: string | null;
    amount: string;
    base: string;
    tax: string;
}

/** Lo cobrado en un mes, con el IVA separado pago por pago. */
export interface PaymentReport {
    month: string;
    taxRate: string;
    count: number;
    total: string;
    base: string;
    tax: string;
    payments: ReportedPayment[];
}

export const paymentKeys = {
    all: ['payments'] as const,
    forOrder: (orderId: string) => [...paymentKeys.all, 'order', orderId] as const,
    reports: () => [...paymentKeys.all, 'report'] as const,
    report: (month: string) => [...paymentKeys.reports(), month] as const,
};

/** El máximo que da la API por página; una orden no llega a tantos pagos. */
const ORDER_PAYMENTS_PAGE = 100;

/** Los pagos de una orden, del primero al último, cancelados incluidos. */
export function useOrderPayments(orderId: string) {
    return useQuery({
        queryKey: paymentKeys.forOrder(orderId),
        queryFn: ({ signal }) =>
            api.get<Paginated<Payment>>(`/work-orders/${orderId}/payments`, {
                query: { perPage: ORDER_PAYMENTS_PAGE, sort: 'paidOn' },
                signal,
            }),
    });
}

export function usePaymentReport(month: string) {
    return useQuery({
        queryKey: paymentKeys.report(month),
        queryFn: async ({ signal }) =>
            (await api.get<Resource<PaymentReport>>('/reports/payments', { query: { month }, signal })).data,
        placeholderData: keepPreviousData,
    });
}

/** El CSV del mes para la contadora, como lo nombra el servidor (`pagos-2026-12.csv`). */
export function downloadPaymentReport(month: string) {
    return api.download('/reports/payments', { accept: 'text/csv', query: { month } });
}

/** Un pago nuevo, corregido o cancelado cambia el saldo de su orden y el reporte del mes. */
function useRefreshAfterPayment() {
    const queryClient = useQueryClient();

    return (payment: Payment) => {
        void queryClient.invalidateQueries({ queryKey: paymentKeys.forOrder(payment.workOrder.id) });
        void queryClient.invalidateQueries({ queryKey: paymentKeys.reports() });
        void queryClient.invalidateQueries({ queryKey: orderKeys.detail(payment.workOrder.id) });
        void queryClient.invalidateQueries({ queryKey: orderKeys.lists() });
    };
}

/** `"v3"`: la versión que se está editando, para `If-Match`. */
function entityTag(payment: Pick<Payment, 'version'>): string {
    return `"v${payment.version}"`;
}

/**
 * Registra un pago. La clave de idempotencia es del formulario: si
 * "Registrar" se repite tras un corte de red, no se cobra dos veces.
 */
export function useRecordPayment() {
    const refresh = useRefreshAfterPayment();

    return useMutation({
        mutationFn: async (input: { orderId: string; fields: NewPaymentFields; idempotencyKey: string }) =>
            (
                await api.post<Resource<Payment>>(`/work-orders/${input.orderId}/payments`, input.fields, {
                    idempotencyKey: input.idempotencyKey,
                })
            ).data,
        onSuccess: refresh,
    });
}

export function useUpdatePayment() {
    const refresh = useRefreshAfterPayment();

    return useMutation({
        mutationFn: async (input: { payment: Payment; changes: Partial<PaymentDetailFields> }) =>
            (
                await api.patch<Resource<Payment>>(`/payments/${input.payment.id}`, input.changes, {
                    ifMatch: entityTag(input.payment),
                })
            ).data,
        onSuccess: refresh,
    });
}

/** Cancela con motivo la versión que se está viendo. */
export function useCancelPayment() {
    const refresh = useRefreshAfterPayment();

    return useMutation({
        mutationFn: async (input: { payment: Payment; reason: string }) =>
            (
                await api.post<Resource<Payment>>(
                    `/payments/${input.payment.id}/cancellation`,
                    { reason: input.reason },
                    { ifMatch: entityTag(input.payment) },
                )
            ).data,
        onSuccess: refresh,
    });
}
