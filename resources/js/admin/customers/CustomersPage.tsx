import { Link } from 'react-router';

import { formatPhone, plural } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { LinkButton } from '@/shared/ui/LinkButton';
import { SearchBar, SortSelect, useUrlSearch, useUrlSort } from '@/shared/ui/list';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { useFlash } from '../flash';
import { useCustomerList, type CustomerSort } from './api';
import { DirectoryTabs } from './listControls';

const SORTS = [
    { value: 'name', label: 'Nombre' },
    { value: '-createdAt', label: 'Más recientes' },
] as const satisfies readonly { value: CustomerSort; label: string }[];

export function CustomersPage() {
    const search = useUrlSearch();
    const [sort, setSort] = useUrlSort<CustomerSort>(SORTS.map((option) => option.value));
    const list = useCustomerList(search.q, sort);
    const message = useFlash();

    const customers = list.data?.pages.flatMap((page) => page.data) ?? [];
    const total = list.data?.pages[0]?.meta.total ?? 0;

    return (
        <>
            <PageHeader
                title="Clientes"
                actions={
                    <LinkButton to="/clientes/nuevo" variant="primary">
                        Nuevo cliente
                    </LinkButton>
                }
            />
            {message !== null && (
                <div className="mb-4">
                    <Banner>{message}</Banner>
                </div>
            )}
            <DirectoryTabs current="customers" />
            <SearchBar
                label="Buscar clientes"
                placeholder="Nombre, teléfono, correo o RFC"
                text={search.text}
                onText={search.setText}
                controls={<SortSelect value={sort} onChange={setSort} options={SORTS} />}
            />

            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : customers.length === 0 ? (
                search.q === '' ? (
                    <EmptyState title="Aún no hay clientes">
                        <LinkButton to="/clientes/nuevo" variant="primary" className="mt-2">
                            Registrar el primero
                        </LinkButton>
                    </EmptyState>
                ) : (
                    <EmptyState title={`Sin resultados para “${search.q}”`}>
                        Busca por nombre, teléfono (con o sin espacios), correo o RFC.
                    </EmptyState>
                )
            ) : (
                <>
                    <p className="mb-2 text-sm text-slate-600" aria-live="polite">
                        {plural(total, 'cliente')}
                    </p>
                    <ul
                        className={`divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white ${
                            list.isPlaceholderData ? 'opacity-60' : ''
                        }`}
                    >
                        {customers.map((customer) => (
                            <li key={customer.id}>
                                <Link
                                    to={`/clientes/${customer.id}`}
                                    className="flex min-h-16 items-center justify-between gap-4 px-4 py-3 hover:bg-slate-50"
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate font-semibold text-slate-900">{customer.name}</span>
                                        <span className="block truncate text-sm text-slate-600">
                                            {[customer.phone && formatPhone(customer.phone), customer.email]
                                                .filter(Boolean)
                                                .join(' · ') || 'Sin datos de contacto'}
                                        </span>
                                    </span>
                                    <span className="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-sm text-slate-700">
                                        {plural(customer.vehicleCount, 'vehículo')}
                                    </span>
                                </Link>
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
