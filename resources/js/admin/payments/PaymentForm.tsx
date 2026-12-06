import { useRef, useState, type FormEvent } from 'react';

import { isApiError } from '@/shared/api/client';
import { formatCalendarDate, formatMoney, moneyInput, todayIso } from '@/shared/format';
import { centsToDecimal, parseMoney } from '@/shared/money';
import { Button } from '@/shared/ui/Button';
import { CheckboxField, TextAreaField, TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary } from '@/shared/ui/forms';
import { Sheet } from '@/shared/ui/Sheet';
import { uuidv7 } from '@/shared/uuid';

import type { WorkOrder } from '../orders/api';
import { useRecordPayment, useUpdatePayment, type Payment, type PaymentDetailFields, type PaymentMethod } from './api';
import { afterPaymentLabel, BALANCE_TONES, balanceLabel, balanceState, METHOD_LABELS, METHODS } from './parts';

const SHOWN_FIELDS = ['amount', 'paidOn', 'method', 'isDeposit', 'invoiced', 'invoiceNumber', 'notes'] as const;

interface Values {
    amount: string;
    paidOn: string;
    method: PaymentMethod | '';
    isDeposit: boolean;
    invoiced: boolean;
    invoiceNumber: string;
    notes: string;
}

function initialValues(order: WorkOrder, payment: Payment | undefined): Values {
    if (payment !== undefined) {
        return {
            amount: payment.amount,
            paidOn: payment.paidOn,
            method: payment.method,
            isDeposit: payment.isDeposit,
            invoiced: payment.invoiced,
            invoiceNumber: payment.invoiceNumber ?? '',
            notes: payment.notes ?? '',
        };
    }

    return {
        amount: '',
        paidOn: todayIso(),
        method: '',
        // Lo primero que deja el cliente con el carro en el taller suele ser el anticipo.
        isDeposit: balanceState(order.paid) === 'paid' && order.status !== 'delivered',
        invoiced: false,
        invoiceNumber: '',
        notes: '',
    };
}

function detailFields(values: Values): PaymentDetailFields {
    const invoiceNumber = values.invoiceNumber.trim();
    const notes = values.notes.trim();

    return {
        paidOn: values.paidOn === '' ? null : values.paidOn,
        method: values.method === '' ? null : values.method,
        isDeposit: values.isDeposit,
        invoiced: values.invoiced,
        // Sin factura no hay folio: lo que quedó escrito se descarta.
        invoiceNumber: values.invoiced && invoiceNumber !== '' ? invoiceNumber : null,
        notes: notes === '' ? null : notes,
    };
}

/** Solo lo que cambió (JSON Merge Patch). */
function changedFields(before: PaymentDetailFields, after: PaymentDetailFields): Partial<PaymentDetailFields> {
    return Object.fromEntries(
        Object.entries(after).filter(([field, value]) => before[field as keyof PaymentDetailFields] !== value),
    );
}

/** "2000.00" → centavos con signo; null si no se puede leer. */
function signedCents(amount: string): bigint | null {
    const negative = amount.startsWith('-');
    const cents = parseMoney(negative ? amount.slice(1) : amount);

    return cents === null ? null : negative ? -cents : cents;
}

interface PaymentFormProps {
    order: WorkOrder;
    /** El pago que se corrige; sin él, se registra uno nuevo. */
    payment?: Payment | undefined;
    onClose: () => void;
    onDone: (message: string) => void;
    /** Alguien cambió el pago mientras tanto: recargar la versión actual. */
    onReload: () => void;
}

/**
 * Registrar o corregir un pago, en un panel sobre la orden. Al corregir, el
 * monto no se toca: un pago mal capturado se cancela y se registra otro.
 */
