import type { HoldReason, OrderStatus, PhotoKind, PortalJob, PortalStage } from './api';

/**
 * Textos para el cliente (docs/modelo-datos.md, "Etiquetas del portal"). Son
 * a propósito distintos de los de la app interna: el cliente lee "En
 * pintura", no el nombre de la etapa en el tablero.
 */

/** Etapas en el orden del taller, para la barra de avance. */
export const STAGES = ['received', 'bodywork', 'prep', 'paint', 'finishing', 'ready', 'delivered'] as const;

export const STAGE_LABELS: Record<OrderStatus, string> = {
    received: 'Recibido',
    bodywork: 'En hojalatería',
    prep: 'En preparación',
    paint: 'En pintura',
    finishing: 'Pulido y detalles',
    ready: 'Listo para entregar',
    delivered: 'Entregado',
    cancelled: 'Orden cancelada',
};

export const HOLD_LABELS: Record<HoldReason, string> = {
    parts: 'Esperando material',
    authorization: 'Esperando tu autorización',
};

export const PHOTO_KIND_LABELS: Record<PhotoKind, string> = {
    quote: 'Del daño',
    intake: 'Al recibirlo',
    progress: 'Avance',
    delivery: 'Entrega',
};

/** Qué pasó en un paso del historial, comparado con el anterior. */
export function describeStage(stage: PortalStage, previous: PortalStage | undefined): string {
    const hold = stage.holdReason === null ? null : HOLD_LABELS[stage.holdReason];

    // Misma etapa: solo entró o salió de una espera.
    if (previous !== undefined && previous.status === stage.status) {
        return hold ?? 'Seguimos con el trabajo';
    }

    const step = previous === undefined ? 'Recibimos tu vehículo' : STAGE_LABELS[stage.status];

    return hold === null ? step : `${step} · ${hold.toLowerCase()}`;
}

/** "Nissan Versa 2019". */
export function vehicleTitle(vehicle: PortalJob['vehicle']): string {
    return [vehicle.make, vehicle.model, vehicle.year].filter((part) => part !== null && part !== '').join(' ');
}
