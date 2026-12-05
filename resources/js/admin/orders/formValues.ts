import { moneyInput } from '@/shared/format';

import type { WorkOrder, WorkOrderDetailFields } from './api';

/**
 * Conversión entre la API y los formularios de orden. En pantalla todo es
 * texto ('' = vacío); hacia la API, el texto vacío es null, kilometraje y
 * gasolina van como enteros y el servidor valida y manda.
 */

export const DETAIL_FIELDS = [
    'promisedOn',
    'mileage',
    'fuelEighths',
    'existingDamage',
    'belongings',
    'notes',
    'discount',
] as const;

export type DetailField = (typeof DETAIL_FIELDS)[number];

export type DetailValues = Record<DetailField, string>;

/** Al recibir una cotización, el descuento viene de ella. */
export const RECEPTION_FIELDS = DETAIL_FIELDS.filter((field) => field !== 'discount');

export function detailValues(order?: WorkOrder): DetailValues {
    return {
        promisedOn: order?.promisedOn ?? '',
        mileage: order?.mileage === null || order?.mileage === undefined ? '' : String(order.mileage),
        fuelEighths: order?.fuelEighths === null || order?.fuelEighths === undefined ? '' : String(order.fuelEighths),
        existingDamage: order?.existingDamage ?? '',
        belongings: order?.belongings ?? '',
        notes: order?.notes ?? '',
        // Sin descuento, el campo queda vacío en lugar de "0.00".
        discount: order === undefined || order.discount === '0.00' ? '' : order.discount,
    };
}

function textOrNull(text: string): string | null {
    const trimmed = text.trim();

    return trimmed === '' ? null : trimmed;
}

/** "84,500 km" → 84500. Lo que no sea un número va como texto: el servidor dice qué está mal. */
function mileageToApi(text: string): number | string | null {
    const digits = text.replace(/[\s,.]|km/gi, '');

    if (digits === '') {
        return null;
    }

    return /^\d{1,9}$/.test(digits) ? Number(digits) : text.trim();
}

function toApi(field: DetailField, text: string): WorkOrderDetailFields[DetailField] {
    switch (field) {
        case 'mileage':
            return mileageToApi(text);
        case 'fuelEighths':
            return text === '' ? null : Number(text);
        case 'discount':
            return textOrNull(moneyInput(text));
        default:
            return textOrNull(text);
    }
}

/** Los campos indicados, para un alta. */
export function detailFields(values: DetailValues, fields: readonly DetailField[] = DETAIL_FIELDS): WorkOrderDetailFields {
    return Object.fromEntries(fields.map((field) => [field, toApi(field, values[field])]));
}

/** Solo lo que cambió, para el Merge Patch. */
export function changedDetails(original: DetailValues, values: DetailValues): WorkOrderDetailFields {
    return Object.fromEntries(
        DETAIL_FIELDS.filter((field) => toApi(field, values[field]) !== toApi(field, original[field])).map((field) => [
            field,
            toApi(field, values[field]),
        ]),
    );
}
