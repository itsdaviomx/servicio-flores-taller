import { todayIso } from '@/shared/format';

import type { HoldReason, OffsiteAssignment, WorkOrder, WorkOrderStatus } from './api';

/** Etapas en el orden del taller; `cancelled` va aparte. */
export const STAGES = ['received', 'bodywork', 'prep', 'paint', 'finishing', 'ready', 'delivered'] as const;

export const STAGE_LABELS: Record<WorkOrderStatus, string> = {
    received: 'Recibida',
    bodywork: 'Hojalatería',
    prep: 'Preparación',
    paint: 'Pintura',
    finishing: 'Acabado',
    ready: 'Lista para entregar',
    delivered: 'Entregada',
    cancelled: 'Cancelada',
};

/** Etiqueta corta para el avance en el iPad. */
export const STAGE_SHORT_LABELS: Record<WorkOrderStatus, string> = { ...STAGE_LABELS, ready: 'Lista' };

export const HOLD_LABELS: Record<HoldReason, string> = {
    parts: 'Esperando refacciones',
    authorization: 'Esperando autorización',
};

const STAGE_TONES: Record<WorkOrderStatus, string> = {
    received: 'bg-slate-100 text-slate-800',
    bodywork: 'bg-blue-100 text-blue-900',
    prep: 'bg-blue-100 text-blue-900',
    paint: 'bg-blue-100 text-blue-900',
    finishing: 'bg-blue-100 text-blue-900',
    ready: 'bg-emerald-100 text-emerald-900',
    delivered: 'bg-slate-200 text-slate-800',
    cancelled: 'bg-red-100 text-red-900',
};

const badgeClass = 'inline-block rounded-full px-2.5 py-0.5 text-sm font-medium';

export function StageBadge({ status }: { status: WorkOrderStatus }) {
    return <span className={`${badgeClass} ${STAGE_TONES[status]}`}>{STAGE_LABELS[status]}</span>;
}

export function HoldBadge({ reason }: { reason: HoldReason }) {
    return <span className={`${badgeClass} bg-amber-100 text-amber-900`}>{HOLD_LABELS[reason]}</span>;
}

export function OverdueBadge() {
    return <span className={`${badgeClass} bg-red-100 text-red-900`}>Atrasada</span>;
}

/** El carro salió del taller: con quién está. */
export function OffsiteBadge({ offsite }: { offsite: OffsiteAssignment }) {
    return (
        <span className={`${badgeClass} bg-amber-100 text-amber-900`}>Con {offsite.workshopName ?? offsite.contactName}</span>
    );
}

/** Entregada o cancelada: ya no cambia (docs/api.md). */
export function isClosed(order: Pick<WorkOrder, 'status'>): boolean {
    return order.status === 'delivered' || order.status === 'cancelled';
}

/** Sigue en el taller y la entrega estimada ya pasó. */
export function isOverdue(order: Pick<WorkOrder, 'status' | 'promisedOn'>, today: string = todayIso()): boolean {
    return !isClosed(order) && order.promisedOn !== null && order.promisedOn < today;
}

/** La etapa siguiente en el orden normal, o null si ya no hay. */
export function nextStage(status: WorkOrderStatus): WorkOrderStatus | null {
    const index = STAGES.indexOf(status as (typeof STAGES)[number]);

    return index === -1 ? null : (STAGES[index + 1] ?? null);
}

/** Regresar a una etapa anterior es retrabajo (pide motivo). */
export function isRework(from: WorkOrderStatus, to: WorkOrderStatus): boolean {
    const fromIndex = STAGES.indexOf(from as (typeof STAGES)[number]);
    const toIndex = STAGES.indexOf(to as (typeof STAGES)[number]);

    return fromIndex !== -1 && toIndex !== -1 && toIndex < fromIndex;
}

const FUEL_LABELS = ['Vacío', '1/8', '1/4', '3/8', '1/2', '5/8', '3/4', '7/8', 'Lleno'] as const;

/** Octavos de tanque → "1/2", "Lleno"… */
export function fuelLabel(eighths: number): string {
    return FUEL_LABELS[eighths] ?? `${eighths}/8`;
}

export const FUEL_OPTIONS = FUEL_LABELS.map((label, eighths) => ({ value: String(eighths), label }));

const kilometers = new Intl.NumberFormat('es-MX');

export function formatMileage(mileage: number): string {
    return `${kilometers.format(mileage)} km`;
}

/** La lista con su búsqueda, filtro y orden: el detalle regresa ahí. */
let lastList = '/ordenes';

export function rememberOrderList(path: string): void {
    lastList = path;
}

export function orderListPath(): string {
    return lastList;
}
