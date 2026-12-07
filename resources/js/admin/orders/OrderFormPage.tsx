import { useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatMoney } from '@/shared/format';
import { centsToDecimal } from '@/shared/money';
import { uuidv7 } from '@/shared/uuid';
import { Button } from '@/shared/ui/Button';
import { TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary, useFormValues } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import type { Vehicle } from '../customers/api';
import { vehicleTitle } from '../customers/vehicleParts';
import { flash } from '../flash';
import { itemFields, itemRows, itemsChanged, previewTotals, type ItemRow } from '../quotes/formValues';
import { ItemsEditor } from '../quotes/ItemsEditor';
import { quoteVehicleTitle } from '../quotes/parts';
import { VehicleCard, VehiclePicker } from '../quotes/VehiclePicker';
import { useCreateOrder, useOrder, useUpdateOrder, type WorkOrder } from './api';
import { changedDetails, DETAIL_FIELDS, detailFields, detailValues } from './formValues';
import { MissingOrder } from './OrderDetailPage';
import { isClosed, orderListPath, STAGE_LABELS } from './parts';
import { DeliveryFieldset, ReceptionFieldset } from './ReceptionFields';

export function NewOrderPage() {
    // Una clave por formulario: si "Guardar" se repite, es la misma alta.
    const [idempotencyKey] = useState(uuidv7);

    return <OrderForm idempotencyKey={idempotencyKey} />;
}

export function EditOrderPage() {
    const { orderId = '' } = useParams();
    const order = useOrder(orderId);
    // Sube al recargar la versión actual tras un 412: el formulario empieza de nuevo.
    const [generation, setGeneration] = useState(0);

    if (order.isPending) {
        return <LoadingState />;
    }

    if (order.isError) {
        return isApiError(order.error, 404) ? (
            <MissingOrder />
        ) : (
            <ErrorState error={order.error} onRetry={() => void order.refetch()} />
        );
    }

    if (isClosed(order.data)) {
        return (
            <>
                <PageHeader
                    title={`Editar ${order.data.number}`}
                    back={{ to: `/ordenes/${order.data.id}`, label: order.data.number }}
                />
                <EmptyState title={`Esta orden ya está ${STAGE_LABELS[order.data.status].toLowerCase()}.`}>
                    Ya no se puede cambiar.
                </EmptyState>
            </>
        );
    }

    return (
        <OrderForm
            key={`${order.data.id}-${generation}`}
            order={order.data}
            onReload={() => void order.refetch().then(() => setGeneration((current) => current + 1))}
        />
    );
}

type OrderFormProps =
    | { order?: undefined; idempotencyKey: string; onReload?: undefined }
    | { order: WorkOrder; idempotencyKey?: undefined; onReload: () => void };

