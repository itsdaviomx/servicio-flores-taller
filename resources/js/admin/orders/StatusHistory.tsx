import { formatDateTime } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ErrorState, LoadingState } from '@/shared/ui/states';

import { Section } from '../quotes/parts';
import { useStatusHistory, type StatusChange } from './api';
import { HOLD_LABELS, isRework, STAGE_LABELS } from './parts';

/** Qué pasó en un paso, en palabras del taller. */
function describe(change: StatusChange): string {
    const { fromStatus: from, toStatus: to, holdReason } = change;
    const hold = holdReason === null ? null : HOLD_LABELS[holdReason];

    if (from === null) {
        return 'Se recibió el carro';
    }

    if (from === to) {
        return hold ?? 'Salió de la espera';
    }

    const step =
        to === 'cancelled' ? 'Se canceló' : to === 'delivered' ? 'Se entregó' : `${STAGE_LABELS[from]} → ${STAGE_LABELS[to]}`;

    return hold === null ? step : `${step} · ${hold.toLowerCase()}`;
}

const tagClass = 'inline-block rounded-full px-2 py-0.5 text-xs font-medium';

/** Los pasos de la orden, del más reciente al primero. */
export function StatusHistory({ orderId }: { orderId: string }) {
    const history = useStatusHistory(orderId);
    const changes = history.data?.pages.flatMap((page) => page.data) ?? [];

    return (
        <Section title="Historial">
            {history.isPending ? (
                <LoadingState />
            ) : history.isError ? (
                <ErrorState error={history.error} onRetry={() => void history.refetch()} />
            ) : (
                <>
                    <ol className="space-y-4">
                        {changes.map((change, index) => (
                            <li key={`${change.changedAt}-${index}`} className="border-l-2 border-slate-200 pl-4">
                                <p className="font-medium text-slate-900">{describe(change)}</p>
                                <p className="text-sm text-slate-600">{formatDateTime(change.changedAt)}</p>
                                {change.note !== null && (
                                    <p className="mt-1 whitespace-pre-line text-slate-800">{change.note}</p>
                                )}
                                {(change.visibleToCustomer ||
                                    (change.fromStatus !== null && isRework(change.fromStatus, change.toStatus))) && (
                                    <p className="mt-1 flex flex-wrap gap-2">
                                        {change.fromStatus !== null && isRework(change.fromStatus, change.toStatus) && (
                                            <span className={`${tagClass} bg-amber-100 text-amber-900`}>Retrabajo</span>
                                        )}
                                        {change.visibleToCustomer && (
                                            <span className={`${tagClass} bg-blue-100 text-blue-900`}>La ve el cliente</span>
                                        )}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ol>
                    {history.hasNextPage && (
                        <Button
                            className="mt-4 w-full"
                            onClick={() => void history.fetchNextPage()}
                            disabled={history.isFetchingNextPage}
                        >
                            {history.isFetchingNextPage ? 'Cargando…' : 'Ver más'}
                        </Button>
                    )}
                </>
            )}
        </Section>
    );
}
