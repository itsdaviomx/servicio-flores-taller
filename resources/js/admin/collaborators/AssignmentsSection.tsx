import { useState } from 'react';
import { Link } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatDateTime, formatMoney, todayIso } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { TextAreaField, TextField } from '@/shared/ui/fields';
import { fieldErrorsOf } from '@/shared/ui/forms';
import { Banner, ErrorState, LoadingState } from '@/shared/ui/states';

import type { WorkOrder } from '../orders/api';
import { isClosed } from '../orders/parts';
import { Section } from '../quotes/parts';
import { useCancelAssignment, useFinishAssignment, useOrderAssignments, type Assignment } from './api';
import { AssignmentForm } from './AssignmentForm';
import { assignmentDates, AssignmentStatusTag, collaboratorName, isLate, LateTag, LocationTag } from './parts';

type Editing = { assignment?: Assignment } | null;

/**
 * Lo que se mandó a colaboradores desde esta orden. Se manda trabajo
 * mientras la orden siga en el taller; lo abierto se termina, se corrige o
 * se cancela aunque la orden ya se haya cerrado. El aviso sale aquí mismo.
 */
export function AssignmentsSection({ order }: { order: WorkOrder }) {
    const assignments = useOrderAssignments(order.id);
    const [editing, setEditing] = useState<Editing>(null);
    const [finishing, setFinishing] = useState<Assignment | null>(null);
    const [cancelling, setCancelling] = useState<Assignment | null>(null);
    const [message, setMessage] = useState<string | null>(null);
    const list = assignments.data?.data ?? [];

    function open(action: () => void) {
        setMessage(null);
        action();
    }

    return (
        <Section title="Colaboradores">
            {message !== null && (
                <div className="mb-4">
                    <Banner>{message}</Banner>
                </div>
            )}

            {!isClosed(order) && (
                <Button className="mb-4 w-full sm:w-auto" onClick={() => open(() => setEditing({}))}>
                    Mandar a un colaborador
                </Button>
            )}

            {assignments.isPending ? (
                <LoadingState />
            ) : assignments.isError ? (
                <ErrorState error={assignments.error} onRetry={() => void assignments.refetch()} />
            ) : list.length === 0 ? (
                <p className="text-slate-600">No se ha mandado nada a colaboradores.</p>
            ) : (
                <ol className="divide-y divide-slate-200 border-y border-slate-200">
                    {list.map((assignment) => (
                        <li key={assignment.id}>
                            <AssignmentRow
                                assignment={assignment}
                                onFinish={() => open(() => setFinishing(assignment))}
                                onEdit={() => open(() => setEditing({ assignment }))}
                                onCancel={() => open(() => setCancelling(assignment))}
                            />
                        </li>
                    ))}
                </ol>
            )}

            {editing !== null && (
                <AssignmentForm
                    order={order}
                    assignment={editing.assignment}
                    onClose={() => setEditing(null)}
                    onDone={(done) => {
                        setEditing(null);
                        setMessage(done);
                    }}
                    onReload={() => void assignments.refetch()}
                />
            )}

            {finishing !== null && (
                <FinishDialog
                    assignment={finishing}
                    onClose={() => setFinishing(null)}
                    onDone={(done) => {
                        setFinishing(null);
                        setMessage(done);
                    }}
                    onReload={() => void assignments.refetch()}
                />
            )}

            {cancelling !== null && (
                <CancelDialog
                    assignment={cancelling}
                    onClose={() => setCancelling(null)}
                    onDone={(done) => {
                        setCancelling(null);
                        setMessage(done);
                    }}
                    onReload={() => void assignments.refetch()}
                />
            )}
        </Section>
    );
}

interface AssignmentRowProps {
    assignment: Assignment;
    onFinish: () => void;
    onEdit: () => void;
    onCancel: () => void;
}

function AssignmentRow({ assignment, onFinish, onEdit, onCancel }: AssignmentRowProps) {
    const open = assignment.status === 'open';
    const late = isLate(assignment);
    const cancelled = assignment.status === 'cancelled';

    return (
        <div className="py-3">
            <div className="flex items-start justify-between gap-4">
                <div className="min-w-0 space-y-1">
                    <p>
                        <Link
                            to={`/colaboradores/${assignment.collaborator.id}`}
                            className="font-semibold break-words text-blue-700 hover:underline"
                        >
                            {collaboratorName(assignment.collaborator)}
                        </Link>
                    </p>
                    <p className="flex flex-wrap gap-2">
                        {open ? <LocationTag location={assignment.vehicleLocation} /> : <AssignmentStatusTag status={assignment.status} />}
                        {late && <LateTag />}
                    </p>
                    <p className={`break-words ${cancelled ? 'text-slate-500' : 'text-slate-900'}`}>{assignment.scope}</p>
                    <p className={`text-sm ${late ? 'font-medium text-red-800' : 'text-slate-600'}`}>{assignmentDates(assignment)}</p>
                    {assignment.notes !== null && <p className="text-sm whitespace-pre-line text-slate-700">{assignment.notes}</p>}
                    {cancelled && assignment.cancelledAt !== null && (
                        <p className="text-sm text-red-800">
                            {assignment.cancellationReason} · se canceló {formatDateTime(assignment.cancelledAt)}
                        </p>
                    )}
                </div>
                {assignment.agreedCost !== null && (
                    <p
                        className={`shrink-0 font-semibold tabular-nums ${
                            cancelled ? 'text-slate-500 line-through' : 'text-slate-900'
                        }`}
                    >
                        {formatMoney(assignment.agreedCost)}
                    </p>
                )}
            </div>
            {open && (
                <div className="mt-1 -ml-4 flex flex-wrap gap-1">
                    <Button variant="ghost" onClick={onFinish}>
                        {assignment.vehicleLocation === 'collaborator' ? 'Ya regresó' : 'Ya terminó'}
                    </Button>
                    <Button variant="ghost" onClick={onEdit}>
                        Corregir
                    </Button>
                    <Button variant="ghost" className="text-red-700 hover:bg-red-50" onClick={onCancel}>
                        Cancelar
                    </Button>
                </div>
            )}
        </div>
    );
}

