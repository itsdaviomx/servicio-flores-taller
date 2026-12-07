import { useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatMoney } from '@/shared/format';
import { centsToDecimal } from '@/shared/money';
import { uuidv7 } from '@/shared/uuid';
import { Button } from '@/shared/ui/Button';
import { TextAreaField, TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary, useFormValues } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { useVehicle, type Vehicle } from '../customers/api';
import { vehicleTitle } from '../customers/vehicleParts';
import { EditRecordNotice, type EditRecordRefresh } from '../EditRecordNotice';
import { flash } from '../flash';
import { useQuote, useSaveQuote, type Quote } from './api';
import {
    allTerms,
    changedTerms,
    itemFields,
    itemRows,
    itemsChanged,
    previewTotals,
    TERM_FIELDS,
    termValues,
    type ItemRow,
} from './formValues';
import { ItemsEditor } from './ItemsEditor';
import { allowsChanges, quoteListPath, quoteVehicleTitle, STATUS_LABELS } from './parts';
import { MissingQuote } from './QuoteDetailPage';
import { VehicleCard, VehiclePicker } from './VehiclePicker';

export function NewQuotePage() {
    // Un ID por formulario: si "Guardar" se repite, es la misma alta.
    const [id] = useState(uuidv7);
    const [params] = useSearchParams();
    const vehicleId = params.get('vehiculo');

    // Desde la ficha del cliente llega con el vehículo ya elegido.
    return vehicleId === null ? <QuoteForm id={id} /> : <NewQuoteForVehicle id={id} vehicleId={vehicleId} />;
}

function NewQuoteForVehicle({ id, vehicleId }: { id: string; vehicleId: string }) {
    const vehicle = useVehicle(vehicleId);

    if (vehicle.isPending) {
        return <LoadingState />;
    }

    // Si el vehículo ya no existe, se elige otro.
    return <QuoteForm id={id} vehicle={vehicle.isError ? undefined : vehicle.data} />;
}

export function EditQuotePage() {
    const { quoteId = '' } = useParams();
    const quote = useQuote(quoteId);
    // Sube al recargar la versión actual tras un 412: el formulario empieza de nuevo.
    const [generation, setGeneration] = useState(0);

    if (quote.isPending) {
        return <LoadingState />;
    }

    if (quote.data === undefined) {
        return isApiError(quote.error, 404) ? (
            <MissingQuote />
        ) : (
            <ErrorState error={quote.error} onRetry={() => void quote.refetch()} />
        );
    }

    return (
        <QuoteForm
            key={`${quote.data.id}-${generation}`}
            id={quote.data.id}
            quote={quote.data}
            refresh={{
                error: quote.error,
                fetching: quote.isFetching,
                reload: () => void quote.refetch().then((result) => {
                    if (result.isSuccess) {
                        setGeneration((current) => current + 1);
                    }
                }),
            }}
        />
    );
}

interface QuoteFormProps {
    id: string;
    /** Al editar: la última versión consultada. */
    quote?: Quote;
    /** Al crear desde la ficha del cliente: el vehículo ya elegido. */
    vehicle?: Vehicle | undefined;
    refresh?: EditRecordRefresh;
}

