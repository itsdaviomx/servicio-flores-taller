import { useEffect } from 'react';
import { Link, useLocation } from 'react-router';

import { formatCalendarDate, formatMoney, plural } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { LinkButton } from '@/shared/ui/LinkButton';
import { ChoiceSelect, SearchBar, SortSelect, useUrlChoice, useUrlSearch, useUrlSort } from '@/shared/ui/list';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { PlateBadge } from '../customers/vehicleParts';
import { useFlash } from '../flash';
import { useQuoteList, type Quote, type QuoteSort, type QuoteStatusFilter } from './api';
import { QuoteStatusBadge, quoteVehicleTitle, rememberQuoteList, STATUS_LABELS } from './parts';

const STATUSES = [
    { value: 'all', label: 'Todas' },
    { value: 'draft', label: 'Borradores' },
    { value: 'sent', label: 'Enviadas' },
    { value: 'accepted', label: 'Aceptadas' },
    { value: 'rejected', label: 'Rechazadas' },
    { value: 'expired', label: 'Vencidas' },
] as const satisfies readonly { value: QuoteStatusFilter; label: string }[];

const SORTS = [
    { value: '-createdAt', label: 'Más recientes' },
    { value: '-issuedOn', label: 'Fecha de la cotización' },
    { value: '-number', label: 'Folio' },
    { value: '-total', label: 'Total (mayor primero)' },
] as const satisfies readonly { value: QuoteSort; label: string }[];

export function QuotesPage() {
    const { pathname, search: query } = useLocation();
    const search = useUrlSearch();
    const [status, setStatus] = useUrlChoice<QuoteStatusFilter>('status', STATUSES.map((option) => option.value));
    const [sort, setSort] = useUrlSort<QuoteSort>(SORTS.map((option) => option.value));
    const list = useQuoteList(search.q, status, sort);
    const message = useFlash();

    useEffect(() => {
        rememberQuoteList(pathname + query);
    }, [pathname, query]);

    const quotes = list.data?.pages.flatMap((page) => page.data) ?? [];
    const total = list.data?.pages[0]?.meta.total ?? 0;

    return (
        <>
            <PageHeader
                title="Cotizaciones"
                subtitle="Precios con IVA incluido."
                actions={
                    <LinkButton to="/cotizaciones/nueva" variant="primary">
                        Nueva cotización
                    </LinkButton>
                }
            />
            {message !== null && (
                <div className="mb-4">
                    <Banner>{message}</Banner>
                </div>
            )}
            <SearchBar
                label="Buscar cotizaciones"
                placeholder="Folio, cliente o placas"
                text={search.text}
                onText={search.setText}
                controls={
                    <div className="grid grid-cols-2 gap-3 sm:flex">
                        <ChoiceSelect id="status" label="Mostrar" value={status} onChange={setStatus} options={STATUSES} />
                        <SortSelect value={sort} onChange={setSort} options={SORTS} />
                    </div>
                }
            />

            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : quotes.length === 0 ? (
                search.q !== '' ? (
                    <EmptyState title={`Sin resultados para “${search.q}”`}>
                        Busca por folio (COT-2026-0001), nombre del cliente o placas.
                    </EmptyState>
                ) : status !== 'all' ? (
                    <EmptyState
                        title={
                            status === 'draft'
                                ? 'No hay borradores'
                                : `No hay cotizaciones ${STATUS_LABELS[status].toLowerCase()}s`
                        }
                    />
                ) : (
                    <EmptyState title="Aún no hay cotizaciones">
                        <LinkButton to="/cotizaciones/nueva" variant="primary" className="mt-2">
                            Hacer la primera
                        </LinkButton>
                    </EmptyState>
                )
            ) : (
                <>
                    <p className="mb-2 text-sm text-slate-600" aria-live="polite">
                        {plural(total, 'cotización', 'cotizaciones')}
                    </p>
                    <ul
                        className={`divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white ${
                            list.isPlaceholderData ? 'opacity-60' : ''
                        }`}
                    >
                        {quotes.map((quote) => (
                            <li key={quote.id}>
                                <QuoteRow quote={quote} />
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

export function QuoteRow({ quote, showCustomer = true }: { quote: Quote; showCustomer?: boolean }) {
    return (
        <Link
            to={`/cotizaciones/${quote.id}`}
            className="flex min-h-16 items-center justify-between gap-4 px-4 py-3 hover:bg-slate-50"
        >
            <span className="min-w-0 space-y-1">
                <span className="flex flex-wrap items-center gap-2">
                    <span className="font-mono font-semibold text-slate-900">{quote.number}</span>
                    <QuoteStatusBadge status={quote.status} />
                </span>
                {showCustomer && (
                    <span className="block truncate font-medium text-slate-900">{quote.customerName ?? '—'}</span>
                )}
                <span className="flex flex-wrap items-center gap-2 text-sm text-slate-600">
                    <span className="truncate">{quoteVehicleTitle(quote)}</span>
                    {quote.vehicle.plate !== null && <PlateBadge plate={quote.vehicle.plate} />}
                </span>
            </span>
            <span className="shrink-0 text-right">
                <span className="block font-semibold text-slate-900 tabular-nums">{formatMoney(quote.total)}</span>
                <span className="block text-sm text-slate-600">{formatCalendarDate(quote.issuedOn)}</span>
            </span>
        </Link>
    );
}