interface DialogProps {
    assignment: Assignment;
    onClose: () => void;
    onDone: (message: string) => void;
    onReload: () => void;
}

/** Error que no es de un campo (409, 412, red…), con la salida si alguien la cambió antes. */
function GeneralError({ error, fallback, onClose, onReload }: { error: unknown; fallback: string; onClose: () => void; onReload: () => void }) {
    if (error === null || isApiError(error, 422)) {
        return null;
    }

    return (
        <div className="space-y-3">
            <Banner tone="error">{isApiError(error) ? (error.detail ?? error.title) : fallback}</Banner>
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
    );
}

/** El carro regresó o el maestro acabó, el día que se indique (hoy, si no). */
function FinishDialog({ assignment, onClose, onDone, onReload }: DialogProps) {
    const finish = useFinishAssignment();
    const [finishedOn, setFinishedOn] = useState(todayIso);
    const out = assignment.vehicleLocation === 'collaborator';
    const name = collaboratorName(assignment.collaborator);
    const errors = fieldErrorsOf(finish.error);

    return (
        <ConfirmDialog
            open
            title={out ? '¿Ya regresó el carro?' : `¿Ya terminó ${assignment.collaborator.contactName}?`}
            confirmLabel={out ? 'Sí, regresó' : 'Sí, terminó'}
            cancelLabel="Todavía no"
            confirmVariant="primary"
            pending={finish.isPending}
            onConfirm={() =>
                finish.mutate(
                    { assignment, finishedOn: finishedOn === '' ? null : finishedOn },
                    {
                        onSuccess: () =>
                            onDone(out ? `El carro regresó del taller de ${name}.` : `${assignment.collaborator.contactName} terminó.`),
                    },
                )
            }
            onCancel={onClose}
        >
            <div className="space-y-4">
                <p>
                    {out ? `Del taller de ${name}: ` : `${name}: `}
                    {assignment.scope}
                </p>
                <TextField
                    name="finishedOn"
                    label={out ? 'Regresó el' : 'Terminó el'}
                    type="date"
                    required
                    min={assignment.sentOn}
                    max={todayIso()}
                    value={finishedOn}
                    onChange={setFinishedOn}
                    errors={errors.finishedOn}
                    disabled={finish.isPending}
                />
                <GeneralError error={finish.error} fallback="No se pudo guardar." onClose={onClose} onReload={onReload} />
            </div>
        </ConfirmDialog>
    );
}

/** No se hizo: queda a la vista con el motivo y, si el carro estaba fuera, cuenta como en el taller. */
function CancelDialog({ assignment, onClose, onDone, onReload }: DialogProps) {
    const cancel = useCancelAssignment();
    const [reason, setReason] = useState('');
    const errors = fieldErrorsOf(cancel.error);
    const name = assignment.collaborator.contactName;

    return (
        <ConfirmDialog
            open
            title={`¿Cancelar el trabajo de ${name}?`}
            confirmLabel="Sí, cancelar el trabajo"
            cancelLabel="No, regresar"
            pending={cancel.isPending}
            onConfirm={() =>
                cancel.mutate(
                    { assignment, reason: reason.trim() },
                    { onSuccess: () => onDone(`Se canceló el trabajo de ${name}.`) },
                )
            }
            onCancel={onClose}
        >
            <div className="space-y-4">
                <p>
                    Se queda en la lista con el motivo.
                    {assignment.vehicleLocation === 'collaborator' && ' El carro cuenta otra vez como en el taller.'}
                </p>
                <TextAreaField
                    name="reason"
                    label="Motivo"
                    required
                    hint="Por ejemplo: el maestro no tenía tiempo."
                    maxLength={255}
                    value={reason}
                    onChange={setReason}
                    errors={errors.reason}
                    disabled={cancel.isPending}
                />
                <GeneralError error={cancel.error} fallback="No se pudo cancelar." onClose={onClose} onReload={onReload} />
            </div>
        </ConfirmDialog>
    );
}