function QuoteForm({ id, quote: latestQuote, vehicle: initialVehicle, refresh }: QuoteFormProps) {
    const navigate = useNavigate();
    const save = useSaveQuote();
    const form = useRef<HTMLFormElement>(null);

    // Lo que se abrió: base de la comparación y de If-Match.
    const [original] = useState(() => ({ quote: latestQuote, terms: termValues(latestQuote), rows: itemRows(latestQuote) }));
    const { values, set } = useFormValues(original.terms);
    const [rows, setRows] = useState<ItemRow[]>(original.rows);
    const [vehicle, setVehicle] = useState<Vehicle | undefined>(initialVehicle);
    // Las partidas como estaban al enviar: los errores `items.N.campo` del
    // servidor se ubican por esa posición aunque luego se quiten partidas.
    const [submittedKeys, setSubmittedKeys] = useState<string[]>([]);

    const quote = original.quote;
    const creating = quote === undefined;
    const detailPath = `/cotizaciones/${id}`;
    const changed = !creating && (latestQuote?.version !== quote.version || isApiError(save.error, 412));
    const missing = !creating && (isApiError(refresh?.error, 404) || isApiError(save.error, 404));
    const errors = fieldErrorsOf(save.error);
    const totals = previewTotals(rows, values.discount);
    const shownFields = [...TERM_FIELDS, 'vehicleId', 'items', ...Object.keys(errors).filter((field) => field.startsWith('items.'))];

    function itemErrors(row: ItemRow, field: string): string[] {
        const position = submittedKeys.indexOf(row.key);

        return position === -1 ? [] : (errors[`items.${position}.${field}`] ?? []);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (changed || missing || save.isPending) {
            return;
        }

        const options = {
            onSuccess: () =>
                void navigate(detailPath, {
                    replace: true,
                    state: flash(creating ? 'Cotización guardada.' : 'Cambios guardados.'),
                }),
            onError: () => focusFirstInvalid(form.current),
        };

        setSubmittedKeys(rows.map((row) => row.key));

        if (creating) {
            save.mutate(
                { id, create: true, fields: { vehicleId: vehicle?.id ?? null, ...allTerms(values), items: itemFields(rows) } },
                options,
            );

            return;
        }

        const changes = {
            ...changedTerms(original.terms, values),
            ...(itemsChanged(original.rows, rows) ? { items: itemFields(rows) } : {}),
        };

        if (Object.keys(changes).length === 0) {
            void navigate(detailPath);

            return;
        }

        save.mutate({ id, create: false, version: quote.version, changes }, options);
    }

    const cancelPath = creating ? quoteListPath() : detailPath;

    if (!creating && !allowsChanges(quote)) {
        return (
            <>
                <PageHeader title={`Editar ${quote.number}`} back={{ to: detailPath, label: quote.number }} />
                <EmptyState title={`Esta cotización ya está ${STATUS_LABELS[quote.status].toLowerCase()}.`}>
                    Ya no se puede cambiar.
                </EmptyState>
            </>
        );
    }

    return (
        <>
            <PageHeader
                title={creating ? 'Nueva cotización' : `Editar ${quote.number}`}
                back={creating ? { to: quoteListPath(), label: 'Cotizaciones' } : { to: detailPath, label: quote.number }}
            />

            <form ref={form} onSubmit={submit} noValidate className="max-w-4xl space-y-6">
                <FormErrorSummary error={changed || missing ? null : save.error} shownFields={shownFields} />
                {refresh !== undefined && <EditRecordNotice refresh={refresh} changed={changed} missing={missing} />}

                <fieldset className="space-y-3 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Vehículo</legend>
                    {quote !== undefined ? (
                        <VehicleCard title={quoteVehicleTitle(quote)} plate={quote.vehicle.plate} customerName={quote.customerName} />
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

                <fieldset className="rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Partidas</legend>
                    <p className="mb-4 text-sm text-slate-600">Precios con IVA incluido.</p>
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

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Fechas y notas</legend>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            name="issuedOn"
                            label="Fecha"
                            type="date"
                            required
                            value={values.issuedOn}
                            onChange={set('issuedOn')}
                            errors={errors.issuedOn}
                        />
                        <TextField
                            name="validUntil"
                            label="Vigente hasta"
                            type="date"
                            min={values.issuedOn || undefined}
                            hint="Opcional."
                            value={values.validUntil}
                            onChange={set('validUntil')}
                            errors={errors.validUntil}
                        />
                    </div>
                    <TextAreaField
                        name="notes"
                        label="Notas para el cliente"
                        hint="Aparecen en la cotización: tiempo de entrega, qué incluye…"
                        value={values.notes}
                        onChange={set('notes')}
                        errors={errors.notes}
                    />
                    <TextAreaField
                        name="internalNotes"
                        label="Notas internas"
                        hint="Solo las ve el taller."
                        value={values.internalNotes}
                        onChange={set('internalNotes')}
                        errors={errors.internalNotes}
                    />
                </fieldset>

                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <LinkButton to={cancelPath}>Cancelar</LinkButton>
                    <Button type="submit" variant="primary" disabled={save.isPending || changed || missing}>
                        {save.isPending ? 'Guardando…' : creating ? 'Guardar cotización' : 'Guardar cambios'}
                    </Button>
                </div>
            </form>
        </>
    );
}
