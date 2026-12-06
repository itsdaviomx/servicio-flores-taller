import { useState } from 'react';

import { isApiError } from '@/shared/api/client';
import { Button } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { CheckboxField, SelectField, TextAreaField } from '@/shared/ui/fields';
import { formatCalendarDate } from '@/shared/format';
import { Banner } from '@/shared/ui/states';

import { collaboratorName } from '../collaborators/parts';
import { Section } from '../quotes/parts';
import { useChangeStage, type HoldReason, type WorkOrder, type WorkOrderStatus } from './api';
import { HOLD_LABELS, isClosed, isRework, nextStage, STAGE_LABELS, STAGE_SHORT_LABELS, STAGES } from './parts';

/** Con qué abre el diálogo: la etapa y la espera propuestas. */
export interface StagePreset {
    status: WorkOrderStatus;
    holdReason: HoldReason | null;
}

/** Dónde va el carro y qué se puede hacer después. */
export function StageSection({ order, onChange }: { order: WorkOrder; onChange: (preset: StagePreset) => void }) {
    const next = nextStage(order.status);

    return (
        <Section title="Etapa">
            {order.status === 'cancelled' ? (
                <p className="text-xl font-semibold text-red-800">Cancelada</p>
            ) : (
                <StageProgress status={order.status} />
            )}

            {order.holdReason !== null && (
                <p className="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 font-medium text-amber-900">
                    En espera: {HOLD_LABELS[order.holdReason].toLowerCase()}
                </p>
            )}

            {order.atCollaborator !== null && (
                <p className="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900">
                    <span className="font-medium">El carro está con {collaboratorName(order.atCollaborator)}</span> desde el{' '}
                    {formatCalendarDate(order.atCollaborator.sentOn)}
                    {order.atCollaborator.expectedBackOn !== null &&
                        `; regresa más o menos el ${formatCalendarDate(order.atCollaborator.expectedBackOn)}`}
                    .
                </p>
            )}

            {!isClosed(order) && (
                <div className="mt-4 flex flex-col gap-3 sm:flex-row">
                    {next !== null && (
                        <Button variant="primary" onClick={() => onChange({ status: next, holdReason: null })}>
                            {next === 'delivered' ? 'Entregar al cliente' : `Pasar a ${STAGE_LABELS[next].toLowerCase()}`}
                        </Button>
                    )}
                    <Button onClick={() => onChange({ status: order.status, holdReason: order.holdReason })}>
                        Cambiar etapa o espera
                    </Button>
                </div>
            )}
        </Section>
    );
}

/** Avance en las siete etapas. Los nombres bajo cada barra solo caben con el iPad horizontal. */
function StageProgress({ status }: { status: WorkOrderStatus }) {
    const current = STAGES.indexOf(status as (typeof STAGES)[number]);

    return (
        <div>
            <p className="text-xl font-semibold text-slate-900">{STAGE_LABELS[status]}</p>
            <p className="text-sm text-slate-600">
                Paso {current + 1} de {STAGES.length}
            </p>
            <ol className="mt-3 grid grid-cols-7 gap-1">
                {STAGES.map((stage, index) => (
                    <li key={stage} aria-current={index === current ? 'step' : undefined} className="min-w-0">
                        <span
                            aria-hidden="true"
                            className={`block h-2 rounded-full ${index <= current ? 'bg-blue-700' : 'bg-slate-200'}`}
                        />
                        <span
                            className={`mt-1 hidden truncate text-xs lg:block ${
                                index === current ? 'font-semibold text-slate-900' : 'text-slate-500'
                            }`}
                        >
                            {STAGE_SHORT_LABELS[stage]}
                        </span>
                        <span className="sr-only lg:hidden">{STAGE_LABELS[stage]}</span>
                    </li>
                ))}
            </ol>
        </div>
    );
}

const STAGE_OPTIONS = STAGES.map((stage) => ({ value: stage, label: STAGE_LABELS[stage] }));

const HOLD_OPTIONS = [
    { value: '', label: 'Sin espera' },
    { value: 'parts', label: HOLD_LABELS.parts },
    { value: 'authorization', label: HOLD_LABELS.authorization },
] as const;

interface StageDialogProps {
    order: WorkOrder;
    preset: StagePreset;
    onClose: () => void;
    /** Con la orden ya cambiada. */
    onDone: (order: WorkOrder) => void;
    onReload: () => void;
}

/** El aviso después de un paso: qué cambió. */
export function stageMessage(before: Pick<WorkOrder, 'status'>, after: WorkOrder): string {
    if (after.status === 'cancelled') {
        return `${after.number} se canceló.`;
    }

    if (after.status === 'delivered') {
        return `${after.number} se entregó.`;
    }

    if (after.status === before.status) {
        return after.holdReason === null ? 'Salió de la espera.' : `En espera: ${HOLD_LABELS[after.holdReason].toLowerCase()}.`;
    }

    return `Pasó a ${STAGE_LABELS[after.status].toLowerCase()}.`;
}

/**
 * Registrar un paso: nueva etapa, espera, entrega o cancelación. Se monta
 * al abrirse, con la propuesta del botón que lo abrió.
 */
