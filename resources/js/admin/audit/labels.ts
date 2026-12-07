import { formatCalendarDate, formatMoney } from '@/shared/format';

import { STAGE_LABELS } from '../orders/parts';
import { METHOD_LABELS } from '../payments/parts';
import { KIND_LABELS } from '../photos/PhotosSection';
import type { AuditAction, AuditChange, AuditEntity, AuditEntry } from './api';

const TITLES: Record<AuditEntity, Partial<Record<AuditAction, string>>> = {
    payment: { created: 'Pago registrado', updated: 'Pago corregido', cancelled: 'Pago cancelado' },
    quote: {
        created: 'Cotización creada',
        updated: 'Cambió el precio de la cotización',
        accepted: 'Se aceptó la cotización',
        rejected: 'Se rechazó la cotización',
        deleted: 'Cotización dada de baja',
    },
    work_order: { created: 'Orden abierta', updated: 'Cambió el precio de la orden', cancelled: 'Orden cancelada' },
    assignment: {
        created: 'Trabajo mandado a colaborador',
        updated: 'Cambió lo acordado con el colaborador',
        cancelled: 'Se canceló el trabajo con el colaborador',
    },
    portal_link: { created: 'Se generó un link para el cliente', revoked: 'Se revocó un link para el cliente' },
    photo: { deleted: 'Foto borrada' },
    customer: { deleted: 'Cliente dado de baja' },
    vehicle: { deleted: 'Vehículo dado de baja' },
};

/** Las cotizaciones y órdenes ya muestran su folio aparte. */
const NAMED = new Set<AuditEntity>(['payment', 'assignment', 'customer', 'vehicle']);

/** Qué pasó, en palabras del taller: "Pago registrado: $1,500.00", "Se aceptó la cotización". */
export function describeEntry(entry: AuditEntry): string {
    const title = TITLES[entry.entity][entry.action] ?? `${entry.entity} ${entry.action}`;

    return NAMED.has(entry.entity) && entry.subject !== null ? `${title}: ${entry.subject}` : title;
}

/** Quién lo hizo. */
export function actorLabel(entry: AuditEntry): string {
    switch (entry.actor.type) {
        case 'user':
            return entry.actor.name ?? 'Usuario';
        case 'portal':
            return 'El cliente, desde el portal';
        case 'system':
            return 'Sistema';
    }
}

const FIELD_LABELS: Record<string, string> = {
    amount: 'Monto',
    paidOn: 'Fecha del pago',
    method: 'Forma de pago',
    isDeposit: 'Anticipo',
    invoiced: 'Facturado',
    invoiceNumber: 'Folio de factura',
    notes: 'Notas',
    reason: 'Motivo',
    items: 'Partidas',
    discount: 'Descuento',
    total: 'Total',
    channel: 'Cómo decidió',
    collaborator: 'Colaborador',
    scope: 'Trabajo',
    agreedCost: 'Costo acordado',
    status: 'Etapa',
    note: 'Motivo',
    kind: 'Tipo de foto',
};

export function fieldLabel(field: string): string {
    return FIELD_LABELS[field] ?? field;
}

const MONEY_FIELDS = new Set(['amount', 'discount', 'total', 'agreedCost']);
const FLAG_FIELDS = new Set(['isDeposit', 'invoiced']);

function labelOf(labels: Record<string, string>, value: string): string {
    return labels[value] ?? value;
}

/** Un valor como se lee en la pantalla; las partidas, una por renglón. */
export function formatValue(field: string, value: string): string {
    if (MONEY_FIELDS.has(field)) {
        return formatMoney(value);
    }

    if (FLAG_FIELDS.has(field)) {
        return value === 'true' ? 'Sí' : 'No';
    }

    switch (field) {
        case 'paidOn':
            return formatCalendarDate(value);
        case 'method':
            return labelOf(METHOD_LABELS, value);
        case 'channel':
            return labelOf({ in_person: 'En persona', portal: 'Desde el portal' }, value);
        case 'status':
            return labelOf(STAGE_LABELS, value);
        case 'kind':
            return labelOf(KIND_LABELS, value);
        default:
            return value;
    }
}

/**
 * Una corrección muestra antes y después (también si estaba vacío); un alta o
 * una decisión, con qué quedó; una baja, qué tenía.
 */
export function changeKind(entry: AuditEntry, change: AuditChange): 'value' | 'before' | 'diff' {
    if (entry.action === 'updated') {
        return 'diff';
    }

    if (change.from === null) {
        return 'value';
    }

    return change.to === null && entry.action === 'deleted' ? 'before' : 'diff';
}
