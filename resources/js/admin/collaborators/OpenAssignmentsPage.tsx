import { plural } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ChoiceSelect, SortSelect, useUrlChoice, useUrlSort } from '@/shared/ui/list';
import { PageHeader } from '@/shared/ui/PageHeader';
import { EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { useOpenAssignments, type AssignmentSort, type LocationFilter } from './api';
import { AssignmentLinkRow } from './AssignmentLinkRow';
import { NewCollaboratorButton } from './CollaboratorsPage';
import { CollaboratorTabs } from './parts';

const LOCATIONS = [
    { value: 'all', label: 'Todo' },
    { value: 'collaborator', label: 'Carros fuera del taller' },
    { value: 'shop', label: 'Maestros en el taller' },
] as const satisfies readonly { value: LocationFilter; label: string }[];

const SORTS = [
    { value: 'expectedBackOn', label: 'Regresan primero' },
    { value: '-sentOn', label: 'Mandados más recientes' },
] as const satisfies readonly { value: AssignmentSort; label: string }[];

const EMPTY_TITLES: Record<LocationFilter, string> = {
    all: 'Nadie tiene trabajos abiertos',
    collaborator: 'Todos los carros están en el taller',
    shop: 'Ningún maestro está trabajando en el taller',
};

/**
 * "¿Dónde están los carros?": lo que tiene cada colaborador ahora, con lo
 * atrasado a la vista. Se termina o se cancela desde la orden.
 */
export function OpenAssignmentsPage() {
    const [location, setLocation] = useUrlChoice<LocationFilter>('donde', LOCATIONS.map((option) => option.value));
    const [sort, setSort] = useUrlSort<AssignmentSort>(SORTS.map((option) => option.value));
    const list = useOpenAssignments(location, sort);

    const assignments = list.data?.pages.flatMap((page) => page.data) ?? [];
    const total = list.data?.pages[0]?.meta.total ?? 0;

    return (
        <>
            <PageHeader
                title="Colaboradores"
                subtitle="Talleres y maestros a quienes se manda parte de un trabajo."
                actions={<NewCollaboratorButton />}
            />
            <CollaboratorTabs current="open" />
            <div className="mb-4 grid grid-cols-2 gap-3 sm:flex">
                <ChoiceSelect id="location" label="Mostrar" value={location} onChange={setLocation} options={LOCATIONS} />
                <SortSelect value={sort} onChange={setSort} options={SORTS} />
            </div>

            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : assignments.length === 0 ? (
                <EmptyState title={EMPTY_TITLES[location]}>
                    Los trabajos se mandan desde cada orden, en la sección «Colaboradores».
                </EmptyState>
            ) : (
                <>
                    <p className="mb-2 text-sm text-slate-600" aria-live="polite">
                        {plural(total, 'trabajo abierto', 'trabajos abiertos')}
                    </p>
                    <ul
                        className={`divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white ${
                            list.isPlaceholderData ? 'opacity-60' : ''
                        }`}
                    >
                        {assignments.map((assignment) => (
                            <li key={assignment.id}>
                                <AssignmentLinkRow assignment={assignment} showCollaborator />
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
