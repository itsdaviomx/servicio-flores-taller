import { Link } from 'react-router';

import { formatPhone, plural } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { LinkButton } from '@/shared/ui/LinkButton';
import { ChoiceSelect, SearchBar, SortSelect, useUrlChoice, useUrlSearch, useUrlSort } from '@/shared/ui/list';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { useFlash } from '../flash';
import { useCollaboratorList, type Collaborator, type CollaboratorSort, type CollaboratorStatus, type Specialty } from './api';
import { CollaboratorTabs, InactiveTag, SPECIALTIES, SPECIALTY_LABELS } from './parts';

const STATUSES = [
    { value: 'active', label: 'Activos' },
    { value: 'inactive', label: 'Inactivos' },
    { value: 'all', label: 'Todos' },
] as const satisfies readonly { value: CollaboratorStatus; label: string }[];

const SPECIALTY_FILTERS = [
    { value: 'all', label: 'Todas' },
    ...SPECIALTIES.map((specialty) => ({ value: specialty, label: SPECIALTY_LABELS[specialty] })),
] as const satisfies readonly { value: Specialty | 'all'; label: string }[];

const SORTS = [
    { value: 'name', label: 'Nombre' },
    { value: 'workshopName', label: 'Taller' },
    { value: '-createdAt', label: 'Más recientes' },
] as const satisfies readonly { value: CollaboratorSort; label: string }[];

export function NewCollaboratorButton() {
    return (
        <LinkButton to="/colaboradores/nuevo" variant="primary">
            Nuevo colaborador
        </LinkButton>
    );
}

export function CollaboratorsPage() {
    const search = useUrlSearch();
    const [status, setStatus] = useUrlChoice<CollaboratorStatus>('status', STATUSES.map((option) => option.value));
    const [specialty, setSpecialty] = useUrlChoice<Specialty | 'all'>(
        'especialidad',
        SPECIALTY_FILTERS.map((option) => option.value),
    );
    const [sort, setSort] = useUrlSort<CollaboratorSort>(SORTS.map((option) => option.value));
    const list = useCollaboratorList(search.q, status, specialty, sort);
    const message = useFlash();

    const collaborators = list.data?.pages.flatMap((page) => page.data) ?? [];
    const total = list.data?.pages[0]?.meta.total ?? 0;

    return (
        <>
            <PageHeader
                title="Colaboradores"
                subtitle="Talleres y maestros a quienes se manda parte de un trabajo."
                actions={<NewCollaboratorButton />}
            />
            {message !== null && (
                <div className="mb-4">
                    <Banner>{message}</Banner>
                </div>
            )}
            <CollaboratorTabs current="collaborators" />
            <SearchBar
                label="Buscar colaboradores"
                placeholder="Maestro, taller o teléfono"
                text={search.text}
                onText={search.setText}
                controls={
                    <div className="grid grid-cols-2 gap-3 sm:flex">
                        <ChoiceSelect id="status" label="Mostrar" value={status} onChange={setStatus} options={STATUSES} />
                        <ChoiceSelect
                            id="specialty"
                            label="Especialidad"
                            value={specialty}
                            onChange={setSpecialty}
                            options={SPECIALTY_FILTERS}
                        />
                        <SortSelect value={sort} onChange={setSort} options={SORTS} />
                    </div>
                }
            />

            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : collaborators.length === 0 ? (
                <EmptyList q={search.q} status={status} specialty={specialty} />
            ) : (
                <>
                    <p className="mb-2 text-sm text-slate-600" aria-live="polite">
                        {plural(total, 'colaborador', 'colaboradores')}
                    </p>
                    <ul
                        className={`divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white ${
                            list.isPlaceholderData ? 'opacity-60' : ''
                        }`}
                    >
                        {collaborators.map((collaborator) => (
                            <li key={collaborator.id}>
                                <CollaboratorRow collaborator={collaborator} />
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

function EmptyList({ q, status, specialty }: { q: string; status: CollaboratorStatus; specialty: Specialty | 'all' }) {
    if (q !== '') {
        return (
            <EmptyState title={`Sin resultados para “${q}”`}>
                Busca por nombre del maestro, del taller o por teléfono (con o sin espacios).
            </EmptyState>
        );
    }

    if (specialty !== 'all') {
        return <EmptyState title={`Ningún colaborador de ${SPECIALTY_LABELS[specialty].toLowerCase()}`} />;
    }

    if (status === 'inactive') {
        return <EmptyState title="Ningún colaborador está inactivo" />;
    }

    return (
        <EmptyState title={status === 'active' ? 'No hay colaboradores activos' : 'Aún no hay colaboradores'}>
            <LinkButton to="/colaboradores/nuevo" variant="primary" className="mt-2">
                Registrar uno
            </LinkButton>
        </EmptyState>
    );
}

function CollaboratorRow({ collaborator }: { collaborator: Collaborator }) {
    const details = [
        collaborator.workshopName,
        SPECIALTY_LABELS[collaborator.specialty],
        collaborator.phone && formatPhone(collaborator.phone),
    ].filter(Boolean);

    return (
        <Link
            to={`/colaboradores/${collaborator.id}`}
            className="flex min-h-16 items-center justify-between gap-4 px-4 py-3 hover:bg-slate-50"
        >
            <span className="min-w-0 space-y-1">
                <span className="flex flex-wrap items-center gap-2">
                    <span className={`font-semibold break-words ${collaborator.active ? 'text-slate-900' : 'text-slate-600'}`}>
                        {collaborator.contactName}
                    </span>
                    {!collaborator.active && <InactiveTag />}
                </span>
                <span className="block truncate text-sm text-slate-600">{details.join(' · ')}</span>
            </span>
            {collaborator.openAssignments > 0 && (
                <span className="shrink-0 rounded-full bg-blue-100 px-3 py-1 text-sm font-medium text-blue-900">
                    {plural(collaborator.openAssignments, 'trabajo abierto', 'trabajos abiertos')}
                </span>
            )}
        </Link>
    );
}
