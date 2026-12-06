import type { Collaborator, CollaboratorFields } from './api';

/**
 * Conversión entre la API y el formulario del colaborador. En pantalla todo
 * es texto ('' = vacío) salvo la casilla de activo; hacia la API, el texto
 * vacío es null. Teléfonos y el link del mapa los valida el servidor.
 */

export const COLLABORATOR_FIELDS = [
    'contactName',
    'workshopName',
    'specialty',
    'phone',
    'whatsapp',
    'address',
    'mapsUrl',
    'notes',
    'active',
] as const;

type TextField = Exclude<(typeof COLLABORATOR_FIELDS)[number], 'active'>;

export type CollaboratorFormValues = Record<TextField, string>;

export interface CollaboratorFormState {
    values: CollaboratorFormValues;
    active: boolean;
}

export function collaboratorFormState(collaborator?: Collaborator): CollaboratorFormState {
    return {
        values: {
            contactName: collaborator?.contactName ?? '',
            workshopName: collaborator?.workshopName ?? '',
            specialty: collaborator?.specialty ?? '',
            phone: collaborator?.phone ?? '',
            whatsapp: collaborator?.whatsapp ?? '',
            address: collaborator?.address ?? '',
            mapsUrl: collaborator?.mapsUrl ?? '',
            notes: collaborator?.notes ?? '',
        },
        active: collaborator?.active ?? true,
    };
}

function text(value: string): string | null {
    const trimmed = value.trim();

    return trimmed === '' ? null : trimmed;
}

/** Representación completa, para el alta. */
export function collaboratorFields(state: CollaboratorFormState): CollaboratorFields {
    return {
        ...Object.fromEntries(Object.entries(state.values).map(([field, value]) => [field, text(value)])),
        active: state.active,
    };
}

/** Solo lo que cambió, para un JSON Merge Patch. */
export function collaboratorChanges(original: CollaboratorFormState, current: CollaboratorFormState): CollaboratorFields {
    const before: Record<string, unknown> = collaboratorFields(original);

    return Object.fromEntries(
        Object.entries(collaboratorFields(current)).filter(([field, value]) => value !== before[field]),
    );
}
