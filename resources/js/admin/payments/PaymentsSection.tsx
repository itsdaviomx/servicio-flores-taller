import { useState } from 'react';

import { isApiError } from '@/shared/api/client';
import { formatCalendarDate, formatDateTime, formatMoney } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { TextAreaField } from '@/shared/ui/fields';
import { fieldErrorsOf } from '@/shared/ui/forms';
import { Banner, ErrorState, LoadingState } from '@/shared/ui/states';

import type { WorkOrder } from '../orders/api';
import { Section } from '../quotes/parts';
import { useCancelPayment, useOrderPayments, type Payment } from './api';
import { PaymentForm } from './PaymentForm';
import {
    absoluteAmount,
    BALANCE_TONES,
    balanceState,
    CancelledTag,
    DepositTag,
    InvoicedTag,
    METHOD_LABELS,
} from './parts';

type Editing = { payment?: Payment } | null;

/**
 * La cuenta de la orden: total, pagado y saldo, y cada pago con su forma de
 * pago y factura. Se registran pagos mientras la orden no esté cancelada.
 * El aviso de lo que se hizo sale aquí mismo, junto al saldo que cambió.
 */
export function PaymentsSection({ order }: { order: WorkOrder }) {
    const payments = useOrderPayments(order.id);
    const [editing, setEditing] = useState<Editing>(null);
    const [cancelling, setCancelling] = useState<Payment | null>(null);
    const [message, setMessage] = useState<string | null>(null);
    const cancelled = order.status === 'cancelled';
    const list = payments.data?.data ?? [];

    return (
        <Section title="Pagos">
            {message !== null && (
                <div className="mb-4">
                    <Banner>{message}</Banner>
                </div>
            )}
            <AccountSummary order={order} />

            {cancelled ? (
                <p className="mt-4 text-slate-700">
                    La orden está cancelada: ya no recibe pagos.
                    {balanceState(order.paid) !== 'paid' && ' Si se le devolvió el dinero al cliente, cancela esos pagos.'}
                </p>
            ) : (
                <Button
                    variant="primary"
                    className="mt-4 w-full sm:w-auto"
                    onClick={() => {
                        setMessage(null);
                        setEditing({});
                    }}
                >
                    Registrar pago
                </Button>
            )}

            <div className="mt-5">
                {payments.isPending ? (
                    <LoadingState />
                ) : payments.isError ? (
                    <ErrorState error={payments.error} onRetry={() => void payments.refetch()} />
                ) : list.length === 0 ? (
                    <p className="text-slate-600">Aún no hay pagos.</p>
                ) : (
                    <ol className="divide-y divide-slate-200 border-t border-slate-200">
                        {list.map((payment) => (
                            <li key={payment.id}>
                                <PaymentRow
                                    payment={payment}
                                    onEdit={() => {
                                        setMessage(null);
                                        setEditing({ payment });
                                    }}
                                    onCancel={() => {
                                        setMessage(null);
                                        setCancelling(payment);
                                    }}
                                />
                            </li>
                        ))}
                    </ol>
                )}
            </div>

            {editing !== null && (
                <PaymentForm
                    order={order}
                    payment={editing.payment}
                    onClose={() => setEditing(null)}
                    onDone={(done) => {
                        setEditing(null);
                        setMessage(done);
                    }}
                    onReload={() => void payments.refetch()}
                />
            )}

            {cancelling !== null && (
                <CancelPaymentDialog
                    payment={cancelling}
                    onClose={() => setCancelling(null)}
                    onDone={(done) => {
                        setCancelling(null);
                        setMessage(done);
                    }}
                    onReload={() => void payments.refetch()}
                />
            )}
        </Section>
    );
}

/**
 * Total, pagado y saldo de un vistazo: en columnas cuando caben, en renglones
 * en el celular (tres montos de cinco cifras no caben lado a lado).
 */
function AccountSummary({ order }: { order: WorkOrder }) {
    const state = balanceState(order.balance);
    const balanceTone = order.status === 'cancelled' ? 'text-slate-500' : BALANCE_TONES[state];

    return (
        <div className="@container">
            <dl className="grid gap-2 rounded-lg bg-slate-50 p-4 @sm:grid-cols-3 @sm:gap-3">
                <SummaryItem label="Total" value={formatMoney(order.total)} />
                <SummaryItem label="Pagado" value={formatMoney(order.paid)} />
                <SummaryItem
                    label={state === 'credit' ? 'A favor' : 'Saldo'}
                    value={state === 'paid' ? 'Pagada' : formatMoney(absoluteAmount(order.balance))}
                    tone={balanceTone}
                />
            </dl>
        </div>
    );
}

