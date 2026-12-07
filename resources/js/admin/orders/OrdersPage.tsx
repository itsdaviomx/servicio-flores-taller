import { useEffect } from 'react';
import { Link, useLocation } from 'react-router';

import { formatCalendarDate, formatDate, formatMoney, plural } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { LinkButton } from '@/shared/ui/LinkButton';
import { ChoiceSelect, SearchBar, SortSelect, useUrlChoice, useUrlSearch, useUrlSort } from '@/shared/ui/list';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { PlateBadge } from '../customers/vehicleParts';
import { useFlash } from '../flash';
import { absoluteAmount, balanceState } from '../payments/parts';
import { quoteVehicleTitle } from '../quotes/parts';
import { useOrderList, type OrderFilter, type OrderSort, type WorkOrder } from './api';
import { HoldBadge, isOverdue, OffsiteBadge, OverdueBadge, rememberOrderList, StageBadge } from './parts';

const FILTERS = [
    { value: 'open', label: 'En el taller' },
    { value: 'overdue', label: 'Atrasadas' },
    { value: 'owing', label: 'Con saldo pendiente' },
    { value: 'deliveredOwing', label: 'Entregadas con saldo' },
    { value: 'atCollaborator', label: 'Con un colaborador' },
    { value: 'received', label: 'Recibidas' },
    { value: 'bodywork', label: 'En hojalatería' },
    { value: 'prep', label: 'En preparación' },
    { value: 'paint', label: 'En pintura' },
    { value: 'finishing', label: 'En acabado' },
    { value: 'ready', label: 'Listas para entregar' },
    { value: 'delivered', label: 'Entregadas' },
    { value: 'cancelled', label: 'Canceladas' },
    { value: 'all', label: 'Todas' },
] as const satisfies readonly { value: OrderFilter; label: string }[];

const SORTS = [
    { value: '-receivedAt', label: 'Llegada más reciente' },
    { value: 'promisedOn', label: 'Entrega más próxima' },
    { value: '-number', label: 'Folio' },
    { value: '-total', label: 'Total (mayor primero)' },
] as const satisfies readonly { value: OrderSort; label: string }[];

const EMPTY_TITLES: Partial<Record<OrderFilter, string>> = {
    open: 'No hay carros en el taller',
    overdue: 'Ninguna orden va atrasada',
    owing: 'Ninguna orden tiene saldo pendiente',
    deliveredOwing: 'Ningún carro entregado debe',
    atCollaborator: 'Todos los carros están en el taller',
    delivered: 'No hay órdenes entregadas',
    cancelled: 'No hay órdenes canceladas',
};

export function OrdersPage() {
    const { pathname, search: query } = useLocation();
    const search = useUrlSearch();
    const [filter, setFilter] = useUrlChoice<OrderFilter>('status', FILTERS.map((option) => option.value));
    const [sort, setSort] = useUrlSort<OrderSort>(SORTS.map((option) => option.value));
    const list = useOrderList(search.q, filter, sort);
    const message = useFlash();

    useEffect(() => {
        rememberOrderList(pathname + query);
    }, [pathname, query]);

    const orders = list.data?.pages.flatMap((page) => page.data) ?? [];
    const total = list.data?.pages[0]?.meta.total ?? 0;

    return (
        <>
            <PageHeader
                title="Órdenes de trabajo"
                subtitle="Los carros que están en el taller y su etapa."
                actions={
                    <LinkButton to="/ordenes/nueva" variant="primary">
                        Nueva orden
                    </LinkButton>
                }
            />
            {message !== null && (
                <div className="mb-4">
                    <Banner>{message}</Banner>
                </div>
            )}
            <SearchBar
                label="Buscar órdenes"
                placeholder="Folio, cliente o placas"
                text={search.text}
                onText={search.setText}
                controls={
                    <div className="grid grid-cols-2 gap-3 sm:flex">
                        <ChoiceSelect id="status" label="Mostrar" value={filter} onChange={setFilter} options={FILTERS} />
                        <SortSelect value={sort} onChange={setSort} options={SORTS} />
                    </div>
                }
            />

            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : orders.length === 0 ? (
                search.q !== '' ? (
                    <EmptyState title={`Sin resultados para “${search.q}”`}>
                        Busca por folio (ORD-2026-0001), nombre del cliente o placas.
                    </EmptyState>
                ) : filter === 'all' ? (
                    <EmptyState title="Aún no hay órdenes">
                        Una orden se abre al recibir el carro: desde una cotización aceptada o con «Nueva orden».
                    </EmptyState>
                ) : (
                    <EmptyState title={EMPTY_TITLES[filter] ?? 'Ninguna orden en esta etapa'} />
                )
            ) : (
                <>
                    <p className="mb-2 text-sm text-slate-600" aria-live="polite">
                        {plural(total, 'orden', 'órdenes')}
                    </p>
                    <ul
                        className={`divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white ${
                            list.isPlaceholderData ? 'opacity-60' : ''
                        }`}
                    >
                        {orders.map((order) => (
                            <li key={order.id}>
                                <OrderRow order={order} />
                            </li>
                        ))}
                    </ul>
                    {list.hasNextPage && (
                        <Button
                            className="mt-4 w-full"
                            onClick={() => void list.fetchNextPage()}
                            disabled={list.isFetchingNextPage}
                        >
                            {list.isFetchingNextPage ? 'Cargando…' : 'Ver más'}
                        </Button>
                    )}
                </>
            )}
        </>
    );
}

