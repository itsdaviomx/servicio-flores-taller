import { Link } from 'react-router';

import { formatDateTime } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { ErrorState, LoadingState } from '@/shared/ui/states';

import { Section } from '../quotes/parts';
import { useAuditLog, type AuditChange, type AuditEntry, type AuditFilters } from './api';
import { actorLabel, changeKind, describeEntry, fieldLabel, formatValue } from './labels';

/** Las partidas vienen una por renglón: se respetan los saltos. */
function Value({ field, value, muted = false }: { field: string; value: string | null; muted?: boolean }) {
    if (value === null) {
        return <span className="text-slate-500">Sin valor</span>;
    }

    return (
        <span className={`block whitespace-pre-line ${muted ? 'text-slate-500 line-through' : 'text-slate-900'}`}>
            {formatValue(field, value)}
        </span>
    );
}

function Change({ entry, change }: { entry: AuditEntry; change: AuditChange }) {
    const kind = changeKind(entry, change);

    return (
        <div className="sm:grid sm:grid-cols-[10rem_1fr] sm:gap-3">
            <dt className="text-sm text-slate-600">{fieldLabel(change.field)}</dt>
            <dd className="min-w-0">
                {kind === 'value' && change.to !== null && <Value field={change.field} value={change.to} />}
                {kind === 'before' && change.from !== null && <Value field={change.field} value={change.from} />}
                {/* Las partidas son varios renglones: tachadas en línea no se leen. */}
                {kind === 'diff' && change.field === 'items' && (
                    <span className="block space-y-1">
                        <span className="block text-sm text-slate-600">Antes</span>
                        <Value field={change.field} value={change.from} />
                        <span className="block pt-1 text-sm text-slate-600">Ahora</span>
                        <Value field={change.field} value={change.to} />
                    </span>
                )}
                {kind === 'diff' && change.field !== 'items' && (
                    <span className="flex flex-wrap items-baseline gap-x-2">
                        <Value field={change.field} value={change.from} muted />
                        <span aria-label="cambió a" className="text-slate-500">
                            →
                        </span>
                        <Value field={change.field} value={change.to} />
                    </span>
                )}
            </dd>
        </div>
    );
}

/** La orden o cotización a la que pertenece, para la bitácora general. */
function Context({ entry }: { entry: AuditEntry }) {
    if (entry.workOrder !== null && entry.entity !== 'quote') {
        return (
            <Link to={`/ordenes/${entry.workOrder.id}`} className="font-medium text-blue-800 underline-offset-2 hover:underline">
                Orden {entry.workOrder.number ?? ''}
            </Link>
        );
    }

    if (entry.quote !== null) {
        return (
            <Link to={`/cotizaciones/${entry.quote.id}`} className="font-medium text-blue-800 underline-offset-2 hover:underline">
                Cotización {entry.quote.number ?? ''}
            </Link>
        );
    }

    return null;
}

export function AuditEntryItem({ entry, showContext = false }: { entry: AuditEntry; showContext?: boolean }) {
    return (
        <li className="border-l-2 border-slate-200 pl-4">
            <p className="font-medium text-slate-900">{describeEntry(entry)}</p>
            <p className="flex flex-wrap gap-x-2 text-sm text-slate-600">
                <span>{actorLabel(entry)}</span>
                <span aria-hidden="true">·</span>
                <time dateTime={entry.createdAt}>{formatDateTime(entry.createdAt)}</time>
                {showContext && (entry.workOrder !== null || entry.quote !== null) && (
                    <>
                        <span aria-hidden="true">·</span>
                        <Context entry={entry} />
                    </>
                )}
            </p>
            {entry.changes.length > 0 && (
                <dl className="mt-2 space-y-2 sm:space-y-1">
                    {entry.changes.map((change) => (
                        <Change key={change.field} entry={entry} change={change} />
                    ))}
                </dl>
            )}
        </li>
    );
}

/** Lista con "Ver más": la usan la sección "Cambios" y la bitácora general. */
export function AuditList({
    filters,
    perPage,
    showContext = false,
    emptyText,
}: {
    filters: AuditFilters;
    perPage?: number;
    showContext?: boolean;
    emptyText: string;
}) {
    const log = useAuditLog(filters, perPage);
    const entries = log.data?.pages.flatMap((page) => page.data) ?? [];

    if (log.isPending) {
        return <LoadingState />;
    }

    if (log.isError) {
        return <ErrorState error={log.error} onRetry={() => void log.refetch()} />;
    }

    if (entries.length === 0) {
        return <p className="text-slate-600">{emptyText}</p>;
    }

    return (
        <>
            <ol className="space-y-5">
                {entries.map((entry) => (
                    <AuditEntryItem key={entry.id} entry={entry} showContext={showContext} />
                ))}
            </ol>
            {log.hasNextPage && (
                <Button className="mt-4 w-full" onClick={() => void log.fetchNextPage()} disabled={log.isFetchingNextPage}>
                    {log.isFetchingNextPage ? 'Cargando…' : 'Ver más'}
                </Button>
            )}
        </>
    );
}

/**
 * "Cambios" de una orden o cotización: dinero, decisiones y bajas, con quién
 * y cuándo. Los cambios de etapa van en el historial.
 */
export function AuditSection({ owner }: { owner: { type: 'order' | 'quote'; id: string } }) {
    const filters: AuditFilters = owner.type === 'order' ? { workOrderId: owner.id } : { quoteId: owner.id };

    return (
        <Section title="Cambios">
            <AuditList filters={filters} perPage={5} emptyText="Sin cambios registrados." />
        </Section>
    );
}