function SummaryItem({ label, value, tone = 'text-slate-900' }: { label: string; value: string; tone?: string }) {
    return (
        <div className="flex items-baseline justify-between gap-3 @sm:block">
            <dt className="text-sm text-slate-600">{label}</dt>
            <dd className={`font-semibold tabular-nums @sm:text-lg ${tone}`}>{value}</dd>
        </div>
    );
}

function PaymentRow({ payment, onEdit, onCancel }: { payment: Payment; onEdit: () => void; onCancel: () => void }) {
    const cancelled = payment.cancelledAt !== null;

    return (
        <div className="py-3">
            <div className="flex items-start justify-between gap-4">
                <div className="min-w-0 space-y-1">
                    <p className={`font-medium ${cancelled ? 'text-slate-500' : 'text-slate-900'}`}>
                        {formatCalendarDate(payment.paidOn)} · {METHOD_LABELS[payment.method]}
                    </p>
                    {(payment.isDeposit || payment.invoiced || cancelled) && (
                        <p className="flex flex-wrap gap-2">
                            {cancelled && <CancelledTag />}
                            {payment.isDeposit && <DepositTag />}
                            {payment.invoiced && <InvoicedTag invoiceNumber={payment.invoiceNumber} />}
                        </p>
                    )}
                    {payment.notes !== null && <p className="text-sm whitespace-pre-line text-slate-700">{payment.notes}</p>}
                    {cancelled && payment.cancelledAt !== null && (
                        <p className="text-sm text-red-800">
                            {payment.cancellationReason} · se canceló {formatDateTime(payment.cancelledAt)}
                        </p>
                    )}
                </div>
                <p
                    className={`shrink-0 text-lg font-semibold tabular-nums ${
                        cancelled ? 'text-slate-500 line-through' : 'text-slate-900'
                    }`}
                >
                    {formatMoney(payment.amount)}
                </p>
            </div>
            {!cancelled && (
                <div className="mt-1 -ml-4 flex flex-wrap gap-1">
                    <Button variant="ghost" onClick={onEdit}>
                        Corregir
                    </Button>
                    <Button variant="ghost" className="text-red-700 hover:bg-red-50" onClick={onCancel}>
                        Cancelar pago
                    </Button>
                </div>
            )}
        </div>
    );
}

interface CancelPaymentDialogProps {
    payment: Payment;
    onClose: () => void;
    onDone: (message: string) => void;
    onReload: () => void;
}

/** Cancelar con motivo: el pago queda a la vista, pero ya no cuenta. */
function CancelPaymentDialog({ payment, onClose, onDone, onReload }: CancelPaymentDialogProps) {
    const cancel = useCancelPayment();
    const [reason, setReason] = useState('');
    const error = cancel.error;
    const errors = fieldErrorsOf(error);

    return (
        <ConfirmDialog
            open
            title={`¿Cancelar el pago de ${formatMoney(payment.amount)}?`}
            confirmLabel="Sí, cancelar el pago"
            cancelLabel="No, regresar"
            pending={cancel.isPending}
            onConfirm={() =>
                cancel.mutate(
                    { payment, reason: reason.trim() },
                    { onSuccess: () => onDone(`Se canceló el pago de ${formatMoney(payment.amount)}.`) },
                )
            }
            onCancel={onClose}
        >
            <div className="space-y-4">
                <p>
                    Deja de contar en el saldo y en el reporte del mes. Se queda en la lista con el motivo. Si el monto
                    estaba mal, después registra el correcto.
                </p>
                <TextAreaField
                    name="reason"
                    label="Motivo"
                    required
                    hint="Por ejemplo: se capturó dos veces."
                    maxLength={255}
                    value={reason}
                    onChange={setReason}
                    errors={errors.reason}
                    disabled={cancel.isPending}
                />
                {error !== null && !isApiError(error, 422) && (
                    <div className="space-y-3">
                        <Banner tone="error">
                            {isApiError(error) ? (error.detail ?? error.title) : 'No se pudo cancelar el pago.'}
                        </Banner>
                        {isApiError(error, 412) && (
                            <Button
                                onClick={() => {
                                    onClose();
                                    onReload();
                                }}
                            >
                                Ver la versión actual
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </ConfirmDialog>
    );
}
