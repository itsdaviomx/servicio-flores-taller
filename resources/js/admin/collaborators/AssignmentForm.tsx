import { useRef, useState, type FormEvent } from 'react';

import { isApiError } from '@/shared/api/client';
import { moneyInput, todayIso } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { SelectField, TextAreaField, TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { Sheet } from '@/shared/ui/Sheet';
import { Banner } from '@/shared/ui/states';
import { uuidv7 } from '@/shared/uuid';

import type { WorkOrder } from '../orders/api';
import {
    useAssignableCollaborators,
    useAssignWork,
    useUpdateAssignment,
    type Assignment,
    type AssignmentFields,
    type VehicleLocation,
} from './api';
import { collaboratorName, LOCATION_LABELS, SPECIALTY_LABELS } from './parts';

const SHOWN_FIELDS = ['collaboratorId', 'scope', 'vehicleLocation', 'sentOn', 'expectedBackOn', 'agreedCost', 'notes'] as const;

const LOCATIONS = ['collaborator', 'shop'] as const satisfies readonly VehicleLocation[];

const LOCATION_HINTS: Record<VehicleLocation, string> = {
    collaborator: 'Sale del taller hasta que regrese.',
    shop: 'El carro no se mueve.',
};

interface Values {
    collaboratorId: string;
    scope: string;
    vehicleLocation: VehicleLocation | '';
    sentOn: string;
    expectedBackOn: string;
    agreedCost: string;
    notes: string;
}

function initialValues(assignment: Assignment | undefined, carOut: boolean): Values {
    if (assignment !== undefined) {
        return {
            collaboratorId: assignment.collaborator.id,
            scope: assignment.scope,
            vehicleLocation: assignment.vehicleLocation,
            sentOn: assignment.sentOn,
            expectedBackOn: assignment.expectedBackOn ?? '',
            agreedCost: assignment.agreedCost ?? '',
            notes: assignment.notes ?? '',
        };
    }

    return {
        collaboratorId: '',
        scope: '',
        // Si el carro ya está fuera, solo puede venir un maestro.
        vehicleLocation: carOut ? 'shop' : '',
        sentOn: todayIso(),
        expectedBackOn: '',
        agreedCost: '',
        notes: '',
    };
}

function text(value: string): string | null {
    const trimmed = value.trim();

    return trimmed === '' ? null : trimmed;
}

function toFields(values: Values): AssignmentFields {
    return {
        collaboratorId: values.collaboratorId === '' ? null : values.collaboratorId,
        scope: text(values.scope),
        vehicleLocation: values.vehicleLocation === '' ? null : values.vehicleLocation,
        sentOn: values.sentOn === '' ? null : values.sentOn,
        expectedBackOn: values.expectedBackOn === '' ? null : values.expectedBackOn,
        agreedCost: text(moneyInput(values.agreedCost)),
        notes: text(values.notes),
    };
}

/** Solo lo que cambió (JSON Merge Patch). */
function changedFields(before: AssignmentFields, after: AssignmentFields): Partial<AssignmentFields> {
    return Object.fromEntries(
        Object.entries(after).filter(([field, value]) => before[field as keyof AssignmentFields] !== value),
    );
}

interface AssignmentFormProps {
    order: WorkOrder;
    /** La asignación que se corrige; sin ella, se manda un trabajo nuevo. */
    assignment?: Assignment | undefined;
    onClose: () => void;
    onDone: (message: string) => void;
    /** Alguien la cambió mientras tanto: recargar la versión actual. */
    onReload: () => void;
}

/** Mandar trabajo a un colaborador, o corregir lo acordado, en un panel sobre la orden. */
export function AssignmentForm({ order, assignment, onClose, onDone, onReload }: AssignmentFormProps) {
    const assign = useAssignWork();
    const update = useUpdateAssignment();
    const collaborators = useAssignableCollaborators();
    const form = useRef<HTMLFormElement>(null);
    // Una clave por panel abierto: un reintento tras un corte de red no lo manda dos veces.
    const [idempotencyKey] = useState(uuidv7);

    const editing = assignment !== undefined;
    // El carro está con otro colaborador: esta asignación no puede sacarlo.
    const heldBy = order.atCollaborator !== null && order.atCollaborator.assignmentId !== assignment?.id ? order.atCollaborator : null;
    const [original] = useState(() => initialValues(assignment, heldBy !== null));
    const [values, setValues] = useState(original);

    const error = editing ? update.error : assign.error;
    const pending = assign.isPending || update.isPending;
    const errors = fieldErrorsOf(error);
    const set = <K extends keyof Values>(field: K) => (value: Values[K]) => setValues((current) => ({ ...current, [field]: value }));

    const options = (collaborators.data ?? []).map((collaborator) => ({
        value: collaborator.id,
        label: `${collaboratorName(collaborator)} · ${SPECIALTY_LABELS[collaborator.specialty]}`,
    }));

    // Al corregir, el de siempre puede estar inactivo: sigue en la lista.
    if (assignment !== undefined && !options.some((option) => option.value === assignment.collaborator.id)) {
        options.unshift({ value: assignment.collaborator.id, label: `${collaboratorName(assignment.collaborator)} (inactivo)` });
    }

    const noneActive = collaborators.isSuccess && collaborators.data.length === 0 && !editing;
    const location = values.vehicleLocation;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const onError = () => focusFirstInvalid(form.current);

        if (!editing) {
            assign.mutate(
                { orderId: order.id, fields: toFields(values), idempotencyKey },
                { onSuccess: (saved) => onDone(`Se mandó a ${collaboratorName(saved.collaborator)}.`), onError },
            );

            return;
        }

        const changes = changedFields(toFields(original), toFields(values));

        if (Object.keys(changes).length === 0) {
            onClose();

            return;
        }

        update.mutate({ assignment, changes }, { onSuccess: () => onDone('Trabajo corregido.'), onError });
    }

    return (
        <Sheet
            open
            title={editing ? `Corregir el trabajo de ${assignment.collaborator.contactName}` : `Mandar trabajo · ${order.number}`}
            onClose={() => {
                if (!pending) {
                    onClose();
                }
            }}
            footer={
                <>
                    <Button onClick={onClose} disabled={pending}>
                        Cancelar
                    </Button>
                    <Button type="submit" form="assignment-form" variant="primary" disabled={pending || noneActive}>
                        {pending ? 'Guardando…' : editing ? 'Guardar' : 'Mandar'}
                    </Button>
                </>
            }
        >
            <form id="assignment-form" ref={form} onSubmit={submit} noValidate className="space-y-5">
                <FormErrorSummary error={error} shownFields={SHOWN_FIELDS} />
                {isApiError(error, 412) && (
                    <Button
                        onClick={() => {
                            onClose();
                            onReload();
                        }}
                    >
                        Ver la versión actual
                    </Button>
                )}

                {collaborators.isError ? (
                    <div className="space-y-3">
                        <Banner tone="error">No se pudo cargar la lista de colaboradores.</Banner>
                        <Button onClick={() => void collaborators.refetch()}>Reintentar</Button>
                    </div>
                ) : noneActive ? (
                    <div className="space-y-3 rounded-lg bg-slate-50 px-4 py-3">
                        <p className="text-slate-700">Aún no hay colaboradores activos a quienes mandar trabajo.</p>
                        <LinkButton to="/colaboradores/nuevo" variant="primary">
                            Registrar colaborador
                        </LinkButton>
                    </div>
                ) : (
                    <SelectField
                        name="collaboratorId"
                        label="A quién"
                        required
                        options={options}
                        emptyLabel={collaborators.isPending ? 'Cargando…' : 'Elige un colaborador'}
                        value={values.collaboratorId}
                        onChange={set('collaboratorId')}
                        errors={errors.collaboratorId}
                        disabled={pending || collaborators.isPending}
                    />
                )}

                <TextField
                    name="scope"
                    label="Qué se le manda a hacer"
                    required
                    autoComplete="off"
                    autoCapitalize="sentences"
                    maxLength={255}
                    hint="Por ejemplo: pintar cofre y salpicadera derecha."
                    value={values.scope}
                    onChange={set('scope')}
                    errors={errors.scope}
                    disabled={pending}
                />

                <LocationField
                    value={values.vehicleLocation}
                    onChange={set('vehicleLocation')}
                    heldBy={heldBy === null ? null : collaboratorName(heldBy)}
                    errors={errors.vehicleLocation}
                    disabled={pending}
                />

                <div className="grid gap-5 sm:grid-cols-2">
                    <TextField
                        name="sentOn"
                        label={location === 'collaborator' ? 'Sale el' : location === 'shop' ? 'Viene el' : 'Se manda el'}
                        type="date"
                        required
                        max={todayIso()}
                        value={values.sentOn}
                        onChange={set('sentOn')}
                        errors={errors.sentOn}
                        disabled={pending}
                    />
                    <TextField
                        name="expectedBackOn"
                        label={
                            location === 'collaborator'
                                ? 'Regresa más o menos el'
                                : location === 'shop'
                                  ? 'Termina más o menos el'
                                  : 'Para cuándo, más o menos'
                        }
                        type="date"
                        min={values.sentOn === '' ? undefined : values.sentOn}
                        value={values.expectedBackOn}
                        onChange={set('expectedBackOn')}
                        errors={errors.expectedBackOn}
                        disabled={pending}
                    />
                </div>

                <TextField
                    name="agreedCost"
                    label="Lo acordado (opcional)"
                    inputMode="decimal"
                    autoComplete="off"
                    placeholder="0.00"
                    hint="Lo que se le pagará, con IVA. Es costo del taller: el cliente no lo ve."
                    value={values.agreedCost}
                    onChange={set('agreedCost')}
                    errors={errors.agreedCost}
                    disabled={pending}
                />

                <TextAreaField
                    name="notes"
                    label="Notas (opcional)"
                    hint="Por ejemplo: se llevó el código de color."
                    maxLength={2000}
                    value={values.notes}
                    onChange={set('notes')}
                    errors={errors.notes}
                    disabled={pending}
                />
            </form>
        </Sheet>
    );
}

