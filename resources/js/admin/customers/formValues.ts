import type { Customer, Vehicle, WriteFields } from './api';

/**
 * Conversión entre la API y los formularios: en pantalla todo es texto
 * ('' = vacío); hacia la API, el texto vacío es null. Los formatos (teléfono,
 * RFC, placas…) los normaliza y valida el servidor.
 */

export const CUSTOMER_FIELDS = [
    'name', 'phone', 'whatsapp', 'email', 'notes',
    'taxId', 'legalName', 'taxRegime', 'taxZip', 'cfdiUse',
] as const;

export const TAX_FIELDS = ['taxId', 'legalName', 'taxRegime', 'taxZip', 'cfdiUse'] as const;

export const VEHICLE_FIELDS = ['make', 'model', 'year', 'color', 'paintCode', 'plate', 'vin', 'notes'] as const;

export type CustomerFormValues = Record<(typeof CUSTOMER_FIELDS)[number], string>;
export type VehicleFormValues = Record<(typeof VEHICLE_FIELDS)[number], string>;

function toText(value: string | number | null | undefined): string {
    return value === null || value === undefined ? '' : String(value);
}

export function customerFormValues(customer?: Customer): CustomerFormValues {
    return Object.fromEntries(
        CUSTOMER_FIELDS.map((field) => [field, toText(customer?.[field])]),
    ) as CustomerFormValues;
}

export function vehicleFormValues(vehicle?: Vehicle): VehicleFormValues {
    return Object.fromEntries(
        VEHICLE_FIELDS.map((field) => [field, toText(vehicle?.[field])]),
    ) as VehicleFormValues;
}

function toApi(field: string, text: string): string | number | null {
    const trimmed = text.trim();

    if (trimmed === '') {
        return null;
    }

    // El año va como número; si no lo es, se manda tal cual y el servidor
    // responde "Debe ser un número entero." en el campo.
    if (field === 'year' && /^\d+$/.test(trimmed)) {
        return Number(trimmed);
    }

    return trimmed;
}

/** Representación completa, para un alta (PUT). */
export function allFields(values: Record<string, string>): WriteFields {
    return Object.fromEntries(Object.entries(values).map(([field, text]) => [field, toApi(field, text)]));
}

/** Solo lo que cambió, para un JSON Merge Patch. */
export function changedFields(original: Record<string, string>, values: Record<string, string>): WriteFields {
    return Object.fromEntries(
        Object.entries(values)
            .filter(([field, text]) => text.trim() !== (original[field] ?? '').trim())
            .map(([field, text]) => [field, toApi(field, text)]),
    );
}
