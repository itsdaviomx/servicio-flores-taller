import { useState, type ReactNode } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatCalendarDate, formatDateTime } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ItemsTable } from '@/shared/ui/ItemsTable';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { AuditSection } from '../audit/AuditEntries';
import { AssignmentsSection } from '../collaborators/AssignmentsSection';
import { PlateBadge } from '../customers/vehicleParts';
import { flash, useFlash } from '../flash';
import { BALANCE_TONES, balanceLabel, balanceState } from '../payments/parts';
import { PaymentsSection } from '../payments/PaymentsSection';
import { PhotosSection } from '../photos/PhotosSection';
import { PortalLinksSection } from '../portal/PortalLinksSection';
import { quoteVehicleTitle, Section } from '../quotes/parts';
import type { PhotoKind } from '../photos/api';
import { useOrder, type WorkOrder } from './api';
import {
    formatMileage,
    fuelLabel,
    HoldBadge,
    isClosed,
    isOverdue,
    OffsiteBadge,
    orderListPath,
    OverdueBadge,
    StageBadge,
} from './parts';
import { StageDialog, StageSection, stageMessage, type StagePreset } from './StageControl';
import { StatusHistory } from './StatusHistory';

export function OrderDetailPage() {
    const { orderId = '' } = useParams();
    const order = useOrder(orderId);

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

    return <OrderDetail order={order.data} onReload={() => void order.refetch()} />;
}

export function MissingOrder() {
    return (
        <>
            <PageHeader title="Orden no encontrada" back={{ to: orderListPath(), label: 'Órdenes' }} />
            <EmptyState title="Esta orden no existe." />
        </>
    );
}

/** Lo que se propone fotografiar según la etapa: cómo llegó, el avance o cómo se entrega. */
function photoKindFor(order: WorkOrder): PhotoKind {
    if (order.status === 'received') {
        return 'intake';
    }

    return order.status === 'ready' || order.status === 'delivered' ? 'delivery' : 'progress';
}

