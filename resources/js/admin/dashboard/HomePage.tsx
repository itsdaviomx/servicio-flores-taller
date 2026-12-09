import type { ReactNode } from 'react';
import { Link } from 'react-router';

import { formatLongDate, formatMoney, plural } from '@/shared/format';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { AssignmentLinkRow } from '../collaborators/AssignmentLinkRow';
import { OrderRow } from '../orders/OrdersPage';
import { STAGE_SHORT_LABELS } from '../orders/parts';
import { useSession } from '../session';
import { useDashboard, useOrderPreview, useVehiclesOutPreview, type Dashboard, type OpenStatus } from './api';

const OPEN_STAGES = ['received', 'bodywork', 'prep', 'paint', 'finishing', 'ready'] as const satisfies readonly OpenStatus[];

/**
 * Inicio: cómo está el taller hoy. Cada número lleva a la lista que cuenta;
 * debajo, lo próximo a entregar, los carros fuera y lo que deben carros ya
 * entregados.
 */
export function HomePage() {
    const session = useSession();
    const dashboard = useDashboard();

    return (
        <>
            <PageHeader
                title={`Hola, ${session.data?.name ?? ''}`}
                subtitle={dashboard.data === undefined ? 'Resumen del taller' : formatLongDate(dashboard.data.date)}
                actions={
                    <>
                        <LinkButton to="/cotizaciones/nueva" variant="primary">
                            Nueva cotización
                        </LinkButton>
                        <LinkButton to="/ordenes/nueva">Nueva orden</LinkButton>
                        <LinkButton to="/vehiculos">Buscar placas</LinkButton>
                    </>
                }
            />

            <div className="@container space-y-8">
                {dashboard.isPending ? (
                    <LoadingState />
                ) : dashboard.isError ? (
                    <ErrorState error={dashboard.error} onRetry={() => void dashboard.refetch()} />
                ) : (
                    <>
                        <Tiles dashboard={dashboard.data} />
                        <Stages byStatus={dashboard.data.byStatus} />
                    </>
                )}

                <UpcomingDeliveries />
                {(dashboard.data?.atCollaborators.vehicles ?? 0) > 0 && <VehiclesOut />}
                {(dashboard.data?.deliveredOwing.orders ?? 0) > 0 && <DeliveredOwing />}

                {/* En el celular la barra de abajo no tiene estas secciones; en el iPad están en la lateral. */}
                <nav aria-label="Más secciones" className="flex flex-wrap gap-3 md:hidden">
                    <LinkButton to="/campo">Captura en campo</LinkButton>
                    <LinkButton to="/pagos">Pagos del mes</LinkButton>
                    <LinkButton to="/catalogo">Catálogo de servicios</LinkButton>
                    <LinkButton to="/bitacora">Bitácora</LinkButton>
                </nav>
            </div>
        </>
    );
}

type Tone = 'neutral' | 'alert' | 'good';

const TILE_TONES: Record<Tone, string> = {
    neutral: 'border-slate-200 bg-white hover:bg-slate-50',
    alert: 'border-red-200 bg-red-50 hover:bg-red-100',
    good: 'border-emerald-200 bg-emerald-50 hover:bg-emerald-100',
};

function Tile({
    to,
    label,
    value,
    detail,
    tone = 'neutral',
    className = '',
}: {
    to: string;
    label: string;
    value: string;
    detail?: ReactNode;
    tone?: Tone;
    className?: string;
}) {
    return (
        <Link to={to} className={`flex min-h-28 flex-col rounded-xl border p-4 ${TILE_TONES[tone]} ${className}`}>
            <span className="font-medium text-slate-700">{label}</span>
            <span className="mt-1 text-3xl font-semibold text-slate-900 tabular-nums">{value}</span>
            {detail !== undefined && <span className="mt-1 text-sm text-slate-700">{detail}</span>}
        </Link>
    );
}

function Tiles({ dashboard }: { dashboard: Dashboard }) {
    const { inShop, onHold, overdue, dueToday, atCollaborators, receivable, deliveredOwing } = dashboard;
    const ready = dashboard.byStatus.ready;

    return (
        <section aria-label="Resumen" className="grid grid-cols-2 gap-3 @2xl:grid-cols-3">
            <Tile
                to="/ordenes?status=open"
                label="En el taller"
                value={String(inShop)}
                detail={onHold > 0 ? `${onHold} en espera` : 'Ninguno en espera'}
            />
            <Tile
                to="/ordenes?status=overdue"
                label="Atrasadas"
                value={String(overdue)}
                detail={`Para hoy: ${dueToday}`}
                tone={overdue > 0 ? 'alert' : 'neutral'}
            />
            <Tile
                to="/ordenes?status=ready"
                label="Listas para entregar"
                value={String(ready)}
                tone={ready > 0 ? 'good' : 'neutral'}
            />
            <Tile
                to="/colaboradores/trabajos?donde=collaborator"
                label="Con colaboradores"
                value={String(atCollaborators.vehicles)}
                detail={
                    atCollaborators.late > 0 ? (
                        <span className="font-medium text-red-800">
                            {plural(atCollaborators.late, 'atrasado', 'atrasados')}
                        </span>
                    ) : (
                        'Ninguno atrasado'
                    )
                }
            />
            <Tile
                to="/ordenes?status=owing"
                label="Por cobrar"
                value={formatMoney(receivable.amount)}
                detail={
                    <>
                        {plural(receivable.orders, 'orden', 'órdenes')}
                        {deliveredOwing.orders > 0 && (
                            <span className="font-medium text-red-800">
                                {' '}
                                · {formatMoney(deliveredOwing.amount)} de carros entregados
                            </span>
                        )}
                    </>
                }
                className="col-span-2"
            />
        </section>
    );
}

