import { useCallback, useState } from 'react';

import { isApiError, type FieldErrors } from '@/shared/api/client';

import { Banner } from './states';

/** Valores de un formulario como texto, tal como se capturan. */
export function useFormValues<T extends Record<string, string>>(initial: T) {
    const [values, setValues] = useState<T>(initial);

    const set = useCallback(
        (name: keyof T) => (value: string) => setValues((current) => ({ ...current, [name]: value })),
        [],
    );

    return { values, set, setValues };
}

/** Errores por campo de un 422 VALIDATION_FAILED; vacío para cualquier otro error. */
export function fieldErrorsOf(error: unknown): FieldErrors {
    return isApiError(error, 422) ? error.fieldErrors : {};
}

/** Después de un intento fallido, el foco va al primer campo con error. */
export function focusFirstInvalid(form: HTMLFormElement | null): void {
    requestAnimationFrame(() => {
        form?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    });
}

/**
 * Resumen arriba del formulario: cuántos campos revisar, errores de campos
 * que el formulario no muestra, o el error general (red, 409, 500…).
 */
export function FormErrorSummary({ error, shownFields }: { error: unknown; shownFields: readonly string[] }) {
    if (error === null || error === undefined) {
        return null;
    }

    if (!isApiError(error)) {
        return <Banner tone="error">No se pudo guardar. Intenta de nuevo.</Banner>;
    }

    if (error.status !== 422) {
        return (
            <Banner tone="error">
                {error.detail ?? error.title}
                {error.correlationId !== null && (
                    <span className="mt-1 block text-sm">Código de soporte: {error.correlationId}</span>
                )}
            </Banner>
        );
    }

    const fields = Object.keys(error.fieldErrors);
    const hidden = fields.filter((field) => !shownFields.includes(field));

    return (
        <Banner tone="error">
            {fields.length === 1 ? 'Revisa el campo marcado.' : `Revisa los ${fields.length} campos marcados.`}
            {hidden.length > 0 && (
                <span className="mt-1 block text-sm">
                    {hidden.flatMap((field) => error.fieldErrors[field] ?? []).join(' ')}
                </span>
            )}
        </Banner>
    );
}
