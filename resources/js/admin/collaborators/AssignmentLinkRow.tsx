import { Link } from 'react-router';

import { formatMoney } from '@/shared/format';

import { PlateBadge } from '../customers/vehicleParts';
import { quoteVehicleTitle } from '../quotes/parts';
import type { Assignment } from './api';
import { assignmentDates, AssignmentStatusTag, collaboratorName, isLate, LateTag, LocationTag } from './parts';

/**
 * Una asignación en una lista fuera de su orden (trabajos abiertos, ficha del
 * colaborador): lleva a la orden, que es donde se termina o se cancela.
 */
export function AssignmentLinkRow({ assignment, showCollaborator }: { assignment: Assignment; showCollaborator: boolean }) {
    const late = isLate(assignment);

    return (
        <Link
            to={`/ordenes/${assignment.workOrder.id}`}
            className="flex min-h-16 items-start justify-between gap-4 px-4 py-3 hover:bg-slate-50"
        >
            <span className="min-w-0 space-y-1">
                <span className="flex flex-wrap items-center gap-2">
                    <span className="font-mono font-semibold text-slate-900">{assignment.workOrder.number}</span>
                    {assignment.status === 'open' ? (
                        <LocationTag location={assignment.vehicleLocation} />
                    ) : (
                        <AssignmentStatusTag status={assignment.status} />
                    )}
                    {late && <LateTag />}
                </span>
                <span className="flex flex-wrap items-center gap-2 text-sm text-slate-600">
                    <span className="min-w-0 truncate">
                        {quoteVehicleTitle(assignment)} · {assignment.customerName}
                    </span>
                    {assignment.vehicle.plate !== null && <PlateBadge plate={assignment.vehicle.plate} />}
                </span>
                {showCollaborator && (
                    <span className="block font-medium break-words text-slate-900">
                        {collaboratorName(assignment.collaborator)}
                    </span>
                )}
                <span className="block break-words text-slate-800">{assignment.scope}</span>
                <span className={`block text-sm ${late ? 'font-medium text-red-800' : 'text-slate-600'}`}>
                    {assignmentDates(assignment)}
                </span>
            </span>
            {assignment.agreedCost !== null && (
                <span className="shrink-0 font-semibold text-slate-900 tabular-nums">{formatMoney(assignment.agreedCost)}</span>
            )}
        </Link>
    );
}
