import { moneyInput } from '@/shared/format';

import type { Service, ServiceFields } from './api';

/**
 * Conversión entre la API y el formulario del catálogo. En pantalla todo es
 * texto ('' = vacío) salvo la casilla de disponible; hacia la API, el texto
 * vacío es null. Las reglas (tope del precio, orden 0–9999…) las valida el
 * servidor.
 */

export const SERVICE_FIELDS = ['name', 'category', 'referencePrice', 'sortOrder', 'active'] as const;

export type ServiceFormValues = Record<'name' | 'category' | 'referencePrice' | 'sortOrder', string>;

export function serviceFormValues(service?: Service): ServiceFormValues {
    return {
        name: service?.name ?? '',
        category: service?.category ?? '',
        referencePrice: service?.referencePrice ?? '',
        sortOrder: service === undefined ? '' : String(service.sortOrder),
    };
}

function text(value: string): string | null {
    const trimmed = value.trim();

    return trimmed === '' ? null : trimmed;
}

/** Representación completa, para el alta. */
export function serviceFields(values: ServiceFormValues, active: boolean): ServiceFields {
    const price = moneyInput(values.referencePrice);
    const order = values.sortOrder.trim();

    return {
        name: text(values.name),
        category: text(values.category),
        referencePrice: price === '' ? null : price,
        // Si no es un entero se manda tal cual y el servidor marca el campo.
        sortOrder: order === '' ? null : /^\d+$/.test(order) ? Number(order) : order,
        active,
    };
}

/** Solo lo que cambió, para un JSON Merge Patch. */
export function serviceChanges(
    original: { values: ServiceFormValues; active: boolean },
    current: { values: ServiceFormValues; active: boolean },
): ServiceFields {
    const before: Record<string, unknown> = serviceFields(original.values, original.active);

    return Object.fromEntries(
        Object.entries(serviceFields(current.values, current.active)).filter(([field, value]) => value !== before[field]),
    );
}