/** Cuándo: entregada, para cuándo se prometió o cuándo llegó. */
function orderWhen(order: WorkOrder): string {
    if (order.deliveredAt !== null) {
        return `Entregada ${formatDate(order.deliveredAt)}`;
    }

    if (order.promisedOn !== null && order.status !== 'cancelled') {
        return `Entrega ${formatCalendarDate(order.promisedOn)}`;
    }

    return `Llegó ${formatDate(order.receivedAt)}`;
}

/** Cómo va la cuenta, en una línea; nada si la orden se canceló. */
function OrderBalance({ order }: { order: WorkOrder }) {
    if (order.status === 'cancelled') {
        return null;
    }

    const state = balanceState(order.balance);

    if (state === 'paid') {
        return <span className="block text-sm font-medium text-emerald-800">Pagada</span>;
    }

    if (state === 'credit') {
        return <span className="block text-sm font-medium text-blue-800">A favor {formatMoney(absoluteAmount(order.balance))}</span>;
    }

    // Se entregó sin liquidar: es lo que más importa cobrar.
    if (order.status === 'delivered') {
        return <span className="block text-sm font-medium text-red-800">Debe {formatMoney(order.balance)}</span>;
    }

    return balanceState(order.paid) === 'paid' ? (
        <span className="block text-sm text-slate-500">Sin anticipo</span>
    ) : (
        <span className="block text-sm font-medium text-amber-900">Debe {formatMoney(order.balance)}</span>
    );
}

export function OrderRow({ order }: { order: WorkOrder }) {
    const overdue = isOverdue(order);

    return (
        <Link to={`/ordenes/${order.id}`} className="flex min-h-16 items-center justify-between gap-4 px-4 py-3 hover:bg-slate-50">
            <span className="min-w-0 space-y-1">
                <span className="flex flex-wrap items-center gap-2">
                    <span className="font-mono font-semibold text-slate-900">{order.number}</span>
                    <StageBadge status={order.status} />
                    {order.holdReason !== null && <HoldBadge reason={order.holdReason} />}
                    {overdue && <OverdueBadge />}
                    {order.atCollaborator !== null && <OffsiteBadge offsite={order.atCollaborator} />}
                </span>
                <span className="block truncate font-medium text-slate-900">{order.customerName}</span>
                <span className="flex flex-wrap items-center gap-2 text-sm text-slate-600">
                    <span className="truncate">{quoteVehicleTitle(order)}</span>
                    {order.vehicle.plate !== null && <PlateBadge plate={order.vehicle.plate} />}
                </span>
            </span>
            <span className="shrink-0 text-right">
                <span className="block font-semibold text-slate-900 tabular-nums">{formatMoney(order.total)}</span>
                <span className={`block text-sm ${overdue ? 'font-medium text-red-800' : 'text-slate-600'}`}>
                    {orderWhen(order)}
                </span>
                <OrderBalance order={order} />
            </span>
        </Link>
    );
}
