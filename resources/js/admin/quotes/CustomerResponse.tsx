import { useState } from 'react';

import { isApiError } from '@/shared/api/client';
import { formatCalendarDate, formatDateTime, formatMoney } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { TextAreaField } from '@/shared/ui/fields';
import { LinkButton } from '@/shared/ui/LinkButton';
import { Banner } from '@/shared/ui/states';
import { uuidv7 } from '@/shared/uuid';

import { useDecideQuote, type DecisionOutcome, type Quote, type QuoteDecision } from './api';
import { allowsChanges, isOutOfValidity, Section } from './parts';

const CHANNEL_LABELS: Record<QuoteDecision['channel'], string> = {
    in_person: 'En persona',
    portal: 'Desde el portal',
};

/**
 * Respuesta del cliente: registrarla mientras la cotización está abierta o
 * mostrar la que dio. Se queda montado al decidir, para que el diálogo se
 * cierre aunque la cotización cambie debajo.
 */
export function CustomerResponse({ quote, onReload }: { quote: Quote; onReload: () => void }) {
    const decide = useDecideQuote();
    const [outcome, setOutcome] = useState<DecisionOutcome | null>(null);
    const [reason, setReason] = useState('');
    // Una clave por intento: reintentar lo mismo la repite y el servidor no
    // decide dos veces; cambiar el motivo ya es otra petición.
    const [idempotencyKey, setIdempotencyKey] = useState(uuidv7);

    if (quote.decision !== undefined && quote.decision !== null) {
        return <DecisionSummary decision={quote.decision} />;
    }

    if (!allowsChanges(quote)) {
        return null;
    }

    if (isOutOfValidity(quote) && quote.validUntil !== null) {
        return <OutOfValidity quote={quote} validUntil={quote.validUntil} />;
    }

    const hasItems = (quote.items ?? []).length > 0;
    const error = decide.error;
    const reasonErrors = isApiError(error) ? error.fieldErrors.reason : undefined;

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

    function confirm() {
        if (outcome !== null) {
            decide.mutate({ quote, outcome, reason, idempotencyKey }, { onSuccess: () => setOutcome(null) });
        }
    }

    return (
        <Section title="Respuesta del cliente">
            <p className="text-slate-700">Cuando el cliente te diga si la acepta, regístralo aquí.</p>
            <div className="mt-4 flex flex-col gap-3 sm:flex-row">
                <Button variant="primary" onClick={() => open('accepted')} disabled={!hasItems}>
                    Registrar aceptación
                </Button>
                <Button onClick={() => open('rejected')}>Registrar rechazo</Button>
            </div>
            {!hasItems && <p className="mt-2 text-sm text-slate-500">Agrega partidas para poder registrar la aceptación.</p>}

            <ConfirmDialog
                open={outcome !== null}
                title={outcome === 'accepted' ? `¿El cliente aceptó ${quote.number}?` : `¿El cliente rechazó ${quote.number}?`}
                confirmLabel={outcome === 'accepted' ? 'Registrar aceptación' : 'Registrar rechazo'}
                confirmVariant={outcome === 'accepted' ? 'primary' : 'danger'}
                pending={decide.isPending}
                onConfirm={confirm}
                onCancel={close}
            >
                {outcome === 'accepted' ? (
                    <p>
                        Queda registrado que la aceptó en persona, por {formatMoney(quote.total)}. Después ya no se
                        podrá editar.
                    </p>
                ) : (
                    <div className="space-y-4">
                        <p>Queda registrado en persona y es definitivo: si cambia de opinión, se hace otra cotización.</p>
                        <TextAreaField
                            name="reason"
                            label="Motivo (opcional)"
                            hint="Por ejemplo: lo hará con su aseguradora."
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
                        <Banner tone="error">
                            {isApiError(error) ? (error.detail ?? error.title) : 'No se pudo registrar la respuesta.'}
                        </Banner>
                        {isApiError(error, 412) && (
                            <Button
                                onClick={() => {
                                    close();
                                    onReload();
                                }}
                            >
                                Ver la versión actual
                            </Button>
                        )}
                    </div>
                )}
            </ConfirmDialog>
        </Section>
    );
}

/** Ya no se registra la respuesta: el servidor respondería 409 QUOTE_LOCKED. */
function OutOfValidity({ quote, validUntil }: { quote: Quote; validUntil: string }) {
    return (
        <Section title="Respuesta del cliente">
            <p className="text-slate-700">
                Venció el {formatCalendarDate(validUntil)}: ya no se puede registrar si la acepta o la rechaza. Si el
                cliente todavía la quiere, cambia la vigencia.
            </p>
            <div className="mt-4">
                <LinkButton to={`/cotizaciones/${quote.id}/editar`}>Cambiar la vigencia</LinkButton>
            </div>
        </Section>
    );
}

function DecisionSummary({ decision }: { decision: QuoteDecision }) {
    const accepted = decision.decision === 'accepted';

    return (
        <Section title="Respuesta del cliente">
            <p className={`text-lg font-semibold ${accepted ? 'text-emerald-800' : 'text-red-800'}`}>
                {accepted ? 'La aceptó' : 'La rechazó'}
            </p>
            <p className="text-slate-600">
                {CHANNEL_LABELS[decision.channel]} · {formatDateTime(decision.decidedAt)}
            </p>
            {decision.reason !== null && (
                <dl className="mt-3">
                    <dt className="text-sm text-slate-500">Motivo</dt>
                    <dd className="mt-0.5 whitespace-pre-line text-slate-900">{decision.reason}</dd>
                </dl>
            )}
        </Section>
    );
}
