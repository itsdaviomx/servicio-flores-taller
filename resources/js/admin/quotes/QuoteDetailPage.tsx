import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatCalendarDate } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { ItemsTable } from '@/shared/ui/ItemsTable';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { AuditSection } from '../audit/AuditEntries';
import { PlateBadge } from '../customers/vehicleParts';
import { flash, useFlash } from '../flash';
import { PhotosSection } from '../photos/PhotosSection';
import { PortalLinksSection } from '../portal/PortalLinksSection';
import { useDeleteQuote, useQuote, type Quote } from './api';
import { CustomerResponse } from './CustomerResponse';
import { allowsChanges, isOutOfValidity, QuoteStatusBadge, quoteListPath, quoteVehicleTitle, Section } from './parts';

export function QuoteDetailPage() {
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

    return <QuoteDetail quote={quote.data} onReload={() => void quote.refetch()} />;
}

export function MissingQuote() {
    return (
        <>
            <PageHeader title="Cotización no encontrada" back={{ to: quoteListPath(), label: 'Cotizaciones' }} />
            <EmptyState title="Esta cotización no existe o fue dada de baja." />
        </>
    );
}

function QuoteDetail({ quote, onReload }: { quote: Quote; onReload: () => void }) {
    const navigate = useNavigate();
    const message = useFlash();
    const remove = useDeleteQuote();
    const [confirming, setConfirming] = useState(false);

    const items = quote.items ?? [];

    function confirmDelete() {
        remove.mutate(quote, {
            onSuccess: () =>
                void navigate(quoteListPath(), { replace: true, state: flash(`${quote.number} fue dada de baja.`) }),
        });
    }

    return (
        <>
            <PageHeader
                title={quote.number}
                subtitle={
                    <span className="flex flex-wrap items-center gap-2">
                        <QuoteStatusBadge status={quote.status} />
                        <span>
                            {formatCalendarDate(quote.issuedOn)}
                            {quote.validUntil !== null &&
                                (isOutOfValidity(quote) ? (
                                    <span className="font-medium text-amber-800">
                                        {` · venció el ${formatCalendarDate(quote.validUntil)}`}
                                    </span>
                                ) : (
                                    ` · vigente hasta ${formatCalendarDate(quote.validUntil)}`
                                ))}
                        </span>
                    </span>
                }
                back={{ to: quoteListPath(), label: 'Cotizaciones' }}
                actions={
                    allowsChanges(quote) ? (
                        <LinkButton to={`/cotizaciones/${quote.id}/editar`} variant="primary">
                            Editar
                        </LinkButton>
                    ) : undefined
                }
            />

            <div className="space-y-6">
                {message !== null && <Banner>{message}</Banner>}

                {quote.status === 'accepted' && <WorkOrderLink quote={quote} />}

                <Section title="Cliente y vehículo">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="min-w-0">
                            <Link to={`/clientes/${quote.customerId}`} className="font-semibold text-blue-700 hover:underline">
                                {quote.customerName ?? 'Cliente'}
                            </Link>
                            <p className="text-slate-700">{quoteVehicleTitle(quote)}</p>
                        </div>
                        <PlateBadge plate={quote.vehicle.plate} />
                    </div>
                </Section>

                <Section title={`Partidas (${items.length})`}>
                    <ItemsTable items={items} subtotal={quote.subtotal} discount={quote.discount} total={quote.total} />
                </Section>

                {(quote.notes !== null || quote.internalNotes !== null) && (
                    <Section title="Notas">
                        <dl className="space-y-4">
                            {quote.notes !== null && (
                                <div>
                                    <dt className="text-sm text-slate-500">Para el cliente</dt>
                                    <dd className="mt-0.5 whitespace-pre-line text-slate-900">{quote.notes}</dd>
                                </div>
                            )}
                            {quote.internalNotes !== null && (
                                <div>
                                    <dt className="text-sm text-slate-500">Internas (solo el taller)</dt>
                                    <dd className="mt-0.5 whitespace-pre-line text-slate-900">{quote.internalNotes}</dd>
                                </div>
                            )}
                        </dl>
                    </Section>
                )}

                <PhotosSection owner={{ type: 'quote', id: quote.id }} />

                <PortalLinksSection
                    owner={{ type: 'quote', id: quote.id }}
                    customerId={quote.customerId}
                    number={quote.number}
                    vehicle={quoteVehicleTitle(quote)}
                    blockedReason={portalBlockedReason(quote, items.length)}
                    sendsDraft={quote.status === 'draft'}
                />

                <CustomerResponse quote={quote} onReload={onReload} />

                <AuditSection owner={{ type: 'quote', id: quote.id }} />

                {quote.status === 'draft' && (
                    <div className="border-t border-slate-200 pt-6">
                        <Button variant="ghost" className="text-red-700 hover:bg-red-50" onClick={() => setConfirming(true)}>
                            Dar de baja el borrador
                        </Button>
                    </div>
                )}
            </div>

            <ConfirmDialog
                open={confirming}
                title={`¿Dar de baja ${quote.number}?`}
                confirmLabel="Dar de baja"
                pending={remove.isPending}
                onConfirm={confirmDelete}
                onCancel={() => {
                    setConfirming(false);
                    remove.reset();
                }}
            >
                <p>Dejará de aparecer en la lista. Su folio no se vuelve a usar.</p>
                {remove.isError && (
                    <div className="mt-3 space-y-3">
                        <Banner tone="error">
                            {isApiError(remove.error) ? (remove.error.detail ?? remove.error.title) : 'No se pudo dar de baja.'}
                        </Banner>
                        {isApiError(remove.error, 412) && (
                            <Button
                                onClick={() => {
                                    setConfirming(false);
                                    remove.reset();
                                    onReload();
                                }}
                            >
                                Ver la versión actual
                            </Button>
                        )}
                    </div>
                )}
            </ConfirmDialog>
        </>
    );
}

/** Por qué no se le puede mandar el link al cliente; null si se puede. */
function portalBlockedReason(quote: Quote, items: number): string | null {
    if (quote.status === 'rejected' || quote.status === 'expired') {
        return 'Ya no está abierta: si el cliente todavía la quiere, haz una cotización nueva.';
    }

    if (isOutOfValidity(quote)) {
        return 'Ya venció: cambia la vigencia para que el cliente la pueda aceptar.';
    }

    return items === 0 ? 'Agrega partidas para poder mandarle la cotización.' : null;
}

/** Lo que sigue tras aceptarla: recibir el carro, o la orden que ya se abrió. */
function WorkOrderLink({ quote }: { quote: Quote }) {
    const order = quote.workOrder ?? null;

    return (
        <Section title="Orden de trabajo">
            {order === null ? (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-slate-700">Cuando llegue el carro, regístralo para abrir la orden con estas partidas.</p>
                    <LinkButton to={`/cotizaciones/${quote.id}/recibir`} variant="primary">
                        Recibir el carro
                    </LinkButton>
                </div>
            ) : (
                <p className="text-slate-700">
                    Se abrió la orden{' '}
                    <Link to={`/ordenes/${order.id}`} className="font-mono font-semibold text-blue-700 hover:underline">
                        {order.number}
                    </Link>
                    .
                </p>
            )}
        </Section>
    );
}
