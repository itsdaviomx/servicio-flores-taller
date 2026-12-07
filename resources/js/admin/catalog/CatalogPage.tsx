import { useEffect } from 'react';
import { Link, useLocation } from 'react-router';

import { formatMoney, plural } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { LinkButton } from '@/shared/ui/LinkButton';
import { ChoiceSelect, SearchBar, useUrlChoice, useUrlSearch } from '@/shared/ui/list';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { useFlash } from '../flash';
import { useServiceList, type Service, type ServiceStatus } from './api';

const STATUSES = [
    { value: 'all', label: 'Todos' },
    { value: 'active', label: 'Disponibles' },
    { value: 'inactive', label: 'No disponibles' },
] as const satisfies readonly { value: ServiceStatus; label: string }[];

/** La lista con su búsqueda y filtro: el formulario regresa ahí al guardar. */
let lastList = '/catalogo';

export function catalogListPath(): string {
    return lastList;
}

/** Agrupa por categoría conservando el orden de la API (categoría, orden, nombre). */
function byCategory(services: Service[]): { category: string; services: Service[] }[] {
    const groups = new Map<string, Service[]>();

    for (const service of services) {
        groups.set(service.category, [...(groups.get(service.category) ?? []), service]);
    }

    return [...groups].map(([category, items]) => ({ category, services: items }));
}

export function CatalogPage() {
    const { pathname, search: query } = useLocation();
    const search = useUrlSearch();
    const [status, setStatus] = useUrlChoice<ServiceStatus>('status', STATUSES.map((option) => option.value));
    const list = useServiceList(search.q, status);
    const message = useFlash();

    useEffect(() => {
        lastList = pathname + query;
    }, [pathname, query]);

    const services = list.data?.pages.flatMap((page) => page.data) ?? [];
    const total = list.data?.pages[0]?.meta.total ?? 0;

    return (
        <>
            <PageHeader
                title="Catálogo"
                subtitle="Servicios y precios sugeridos al cotizar, con IVA incluido."
                actions={
                    <LinkButton to="/catalogo/nuevo" variant="primary">
                        Nuevo servicio
                    </LinkButton>
                }
            />
            {message !== null && (
                <div className="mb-4">
                    <Banner>{message}</Banner>
                </div>
            )}
            <SearchBar
                label="Buscar servicios"
                placeholder="Nombre o categoría"
                text={search.text}
                onText={search.setText}
                controls={<ChoiceSelect id="status" label="Mostrar" value={status} onChange={setStatus} options={STATUSES} />}
            />

            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : services.length === 0 ? (
                search.q !== '' ? (
                    <EmptyState title={`Sin resultados para “${search.q}”`}>Busca por nombre o por categoría.</EmptyState>
                ) : status !== 'all' ? (
                    <EmptyState
                        title={status === 'active' ? 'Ningún servicio está disponible' : 'Todos los servicios están disponibles'}
                    />
                ) : (
                    <EmptyState title="Aún no hay servicios">
                        <LinkButton to="/catalogo/nuevo" variant="primary" className="mt-2">
                            Agregar el primero
                        </LinkButton>
                    </EmptyState>
                )
            ) : (
                <>
                    <p className="mb-2 text-sm text-slate-600" aria-live="polite">
                        {plural(total, 'servicio')}
                    </p>
                    <div className={`space-y-6 ${list.isPlaceholderData ? 'opacity-60' : ''}`}>
                        {byCategory(services).map((group) => (
                            <section key={group.category}>
                                <h2 className="mb-2 text-base font-semibold text-slate-800">{group.category}</h2>
                                <ul className="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white">
                                    {group.services.map((service) => (
                                        <li key={service.id}>
                                            <ServiceRow service={service} />
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        ))}
                    </div>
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

function ServiceRow({ service }: { service: Service }) {
    return (
        <Link
            to={`/catalogo/${service.id}/editar`}
            className="flex min-h-14 items-center justify-between gap-4 px-4 py-3 hover:bg-slate-50"
        >
            <span className="min-w-0">
                <span className={`block font-medium break-words ${service.active ? 'text-slate-900' : 'text-slate-500'}`}>
                    {service.name}
                </span>
                {!service.active && (
                    <span className="mt-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">
                        No disponible al cotizar
                    </span>
                )}
            </span>
            <span
                className={`shrink-0 text-right tabular-nums ${
                    service.referencePrice === null ? 'text-sm text-slate-500' : 'font-medium text-slate-900'
                }`}
            >
                {service.referencePrice === null ? 'Sin precio' : formatMoney(service.referencePrice)}
            </span>
        </Link>
    );
}
