import { useState } from 'react';

import { isApiError } from '@/shared/api/client';
import { formatCalendarDate, formatDateTime, formatMoney } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { TextAreaField } from '@/shared/ui/fields';
import { ItemsTable } from '@/shared/ui/ItemsTable';
import { Banner } from '@/shared/ui/states';
import { uuidv7 } from '@/shared/uuid';
import { isPastValidity } from '@/shared/validity';

import { useDecideQuote, useReloadJob, type DecisionOutcome, type PortalQuote } from './api';
import { Badge, Card, Fact } from './parts';

/**
 * La cotización y, mientras está enviada, vigente y sin orden, aceptar o
 * rechazar. Se decide sobre la versión que se ve: si el taller la cambió,
 * el servidor responde 412 y se pide revisar la nueva.
 */
export function QuoteSection({ quote, canDecide, embedded = false }: { quote: PortalQuote; canDecide: boolean; embedded?: boolean }) {
    // Pasada la vigencia sigue como enviada: nada la marca al pasar la fecha.
    const expired = quote.status === 'expired' || (quote.status === 'sent' && isPastValidity(quote.validUntil));

    return (
        // Dentro del desplegable, el título ya está en el resumen.
        <Card title={embedded ? undefined : `Cotización ${quote.number}`} flat={embedded}>
            <QuoteState quote={quote} expired={expired} />

            <dl className="mb-4">
                <Fact label="Fecha">{formatCalendarDate(quote.issuedOn)}</Fact>
                {quote.validUntil !== null && quote.status === 'sent' && !expired && (
                    <Fact label="Válida hasta">{formatCalendarDate(quote.validUntil)}</Fact>
                )}
            </dl>

            <ItemsTable items={quote.items} subtotal={quote.subtotal} discount={quote.discount} total={quote.total} />

            {quote.notes !== null && (
                <div className="mt-4 rounded-lg bg-slate-50 p-4">
                    <p className="text-sm font-medium text-slate-600">Notas del taller</p>
                    <p className="mt-1 whitespace-pre-line text-slate-900">{quote.notes}</p>
                </div>
            )}

            {canDecide && quote.status === 'sent' && !expired && <Decision quote={quote} />}
        </Card>
    );
}

function QuoteState({ quote, expired }: { quote: PortalQuote; expired: boolean }) {
    if (expired) {
        return (
            <p className="mb-4 rounded-lg bg-amber-50 p-3 text-amber-900">
                {quote.validUntil === null
                    ? 'Esta cotización ya venció.'
                    : `Esta cotización venció el ${formatCalendarDate(quote.validUntil)}.`}{' '}
                Si todavía te interesa, avísale al taller.
            </p>
        );
    }

    switch (quote.status) {
        case 'accepted':
            return (
                <p className="mb-4">
                    <Badge tone="emerald">Aceptada</Badge>
                    {quote.decidedAt !== null && (
                        <span className="ml-2 text-slate-600">{formatDateTime(quote.decidedAt)}</span>
                    )}
                </p>
            );
        case 'rejected':
            return (
                <p className="mb-4">
                    <Badge tone="red">Rechazada</Badge>
                    {quote.decidedAt !== null && (
                        <span className="ml-2 text-slate-600">{formatDateTime(quote.decidedAt)}</span>
                    )}
                </p>
            );
        default:
            return null;
    }
}

function Decision({ quote }: { quote: PortalQuote }) {
    const decide = useDecideQuote();
    const reload = useReloadJob();
    const [outcome, setOutcome] = useState<DecisionOutcome | null>(null);
    const [reason, setReason] = useState('');
    // Una clave por intento: si la red falla y se reintenta, el servidor no decide dos veces.
    const [idempotencyKey, setIdempotencyKey] = useState(uuidv7);
    const error = decide.error;
    const reasonErrors = isApiError(error) ? error.fieldErrors.reason : undefined;
    // La cotización cambió (412) o ya no está abierta (409): hay que ver la actual.
    const stale = isApiError(error, 412) || isApiError(error, 409);

    function open(next: DecisionOutcome) {
        decide.reset();
        setReason('');
        setIdempotencyKey(uuidv7());
        setOutcome(next);
    }

    function close() {
        setOutcome(null);
        decide.reset();
    }

    return (
        <div className="mt-6 border-t border-slate-200 pt-5">
            <p className="font-medium text-slate-900">¿Autorizas el trabajo?</p>
            <p className="mt-1 text-slate-600">Tu respuesta le llega al taller en ese momento.</p>
            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                <Button variant="primary" onClick={() => open('accepted')}>
                    Aceptar cotización
                </Button>
                <Button onClick={() => open('rejected')}>Rechazar</Button>
            </div>

            <ConfirmDialog
                open={outcome !== null}
                title={outcome === 'accepted' ? '¿Aceptas la cotización?' : '¿Rechazas la cotización?'}
                confirmLabel={outcome === 'accepted' ? 'Sí, la acepto' : 'Rechazar cotización'}
                confirmVariant={outcome === 'accepted' ? 'primary' : 'danger'}
                pending={decide.isPending}
                onConfirm={() => {
                    if (outcome !== null) {
                        decide.mutate({ quote, outcome, reason, idempotencyKey }, { onSuccess: () => setOutcome(null) });
                    }
                }}
                onCancel={close}
            >
                {outcome === 'accepted' ? (
                    <p>
                        Autorizas el trabajo de la cotización {quote.number} por {formatMoney(quote.total)}. El taller
                        se pondrá en contacto contigo.
                    </p>
                ) : (
                    <div className="space-y-4">
                        <p>El taller verá que la rechazaste. Si cambias de opinión, pídele una cotización nueva.</p>
                        <TextAreaField
                            name="reason"
                            label="¿Por qué? (opcional)"
                            hint="Por ejemplo: lo haré con mi aseguradora."
                            value={reason}
                            onChange={(value) => {
                                setReason(value);
                                setIdempotencyKey(uuidv7());
                            }}
                            errors={reasonErrors}
                            maxLength={255}
                            disabled={decide.isPending}
                        />
                    </div>
                )}

                {error !== null && reasonErrors === undefined && (
                    <div className="mt-3 space-y-3">
                        <Banner tone="error">{decisionError(error)}</Banner>
                        {stale && (
                            <Button
                                onClick={() => {
                                    close();
                                    void reload();
                                }}
                            >
                                Ver la cotización actual
                            </Button>
                        )}
                    </div>
                )}
            </ConfirmDialog>
        </div>
    );
}

function decisionError(error: unknown): string {
    if (isApiError(error, 412)) {
        return 'El taller actualizó la cotización mientras la veías. Revisa la versión nueva antes de decidir.';
    }

    if (isApiError(error, 429)) {
        return 'Hubo demasiados intentos con este link. Espera un rato o llama al taller.';
    }

    return isApiError(error) ? (error.detail ?? error.title) : 'No se pudo enviar tu respuesta. Intenta de nuevo.';
}