export function StageDialog({ order, preset, onClose, onDone, onReload }: StageDialogProps) {
    const change = useChangeStage();
    const [status, setStatus] = useState<WorkOrderStatus>(preset.status);
    const [hold, setHold] = useState<HoldReason | ''>(preset.holdReason ?? '');
    const [note, setNote] = useState('');
    const [visible, setVisible] = useState(false);

    const cancelling = status === 'cancelled';
    const closing = cancelling || status === 'delivered';
    const rework = isRework(order.status, status);
    const sameStage = status === order.status;
    const error = change.error;
    const fieldErrors = isApiError(error, 422) ? error.fieldErrors : {};
    const generalError = error !== null && !isApiError(error, 422);

    function confirm() {
        const trimmed = note.trim();

        change.mutate(
            {
                order,
                change: {
                    status,
                    // Una orden entregada o cancelada no queda en espera.
                    holdReason: closing || hold === '' ? null : hold,
                    note: trimmed === '' ? null : trimmed,
                    visibleToCustomer: visible,
                },
            },
            { onSuccess: onDone },
        );
    }

    const title = cancelling
        ? `¿Cancelar ${order.number}?`
        : status === 'delivered'
          ? `¿Entregar ${order.number}?`
          : sameStage
            ? 'Cambiar la espera'
            : `${rework ? 'Regresar' : 'Pasar'} a ${STAGE_LABELS[status].toLowerCase()}`;

    const confirmLabel = cancelling
        ? 'Sí, cancelar la orden'
        : status === 'delivered'
          ? 'Entregar'
          : sameStage
            ? 'Guardar'
            : `${rework ? 'Regresar' : 'Pasar'} a ${STAGE_SHORT_LABELS[status].toLowerCase()}`;

    return (
        <ConfirmDialog
            open
            title={title}
            confirmLabel={confirmLabel}
            cancelLabel={cancelling ? 'No, regresar' : 'Cancelar'}
            confirmVariant={cancelling ? 'danger' : 'primary'}
            pending={change.isPending}
            onConfirm={confirm}
            onCancel={onClose}
        >
            <div className="space-y-4">
                {cancelling ? (
                    <p>La orden queda cerrada y ya no se puede cambiar. El historial la conserva.</p>
                ) : (
                    <SelectField
                        name="status"
                        label="Etapa"
                        options={STAGE_OPTIONS}
                        emptyLabel={null}
                        value={status}
                        onChange={(value) => {
                            const stage = STAGES.find((option) => option === value);

                            if (stage !== undefined) {
                                setStatus(stage);
                            }
                        }}
                        errors={fieldErrors.status}
                        disabled={change.isPending}
                    />
                )}

                {status === 'delivered' &&
                    (order.atCollaborator === null ? (
                        <p>El carro sale del taller y la orden ya no se podrá cambiar.</p>
                    ) : (
                        <p className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900">
                            El carro sigue con {collaboratorName(order.atCollaborator)}. Antes de entregarlo, registra que
                            regresó en «Colaboradores».
                        </p>
                    ))}

                {!closing && (
                    <fieldset>
                        <legend className="text-sm font-medium text-slate-700">Espera</legend>
                        <div className="mt-1 space-y-1">
                            {HOLD_OPTIONS.map((option) => (
                                <label
                                    key={option.value}
                                    className="flex min-h-11 cursor-pointer items-center gap-3 font-medium text-slate-800"
                                >
                                    <input
                                        type="radio"
                                        name="holdReason"
                                        value={option.value}
                                        checked={hold === option.value}
                                        onChange={() => setHold(option.value)}
                                        disabled={change.isPending}
                                        className="size-5 shrink-0 accent-blue-700"
                                    />
                                    {option.label}
                                </label>
                            ))}
                        </div>
                        {fieldErrors.holdReason !== undefined && (
                            <p className="mt-1 text-sm text-red-700">{fieldErrors.holdReason.join(' ')}</p>
                        )}
                    </fieldset>
                )}

                <TextAreaField
                    name="note"
                    label={
                        cancelling
                            ? 'Motivo'
                            : rework
                              ? 'Motivo del retrabajo'
                              : visible
                                ? 'Nota para el cliente'
                                : 'Nota (opcional)'
                    }
                    required={cancelling || rework || visible}
                    hint={
                        cancelling
                            ? 'Por ejemplo: el cliente se llevó el carro sin reparar.'
                            : rework
                              ? 'Qué se va a rehacer y por qué.'
                              : status === 'delivered'
                                ? 'Por ejemplo: lo recogió su hijo.'
                                : 'Por ejemplo: llegó la defensa.'
                    }
                    value={note}
                    onChange={setNote}
                    errors={fieldErrors.note}
                    maxLength={255}
                    disabled={change.isPending}
                />

                {!cancelling && (
                    <CheckboxField
                        name="visibleToCustomer"
                        label="Mostrar la nota al cliente"
                        hint="La verá en el portal."
                        checked={visible}
                        onChange={setVisible}
                        errors={fieldErrors.visibleToCustomer}
                    />
                )}

                {generalError && (
                    <div className="space-y-3">
                        <Banner tone="error">
                            {isApiError(error) ? (error.detail ?? error.title) : 'No se pudo guardar el cambio.'}
                        </Banner>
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
                    </div>
                )}
            </div>
        </ConfirmDialog>
    );
}