/** Dónde se hace, con botones grandes: decide si el carro sale del taller. */
function LocationField({
    value,
    onChange,
    heldBy,
    errors = [],
    disabled,
}: {
    value: VehicleLocation | '';
    onChange: (value: VehicleLocation) => void;
    /** Con quién está el carro, si ya salió con otra asignación. */
    heldBy: string | null;
    errors?: string[] | undefined;
    disabled: boolean;
}) {
    const hintId = heldBy === null ? undefined : 'field-vehicleLocation-hint';
    const errorId = errors.length === 0 ? undefined : 'field-vehicleLocation-errors';
    const firstEnabled: VehicleLocation = heldBy === null ? 'collaborator' : 'shop';

    return (
        <fieldset aria-describedby={[hintId, errorId].filter(Boolean).join(' ') || undefined}>
            <legend className="text-sm font-medium text-slate-700">
                Dónde se hace
                <span className="text-red-700" aria-hidden="true">
                    {' '}
                    *
                </span>
            </legend>
            <div className="mt-1 grid gap-2 sm:grid-cols-2">
                {LOCATIONS.map((location) => {
                    const blocked = location === 'collaborator' && heldBy !== null;

                    return (
                        <label
                            key={location}
                            className={`flex min-h-14 flex-col justify-center rounded-lg border px-4 py-2 has-focus-visible:outline-2 has-focus-visible:outline-blue-600 ${
                                blocked
                                    ? 'cursor-not-allowed border-slate-200 bg-slate-50 text-slate-500'
                                    : value === location
                                      ? 'cursor-pointer border-blue-700 bg-blue-50 text-blue-900'
                                      : errors.length > 0
                                        ? 'cursor-pointer border-red-600 bg-red-50 text-slate-800'
                                        : 'cursor-pointer border-slate-300 bg-white text-slate-800'
                            }`}
                        >
                            <input
                                type="radio"
                                name="vehicleLocation"
                                value={location}
                                checked={value === location}
                                onChange={() => onChange(location)}
                                disabled={disabled || blocked}
                                // Una sola marca, en la primera opción que se puede elegir: ahí va el foco.
                                aria-invalid={(location === firstEnabled && errors.length > 0) || undefined}
                                className="sr-only"
                            />
                            <span className="font-medium">{LOCATION_LABELS[location]}</span>
                            <span className="text-sm opacity-80">{LOCATION_HINTS[location]}</span>
                        </label>
                    );
                })}
            </div>
            {hintId !== undefined && (
                <p id={hintId} className="mt-1 text-sm text-slate-600">
                    El carro está con {heldBy}: registra que regresó antes de mandarlo a otro taller.
                </p>
            )}
            {errorId !== undefined && (
                <ul id={errorId} className="mt-1 text-sm text-red-700">
                    {errors.map((message) => (
                        <li key={message}>{message}</li>
                    ))}
                </ul>
            )}
        </fieldset>
    );
}
