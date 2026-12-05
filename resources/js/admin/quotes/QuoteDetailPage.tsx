import { useState, type ReactNode } from 'react';
import { Link, useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatCalendarDate, formatMoney } from '@/shared/format';
import { Button, LinkButton } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { PlateBadge } from '../customers/vehicleParts';
import { flash, useFlash } from '../flash';
import { useDeleteQuote, useQuote, type Quote } from './api';
import { allowsChanges, formatQuantity, QuoteStatusBadge, quoteListPath, quoteVehicleTitle } from './parts';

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
    const hasDiscount = quote.discount !== '0.00';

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
                            {quote.validUntil !== null && ` · vigente hasta ${formatCalendarDate(quote.validUntil)}`}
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
                    {items.length === 0 ? (
                        <p className="text-slate-600">Sin partidas todavía.</p>
                    ) : (
                        <table className="w-full text-left">
                            <thead className="sr-only md:not-sr-only">
                                <tr className="border-b border-slate-200 text-sm text-slate-600">
                                    <th scope="col" className="pb-2 font-medium">
                                        Descripción
                                    </th>
                                    <th scope="col" className="pb-2 text-right font-medium">
                                        Cantidad
                                    </th>
                                    <th scope="col" className="pb-2 text-right font-medium">
                                        Precio unitario
                                    </th>
                                    <th scope="col" className="pb-2 text-right font-medium">
                                        Importe
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200">
                                {items.map((item, index) => (
                                    // Una fila en iPad; en el celular, descripción arriba y números abajo.
                                    <tr key={index} className="grid grid-cols-[1fr_auto] gap-x-3 py-3 md:table-row">
                                        <td className="col-span-full break-words text-slate-900 md:py-3 md:pr-4">
                                            {item.description}
                                        </td>
                                        <td className="text-sm text-slate-600 tabular-nums md:py-3 md:text-right md:text-base md:text-slate-900">
                                            {formatQuantity(item.quantity)}
                                            <span className="md:hidden"> × {formatMoney(item.unitPrice)}</span>
                                        </td>
                                        <td className="hidden tabular-nums md:table-cell md:py-3 md:text-right">
                                            {formatMoney(item.unitPrice)}
                                        </td>
                                        <td className="text-right font-medium tabular-nums md:py-3">
                                            {formatMoney(item.amount)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}

                    <dl className="mt-4 ml-auto max-w-xs space-y-1 border-t border-slate-200 pt-4">
                        <Total label="Subtotal" amount={quote.subtotal} />
                        {hasDiscount && <Total label="Descuento" amount={`-${quote.discount}`} />}
                        <Total label="Total" amount={quote.total} strong />
                    </dl>
                    <p className="mt-2 text-right text-sm text-slate-500">Precios con IVA incluido.</p>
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

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="rounded-xl border border-slate-200 bg-white p-5">
            <h2 className="mb-3 text-lg font-semibold text-slate-900">{title}</h2>
            {children}
        </section>
    );
}

function Total({ label, amount, strong = false }: { label: string; amount: string; strong?: boolean }) {
    return (
        <div className={`flex items-center justify-between gap-4 ${strong ? 'text-lg font-semibold' : ''}`}>
            <dt className={strong ? '' : 'text-slate-600'}>{label}</dt>
            <dd className="tabular-nums">{formatMoney(amount)}</dd>
        </div>
    );
}