function Stages({ byStatus }: { byStatus: Dashboard['byStatus'] }) {
    return (
        <section aria-labelledby="stages-title">
            <h2 id="stages-title" className="mb-2 text-lg font-semibold text-slate-900">
                Carros por etapa
            </h2>
            <ol className="grid grid-cols-3 gap-2 @2xl:grid-cols-6">
                {OPEN_STAGES.map((stage) => {
                    const count = byStatus[stage];

                    return (
                        <li key={stage}>
                            <Link
                                to={`/ordenes?status=${stage}`}
                                className="flex min-h-16 flex-col justify-center rounded-lg border border-slate-200 bg-white px-3 py-2 hover:bg-slate-50"
                            >
                                <span className="truncate text-sm text-slate-700">{STAGE_SHORT_LABELS[stage]}</span>
                                <span
                                    className={`text-2xl tabular-nums ${count > 0 ? 'font-semibold text-slate-900' : 'text-slate-500'}`}
                                >
                                    {count}
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

/** Título, enlace a la lista completa y las primeras filas. */
function PreviewSection({
    id,
    title,
    to,
    linkLabel,
    children,
}: {
    id: string;
    title: string;
    to: string;
    linkLabel: string;
    children: ReactNode;
}) {
    return (
        <section aria-labelledby={id}>
            <div className="mb-2 flex items-center justify-between gap-3">
                <h2 id={id} className="text-lg font-semibold text-slate-900">
                    {title}
                </h2>
                <Link to={to} className="inline-flex min-h-11 shrink-0 items-center text-blue-700 hover:underline">
                    {linkLabel}
                    <span className="sr-only">: {title.toLowerCase()}</span>
                </Link>
            </div>
            {children}
        </section>
    );
}

function PreviewList({
    children,
    total,
    shown,
    emptyTitle,
}: {
    children: ReactNode;
    total: number;
    shown: number;
    emptyTitle: string;
}) {
    if (shown === 0) {
        return <EmptyState title={emptyTitle} />;
    }

    return (
        <>
            <ul className="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white">{children}</ul>
            {total > shown && <p className="mt-2 text-sm text-slate-600">Y {total - shown} más.</p>}
        </>
    );
}

function UpcomingDeliveries() {
    const list = useOrderPreview('open', 'promisedOn');

    return (
        <PreviewSection
            id="upcoming-title"
            title="Próximas entregas"
            to="/ordenes?status=open&sort=promisedOn"
            linkLabel="Ver todas"
        >
            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : (
                <PreviewList total={list.data.meta.total} shown={list.data.data.length} emptyTitle="No hay carros en el taller">
                    {list.data.data.map((order) => (
                        <li key={order.id}>
                            <OrderRow order={order} />
                        </li>
                    ))}
                </PreviewList>
            )}
        </PreviewSection>
    );
}

function VehiclesOut() {
    const list = useVehiclesOutPreview();

    return (
        <PreviewSection
            id="vehicles-out-title"
            title="Carros con colaboradores"
            to="/colaboradores/trabajos?donde=collaborator"
            linkLabel="Ver todos"
        >
            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : (
                <PreviewList
                    total={list.data.meta.total}
                    shown={list.data.data.length}
                    emptyTitle="Todos los carros están en el taller"
                >
                    {list.data.data.map((assignment) => (
                        <li key={assignment.id}>
                            <AssignmentLinkRow assignment={assignment} showCollaborator />
                        </li>
                    ))}
                </PreviewList>
            )}
        </PreviewSection>
    );
}

function DeliveredOwing() {
    const list = useOrderPreview('deliveredOwing', '-receivedAt');

    return (
        <PreviewSection
            id="delivered-owing-title"
            title="Entregadas con saldo"
            to="/ordenes?status=deliveredOwing"
            linkLabel="Ver todas"
        >
            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : (
                <PreviewList total={list.data.meta.total} shown={list.data.data.length} emptyTitle="Ningún carro entregado debe">
                    {list.data.data.map((order) => (
                        <li key={order.id}>
                            <OrderRow order={order} />
                        </li>
                    ))}
                </PreviewList>
            )}
        </PreviewSection>
    );
}
