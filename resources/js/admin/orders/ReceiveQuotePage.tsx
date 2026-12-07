import { useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatMoney, plural } from '@/shared/format';
import { uuidv7 } from '@/shared/uuid';
import { Button } from '@/shared/ui/Button';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary, useFormValues } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { flash } from '../flash';
import { useQuote, type Quote } from '../quotes/api';
import { quoteVehicleTitle, STATUS_LABELS } from '../quotes/parts';
import { MissingQuote } from '../quotes/QuoteDetailPage';
import { VehicleCard } from '../quotes/VehiclePicker';
import { useReceiveQuote } from './api';
import { detailFields, detailValues, RECEPTION_FIELDS } from './formValues';
import { DeliveryFieldset, ReceptionFieldset } from './ReceptionFields';

/** El carro de una cotización aceptada llega al taller: se abre su orden. */
export function ReceiveQuotePage() {
    const { quoteId = '' } = useParams();
    const quote = useQuote(quoteId);

    if (quote.isPending) {
        return <LoadingState />;
    }

    if (quote.isError) {
        return isApiError(quote.error, 404) ? (
            <MissingQuote />
        ) : (
            <ErrorState error={quote.error} onRetry={() => void quote.refetch()} />
        );
    }

    const back = { to: `/cotizaciones/${quote.data.id}`, label: quote.data.number };
    const order = quote.data.workOrder ?? null;

    if (order !== null) {
        return (
            <>
                <PageHeader title="Recibir el carro" back={back} />
                <EmptyState title={`Esta cotización ya se convirtió en la orden ${order.number}.`}>
                    <LinkButton to={`/ordenes/${order.id}`} variant="primary" className="mt-2">
                        Ver la orden
                    </LinkButton>
                </EmptyState>
            </>
        );
    }

    if (quote.data.status !== 'accepted') {
        return (
            <>
                <PageHeader title="Recibir el carro" back={back} />
                <EmptyState
                    title={`Esta cotización está ${STATUS_LABELS[quote.data.status].toLowerCase()}.`}
                >
                    Solo se abre una orden de una cotización aceptada.
                </EmptyState>
            </>
        );
    }

    return <ReceiveForm quote={quote.data} />;
}

function ReceiveForm({ quote }: { quote: Quote }) {
    const navigate = useNavigate();
    const receive = useReceiveQuote();
    const form = useRef<HTMLFormElement>(null);
    // Una clave por formulario: si "Abrir la orden" se repite, es la misma.
    const [idempotencyKey] = useState(uuidv7);
    const { values, set } = useFormValues(detailValues());
    const errors = fieldErrorsOf(receive.error);
    const detailPath = `/cotizaciones/${quote.id}`;
    const itemCount = quote.items?.length ?? 0;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        receive.mutate(
            { quoteId: quote.id, fields: detailFields(values, RECEPTION_FIELDS), idempotencyKey },
            {
                onSuccess: (order) =>
                    void navigate(`/ordenes/${order.id}`, {
                        replace: true,
                        state: flash(`Orden ${order.number} abierta.`),
                    }),
                onError: () => focusFirstInvalid(form.current),
            },
        );
    }

    return (
        <>
            <PageHeader
                title="Recibir el carro"
                subtitle={`Abre la orden de trabajo de ${quote.number}.`}
                back={{ to: detailPath, label: quote.number }}
            />

            <form ref={form} onSubmit={submit} noValidate className="max-w-4xl space-y-6">
                <FormErrorSummary error={receive.error} shownFields={RECEPTION_FIELDS} />

                <section className="space-y-3 rounded-xl border border-slate-200 bg-white p-5">
                    <h2 className="text-lg font-semibold">Lo que se aceptó</h2>
                    <VehicleCard title={quoteVehicleTitle(quote)} plate={quote.vehicle.plate} customerName={quote.customerName} />
                    <p className="text-slate-700">
                        {plural(itemCount, 'partida')} por <strong className="tabular-nums">{formatMoney(quote.total)}</strong>
                        . Se copian a la orden; si durante el trabajo sale algo más, se agrega ahí sin cambiar la
                        cotización.
                    </p>
                </section>

                <ReceptionFieldset values={values} set={set} errors={errors} />
                <DeliveryFieldset values={values} set={set} errors={errors} />

                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <LinkButton to={detailPath}>Cancelar</LinkButton>
                    <Button type="submit" variant="primary" disabled={receive.isPending}>
                        {receive.isPending ? 'Abriendo…' : 'Abrir la orden'}
                    </Button>
                </div>
            </form>
        </>
    );
}
