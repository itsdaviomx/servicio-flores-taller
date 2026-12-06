import { useEffect } from 'react';
import { useLocation } from 'react-router';

import { formatCalendarDate, todayIso } from '@/shared/format';
import { TabNav } from '@/shared/ui/TabNav';

import type { Assignment, AssignmentStatus, Collaborator, Specialty, VehicleLocation } from './api';

export const SPECIALTIES = ['bodywork', 'paint', 'mechanical', 'upholstery', 'glass', 'other'] as const satisfies readonly Specialty[];

export const SPECIALTY_LABELS: Record<Specialty, string> = {
    bodywork: 'Hojalatería',
    paint: 'Pintura',
    mechanical: 'Mecánica',
    upholstery: 'Tapicería',
    glass: 'Cristales',
    other: 'Otro',
};

export const SPECIALTY_OPTIONS = SPECIALTIES.map((specialty) => ({ value: specialty, label: SPECIALTY_LABELS[specialty] }));

/** Dónde se hace el trabajo, dicho como en el taller. */
export const LOCATION_LABELS: Record<VehicleLocation, string> = {
    collaborator: 'El carro va a su taller',
    shop: 'El maestro viene al taller',
};

/** "Pinturas del Valle (Pedro Ramírez)", o solo el maestro si trabaja solo; igual que en los mensajes del servidor. */
export function collaboratorName(collaborator: Pick<Collaborator, 'contactName' | 'workshopName'>): string {
    return collaborator.workshopName === null
        ? collaborator.contactName
        : `${collaborator.workshopName} (${collaborator.contactName})`;
}

/** Sigue abierta y ya pasó el día en que debía regresar o terminar. */
export function isLate(assignment: Pick<Assignment, 'status' | 'expectedBackOn'>, today: string = todayIso()): boolean {
    return assignment.status === 'open' && assignment.expectedBackOn !== null && assignment.expectedBackOn < today;
}

/** "Salió 6 dic 2026 · regresa 9 dic 2026", "Vino 6 dic 2026 · terminó 8 dic 2026"… */
export function assignmentDates(assignment: Assignment): string {
    const out = assignment.vehicleLocation === 'collaborator';
    const parts = [`${out ? 'Salió' : 'Vino'} ${formatCalendarDate(assignment.sentOn)}`];

    if (assignment.status === 'done' && assignment.finishedOn !== null) {
        parts.push(`${out ? 'regresó' : 'terminó'} ${formatCalendarDate(assignment.finishedOn)}`);
    } else if (assignment.status === 'open' && assignment.expectedBackOn !== null) {
        parts.push(`${out ? 'regresa' : 'termina'} ${formatCalendarDate(assignment.expectedBackOn)}`);
    }

    return parts.join(' · ');
}

const tagClass = 'inline-block rounded-full px-2 py-0.5 text-xs font-medium';

const STATUS_TAGS: Record<AssignmentStatus, { label: string; tone: string }> = {
    open: { label: 'Abierta', tone: 'bg-blue-100 text-blue-900' },
    done: { label: 'Terminada', tone: 'bg-emerald-100 text-emerald-900' },
    cancelled: { label: 'Cancelada', tone: 'bg-red-100 text-red-900' },
};

export function AssignmentStatusTag({ status }: { status: AssignmentStatus }) {
    const tag = STATUS_TAGS[status];

    return <span className={`${tagClass} ${tag.tone}`}>{tag.label}</span>;
}

/** Solo importa mientras está abierta: si el carro está fuera o el maestro está aquí. */
export function LocationTag({ location }: { location: VehicleLocation }) {
    return location === 'collaborator' ? (
        <span className={`${tagClass} bg-amber-100 text-amber-900`}>Carro fuera</span>
    ) : (
        <span className={`${tagClass} bg-slate-100 text-slate-800`}>En el taller</span>
    );
}

export function LateTag() {
    return <span className={`${tagClass} bg-red-100 text-red-900`}>Atrasado</span>;
}

export function InactiveTag() {
    return <span className={`${tagClass} bg-slate-200 text-slate-800`}>Inactivo</span>;
}

const COLLABORATOR_TABS = [
    { id: 'collaborators', to: '/colaboradores', label: 'Colaboradores' },
    { id: 'open', to: '/colaboradores/trabajos', label: 'Trabajos abiertos' },
] as const;

type CollaboratorTab = (typeof COLLABORATOR_TABS)[number]['id'];

/**
 * La última lista de la sección, con sus filtros. La ficha regresa ahí: en
 * el iPad como app instalada no hay botón "atrás".
 */
let lastList: { to: string; label: string } = COLLABORATOR_TABS[0];

export function collaboratorBackLink(): { to: string; label: string } {
    return lastList;
}

/** Colaboradores | Trabajos abiertos: quiénes son y qué tiene cada uno ahora. */
export function CollaboratorTabs({ current }: { current: CollaboratorTab }) {
    const { pathname, search } = useLocation();
    const label = COLLABORATOR_TABS.find((tab) => tab.id === current)?.label ?? 'Colaboradores';

    useEffect(() => {
        lastList = { to: pathname + search, label };
    }, [pathname, search, label]);

    return <TabNav label="Ver" tabs={COLLABORATOR_TABS} current={current} />;
}