export function PaymentForm({ order, payment, onClose, onDone, onReload }: PaymentFormProps) {
    const record = useRecordPayment();
    const update = useUpdatePayment();
    const form = useRef<HTMLFormElement>(null);
    // Una clave por panel abierto: un reintento tras un corte de red no cobra dos veces.
    const [idempotencyKey] = useState(uuidv7);
    const [original] = useState(() => initialValues(order, payment));
    const [values, setValues] = useState(original);

    const editing = payment !== undefined;
    const error = editing ? update.error : record.error;
    const pending = record.isPending || update.isPending;
    const errors = fieldErrorsOf(error);
    const set = <K extends keyof Values>(field: K) => (value: Values[K]) => setValues((current) => ({ ...current, [field]: value }));

    const balance = signedCents(order.balance);
    const typed = parseMoney(values.amount);
    const after = !editing && balance !== null && typed !== null && typed > 0n ? centsToDecimal(balance - typed) : null;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const onError = () => focusFirstInvalid(form.current);

        if (!editing) {
            record.mutate(
                { orderId: order.id, fields: { amount: moneyInput(values.amount).trim(), ...detailFields(values) }, idempotencyKey },
                { onSuccess: (saved) => onDone(`Pago de ${formatMoney(saved.amount)} registrado.`), onError },
            );

            return;
        }

        const changes = changedFields(detailFields(original), detailFields(values));

        if (Object.keys(changes).length === 0) {
            onClose();

            return;
        }

        update.mutate({ payment, changes }, { onSuccess: () => onDone('Pago corregido.'), onError });
    }

    return (
        <Sheet
            open
            title={editing ? `Corregir el pago del ${formatCalendarDate(payment.paidOn)}` : `Registrar pago · ${order.number}`}
            onClose={() => {
                if (!pending) {
                    onClose();
                }
            }}
            footer={
                <>
                    <Button onClick={onClose} disabled={pending}>
                        Cancelar
                    </Button>
                    <Button type="submit" form="payment-form" variant="primary" disabled={pending}>
                        {pending ? 'Guardando…' : editing ? 'Guardar' : 'Registrar pago'}
                    </Button>
                </>
            }
        >
            <form id="payment-form" ref={form} onSubmit={submit} noValidate className="space-y-5">
                <FormErrorSummary error={error} shownFields={SHOWN_FIELDS} />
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

                {editing ? (
                    <div className="rounded-lg bg-slate-50 px-4 py-3">
                        <p className="text-sm text-slate-600">Monto</p>
                        <p className="text-xl font-semibold text-slate-900 tabular-nums">{formatMoney(payment.amount)}</p>
                        <p className="mt-1 text-sm text-slate-600">
                            El monto no se corrige: si está mal, cancela este pago y registra uno nuevo.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-2">
                        <p className={`font-medium ${BALANCE_TONES[balanceState(order.balance)]}`}>
                            {order.status === 'cancelled' ? 'Orden cancelada' : balanceLabel(order.balance)}
                            <span className="font-normal text-slate-600"> · total {formatMoney(order.total)}</span>
                        </p>
                        <TextField
                            name="amount"
                            label="Monto"
                            required
                            inputMode="decimal"
                            autoComplete="off"
                            placeholder="0.00"
                            hint="Con IVA incluido."
                            value={values.amount}
                            onChange={set('amount')}
                            errors={errors.amount}
                            disabled={pending}
                        />
                        {balanceState(order.balance) === 'owing' && (
                            <Button
                                variant="ghost"
                                className="-ml-4"
                                onClick={() => set('amount')(order.balance)}
                                disabled={pending}
                            >
                                Liquidar el saldo: {formatMoney(order.balance)}
                            </Button>
                        )}
                        {after !== null && (
                            <p aria-live="polite" className={`text-sm font-medium ${BALANCE_TONES[balanceState(after)]}`}>
                                {afterPaymentLabel(after)}
                            </p>
                        )}
                    </div>
                )}

                <TextField
                    name="paidOn"
                    label="Fecha del pago"
                    type="date"
                    required
                    max={todayIso()}
                    value={values.paidOn}
                    onChange={set('paidOn')}
                    errors={errors.paidOn}
                    disabled={pending}
                />

                <MethodField value={values.method} onChange={set('method')} errors={errors.method} disabled={pending} />

                <CheckboxField
                    name="isDeposit"
                    label="Es anticipo"
                    checked={values.isDeposit}
                    onChange={set('isDeposit')}
                    errors={errors.isDeposit}
                />

                <div className="space-y-3">
                    <CheckboxField
                        name="invoiced"
                        label="Se facturó"
                        hint="Para el reporte de la contadora."
                        checked={values.invoiced}
                        onChange={set('invoiced')}
                        errors={errors.invoiced}
                    />
                    {values.invoiced && (
                        <TextField
                            name="invoiceNumber"
                            label="Folio de la factura"
                            hint="Opcional: el folio o el UUID del CFDI."
                            autoComplete="off"
                            maxLength={40}
                            value={values.invoiceNumber}
                            onChange={set('invoiceNumber')}
                            errors={errors.invoiceNumber}
                            disabled={pending}
                        />
                    )}
                    {!values.invoiced && errors.invoiceNumber !== undefined && (
                        <p className="text-sm text-red-700">{errors.invoiceNumber.join(' ')}</p>
                    )}
                </div>

                <TextAreaField
                    name="notes"
                    label="Notas (opcional)"
                    hint="Por ejemplo: para comprar la defensa."
                    maxLength={255}
                    value={values.notes}
                    onChange={set('notes')}
                    errors={errors.notes}
                    disabled={pending}
                />
            </form>
        </Sheet>
    );
}

/** Forma de pago con botones grandes: se elige con el pulgar en el iPad. */
function MethodField({
    value,
    onChange,
    errors = [],
    disabled,
}: {
    value: PaymentMethod | '';
    onChange: (value: PaymentMethod) => void;
    errors?: string[] | undefined;
    disabled: boolean;
}) {
    const errorId = errors.length === 0 ? undefined : 'field-method-errors';

    return (
        <fieldset aria-describedby={errorId}>
            <legend className="text-sm font-medium text-slate-700">
                Forma de pago
                <span className="text-red-700" aria-hidden="true">
                    {' '}
                    *
                </span>
            </legend>
            <div className="mt-1 grid grid-cols-3 gap-2">
                {METHODS.map((method, index) => (
                    <label
                        key={method}
                        className={`flex min-h-12 cursor-pointer items-center justify-center rounded-lg border px-2 text-center font-medium has-focus-visible:outline-2 has-focus-visible:outline-blue-600 ${
                            value === method
                                ? 'border-blue-700 bg-blue-50 text-blue-900'
                                : errors.length > 0
                                  ? 'border-red-600 bg-red-50 text-slate-800'
                                  : 'border-slate-300 bg-white text-slate-800'
                        }`}
                    >
                        <input
                            type="radio"
                            name="method"
                            value={method}
                            checked={value === method}
                            onChange={() => onChange(method)}
                            disabled={disabled}
                            aria-invalid={(index === 0 && errors.length > 0) || undefined}
                            className="sr-only"
                        />
                        {METHOD_LABELS[method]}
                    </label>
                ))}
            </div>
            {errorId !== undefined && (
                <ul id={errorId} className="mt-1 text-sm text-red-700">
                    {errors.map((message) => (
                        <li key={message}>{message}</li>
                    ))}
                </ul>
            )}
        </fieldset>
    );
}
