import { useState, type ReactNode } from 'react';
import { useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatDate, formatPhone, plural, whatsappUrl } from '@/shared/format';
import { Button, buttonClass } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { flash, useFlash } from '../flash';
import { useCustomerQuotes } from '../quotes/api';
import { QuoteRow } from '../quotes/QuotesPage';
import { useCustomer, useDeleteCustomer, type Customer } from './api';
import { CFDI_USES, TAX_REGIMES } from './catalogs';
import { directoryBackLink } from './listControls';
import { PlateBadge, vehicleTitle } from './vehicleParts';

export function CustomerDetailPage() {
    const { customerId = '' } = useParams();
    const customer = useCustomer(customerId);

    if (customer.isPending) {
        return <LoadingState />;
    }

    if (customer.isError) {
        return isApiError(customer.error, 404) ? (
            <MissingCustomer />
        ) : (
            <ErrorState error={customer.error} onRetry={() => void customer.refetch()} />
        );
    }

    return <CustomerDetail customer={customer.data} />;
}

export function MissingCustomer() {
    return (
        <>
            <PageHeader title="Cliente no encontrado" back={directoryBackLink()} />
            <EmptyState title="Este cliente no existe o fue dado de baja." />
        </>
    );
}

function CustomerDetail({ customer }: { customer: Customer }) {
    const navigate = useNavigate();
    const message = useFlash();
    const remove = useDeleteCustomer();
    const [confirming, setConfirming] = useState(false);

    const vehicles = customer.vehicles ?? [];
    const whatsapp = customer.whatsapp ?? customer.phone;
    const hasTaxData = [customer.taxId, customer.legalName, customer.taxRegime, customer.taxZip, customer.cfdiUse].some(
        (value) => value !== null,
    );

    function confirmDelete() {
        remove.mutate(customer.id, {
            onSuccess: () =>
                void navigate('/clientes', { replace: true, state: flash(`${customer.name} fue dado de baja.`) }),
        });
    }

    return (
        <>
            <PageHeader
                title={customer.name}
                subtitle={`Cliente desde ${formatDate(customer.createdAt)}`}
                back={directoryBackLink()}
                actions={
                    <LinkButton to={`/clientes/${customer.id}/editar`} variant="primary">
                        Editar
                    </LinkButton>
                }
            />

            <div className="space-y-6">
                {message !== null && <Banner>{message}</Banner>}

                <Section title="Contacto">
                    {customer.phone === null && whatsapp === null && customer.email === null ? (
                        <p className="text-slate-600">Sin datos de contacto.</p>
                    ) : (
                        <>
                            <dl className="grid gap-4 sm:grid-cols-3">
                                <Item label="Teléfono">{customer.phone && formatPhone(customer.phone)}</Item>
                                <Item label="WhatsApp">{customer.whatsapp && formatPhone(customer.whatsapp)}</Item>
                                <Item label="Correo">
                                    {customer.email && <span className="break-all">{customer.email}</span>}
                                </Item>
                            </dl>
                            <div className="mt-4 flex flex-wrap gap-2">
                                {customer.phone !== null && (
                                    <a href={`tel:+52${customer.phone}`} className={buttonClass('secondary')}>
                                        Llamar
                                    </a>
                                )}
                                {whatsapp !== null && (
                                    <a
                                        href={whatsappUrl(whatsapp)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className={buttonClass('secondary')}
                                    >
                                        WhatsApp
                                    </a>
                                )}
                                {customer.email !== null && (
                                    <a href={`mailto:${customer.email}`} className={buttonClass('secondary')}>
                                        Correo
                                    </a>
                                )}
                            </div>
                        </>
                    )}
                </Section>

                <Section
                    title={`Vehículos (${vehicles.length})`}
                    action={
                        <LinkButton to={`/clientes/${customer.id}/vehiculos/nuevo`} variant="ghost">
                            + Agregar vehículo
                        </LinkButton>
                    }
                >
                    {vehicles.length === 0 ? (
                        <p className="text-slate-600">Aún no tiene vehículos registrados.</p>
                    ) : (
                        <ul className="divide-y divide-slate-200">
                            {vehicles.map((vehicle) => (
                                <li key={vehicle.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <div className="min-w-0">
                                        <p className="font-semibold text-slate-900">{vehicleTitle(vehicle)}</p>
                                        <p className="text-sm text-slate-600">
                                            {[vehicle.color, vehicle.paintCode && `Pintura ${vehicle.paintCode}`]
                                                .filter(Boolean)
                                                .join(' · ') || 'Sin color registrado'}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <PlateBadge plate={vehicle.plate} />
                                        <LinkButton to={`/vehiculos/${vehicle.id}/editar`}>Editar</LinkButton>
                                        <LinkButton to={`/cotizaciones/nueva?vehiculo=${vehicle.id}`}>Cotizar</LinkButton>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>

                <CustomerQuotes customer={customer} />

                <Section title="Datos fiscales">
                    {hasTaxData ? (
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <Item label="RFC">{customer.taxId}</Item>
                            <Item label="Razón social">{customer.legalName}</Item>
                            <Item label="Régimen fiscal">
                                {TAX_REGIMES.find((option) => option.value === customer.taxRegime)?.label ??
                                    customer.taxRegime}
                            </Item>
                            <Item label="Código postal fiscal">{customer.taxZip}</Item>
                            <Item label="Uso de CFDI">
                                {CFDI_USES.find((option) => option.value === customer.cfdiUse)?.label ?? customer.cfdiUse}
                            </Item>
                        </dl>
                    ) : (
                        <p className="text-slate-600">Sin datos fiscales. Se agregan cuando el cliente pide factura.</p>
                    )}
                </Section>

                {customer.notes !== null && (
                    <Section title="Notas">
                        <p className="whitespace-pre-line text-slate-800">{customer.notes}</p>
                    </Section>
                )}

                <div className="border-t border-slate-200 pt-6">
                    <Button variant="ghost" className="text-red-700 hover:bg-red-50" onClick={() => setConfirming(true)}>
                        Dar de baja al cliente
                    </Button>
                </div>
            </div>

            <ConfirmDialog
                open={confirming}
                title={`¿Dar de baja a ${customer.name}?`}
                confirmLabel="Dar de baja"
                pending={remove.isPending}
                onConfirm={confirmDelete}
                onCancel={() => {
                    setConfirming(false);
                    remove.reset();
                }}
            >
                <p>
                    {vehicles.length > 0
                        ? `También se darán de baja sus ${plural(vehicles.length, 'vehículo')}. `
                        : ''}
                    Dejará de aparecer en las búsquedas; su historial se conserva.
                </p>
                {remove.isError && (
                    <div className="mt-3">
                        <Banner tone="error">
                            {isApiError(remove.error) ? (remove.error.detail ?? remove.error.title) : 'No se pudo dar de baja.'}
                        </Banner>
                    </div>
                )}
            </ConfirmDialog>
        </>
    );
}

/** Las cotizaciones más recientes del cliente; las demás, en la lista con su nombre. */
function CustomerQuotes({ customer }: { customer: Customer }) {
    const quotes = useCustomerQuotes(customer.id);
    const total = quotes.data?.meta.total ?? 0;

    return (
        <Section
            title={quotes.isSuccess ? `Cotizaciones (${total})` : 'Cotizaciones'}
            action={
                total > (quotes.data?.data.length ?? 0) ? (
                    <LinkButton to={`/cotizaciones?q=${encodeURIComponent(customer.name)}`} variant="ghost">
                        Ver todas
                    </LinkButton>
                ) : undefined
            }
        >
            {quotes.isPending ? (
                <LoadingState />
            ) : quotes.isError ? (
                <ErrorState error={quotes.error} onRetry={() => void quotes.refetch()} />
            ) : quotes.data.data.length === 0 ? (
                <p className="text-slate-600">
                    {customer.vehicleCount === 0
                        ? 'Sin cotizaciones. Agrega un vehículo para cotizarle.'
                        : 'Sin cotizaciones. Usa «Cotizar» en uno de sus vehículos.'}
                </p>
            ) : (
                <ul className="-mx-5 -mb-5 divide-y divide-slate-200 border-t border-slate-200">
                    {quotes.data.data.map((quote) => (
                        <li key={quote.id}>
                            <QuoteRow quote={quote} showCustomer={false} />
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

function Section({ title, action, children }: { title: string; action?: ReactNode; children: ReactNode }) {
    return (
        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white p-5">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold text-slate-900">{title}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}

function Item({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="mt-0.5 text-slate-900">{children === null || children === '' ? '—' : children}</dd>
        </div>
    );
}