function OrderDetail({ order, onReload }: { order: WorkOrder; onReload: () => void }) {
    const message = useFlash();
    const navigate = useNavigate();
    const { pathname } = useLocation();
    const [stage, setStage] = useState<StagePreset | null>(null);
    const closed = isClosed(order);
    const overdue = isOverdue(order);

    return (
        <>
            <PageHeader
                title={order.number}
                subtitle={
                    <span className="flex flex-wrap items-center gap-2">
                        <StageBadge status={order.status} />
                        {order.holdReason !== null && <HoldBadge reason={order.holdReason} />}
                        {overdue && <OverdueBadge />}
                        {order.atCollaborator !== null && <OffsiteBadge offsite={order.atCollaborator} />}
                        <span>Llegó {formatDateTime(order.receivedAt)}</span>
                        {order.status !== 'cancelled' && (
                            <span className={`font-medium ${BALANCE_TONES[balanceState(order.balance)]}`}>
                                · {balanceLabel(order.balance)}
                            </span>
                        )}
                    </span>
                }
                back={{ to: orderListPath(), label: 'Órdenes' }}
                actions={
                    closed ? undefined : (
                        <LinkButton to={`/ordenes/${order.id}/editar`} variant="primary">
                            Editar
                        </LinkButton>
                    )
                }
            />

            <div className="space-y-6">
                {message !== null && <Banner>{message}</Banner>}

                <StageSection order={order} onChange={setStage} />

                <Section title="Cliente y vehículo">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="min-w-0">
                            <Link to={`/clientes/${order.customerId}`} className="font-semibold text-blue-700 hover:underline">
                                {order.customerName}
                            </Link>
                            <p className="text-slate-700">{quoteVehicleTitle(order)}</p>
                        </div>
                        <PlateBadge plate={order.vehicle.plate} />
                    </div>
                    {order.quoteId !== null && (
                        <p className="mt-3 text-slate-700">
                            De la cotización{' '}
                            <Link to={`/cotizaciones/${order.quoteId}`} className="font-mono font-semibold text-blue-700 hover:underline">
                                {order.quoteNumber}
                            </Link>
                        </p>
                    )}
                </Section>

                <Section title="Recepción y entrega">
                    <dl className="grid gap-4 sm:grid-cols-2">
                        <Detail label="Llegó">{formatDateTime(order.receivedAt)}</Detail>
                        {order.deliveredAt !== null ? (
                            <Detail label="Entregada">{formatDateTime(order.deliveredAt)}</Detail>
                        ) : (
                            <Detail label="Entrega estimada">
                                {order.promisedOn === null ? (
                                    <Missing>Sin fecha</Missing>
                                ) : (
                                    <span className={overdue ? 'font-medium text-red-800' : undefined}>
                                        {formatCalendarDate(order.promisedOn)}
                                        {overdue && ' · atrasada'}
                                    </span>
                                )}
                            </Detail>
                        )}
                        <Detail label="Kilometraje">
                            {order.mileage === null ? <Missing>Sin registrar</Missing> : formatMileage(order.mileage)}
                        </Detail>
                        <Detail label="Gasolina">
                            {order.fuelEighths === null ? <Missing>Sin registrar</Missing> : <FuelGauge eighths={order.fuelEighths} />}
                        </Detail>
                        <Detail label="Daños que ya traía" wide>
                            {order.existingDamage ?? <Missing>Ninguno registrado</Missing>}
                        </Detail>
                        <Detail label="Objetos que deja en el carro" wide>
                            {order.belongings ?? <Missing>Ninguno registrado</Missing>}
                        </Detail>
                    </dl>
                </Section>

                <Section title={`Partidas (${order.items?.length ?? 0})`}>
                    <ItemsTable
                        items={order.items ?? []}
                        subtotal={order.subtotal}
                        discount={order.discount}
                        total={order.total}
                    />
                </Section>

                <PhotosSection
                    owner={{ type: 'order', id: order.id }}
                    defaultKind={photoKindFor(order)}
                    sourceQuoteId={order.quoteId}
                />

                <PortalLinksSection
                    owner={{ type: 'order', id: order.id }}
                    customerId={order.customerId}
                    number={order.number}
                    vehicle={quoteVehicleTitle(order)}
                />

                <AssignmentsSection order={order} />

                <PaymentsSection order={order} />

                {order.notes !== null && (
                    <Section title="Notas internas">
                        <p className="whitespace-pre-line text-slate-900">{order.notes}</p>
                    </Section>
                )}

                <StatusHistory orderId={order.id} />

                <AuditSection owner={{ type: 'order', id: order.id }} />

                {!closed && (
                    <div className="border-t border-slate-200 pt-6">
                        <Button
                            variant="ghost"
                            className="text-red-700 hover:bg-red-50"
                            onClick={() => setStage({ status: 'cancelled', holdReason: null })}
                        >
                            Cancelar la orden
                        </Button>
                    </div>
                )}
            </div>

            {stage !== null && (
                <StageDialog
                    order={order}
                    preset={stage}
                    onClose={() => setStage(null)}
                    onDone={(changed) => {
                        setStage(null);
                        // El aviso anterior ("Orden abierta.") ya no aplica.
                        void navigate(pathname, { replace: true, state: flash(stageMessage(order, changed)) });
                    }}
                    onReload={onReload}
                />
            )}
        </>
    );
}

function Detail({ label, wide = false, children }: { label: string; wide?: boolean; children: ReactNode }) {
    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="mt-0.5 whitespace-pre-line text-slate-900">{children}</dd>
        </div>
    );
}

function Missing({ children }: { children: ReactNode }) {
    return <span className="text-slate-500">{children}</span>;
}

/** Tanque en octavos: el número y una barra para verlo de un vistazo. */
function FuelGauge({ eighths }: { eighths: number }) {
    return (
        <span className="flex items-center gap-3">
            <span>{fuelLabel(eighths)}</span>
            <span aria-hidden="true" className="flex gap-0.5">
                {Array.from({ length: 8 }, (_, index) => (
                    <span key={index} className={`h-3 w-2 rounded-sm ${index < eighths ? 'bg-slate-700' : 'bg-slate-200'}`} />
                ))}
            </span>
        </span>
    );
}
