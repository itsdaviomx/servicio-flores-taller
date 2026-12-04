import { Link } from 'react-router';

import { plural } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { SearchBar, SortSelect, useUrlSearch, useUrlSort } from '@/shared/ui/list';
import { PageHeader } from '@/shared/ui/PageHeader';
import { EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { useVehicleList, type VehicleSort } from './api';
import { DirectoryTabs } from './listControls';
import { PlateBadge, vehicleTitle } from './vehicleParts';

const SORTS = [
    { value: '-createdAt', label: 'Más recientes' },
    { value: 'make', label: 'Marca' },
    { value: '-year', label: 'Año (nuevo a viejo)' },
] as const satisfies readonly { value: VehicleSort; label: string }[];

/** "¿De quién es este carro?": búsqueda por placas, serie, marca o modelo. */
export function VehiclesPage() {
    const search = useUrlSearch();
    const [sort, setSort] = useUrlSort<VehicleSort>(SORTS.map((option) => option.value));
    const list = useVehicleList(search.q, sort);

    const vehicles = list.data?.pages.flatMap((page) => page.data) ?? [];
    const total = list.data?.pages[0]?.meta.total ?? 0;

    return (
        <>
            <PageHeader title="Clientes" />
            <DirectoryTabs current="vehicles" />
            <SearchBar
                label="Buscar vehículos"
                placeholder="Placas, serie, marca o modelo"
                text={search.text}
                onText={search.setText}
                controls={<SortSelect value={sort} onChange={setSort} options={SORTS} />}
            />

            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : vehicles.length === 0 ? (
                <EmptyState title={search.q === '' ? 'Aún no hay vehículos' : `Sin resultados para “${search.q}”`}>
                    {search.q === ''
                        ? 'Los vehículos se agregan desde la ficha de cada cliente.'
                        : 'Las placas se encuentran con o sin guiones y espacios.'}
                </EmptyState>
            ) : (
                <>
                    <p className="mb-2 text-sm text-slate-600" aria-live="polite">
                        {plural(total, 'vehículo')}
                    </p>
                    <ul
                        className={`divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white ${
                            list.isPlaceholderData ? 'opacity-60' : ''
                        }`}
                    >
                        {vehicles.map((vehicle) => (
                            <li key={vehicle.id}>
                                <Link
                                    to={`/clientes/${vehicle.customerId}`}
                                    className="flex min-h-16 items-center justify-between gap-4 px-4 py-3 hover:bg-slate-50"
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate font-semibold text-slate-900">
                                            {vehicleTitle(vehicle)}
                                        </span>
                                        <span className="block truncate text-sm text-slate-600">
                                            De {vehicle.customerName}
                                        </span>
                                    </span>
                                    <PlateBadge plate={vehicle.plate} />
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