function OrderForm({ order, idempotencyKey, onReload }: OrderFormProps) {
    const navigate = useNavigate();
    const create = useCreateOrder();
    const update = useUpdateOrder();
    const form = useRef<HTMLFormElement>(null);

    // Lo que se abrió: base de la comparación y de If-Match.
    const [original] = useState(() => ({ details: detailValues(order), rows: itemRows(order) }));
    const { values, set } = useFormValues(original.details);
    const [rows, setRows] = useState<ItemRow[]>(original.rows);
    const [vehicle, setVehicle] = useState<Vehicle | undefined>();
    // Las partidas como estaban al enviar: los errores `items.N.campo` del
    // servidor se ubican por esa posición aunque luego se quiten partidas.
    const [submittedKeys, setSubmittedKeys] = useState<string[]>([]);

    const error = order === undefined ? create.error : update.error;
    const pending = create.isPending || update.isPending;
    const errors = fieldErrorsOf(error);
    const totals = previewTotals(rows, values.discount);
    const shownFields = [...DETAIL_FIELDS, 'vehicleId', 'items', ...Object.keys(errors).filter((field) => field.startsWith('items.'))];

    function itemErrors(row: ItemRow, field: string): string[] {
        const position = submittedKeys.indexOf(row.key);

        return position === -1 ? [] : (errors[`items.${position}.${field}`] ?? []);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setSubmittedKeys(rows.map((row) => row.key));

        const onError = () => focusFirstInvalid(form.current);

        if (order === undefined) {
            create.mutate(
                {
                    fields: { vehicleId: vehicle?.id ?? null, ...detailFields(values), items: itemFields(rows) },
                    idempotencyKey,
                },
                {
                    onSuccess: (created) =>
                        void navigate(`/ordenes/${created.id}`, {
                            replace: true,
                            state: flash(`Orden ${created.number} abierta.`),
                        }),
                    onError,
                },
            );

            return;
        }

        const detailPath = `/ordenes/${order.id}`;
        const changes = {
            ...changedDetails(original.details, values),
            ...(itemsChanged(original.rows, rows) ? { items: itemFields(rows) } : {}),
        };

        if (Object.keys(changes).length === 0) {
            void navigate(detailPath);

            return;
        }

        update.mutate(
            { order, changes },
            {
                onSuccess: () => void navigate(detailPath, { replace: true, state: flash('Cambios guardados.') }),
                onError,
            },
        );
    }

    const cancelPath = order === undefined ? orderListPath() : `/ordenes/${order.id}`;

    return (
        <>
            <PageHeader
                title={order === undefined ? 'Nueva orden' : `Editar ${order.number}`}
                subtitle={
                    order === undefined
                        ? '¿El cliente aceptó una cotización? Ábrela y usa «Recibir el carro»: la orden copia sus partidas.'
                        : undefined
                }
                back={
                    order === undefined
                        ? { to: orderListPath(), label: 'Órdenes' }
                        : { to: `/ordenes/${order.id}`, label: order.number }
                }
            />

            <form ref={form} onSubmit={submit} noValidate className="max-w-4xl space-y-6">
                <FormErrorSummary error={error} shownFields={shownFields} />
                {isApiError(error, 412) && onReload !== undefined && (
                    <Button onClick={onReload}>Cargar la versión actual (se pierden estos cambios)</Button>
                )}

                <fieldset className="space-y-3 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Vehículo</legend>
                    {order !== undefined ? (
                        <VehicleCard title={quoteVehicleTitle(order)} plate={order.vehicle.plate} customerName={order.customerName} />
                    ) : vehicle !== undefined ? (
                        <>
                            <VehicleCard
                                title={vehicleTitle(vehicle)}
                                plate={vehicle.plate}
                                customerName={vehicle.customerName}
                                onChange={() => setVehicle(undefined)}
                            />
                            {errors.vehicleId !== undefined && <Banner tone="error">{errors.vehicleId.join(' ')}</Banner>}
                        </>
                    ) : (
                        <VehiclePicker onPick={setVehicle} errors={errors.vehicleId ?? []} />
                    )}
                </fieldset>

                <ReceptionFieldset values={values} set={set} errors={errors} />

                <fieldset className="rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Partidas</legend>
                    <p className="mb-4 text-sm text-slate-600">
                        Precios con IVA incluido.{order === undefined && ' Puedes agregarlas después.'}
                    </p>
                    {errors.items !== undefined && (
                        <div className="mb-4">
                            <Banner tone="error">{errors.items.join(' ')}</Banner>
                        </div>
                    )}
                    <ItemsEditor rows={rows} onChange={setRows} amounts={totals.amounts} errorsFor={itemErrors} />

                    <div className="mt-6 ml-auto max-w-xs space-y-3 border-t border-slate-200 pt-4">
                        <p className="flex items-center justify-between gap-4">
                            <span className="text-slate-600">Subtotal</span>
                            <span className="tabular-nums">
                                {totals.subtotal === null ? '—' : formatMoney(centsToDecimal(totals.subtotal))}
                            </span>
                        </p>
                        <TextField
                            name="discount"
                            label="Descuento"
                            inputMode="decimal"
                            autoComplete="off"
                            placeholder="0.00"
                            hint="Monto con IVA, no porcentaje."
                            value={values.discount}
                            onChange={set('discount')}
                            errors={errors.discount}
                        />
                        <p className="flex items-center justify-between gap-4 text-lg font-semibold">
                            <span>Total</span>
                            <span className="tabular-nums">
                                {totals.total === null ? '—' : formatMoney(centsToDecimal(totals.total))}
                            </span>
                        </p>
                    </div>
                </fieldset>

                <DeliveryFieldset values={values} set={set} errors={errors} />

                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <LinkButton to={cancelPath}>Cancelar</LinkButton>
                    <Button type="submit" variant="primary" disabled={pending}>
                        {pending ? 'Guardando…' : order === undefined ? 'Abrir la orden' : 'Guardar cambios'}
                    </Button>
                </div>
            </form>
        </>
    );
}
